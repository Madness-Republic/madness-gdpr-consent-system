<?php
require_once __DIR__ . '/security.php';
gdpr_require_login('json');
header('Content-Type: application/json');
gdpr_require_csrf('json');

$action = $_POST['action'] ?? '';
$target_file = is_string($_POST['target_file'] ?? '') ? ($_POST['target_file'] ?? '') : '';

$module_dir = realpath(__DIR__ . '/../');
// Root of the website (the module lives in root/<module folder>)
$base_dir = realpath(__DIR__ . '/../../');
if ($module_dir === false || $base_dir === false) {
    echo json_encode(['error' => 'Cannot resolve the module folder or the site root.']);
    exit;
}
$backup_dir = $module_dir . '/logs/install_backups';

// Files the scan offers
$allowed_files = [
    'footer.php',
    'index.php',
    'header.php',
    'includes/footer.php',
    'includes/header.php',
    'templates/footer.php',
    'templates/header.php',
    'layout/footer.php',
    'layouts/footer.php',
    'partials/footer.php',
    'common/footer.php'
];

/**
 * Resolve a site-relative path to a safe target, or false.
 * Must be an existing file inside the site root (separator-aware), outside the module folder,
 * not config.php, and with a .php extension (an include would not run in static HTML).
 */
function get_target_path($file)
{
    global $base_dir, $module_dir;
    if (!is_string($file) || $file === '' || strpos($file, "\0") !== false || strpos($file, '\\') !== false) {
        return false;
    }
    $path = realpath($base_dir . '/' . ltrim($file, '/'));
    if (!$path || !is_file($path)) {
        return false;
    }
    $base = rtrim($base_dir, '/');
    if (!($path === $base_dir || strpos($path, $base . '/') === 0)) {
        return false;
    }
    $mod = rtrim($module_dir, '/');
    if ($path === $mod || strpos($path, $mod . '/') === 0) {
        return false;
    }
    if (strtolower(basename($path)) === 'config.php') {
        return false;
    }
    if (!in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['php'], true)) {
        return false;
    }
    return $path;
}

function get_relative_path($abs)
{
    global $base_dir;
    return ltrim(substr($abs, strlen($base_dir)), '/');
}

function get_relative_gdpr_path($target_abs_path)
{
    global $base_dir;

    // Relative directory of target file from root
    $rel_dir = trim(substr(dirname($target_abs_path), strlen($base_dir)), '/');
    $depth = $rel_dir === '' ? 0 : count(explode('/', $rel_dir));
    $prefix = $depth == 0 ? '' : str_repeat('../', $depth);

    // Dynamic module folder name
    $gdpr_folder = basename(dirname(__DIR__));
    return $prefix . $gdpr_folder . '/banner.php';
}

function backup_path_for($abs)
{
    global $backup_dir;
    return $backup_dir . '/' . sha1(get_relative_path($abs)) . '.bak';
}

/** Existing backup (new location first, then legacy <file>.bak) or null. */
function find_backup($abs)
{
    $b = backup_path_for($abs);
    if (is_file($b)) {
        return $b;
    }
    if (is_file($abs . '.bak')) {
        return $abs . '.bak';
    }
    return null;
}

function out($data)
{
    echo json_encode($data);
    exit;
}

// ACTION: SCAN
if ($action === 'scan') {
    $results = [];
    $list = $allowed_files;
    $custom_file = trim((string) ($_POST['custom_file'] ?? ''));
    if ($custom_file !== '' && get_target_path($custom_file) !== false) {
        array_unshift($list, ltrim($custom_file, '/'));
    }

    $seen = [];
    foreach ($list as $f) {
        $path = get_target_path($f);
        if (!$path || isset($seen[$path])) {
            continue;
        }
        $seen[$path] = true;
        $content = (string) file_get_contents($path);
        $results[] = [
            'file' => $f,
            'exists' => true,
            'installed' => strpos($content, get_relative_gdpr_path($path)) !== false,
            'writable' => is_writable($path),
            'backup' => find_backup($path) !== null
        ];
    }
    out(['files' => $results]);
}

// ACTION: INSTALL
if ($action === 'install') {
    $path = get_target_path($target_file);
    if (!$path || !is_writable($path)) {
        out(['error' => 'File not writable or invalid.']);
    }

    $content = (string) file_get_contents($path);
    $rel_path = get_relative_gdpr_path($path);
    if (strpos($content, $rel_path) !== false) {
        out(['error' => 'Already installed.']);
    }

    $pos = strripos($content, '</body>');
    if ($pos === false) {
        out(['error' => 'No </body> found in the file: add the include manually (<?php include_once __DIR__ . \'/' . $rel_path . '\'; ?>) before the end of the page.']);
    }
    // Backup in logs/install_backups (web-denied); never overwrite the first original
    if (!is_dir($backup_dir) && !@mkdir($backup_dir, 0755, true) && !is_dir($backup_dir)) {
        out(['error' => 'Backup creation failed. Aborting.']);
    }
    $bak = backup_path_for($path);
    if (!is_file($bak) && !copy($path, $bak)) {
        out(['error' => 'Backup creation failed. Aborting.']);
    }

    $code = "\n<?php include_once __DIR__ . '/{$rel_path}'; ?>\n";
    $content = substr($content, 0, $pos) . $code . substr($content, $pos);

    if (gdpr_atomic_write($path, $content)) {
        out(['success' => true]);
    }
    out(['error' => 'Injection failed.']);
}

// ACTION: RESTORE
if ($action === 'restore') {
    $path = get_target_path($target_file);
    $bak = $path ? find_backup($path) : null;

    if (!$path || !$bak || !is_writable($path)) {
        out(['error' => 'Backup not found or file not writable.']);
    }
    $orig = file_get_contents($bak);
    if ($orig === false || !gdpr_atomic_write($path, $orig) || file_get_contents($path) !== $orig) {
        out(['error' => 'Restore failed.']);
    }
    @unlink($bak);
    out(['success' => true]);
}

out(['error' => 'Unknown action.']);
