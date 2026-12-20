<?php
/**
 * Madness GDPR - Consent Logger (Proof of Consent)
 * 
 * Receives consent data from consent_manager.js and logs it to a CSV file.
 * IP addresses are anonymized.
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
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON']);
    exit;
}

// 3. Validation
$consent_id = $input['consent_id'] ?? 'unknown';
$preferences = $input['preferences'] ?? [];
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
    // Keep first 3 blocks for IPv6
    $ip_parts = explode(':', $ip);
    $anonymized_ip = implode(':', array_slice($ip_parts, 0, 3)) . '::';
} else {
    $anonymized_ip = '0.0.0.0';
}

// 5. Format Log Entry
// Columns: Date, ConsentID, IP (Anon), Categories (JSON), UserAgent, Site
$log_entry = [
    $timestamp,
    $consent_id,
    $anonymized_ip,
    json_encode($preferences),
    // Simple sanitization for UA to avoid CSV breaking
    str_replace([",", "\n", "\r"], "", substr($user_agent, 0, 100)),
    $site
];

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
$is_new = !file_exists($log_file);

$fp = fopen($log_file, 'a');
if ($fp) {
    if ($is_new) {
        fputcsv($fp, ['Timestamp', 'ConsentID', 'IP_Anon', 'Preferences', 'UserAgent', 'Site']);
    }
    fputcsv($fp, $log_entry);
    fclose($fp);
    echo json_encode(['status' => 'success']);
} else {
    http_response_code(500);
    echo json_encode(['error' => 'Could not write log']);
}
?>