<?php
/**
 * Shared admin security helpers (session, login, CSRF, login throttling).
 * Included by every dashboard/ and docs/ page instead of calling session_start() directly.
 */

if (defined('GDPR_SECURITY_LOADED')) {
    return;
}
define('GDPR_SECURITY_LOADED', true);

const GDPR_SESSION_IDLE = 7200;      // seconds of inactivity before logout
const GDPR_SESSION_MAX = 43200;      // absolute session lifetime
const GDPR_LOGIN_MAX_FAILS = 5;      // failed logins per IP ...
const GDPR_LOGIN_WINDOW = 900;       // ... within this many seconds -> blocked for the rest of the window
const GDPR_MIN_PASSWORD = 10;        // minimum length of a new admin password

function gdpr_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    return (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/** Cookie path = module folder (parent of dashboard/ and docs/), with trailing slash; '/' as fallback. */
function gdpr_cookie_path(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = dirname(dirname($script));
    if ($script === '' || $dir === '.' || $dir === '/' || $dir === '\\' || $dir === '') {
        return '/';
    }
    return rtrim($dir, '/') . '/';
}

/** Start the admin session with safe cookie settings. Call before any output. */
function gdpr_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('gdpr_admin');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => gdpr_cookie_path(),
        'secure' => gdpr_is_https(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

/** Fingerprint of the stored password hash: changing the password ends every other session. */
function gdpr_pass_fingerprint(string $stored_hash): string
{
    return hash('sha256', $stored_hash);
}

/** True when the current session belongs to a logged-in admin (idle/absolute timeout, password change). */
function gdpr_is_logged_in(?string $stored_hash): bool
{
    if (empty($_SESSION['gdpr_admin_logged_in']) || $_SESSION['gdpr_admin_logged_in'] !== true || !$stored_hash) {
        return false;
    }
    $now = time();
    $ok = ($_SESSION['gdpr_pass_fp'] ?? '') === gdpr_pass_fingerprint($stored_hash)
        && $now - (int) ($_SESSION['gdpr_last_seen'] ?? 0) <= GDPR_SESSION_IDLE
        && $now - (int) ($_SESSION['gdpr_login_at'] ?? 0) <= GDPR_SESSION_MAX;
    if (!$ok) {
        gdpr_logout();
        return false;
    }
    $_SESSION['gdpr_last_seen'] = $now;
    return true;
}

/** Mark the session as logged in, with a new session id (prevents session fixation). */
function gdpr_login(string $stored_hash): void
{
    session_regenerate_id(true);
    $_SESSION['gdpr_admin_logged_in'] = true;
    $_SESSION['gdpr_pass_fp'] = gdpr_pass_fingerprint($stored_hash);
    $_SESSION['gdpr_login_at'] = $_SESSION['gdpr_last_seen'] = time();
    $_SESSION['gdpr_csrf'] = bin2hex(random_bytes(32));
}

/** After a password change: keep this session valid, invalidate all the others. */
function gdpr_refresh_after_password_change(string $new_hash): void
{
    session_regenerate_id(true);
    $_SESSION['gdpr_pass_fp'] = gdpr_pass_fingerprint($new_hash);
}

function gdpr_logout(): void
{
    $lang = $_SESSION['ui_lang'] ?? null;
    $_SESSION = [];
    session_regenerate_id(true);
    if ($lang) {
        $_SESSION['ui_lang'] = $lang;
    }
}

/** Load the admin password hash from config.php; null when not configured (no default password exists). */
function gdpr_stored_hash(): ?string
{
    $file = __DIR__ . '/../config.php';
    if (!is_file($file)) {
        return null;
    }
    $gdpr_admin_pass = null;
    include $file;
    return (is_string($gdpr_admin_pass) && strpos($gdpr_admin_pass, '$') === 0) ? $gdpr_admin_pass : null;
}

/**
 * Guard for pages and endpoints other than index.php.
 * $mode 'redirect' sends the browser to the login page, 'json' answers 401 with a JSON error.
 */
function gdpr_require_login(string $mode = 'redirect'): void
{
    gdpr_session_start();
    if (gdpr_is_logged_in(gdpr_stored_hash())) {
        return;
    }
    if ($mode === 'json') {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    } else {
        $dash = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\') . '/dashboard/index.php';
        header('Location: ' . $dash);
    }
    exit;
}

/* ---------- CSRF ---------- */

function gdpr_csrf_token(): string
{
    if (empty($_SESSION['gdpr_csrf'])) {
        $_SESSION['gdpr_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['gdpr_csrf'];
}

/** Hidden input for HTML forms. */
function gdpr_csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(gdpr_csrf_token(), ENT_QUOTES) . '">';
}

/** True when the request carries the session token (POST field csrf_token or header X-CSRF-Token). */
function gdpr_csrf_valid(): bool
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($sent) && !empty($_SESSION['gdpr_csrf']) && hash_equals($_SESSION['gdpr_csrf'], $sent);
}

/** Stop the request unless it is a POST with a valid CSRF token. */
function gdpr_require_csrf(string $mode = 'json'): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && gdpr_csrf_valid()) {
        return;
    }
    http_response_code(403);
    if ($mode === 'json') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Invalid or missing security token (CSRF). Reload the page.']);
    } else {
        echo 'Invalid or missing security token (CSRF). Reload the page.';
    }
    exit;
}

/* ---------- Login throttling (per IP, file in logs/) ---------- */

function gdpr_throttle_file(): string
{
    return __DIR__ . '/../logs/.login_attempts.json';
}

/** Run $fn(array $data): array on the attempts file under an exclusive lock and save the result. */
function gdpr_throttle_update(callable $fn): array
{
    $file = gdpr_throttle_file();
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return $fn([]); // cannot persist: do not block the admin
    }
    flock($fp, LOCK_EX);
    $data = json_decode(stream_get_contents($fp) ?: '[]', true) ?: [];
    $now = time();
    foreach ($data as $k => $v) { // drop expired entries
        if ($now - (int) ($v['first'] ?? 0) > GDPR_LOGIN_WINDOW) {
            unset($data[$k]);
        }
    }
    $data = $fn($data);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $data;
}

function gdpr_client_key(): string
{
    return hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

/** Seconds the client must still wait before trying again (0 = allowed). */
function gdpr_login_blocked_for(): int
{
    $key = gdpr_client_key();
    $data = gdpr_throttle_update(function ($d) { return $d; });
    $e = $data[$key] ?? null;
    if ($e && (int) $e['fails'] >= GDPR_LOGIN_MAX_FAILS) {
        return max(1, GDPR_LOGIN_WINDOW - (time() - (int) $e['first']));
    }
    return 0;
}

/** Count a login attempt atomically BEFORE verifying. False = already blocked. */
function gdpr_login_attempt(): bool
{
    $key = gdpr_client_key();
    $allowed = false;
    gdpr_throttle_update(function ($d) use ($key, &$allowed) {
        $now = time();
        if (isset($d[$key]) && $now - (int) $d[$key]['first'] > GDPR_LOGIN_WINDOW) {
            unset($d[$key]);
        }
        if (!isset($d[$key])) {
            $d[$key] = ['first' => $now, 'fails' => 0];
        }
        if ((int) $d[$key]['fails'] >= GDPR_LOGIN_MAX_FAILS) {
            return $d;
        }
        $d[$key]['fails']++;
        $allowed = true;
        return $d;
    });
    return $allowed;
}

function gdpr_login_failed(): void
{
    $key = gdpr_client_key();
    gdpr_throttle_update(function ($d) use ($key) {
        if (!isset($d[$key])) {
            $d[$key] = ['first' => time(), 'fails' => 0];
        }
        $d[$key]['fails']++;
        return $d;
    });
}

function gdpr_login_succeeded(): void
{
    $key = gdpr_client_key();
    gdpr_throttle_update(function ($d) use ($key) {
        unset($d[$key]);
        return $d;
    });
}

/* ---------- Atomic file write ---------- */

/** Write a file atomically (temp file in the same folder + rename). Returns true on success. */
function gdpr_atomic_write(string $path, string $content): bool
{
    $tmp = dirname($path) . '/.' . basename($path) . '.' . bin2hex(random_bytes(6)) . '.tmp';
    $n = @file_put_contents($tmp, $content, LOCK_EX);
    if ($n === false && is_file($path) && is_writable($path)) {
        // Folder not writable (file writable only): fall back to an in-place locked write
        return @file_put_contents($path, $content, LOCK_EX) === strlen($content);
    }
    if ($n !== strlen($content)) {
        @unlink($tmp);
        return false;
    }
    if (is_file($path)) {
        @chmod($tmp, fileperms($path) & 0777);
    }
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}
