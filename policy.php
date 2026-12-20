<?php
include_once __DIR__ . '/config.php';
$gdpr_version = trim(@file_get_contents(__DIR__ . '/VERSION') ?: '1.3.0');


// Get Language
$lang = isset($_GET['lang']) ? $_GET['lang'] : $gdpr_default_lang;

// Security check: only allow enabled languages or at least existing ones
if (!file_exists(__DIR__ . "/content/policy_$lang.html")) {
    $lang = $gdpr_default_lang;
}

// Load Template
$template = file_exists(__DIR__ . "/content/policy_$lang.html") ? file_get_contents(__DIR__ . "/content/policy_$lang.html") : "Policy template not found for $lang.";

// Date of the policy: $gdpr_policy_date (YYYY-MM-DD) in config.php, otherwise the
// last modification of the template. Never "today", which would misstate the version.
$policy_ts = false;
if (!empty($gdpr_policy_date)) {
    $policy_ts = strtotime($gdpr_policy_date);
}
if (!$policy_ts && file_exists(__DIR__ . "/content/policy_$lang.html")) {
    $policy_ts = filemtime(__DIR__ . "/content/policy_$lang.html");
}
if (!$policy_ts) {
    $policy_ts = time();
}

// Dynamic Replacements
$replacements = [
    '{{company_name}}' => $gdpr_company_name,
    '{{company_address}}' => $gdpr_company_address,
    '{{company_vat}}' => $gdpr_company_vat,
    '{{company_email}}' => $gdpr_company_email,
    '{{last_updated}}' => date('d F Y', $policy_ts)
];

// Localize Date based on common patterns
$month = date('F', $policy_ts);
if ($lang === 'it') {
    $mesi = ['January' => 'gennaio', 'February' => 'febbraio', 'March' => 'marzo', 'April' => 'aprile', 'May' => 'maggio', 'June' => 'giugno', 'July' => 'luglio', 'August' => 'agosto', 'September' => 'settembre', 'October' => 'ottobre', 'November' => 'novembre', 'December' => 'dicembre'];
    $replacements['{{last_updated}}'] = date('j', $policy_ts) . ' ' . $mesi[$month] . ' ' . date('Y', $policy_ts);
} elseif ($lang === 'es') {
    $meses = ['January' => 'enero', 'February' => 'febrero', 'March' => 'marzo', 'April' => 'abril', 'May' => 'mayo', 'June' => 'junio', 'July' => 'julio', 'August' => 'agosto', 'September' => 'septiembre', 'October' => 'octubre', 'November' => 'noviembre', 'December' => 'diciembre'];
    $replacements['{{last_updated}}'] = date('j', $policy_ts) . ' de ' . $meses[$month] . ' de ' . date('Y', $policy_ts);
}

// Apply
$html = str_replace(array_keys($replacements), array_values($replacements), $template);

// If called directly, wrap in minimal HTML or just echo
if (basename($_SERVER['PHP_SELF']) === 'policy.php') {
    ?>
    <!DOCTYPE html>
    <html lang="<?php echo $lang; ?>">

    <head>
        <meta charset="UTF-8">
        <link rel="stylesheet" href="assets/css/policy_style.css?v=<?php echo $gdpr_version ?? '1.2.1'; ?>">
        <title>Privacy Policy</title>
    </head>

    <body style="background:#f8fafc; padding:40px;">
        <div
            style="background:white; max-width:800px; margin:0 auto; padding:40px; border-radius:16px; box-shadow:0 10px 25px rgba(0,0,0,0.05);">
            <?php echo $html; ?>
        </div>
    </body>

    </html>
    <?php
} else {
    // Included by another file
    echo $html;
}
?>