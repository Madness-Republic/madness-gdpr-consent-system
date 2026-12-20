<?php
/**
 * Madness GDPR - Public settings for assets/js/embed.js (apps that cannot include banner.php).
 *
 * GET only. Answers cross-origin requests only from the origins in $gdpr_allowed_origins.
 */
require_once __DIR__ . '/gdpr_settings.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$gdpr_origin = gdpr_cors('GET, OPTIONS');
if ($gdpr_origin === false) {
    http_response_code(403);
    echo json_encode(['error' => 'Origin not allowed']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$gdpr_public = gdpr_public_settings();

// A relative privacy URL would point to the app: make it absolute on this site.
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
$site = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? '');
$privacy = $gdpr_public['config']['privacy_url'];
if (!is_string($privacy) || $privacy === '') {
    $privacy = '/privacy.php'; // gdpr_public_settings() already validated it
}
if (!preg_match('#^https?://#i', $privacy)) {
    $privacy = $site . '/' . ltrim($privacy, '/');
}
$gdpr_public['config']['privacy_url'] = $privacy;

header('Cache-Control: public, max-age=300');
echo json_encode($gdpr_public, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
