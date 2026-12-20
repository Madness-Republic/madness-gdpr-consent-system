<?php
require_once __DIR__ . '/security.php';
gdpr_require_login('json');
header('Content-Type: application/json');

$repo = 'Madness-Republic/madness-gdpr-consent-system';
$local_version_file = __DIR__ . '/../VERSION';
$local_version = trim((string) @file_get_contents($local_version_file));
if (!preg_match('/^\d+\.\d+\.\d+$/', $local_version)) {
    echo json_encode(['success' => false, 'error' => 'Local VERSION file is missing or invalid; update check refused.']);
    exit;
}

// VERSION file of the default branch (main)
$github_version_url = "https://raw.githubusercontent.com/{$repo}/main/VERSION";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $github_version_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_USERAGENT, 'Madness-GDPR-Updater');
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
if (defined('CURLOPT_PROTOCOLS_STR')) {
    curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'https');
} else {
    curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
}
curl_setopt($ch, CURLOPT_NOPROGRESS, false);
curl_setopt($ch, CURLOPT_PROGRESSFUNCTION, function () {
    $a = func_get_args();
    return ((int) $a[2] > 1024) ? 1 : 0; // abort if response exceeds 1 KB
});
$remote_version = trim((string) curl_exec($ch));
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($http_code !== 200 || $remote_version === '') {
    echo json_encode([
        'success' => false,
        'error' => 'Could not fetch remote version',
        'local_version' => $local_version
    ]);
    exit;
}

if (!preg_match('/^\d+\.\d+\.\d+$/', $remote_version)) {
    echo json_encode([
        'success' => false,
        'error' => 'Remote version has an invalid format',
        'local_version' => $local_version
    ]);
    exit;
}

$update_available = version_compare($remote_version, $local_version, '>');

echo json_encode([
    'success' => true,
    'update_available' => $update_available,
    'local_version' => $local_version,
    'remote_version' => $remote_version
]);
