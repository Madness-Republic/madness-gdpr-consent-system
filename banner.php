<!-- GDPR Cookie Banner & Modal -->
<?php
// Kept for host pages that read the $gdpr_* variables after including the banner.
include_once __DIR__ . '/config.php';
require_once __DIR__ . '/gdpr_settings.php';

$gdpr_public = gdpr_public_settings();
$gdpr_version = $gdpr_public['version'];

// Web path of the gdpr directory (e.g. /gdpr/), from the document root
$current_dir = str_replace('\\', '/', __DIR__);
$document_root = str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']);
$web_root = str_replace($document_root, '', $current_dir);
$web_root = '/' . ltrim($web_root, '/') . '/';
$web_root = str_replace('//', '/', $web_root);

// Privacy URL: config.php, otherwise privacy.php next to the gdpr directory
if ($gdpr_public['config']['privacy_url'] === null) {
    $gdpr_public['config']['privacy_url'] = str_replace('gdpr/', '', $web_root) . 'privacy.php';
}
$gdpr_final_privacy_url = $gdpr_public['config']['privacy_url'];

$gdpr_json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
$gdpr_nonce_attr = isset($nonce) ? ' nonce="' . htmlspecialchars($nonce, ENT_QUOTES) . '"' : '';
?>
<link rel="stylesheet" href="<?php echo $web_root; ?>assets/css/cookie_style.css?v=<?php echo $gdpr_version; ?>">
<script<?php echo $gdpr_nonce_attr; ?>>
    window.GDPR_ROOT = <?php echo json_encode($web_root, $gdpr_json_flags); ?>;
    window.gdprTranslations = <?php echo json_encode($gdpr_public['translations'], $gdpr_json_flags); ?>;
    window.MadnessGDPR = <?php echo json_encode($gdpr_public['config'], $gdpr_json_flags); ?>;
</script>
<script<?php echo $gdpr_nonce_attr; ?> src="<?php echo $web_root; ?>assets/js/consent_manager.js?v=<?php echo $gdpr_version; ?>"></script>
