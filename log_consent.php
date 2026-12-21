<?php
/**
 * Madness GDPR - Consent Logger (Proof of Consent)
 * 
 * Receives consent data from consent_manager.js and logs it to a CSV file.
 * IP addresses are masked (pseudonymised, not anonymous). Logs older than
 * $gdpr_log_retention_days days are deleted (0 = never).
 */

require_once __DIR__ . '/gdpr_settings.php';

header('Content-Type: application/json');

// 1. Basic Security Checks
// Cross-origin requests only from $gdpr_allowed_origins (e.g. an app on a subdomain using embed.js)
$gdpr_origin = gdpr_cors('POST, OPTIONS');
if ($gdpr_origin === false) {
    http_response_code(403);
    echo json_encode(['error' => 'Origin not allowed']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// 2. Get Data
// Body limited to 4 KB (read one byte more to detect an oversized body)
$raw = file_get_contents('php://input', false, null, 0, 4097);
if ($raw !== false && strlen($raw) > 4096) {
    http_response_code(413);
    echo json_encode(['error' => 'Payload too large']);
    exit;
}
$input = json_decode((string) $raw, true);

if (!$input || !is_array($input)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON']);
    exit;
}

// 3. Validation
$consent_id = $input['consent_id'] ?? '';
if (!is_string($consent_id) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $consent_id)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid consent_id']);
    exit;
}

// Keep only the keys the JS sends; unknown keys are dropped
$raw_prefs = is_array($input['preferences'] ?? null) ? $input['preferences'] : [];
$preferences = [];
foreach (['necessary', 'analytics', 'marketing'] as $key) {
    $preferences[$key] = !empty($raw_prefs[$key]);
}
$preferences['necessary'] = true; // always on
if (isset($raw_prefs['policy_version']) && is_scalar($raw_prefs['policy_version'])) {
    $preferences['policy_version'] = substr(preg_replace('/[^0-9A-Za-z.:_-]/', '', (string) $raw_prefs['policy_version']), 0, 32);
}
$timestamp = date('Y-m-d H:i:s');
$user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';

// Site where the choice was made: the allowed origin, otherwise this host
$site = $gdpr_origin ? parse_url($gdpr_origin, PHP_URL_HOST) : ($_SERVER['HTTP_HOST'] ?? '');
$site = preg_replace('/[^a-z0-9.\-:]/i', '', (string) $site);

// 4. IP Anonymization (GDPR Requirement)
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
    // Mask last octet for IPv4 (e.g., 192.168.1.123 -> 192.168.1.0)
    $ip_parts = explode('.', $ip);
    array_pop($ip_parts);
    $ip_parts[] = '0';
    $anonymized_ip = implode('.', $ip_parts);
} elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
    // Keep the first 32 bits, zero the rest (2001:db8:abcd:1::5 -> 2001:db8::)
    $packed = inet_pton($ip);
    $anonymized_ip = $packed !== false
        ? inet_ntop(substr($packed, 0, 4) . str_repeat("\0", 12))
        : '0.0.0.0';
} else {
    $anonymized_ip = '0.0.0.0';
}

// 5. Format Log Entry
// Columns: Date, ConsentID, IP (Anon), Categories (JSON), UserAgent, Site
// CSV formula injection: neutralize cells starting with = + - @ tab or CR
$csv_safe = function ($v) {
    $v = (string) $v;
    $t = ltrim($v);
    return ($t !== '' && strpos("=+-@\t\r", $t[0]) !== false || ($v !== '' && strpos("\t\r", $v[0]) !== false)) ? "'" . $v : $v;
};
$log_entry = array_map($csv_safe, [
    $timestamp,
    $consent_id,
    $anonymized_ip,
    json_encode($preferences),
    // Simple sanitization for UA to avoid CSV breaking
    str_replace([",", "\n", "\r"], "", substr($user_agent, 0, 100)),
    $site
]);

// 6. Write to File
$log_dir = __DIR__ . '/logs';
if (!is_dir($log_dir)) {
    mkdir($log_dir, 0755, true);
}

// Ensure .htaccess protection (Modern & Old syntax)
$htaccess_path = $log_dir . '/.htaccess';
if (!file_exists($htaccess_path)) {
    $htaccess_content = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order Deny,Allow\n    Deny from all\n</IfModule>";
    file_put_contents($htaccess_path, $htaccess_content);
}

$log_file = $log_dir . '/consent_' . date('Y-m-d') . '.csv';

// Daily size cap (20 MB): refuse instead of filling the disk
clearstatcache(true, $log_file);
if (is_file($log_file) && filesize($log_file) > 20 * 1024 * 1024) {
    http_response_code(507);
    echo json_encode(['error' => 'Daily log limit reached']);
    exit;
}

$fp = fopen($log_file, 'a');
if ($fp && flock($fp, LOCK_EX)) {
    // Header only if the file is still empty once we hold the lock
    fseek($fp, 0, SEEK_END);
    if (ftell($fp) === 0) {
        fputcsv($fp, ['Timestamp', 'ConsentID', 'IP_Anon', 'Preferences', 'UserAgent', 'Site'], ',', '"', '');
    }
    fputcsv($fp, $log_entry, ',', '"', '');
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    gdpr_prune_logs($log_dir, gdpr_log_retention_days()); // retention, at most once a day
    echo json_encode(['status' => 'success']);
} else {
    if ($fp) {
        fclose($fp);
    }
    http_response_code(500);
    echo json_encode(['error' => 'Could not write log']);
}
?>