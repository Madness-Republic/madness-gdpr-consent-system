<?php
require_once __DIR__ . '/security.php';
gdpr_require_login('json');
header('Content-Type: application/json');
gdpr_require_csrf('json'); // also rejects non-POST requests

// Automatic update is off unless config.php sets $gdpr_auto_update = true (the package from GitHub is not signed)
$gdpr_auto_update_on = (function () {
    $gdpr_auto_update = false;
    $f = __DIR__ . '/../config.php';
    if (is_file($f)) {
        ob_start();
        include $f;
        ob_end_clean();
    }
    return $gdpr_auto_update === true;
})();
if (!$gdpr_auto_update_on) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Automatic update is disabled. Set $gdpr_auto_update = true; in config.php to enable it, or update by copying the files.']);
    exit;
}
set_time_limit(300); // 5 minutes max

const GDPR_UPD_MAX_DOWNLOAD = 10 * 1024 * 1024;   // 10 MB
const GDPR_UPD_MAX_ENTRIES = 2000;
const GDPR_UPD_MAX_UNCOMPRESSED = 50 * 1024 * 1024; // 50 MB
const GDPR_UPD_KEEP_BACKUPS = 3;

function upd_rrmdir($dir)
{
    if (!is_dir($dir) || is_link($dir)) {
        return;
    }
    foreach (scandir($dir) as $object) {
        if ($object === '.' || $object === '..') continue;
        $p = $dir . '/' . $object;
        if (is_dir($p) && !is_link($p)) {
            upd_rrmdir($p);
        } else {
            @unlink($p);
        }
    }
    @rmdir($dir);
}

function upd_copy($src, $dst)
{
    $dir = opendir($src);
    if ($dir === false) {
        throw new RuntimeException('Cannot read ' . $src);
    }
    if (!is_dir($dst) && !@mkdir($dst, 0755) && !is_dir($dst)) {
        closedir($dir);
        throw new RuntimeException('Cannot create folder ' . basename($dst));
    }
    while (false !== ($file = readdir($dir))) {
        if ($file === '.' || $file === '..') continue;
        $src_file = $src . '/' . $file;
        $dst_file = $dst . '/' . $file;

        // EXCLUSIONS
        if ($file === 'config.php') continue;
        if ($file === 'logs' && is_dir($src_file)) continue;
        if ($file === 'content' && is_dir($src_file)) continue;
        if ($file === '.git') continue;
        if (is_link($src_file)) continue;

        if (is_dir($src_file)) {
            upd_copy($src_file, $dst_file);
        } elseif (!copy($src_file, $dst_file)) {
            closedir($dir);
            throw new RuntimeException('Cannot copy ' . $file);
        }
    }
    closedir($dir);
}

function upd_download($url, $dest)
{
    $fp = fopen($dest, 'wb');
    if (!$fp) {
        throw new RuntimeException('Failed to save temporary update package.');
    }
    $ch = curl_init($url);
    $opts = [
        CURLOPT_FILE => $fp,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_USERAGENT => 'Madness-GDPR-Updater',
        CURLOPT_NOPROGRESS => false,
        CURLOPT_PROGRESSFUNCTION => function () {
            $a = func_get_args();
            // ($ch, $dl_total, $dl_now, ...) in PHP >= 5.5
            return ((int) $a[2] > GDPR_UPD_MAX_DOWNLOAD || (int) $a[1] > GDPR_UPD_MAX_DOWNLOAD) ? 1 : 0;
        },
    ];
    if (defined('CURLOPT_PROTOCOLS_STR')) {
        $opts[CURLOPT_PROTOCOLS_STR] = 'https';
        $opts[CURLOPT_REDIR_PROTOCOLS_STR] = 'https';
    } else {
        $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        $opts[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
    }
    curl_setopt_array($ch, $opts);
    $ok = curl_exec($ch);
    $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    fclose($fp);
    clearstatcache(true, $dest);
    $size = @filesize($dest);
    if ($ok === false || $http_code !== 200 || !$size) {
        throw new RuntimeException('Failed to download update package.');
    }
    if ($size > GDPR_UPD_MAX_DOWNLOAD) {
        throw new RuntimeException('Update package is too large.');
    }
}

function upd_check_zip(ZipArchive $zip)
{
    if ($zip->numFiles > GDPR_UPD_MAX_ENTRIES) {
        throw new RuntimeException('Update package has too many files.');
    }
    $total = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $st = $zip->statIndex($i);
        if ($st === false) {
            throw new RuntimeException('Update package is corrupted.');
        }
        $name = (string) $st['name'];
        if ($name === '' || strpos($name, "\0") !== false || strpos($name, '\\') !== false
            || $name[0] === '/' || preg_match('/^[A-Za-z]:/', $name)
            || in_array('..', explode('/', $name), true)) {
            throw new RuntimeException('Update package contains an unsafe path.');
        }
        $total += (int) $st['size'];
        if ($total > GDPR_UPD_MAX_UNCOMPRESSED) {
            throw new RuntimeException('Update package is too large when extracted.');
        }
    }
}

if (!class_exists('ZipArchive')) {
    echo json_encode(['success' => false, 'error' => 'ZipArchive extension not enabled on server.']);
    exit;
}
if (!function_exists('curl_init')) {
    echo json_encode(['success' => false, 'error' => 'cURL extension not enabled on server.']);
    exit;
}

$old_version = trim((string) @file_get_contents(__DIR__ . '/../VERSION'));
if (!preg_match('/^\d+\.\d+\.\d+$/', $old_version)) {
    echo json_encode(['success' => false, 'error' => 'Local VERSION file is missing or invalid; update refused.']);
    exit;
}

// One update at a time
$lock_fp = @fopen(__DIR__ . '/../logs/.update.lock', 'c');
if (!$lock_fp) {
    echo json_encode(['success' => false, 'error' => 'Cannot create logs/.update.lock: check that logs/ exists and is writable.']);
    exit;
}
if (!flock($lock_fp, LOCK_EX | LOCK_NB)) {
    echo json_encode(['success' => false, 'error' => 'Update already running.']);
    exit;
}

$repo = 'Madness-Republic/madness-gdpr-consent-system';
$zip_url = "https://github.com/{$repo}/archive/refs/heads/main.zip";
$tmp = sys_get_temp_dir() . '/gdpr_update_' . bin2hex(random_bytes(8));
$backup_file = null;

try {
    if (!@mkdir($tmp, 0700)) {
        throw new RuntimeException('Could not create a temporary folder.');
    }
    $temp_zip = $tmp . '/package.zip';
    $extract_to = $tmp . '/extract';

    // 1. Download
    upd_download($zip_url, $temp_zip);

    // 2. Validate and extract
    $zip = new ZipArchive;
    if ($zip->open($temp_zip) !== true) {
        throw new RuntimeException('Failed to open update ZIP.');
    }
    try {
        upd_check_zip($zip);
        if (!mkdir($extract_to, 0700)) {
            throw new RuntimeException('Could not create a temporary folder.');
        }
        if (!$zip->extractTo($extract_to)) {
            throw new RuntimeException('Failed to extract the update package.');
        }
    } finally {
        $zip->close();
    }

    // 3. Inner folder (e.g. madness-gdpr-consent-system-main)
    $inner_folder = '';
    foreach (scandir($extract_to) as $f) {
        if ($f !== '.' && $f !== '..' && is_dir($extract_to . '/' . $f) && !is_link($extract_to . '/' . $f)) {
            $inner_folder = $extract_to . '/' . $f;
            break;
        }
    }
    if ($inner_folder === ''
        || !is_file($inner_folder . '/VERSION')
        || !is_file($inner_folder . '/banner.php')
        || !is_file($inner_folder . '/assets/js/consent_manager.js')) {
        throw new RuntimeException('Invalid update package structure.');
    }

    $new_version = trim((string) file_get_contents($inner_folder . '/VERSION'));
    if (!preg_match('/^\d+\.\d+\.\d+$/', $new_version) || !version_compare($new_version, $old_version, '>')) {
        throw new RuntimeException('Update package version is not newer (' . $new_version . ').');
    }

    // 4. Backup of the current module files (not logs/ nor .git/)
    $backup_dir = __DIR__ . '/../logs';
    $module_root = realpath(__DIR__ . '/../');
    $backup_file = $backup_dir . '/backup_before_' . preg_replace('/[^0-9.]/', '', $new_version) . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.zip';
    $bk = new ZipArchive;
    if (!is_dir($backup_dir) || $bk->open($backup_file, ZipArchive::CREATE) !== true) {
        $backup_file = null;
        throw new RuntimeException('Could not create the backup in logs/; update not applied.');
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($module_root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile() || $f->isLink()) continue;
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($module_root) + 1));
        if (strpos($rel, 'logs/') === 0 || strpos($rel, '.git/') === 0) continue;
        if (!$bk->addFile($f->getPathname(), $rel)) {
            $bk->close();
            @unlink($backup_file);
            $backup_file = null;
            throw new RuntimeException('Backup failed on ' . $rel . '; update not applied.');
        }
    }
    if (!$bk->close()) {
        @unlink($backup_file);
        $backup_file = null;
        throw new RuntimeException('Could not write the backup; update not applied.');
    }

    // 5. Copy new files
    try {
        upd_copy($inner_folder, $module_root);
    } catch (RuntimeException $e) {
        throw new RuntimeException('File replacement failed: ' . $e->getMessage()
            . '. Restore the backup logs/' . basename($backup_file) . ' by hand.');
    }

    // Keep only (after a successful copy) the most recent backups
    $old = glob($backup_dir . '/backup_before_*.zip') ?: [];
    usort($old, function ($a, $b) { return filemtime($b) <=> filemtime($a) ?: strcmp($b, $a); });
    foreach (array_slice($old, GDPR_UPD_KEEP_BACKUPS) as $f) {
        if ($f !== $backup_file) @unlink($f);
    }

    echo json_encode(['success' => true, 'version' => $new_version, 'backup' => 'logs/' . basename($backup_file)]);
} catch (Throwable $e) {
    $msg = $e->getMessage();
    if ($backup_file && strpos($msg, basename($backup_file)) === false) {
        $msg .= ' (backup: logs/' . basename($backup_file) . ')';
    }
    echo json_encode(['success' => false, 'error' => $msg]);
} finally {
    upd_rrmdir($tmp);
}
