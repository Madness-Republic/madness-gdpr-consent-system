<?php
require_once __DIR__ . '/security.php';
gdpr_session_start();

/**
 * MADNESS GDPR SYSTEM ADMIN
 * Manage configuration visually.
 */

function h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

// Auth: the admin hash comes only from config.php. There is NO default password.
$gdpr_admin_pass = null;
$CONFIG_FILE = __DIR__ . '/../config.php';
$VERSION = trim(@file_get_contents(__DIR__ . '/../VERSION') ?: '1.3.2');
$gdpr_brand_name = 'Madness GDPR Consent System v' . $VERSION;

// Load current config if exists (CRITICAL: Load before password check)
if (file_exists($CONFIG_FILE)) {
    include $CONFIG_FILE;
}
if (!is_string($gdpr_admin_pass) || $gdpr_admin_pass === '') {
    $gdpr_admin_pass = null;
}

// Discover Languages (only safe codes like "it" or "pt_BR")
$available_langs = [];
foreach (glob(__DIR__ . '/../languages/*.json') as $file) {
    $code = basename($file, '.json');
    if (!preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $code)) {
        continue;
    }
    $lang_data = json_decode(file_get_contents($file), true);
    $l_name = $lang_data['language_name'] ?? strtoupper($code);
    $available_langs[$code] = $l_name;
}

// Determine Interface Language
$ui_lang = isset($_GET['lang']) && is_string($_GET['lang']) && array_key_exists($_GET['lang'], $available_langs) ? $_GET['lang'] : (isset($_SESSION['ui_lang']) ? $_SESSION['ui_lang'] : 'it');
if (!is_string($ui_lang) || !array_key_exists($ui_lang, $available_langs))
    $ui_lang = array_key_exists('it', $available_langs) ? 'it' : (array_key_first($available_langs) ?? 'it'); // Fallback
$_SESSION['ui_lang'] = $ui_lang;

// Load Admin Translations
$lang_json = json_decode(file_get_contents(__DIR__ . "/../languages/$ui_lang.json"), true);
$t = $lang_json['admin'];

// Handle Logout (POST + CSRF only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['logout'])) {
    if (gdpr_csrf_valid()) {
        gdpr_logout();
    }
    header("Location: " . $_SERVER['PHP_SELF'] . "?lang=" . urlencode($ui_lang));
    exit;
}

// Handle Login
$login_error = '';
if ($gdpr_admin_pass !== null && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_password'])) {
    if (!gdpr_csrf_valid()) {
        $login_error = $t['csrf_error'] ?? 'Security token expired. Reload the page and try again.';
    } elseif (!gdpr_login_attempt()) {
        $wait = gdpr_login_blocked_for();
        $login_error = str_replace('{minutes}', (string) max(1, (int) ceil($wait / 60)), $t['login_blocked'] ?? 'Too many attempts. Try again in {minutes} minutes.');
    } elseif (is_string($_POST['login_password']) && password_verify($_POST['login_password'], $gdpr_admin_pass)) {
        gdpr_login_succeeded();
        gdpr_login($gdpr_admin_pass);
        header("Location: " . $_SERVER['PHP_SELF'] . "?lang=" . urlencode($ui_lang));
        exit;
    } else {
        $login_error = $t['wrong_pass'];
    }
}

// Check Auth
if (!gdpr_is_logged_in($gdpr_admin_pass)) {
    ?>
    <!DOCTYPE html>
    <html lang="<?php echo h($ui_lang); ?>">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?php echo $t['title']; ?> - Login</title>
        <style>
            body {
                font-family: sans-serif;
                background: #0f172a;
                color: #f1f5f9;
                display: flex;
                flex-direction: column;
                justify-content: center;
                align-items: center;
                height: 100vh;
                margin: 0;
            }

            .login-card {
                background: #1e293b;
                padding: 2rem;
                border-radius: 1rem;
                width: 100%;
                max-width: 350px;
                text-align: center;
                border: 1px solid #334155;
            }

            h1 {
                color: #f59e0b;
                margin-top: 0;
                font-size: 1.5rem;
            }

            input {
                width: 100%;
                padding: 10px;
                margin: 15px 0;
                border-radius: 6px;
                border: 1px solid #475569;
                background: #0f172a;
                color: white;
                box-sizing: border-box;
            }

            button {
                width: 100%;
                padding: 10px;
                border-radius: 6px;
                border: none;
                background: #f59e0b;
                color: #000;
                font-weight: bold;
                cursor: pointer;
            }

            button:hover {
                background: #d97706;
            }

            .error {
                color: #ef4444;
                font-size: 0.9rem;
                margin-bottom: 10px;
            }

            .lang-switch {
                margin-top: 20px;
                font-size: 0.9rem;
            }

            .lang-switch a {
                color: #94a3b8;
                text-decoration: none;
                margin: 0 5px;
            }

            .lang-switch a.active {
                color: #f59e0b;
                font-weight: bold;
            }
        </style>
    </head>

    <body>
        <div class="login-card">
            <h1><?php echo $t['title']; ?></h1>
            <p style="color: #64748b; font-size: 0.85rem; margin-top: -10px; margin-bottom: 20px;">
                Madness GDPR Consent System v<?php echo $VERSION; ?>
            </p>
            <?php if ($login_error): ?>
                <div class="error"><?php echo h($login_error); ?></div><?php endif; ?>
            <?php if ($gdpr_admin_pass === null): ?>
                <div style="text-align: left; font-size: 0.85rem; color: #cbd5e1;">
                    <p style="color: #f59e0b; font-weight: bold; margin-top: 0;"><?php echo h($t['setup_title'] ?? 'Create the admin password'); ?></p>
                    <p><?php echo h($t['setup_intro'] ?? 'No admin password is set yet. Create it on the server:'); ?></p>
                    <p><?php echo h($t['setup_step1'] ?? '1. If config.php does not exist, copy config.php.sample to config.php.'); ?></p>
                    <p><?php echo h($t['setup_step2'] ?? '2. Run this command, replacing NEW-PASSWORD with your password:'); ?></p>
                    <code style="display:block; background:#0f172a; padding:8px; border-radius:6px; word-break:break-all; font-size:0.8rem;">php -r 'echo password_hash("NEW-PASSWORD", PASSWORD_DEFAULT), PHP_EOL;'</code>
                    <p><?php echo h($t['setup_step3'] ?? '3. Put the result in config.php, like this:'); ?></p>
                    <code style="display:block; background:#0f172a; padding:8px; border-radius:6px; word-break:break-all; font-size:0.8rem;">$gdpr_admin_pass = '&lt;hash&gt;';</code>
                    <p><?php echo h($t['setup_step4'] ?? '4. Reload this page.'); ?></p>
                </div>
            <?php else: ?>
            <form method="POST">
                <?php echo gdpr_csrf_field(); ?>
                <input type="password" name="login_password" placeholder="<?php echo h($t['password']); ?>" required autofocus>
                <button type="submit"><?php echo h($t['login']); ?></button>
            </form>
            <details style="margin-top: 15px; font-size: 0.8rem; color: #94a3b8; text-align: left;">
                <summary style="cursor: pointer;"><?php echo h($t['recovery_title'] ?? 'Forgot the password?'); ?></summary>
                <p><?php echo h($t['recovery_intro'] ?? 'Create a new password on the server:'); ?></p>
                <p><?php echo h($t['setup_step2'] ?? '2. Run this command, replacing NEW-PASSWORD with your password:'); ?></p>
                <code style="display:block; background:#0f172a; padding:8px; border-radius:6px; word-break:break-all; font-size:0.8rem;">php -r 'echo password_hash("NEW-PASSWORD", PASSWORD_DEFAULT), PHP_EOL;'</code>
                <p><?php echo h($t['setup_step3'] ?? '3. Put the result in config.php, like this:'); ?></p>
                <code style="display:block; background:#0f172a; padding:8px; border-radius:6px; word-break:break-all; font-size:0.8rem;">$gdpr_admin_pass = '&lt;hash&gt;';</code>
            </details>
            <?php endif; ?>
        </div>
        <div class="lang-switch">
            <select onchange="window.location.href='?lang='+this.value" style="background:#0f172a; color:#94a3b8; border:1px solid #334155; padding:5px 10px; border-radius:6px; cursor:pointer;">
                <?php foreach($available_langs as $code => $name): ?>
                    <option value="<?php echo h($code); ?>" <?php echo $ui_lang === $code ? 'selected' : ''; ?>>
                        <?php echo h($name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </body>

    </html>
    <?php
    exit;
}

// Initialize defaults only if not loaded from config.php
if (!isset($gdpr_company_name)) $gdpr_company_name = '';
if (!isset($gdpr_company_address)) $gdpr_company_address = '';
if (!isset($gdpr_company_vat)) $gdpr_company_vat = '';
if (!isset($gdpr_company_email)) $gdpr_company_email = '';
if (!isset($gdpr_ga4_id)) $gdpr_ga4_id = '';
if (!isset($gdpr_google_ads_id)) $gdpr_google_ads_id = '';
if (!isset($gdpr_cookie_duration)) $gdpr_cookie_duration = 180;
if (!isset($gdpr_default_lang)) $gdpr_default_lang = 'it';
if (!isset($gdpr_privacy_url)) $gdpr_privacy_url = 'privacy.php';
if (!isset($gdpr_enable_branding)) $gdpr_enable_branding = true;
$gdpr_auto_update = (isset($gdpr_auto_update) && $gdpr_auto_update === true); // only editable in config.php
if (!isset($gdpr_policy_date)) $gdpr_policy_date = '';
if (!isset($gdpr_cookie_domain)) $gdpr_cookie_domain = '';
if (!isset($gdpr_allowed_origins) || !is_array($gdpr_allowed_origins)) $gdpr_allowed_origins = [];
if (!isset($gdpr_tracking_hosts) || !is_array($gdpr_tracking_hosts)) $gdpr_tracking_hosts = []; // only editable in config.php
$gdpr_log_retention_days = isset($gdpr_log_retention_days) ? max(0, (int) $gdpr_log_retention_days) : 0; // only editable in config.php

// Default Colors
if (!isset($gdpr_col_primary)) $gdpr_col_primary = '#f09100';
if (!isset($gdpr_col_accept_1)) $gdpr_col_accept_1 = '#f09100';
if (!isset($gdpr_col_accept_2)) $gdpr_col_accept_2 = '#ff4d4d';
if (!isset($gdpr_col_secondary)) $gdpr_col_secondary = '#cccccc';
if (!isset($gdpr_col_bg)) $gdpr_col_bg = '#1e1e1e';
if (!isset($gdpr_col_text)) $gdpr_col_text = '#ffffff';
if (!isset($gdpr_col_accent)) $gdpr_col_accent = ''; // '' = accent of the page
if (!isset($gdpr_bg_opacity)) $gdpr_bg_opacity = 95; // Default 95%
// Default Texts (we will load them dynamically later, but we need defaults if not set)
// No static defaults needed here as we will loop available langs
if (file_exists($CONFIG_FILE)) {
    // include $CONFIG_FILE; // Already included at top
    if (!isset($gdpr_bg_opacity))
        $gdpr_bg_opacity = 95;
    if (!isset($gdpr_enabled_languages))
        $gdpr_enabled_languages = ['it', 'en']; // New default
} else {
    $gdpr_enabled_languages = ['it', 'en'];
}


// Handle Save
$success_msg = '';
$error_msg = '';
$save_warnings = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_config'])) {
    if (!gdpr_csrf_valid()) {
        $error_msg = $t['csrf_error'] ?? 'Security token expired. Reload the page and try again.';
    } else {
        $rejected = [];
        $post_str = function ($key, $default = '') {
            return (isset($_POST[$key]) && is_string($_POST[$key])) ? trim($_POST[$key]) : $default;
        };
        $color_ok = function ($v) {
            return is_string($v) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $v) === 1;
        };

        // Sanitize Inputs
        $c_name = $post_str('company_name', (string) $gdpr_company_name);
        $c_addr = $post_str('company_address', (string) $gdpr_company_address);
        $c_vat = $post_str('company_vat', (string) $gdpr_company_vat);

        $c_email = $post_str('company_email', (string) $gdpr_company_email);
        if ($c_email !== '' && !filter_var($c_email, FILTER_VALIDATE_EMAIL)) {
            $rejected[] = 'company_email';
            $c_email = (string) $gdpr_company_email;
        }

        $g_id = $post_str('ga4_id');
        if ($g_id !== '' && !preg_match('/^G-[A-Z0-9]{4,20}$/', $g_id)) {
            $rejected[] = 'ga4_id';
            $g_id = (string) $gdpr_ga4_id;
        }
        $ads_id = $post_str('google_ads_id');
        if ($ads_id !== '' && !preg_match('/^AW-[0-9]{6,15}$/', $ads_id)) {
            $rejected[] = 'google_ads_id';
            $ads_id = (string) $gdpr_google_ads_id;
        }

        $c_dur = max(1, min(395, (int) ($_POST['cookie_duration'] ?? $gdpr_cookie_duration)));
        $en_branding = isset($_POST['enable_branding']);

        // Privacy URL: relative path, plain filename or http(s) URL
        $p_url = $post_str('privacy_url', 'privacy.php');
        $p_ok = false;
        if ($p_url !== '' && !preg_match('/[\x00-\x20\\\\]/', $p_url)) {
            if ($p_url[0] === '/') {
                $p_ok = strpos($p_url, '//') !== 0;
            } elseif (preg_match('#^https?://#i', $p_url)) {
                $p_ok = filter_var($p_url, FILTER_VALIDATE_URL) !== false;
            } else {
                $p_ok = preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.\/-]*(\?[A-Za-z0-9_=&%.-]*)?(#[A-Za-z0-9_-]*)?$/', $p_url) === 1;
            }
        }
        if (!$p_ok) {
            $rejected[] = 'privacy_url';
            $p_url = (string) $gdpr_privacy_url;
        }

        // Cookie domain (not in the form by default: keep previous unless posted)
        $c_domain = (string) $gdpr_cookie_domain;
        if (isset($_POST['cookie_domain'])) {
            $cd = $post_str('cookie_domain');
            if ($cd === '' || preg_match('/^\.?[a-z0-9.-]+$/i', $cd)) {
                $c_domain = $cd;
            } else {
                $rejected[] = 'cookie_domain';
            }
        }

        // Allowed origins (not in the form by default: keep previous unless posted)
        $c_origins = array_values((array) $gdpr_allowed_origins);
        if (isset($_POST['allowed_origins'])) {
            $raw = $_POST['allowed_origins'];
            $list = is_array($raw) ? $raw : preg_split('/[\s,]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY);
            $clean = [];
            $bad = false;
            foreach ($list as $o) {
                $o = is_string($o) ? trim($o) : '';
                if ($o === '') {
                    continue;
                }
                if (preg_match('#^https?://[a-z0-9.-]+(:[0-9]{1,5})?$#i', $o)) {
                    $clean[] = $o;
                } else {
                    $bad = true;
                }
            }
            if ($bad) {
                $rejected[] = 'allowed_origins';
            } else {
                $c_origins = array_values(array_unique($clean));
            }
        }

        // Password change: needs the current password, a confirmation and a minimum length
        $new_pass_hash = $gdpr_admin_pass;
        $password_changed = false;
        $new_pw = isset($_POST['new_password']) && is_string($_POST['new_password']) ? $_POST['new_password'] : '';
        if ($new_pw !== '') {
            $cur_pw = isset($_POST['current_password']) && is_string($_POST['current_password']) ? $_POST['current_password'] : '';
            $conf_pw = isset($_POST['new_password_confirm']) && is_string($_POST['new_password_confirm']) ? $_POST['new_password_confirm'] : '';
            if (!gdpr_login_attempt()) {
                $wait = gdpr_login_blocked_for();
                $save_warnings[] = str_replace('{minutes}', (string) max(1, (int) ceil($wait / 60)), $t['login_blocked'] ?? 'Too many attempts. Try again in {minutes} minutes.');
            } elseif (!password_verify($cur_pw, $gdpr_admin_pass)) {
                $save_warnings[] = $t['pass_err_current'] ?? 'Password not changed: the current password is wrong.';
            } elseif ($new_pw !== $conf_pw) {
                $save_warnings[] = $t['pass_err_match'] ?? 'Password not changed: the two new passwords are different.';
            } elseif (strlen($new_pw) < GDPR_MIN_PASSWORD) {
                $save_warnings[] = str_replace('{min}', (string) GDPR_MIN_PASSWORD, $t['pass_err_short'] ?? 'Password not changed: use at least {min} characters.');
            } else {
                gdpr_login_succeeded();
                $new_pass_hash = password_hash($new_pw, PASSWORD_DEFAULT);
                $password_changed = true;
            }
        }

        // Enabled languages: only known, well-formed codes
        $enabled_langs = [];
        $posted_langs = (isset($_POST['enabled_languages']) && is_array($_POST['enabled_languages'])) ? $_POST['enabled_languages'] : [];
        foreach ($posted_langs as $lc) {
            if (is_string($lc) && isset($available_langs[$lc]) && preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $lc) && !in_array($lc, $enabled_langs, true)) {
                $enabled_langs[] = $lc;
            }
        }
        $d_lang = $post_str('default_lang');
        if (!in_array($d_lang, $enabled_langs, true)) {
            if (!empty($enabled_langs)) {
                $d_lang = $enabled_langs[0];
            } else {
                $d_lang = (isset($available_langs[$d_lang]) && $d_lang !== '') ? $d_lang : 'it';
                $enabled_langs = [$d_lang];
            }
        }

        // Colors: keep the previous value when invalid
        $col_fields = [
            'col_primary' => $gdpr_col_primary, 'col_accept_1' => $gdpr_col_accept_1, 'col_accept_2' => $gdpr_col_accept_2,
            'col_secondary' => $gdpr_col_secondary, 'col_bg' => $gdpr_col_bg, 'col_text' => $gdpr_col_text,
        ];
        $cols = [];
        foreach ($col_fields as $field => $prev) {
            $v = $post_str($field);
            if ($color_ok($v)) {
                $cols[$field] = $v;
            } else {
                $cols[$field] = (string) $prev;
                $rejected[] = $field;
            }
        }
        if (!empty($_POST['col_accent_page'])) {
            $col_ac = '';
        } else {
            $col_ac = $post_str('col_accent');
            if ($col_ac !== '' && !$color_ok($col_ac)) {
                $rejected[] = 'col_accent';
                $col_ac = (string) $gdpr_col_accent;
            }
        }
        $col_p = $cols['col_primary'];
        $col_a1 = $cols['col_accept_1'];
        $col_a2 = $cols['col_accept_2'];
        $col_s = $cols['col_secondary'];
        $col_b = $cols['col_bg'];
        $col_t = $cols['col_text'];
        $bg_op = max(0, min(100, (int) ($_POST['bg_opacity'] ?? $gdpr_bg_opacity)));

        // Dynamic Texts & Policies
        $dynamic_texts = [];
        $new_policy_date = (string) $gdpr_policy_date;
        $policy_failed = [];
        foreach ($enabled_langs as $lang) {
            $dynamic_texts[$lang]['title'] = $post_str('text_title_' . $lang);
            $dynamic_texts[$lang]['desc'] = $post_str('text_desc_' . $lang);

            // Save Policies (if posted)
            if (isset($_POST["policy_$lang"]) && is_string($_POST["policy_$lang"])) {
                $policy_file = __DIR__ . "/../content/policy_$lang.html";
                $old_policy = file_exists($policy_file) ? (string) file_get_contents($policy_file) : '';
                $nl = static function ($s) { return str_replace(["\r\n", "\r"], "\n", $s); };
                $new_policy_txt = $nl($_POST["policy_$lang"]);
                if ($nl($old_policy) !== $new_policy_txt) {
                    // keep the line-ending style of the existing file
                    if (strpos($old_policy, "\r\n") !== false) {
                        $new_policy_txt = str_replace("\n", "\r\n", $new_policy_txt);
                    }
                    if (gdpr_atomic_write($policy_file, $new_policy_txt)) {
                        // New policy text = new date and new version: visitors are asked again
                        $new_policy_date = date('Y-m-d');
                    } else {
                        $policy_failed[] = $lang;
                    }
                }
            }
        }

        // Generate Content for Config: EVERY value goes through var_export()
        $ve = function ($v) {
            return var_export($v, true);
        };
        $config_content = "<?php\n// Madness GDPR Consent System - Configuration File\n\n";
        $config_content .= "\$gdpr_admin_pass = " . $ve((string) $new_pass_hash) . ";\n\n";
        $config_content .= "// 1. Company Information (For Policy Pages)\n";
        $config_content .= "\$gdpr_company_name = " . $ve($c_name) . ";\n";
        $config_content .= "\$gdpr_company_address = " . $ve($c_addr) . ";\n";
        $config_content .= "\$gdpr_company_vat = " . $ve($c_vat) . ";\n";
        $config_content .= "\$gdpr_company_email = " . $ve($c_email) . ";\n\n";
        $config_content .= "// 2. Technical Settings\n";
        $config_content .= "\$gdpr_ga4_id = " . $ve($g_id) . "; // Google Analytics 4 Measurement ID\n";
        $config_content .= "\$gdpr_google_ads_id = " . $ve($ads_id) . "; // Google Ads Measurement ID\n";
        $config_content .= "\$gdpr_cookie_duration = " . $ve($c_dur) . "; // Days\n";
        $config_content .= "\$gdpr_default_lang = " . $ve($d_lang) . ";\n";
        $config_content .= "\$gdpr_privacy_url = " . $ve($p_url) . ";\n";
        $config_content .= "\$gdpr_policy_date = " . $ve($new_policy_date) . "; // YYYY-MM-DD: date shown in the policy; changing it asks consent again\n";
        $config_content .= "\$gdpr_cookie_domain = " . $ve($c_domain) . "; // e.g. '.example.com': one consent for all subdomains\n";
        $config_content .= "\$gdpr_allowed_origins = " . $ve($c_origins) . "; // sites allowed to use embed.js (CORS)\n";
        $config_content .= "\$gdpr_tracking_hosts = " . $ve(array_values(array_filter($gdpr_tracking_hosts, 'is_string'))) . "; // hosts where Google tags load; [] = all hosts\n";
        $config_content .= "\$gdpr_log_retention_days = " . $ve($gdpr_log_retention_days) . "; // days to keep the consent logs; 0 = never delete\n";
        $config_content .= "\$gdpr_enable_branding = " . $ve($en_branding) . "; // Show 'Madness' Branding\n";
        $config_content .= "\$gdpr_auto_update = " . $ve($gdpr_auto_update) . "; // true = allow the dashboard to install updates from GitHub (unsigned package)\n";
        $config_content .= "\$gdpr_enabled_languages = " . $ve($enabled_langs) . ";\n\n";
        $config_content .= "// 3. Style Settings\n";
        $config_content .= "\$gdpr_col_primary = " . $ve($col_p) . ";\n";
        $config_content .= "\$gdpr_col_accept_1 = " . $ve($col_a1) . ";\n";
        $config_content .= "\$gdpr_col_accept_2 = " . $ve($col_a2) . ";\n";
        $config_content .= "\$gdpr_col_secondary = " . $ve($col_s) . ";\n";
        $config_content .= "\$gdpr_col_bg = " . $ve($col_b) . ";\n";
        $config_content .= "\$gdpr_col_text = " . $ve($col_t) . ";\n";
        $config_content .= "\$gdpr_col_accent = " . $ve($col_ac) . "; // links and switches; '' = accent of the page\n";
        $config_content .= "\$gdpr_bg_opacity = " . $ve($bg_op) . ";\n\n";
        $config_content .= "// 4. Text Settings\n";

        foreach (array_keys($available_langs) as $lang) {
            // $lang is a known code; keep the validity check for the variable name
            if (!preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $lang)) {
                continue;
            }
            // enabled language: posted text; disabled language: keep the previous text
            if (isset($dynamic_texts[$lang])) {
                $tt = $dynamic_texts[$lang]['title'];
                $td = $dynamic_texts[$lang]['desc'];
            } else {
                $tt = ${"gdpr_text_title_$lang"} ?? null;
                $td = ${"gdpr_text_desc_$lang"} ?? null;
            }
            if ($tt !== null) {
                $config_content .= "\$gdpr_text_title_$lang = " . $ve($tt) . ";\n";
            }
            if ($td !== null) {
                $config_content .= "\$gdpr_text_desc_$lang = " . $ve($td) . ";\n";
            }
        }

        $config_content .= "?>";

        // Write Config File (atomic)
        if (gdpr_atomic_write($CONFIG_FILE, $config_content)) {
            $success_msg = $t['save_success'];

            // Force update variables in memory
            $gdpr_admin_pass = $new_pass_hash;
            $gdpr_company_name = $c_name;
            $gdpr_company_address = $c_addr;
            $gdpr_company_vat = $c_vat;
            $gdpr_company_email = $c_email;
            $gdpr_ga4_id = $g_id;
            $gdpr_google_ads_id = $ads_id;
            $gdpr_cookie_duration = $c_dur;
            $gdpr_default_lang = $d_lang;
            $gdpr_privacy_url = $p_url;
            $gdpr_policy_date = $new_policy_date;
            $gdpr_cookie_domain = $c_domain;
            $gdpr_allowed_origins = $c_origins;
            $gdpr_enable_branding = $en_branding;
            $gdpr_enabled_languages = $enabled_langs;

            $gdpr_col_primary = $col_p;
            $gdpr_col_accept_1 = $col_a1;
            $gdpr_col_accept_2 = $col_a2;
            $gdpr_col_secondary = $col_s;
            $gdpr_col_bg = $col_b;
            $gdpr_col_text = $col_t;
            $gdpr_col_accent = $col_ac;
            $gdpr_bg_opacity = $bg_op;

            foreach ($dynamic_texts as $lang => $txt) {
                ${"gdpr_text_title_$lang"} = $txt['title'];
                ${"gdpr_text_desc_$lang"} = $txt['desc'];
            }

            if ($password_changed) {
                gdpr_refresh_after_password_change($new_pass_hash);
                $save_warnings[] = $t['pass_changed'] ?? 'Password changed. Other sessions were logged out.';
            }

            // Reload checks
            if (function_exists('opcache_invalidate')) {
                opcache_invalidate($CONFIG_FILE, true);
            }
        } else {
            $error_msg = $t['save_error'];
            if ($policy_failed) {
                $error_msg .= ' ' . str_replace('{langs}', implode(', ', $policy_failed), $t['policy_write_error'] ?? 'Policy files not saved: {langs}.');
            }
        }

        if ($success_msg && $policy_failed) {
            $save_warnings[] = str_replace('{langs}', implode(', ', $policy_failed), $t['policy_write_error'] ?? 'Policy files not saved: {langs}.');
        }
        if ($rejected) {
            $save_warnings[] = str_replace('{fields}', implode(', ', $rejected), $t['rejected_fields'] ?? 'These values were not valid and the previous values were kept: {fields}.');
        }
    }
}

// Load Policy Content to display in form
$policy_contents = [];
$enabled_langs_to_load = array_keys($available_langs);
foreach ($enabled_langs_to_load as $lang) {
    // If variable not set (e.g. first run of new language), default to empty
    // But we also need to have the TITLE and DESC variables available for the form below
    // We already loaded them from config if present via variable variable names
    // e.g. ${"gdpr_text_title_$lang"}

    // Policy Content
    $p_path = __DIR__ . "/../content/policy_$lang.html";
    if (file_exists($p_path)) {
        $policy_contents[$lang] = file_get_contents($p_path);
    } else {
        $policy_contents[$lang] = ""; // Content to be created
    }
}

?>
<!DOCTYPE html>
<html lang="<?php echo h($ui_lang); ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $t['title']; ?></title>
    <style>
        body {
            font-family: 'Segoe UI', sans-serif;
            background: #0f172a;
            color: #f1f5f9;
            margin: 0;
            padding: 20px;

        }

        .container {
            max-width: 900px;
            margin: 0 auto;
        }

        header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            border-bottom: 1px solid #334155;
            padding-bottom: 20px;
        }

        h1 {
            color: #f59e0b;
            margin: 0;
        }

        .nav-links a {
            color: #94a3b8;
            text-decoration: none;
            margin-left: 15px;
            font-weight: 500;
            font-size: 0.9rem;
        }

        .nav-links a:hover,
        .nav-links a.active {
            color: #f59e0b;
        }

        .nav-links .logout {
            color: #ef4444;
        }

        .card {
            background: #1e293b;
            padding: 25px;
            border-radius: 12px;
            border: 1px solid #334155;
            margin-bottom: 20px;
        }

        h2 {
            margin-top: 0;
            border-bottom: 1px solid #334155;
            padding-bottom: 10px;
            margin-bottom: 20px;
            color: #cbd5e1;
            font-size: 1.2rem;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #94a3b8;
            font-weight: 500;
            font-size: 0.9rem;
        }

        input[type="text"],
        input[type="number"],
        input[type="email"],
        select,
        textarea {
            width: 100%;
            padding: 10px;
            background: #0f172a;
            border: 1px solid #475569;
            color: white;
            border-radius: 6px;
            box-sizing: border-box;
            font-family: inherit;
        }

        textarea {
            min-height: 400px;
            line-height: 1.5;
            font-family: monospace;
            font-size: 0.9rem;
        }

        input:focus,
        textarea:focus {
            border-color: #f59e0b;
            outline: none;
        }

        .help-text {
            font-size: 0.8rem;
            color: #64748b;
            margin-top: 5px;
        }

        .btn-save {
            background: #f59e0b;
            color: #000;
            border: none;
            padding: 15px;
            border-radius: 8px;
            font-weight: bold;
            font-size: 1.1rem;
            cursor: pointer;
            display: block;
            width: 100%;
            margin-top: 40px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.3);
            transition: background 0.2s, transform 0.2s;
        }

        .btn-save:hover {
            transform: translateY(-2px);
            background: #d97706;
        }

        .success {
            background: #064e3b;
            color: #34d399;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #059669;
        }

        .branding-notice {
            background: rgba(245, 158, 11, 0.1);
            padding: 15px;
            border-radius: 8px;
            border-left: 4px solid #f59e0b;
            font-size: 0.9rem;
            color: #fbbf24;
        }

        /* Range Slider */
        input[type=range] {
            -webkit-appearance: none;
            width: 100%;
            background: transparent;
        }

        input[type=range]::-webkit-slider-thumb {
            -webkit-appearance: none;
            height: 20px;
            width: 20px;
            border-radius: 50%;
            background: #f59e0b;
            cursor: pointer;
            margin-top: -8px;
        }

        input[type=range]::-webkit-slider-runnable-track {
            width: 100%;
            height: 4px;
            cursor: pointer;
            background: #475569;
            border-radius: 2px;
        }

        /* Tabs */
        .tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
        }

        .tab-btn {
            background: #334155;
            color: white;
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
        }

        .tab-btn.active {
            background: #f59e0b;
            color: black;
            font-weight: bold;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        /* Responsive Improvements */
        .responsive-flex {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }

        @media screen and (max-width: 768px) {
            body {
                padding: 10px;
            }

            header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }

            .nav-links {
                display: flex;
                gap: 10px;
                justify-content: center;
                flex-wrap: wrap;
            }

            .nav-links a {
                margin: 0;
            }

            .responsive-flex {
                flex-direction: column;
                gap: 30px;
            }

            .card {
                padding: 15px;
            }

            #preview-container {
                min-height: 250px !important;
                height: auto !important;
                padding: 10px !important;
            }

            .gdpr-banner {
                transform: scale(0.85);
                transform-origin: bottom right;
                width: 120% !important;
            }
        }

        @media screen and (max-width: 480px) {
            h1 {
                font-size: 1.5rem;
            }

            .gdpr-banner {
                transform: scale(0.7);
                width: 140% !important;
            }
        }
    
        /* Live preview: mock page under the banner */
        .preview-dark { background: #121212; color: #e5e5e5; }
        .preview-light { background: #f6f3ec; color: #1d1d1f; }
        .preview-page { position: absolute; inset: 0; padding: 14px 18px; overflow: hidden; font-family: system-ui, sans-serif; }
        .pp-nav { display: flex; gap: 10px; align-items: center; margin-bottom: 18px; }
        .pp-nav span { height: 8px; width: 48px; border-radius: 4px; background: currentColor; opacity: .35; }
        .pp-nav .pp-logo { width: 70px; height: 18px; opacity: 1; background: linear-gradient(90deg, #f09100, #e0245e); }
        .pp-nav .pp-cta { margin-left: auto; width: 80px; height: 22px; opacity: 1; background: #f09100; }
        .pp-title { font-size: 1.9rem; font-weight: 800; letter-spacing: .02em; margin-bottom: 8px; }
        .pp-text { font-size: .85rem; line-height: 1.45; opacity: .85; margin-bottom: 12px; max-width: 900px; }
        .pp-row { display: flex; gap: 12px; margin-bottom: 12px; }
        .pp-img { flex: 1.2; min-height: 90px; border-radius: 8px; background: linear-gradient(135deg, #1de9b6 0%, #2563eb 45%, #e0245e 100%); }
        .pp-card { flex: 1; padding: 10px; border-radius: 8px; font-size: .78rem; display: flex; flex-direction: column; gap: 4px; background: rgba(127,127,127,.18); border-top: 3px solid #f09100; }
        .preview-bg-switch { display: inline-flex; border: 1px solid #475569; border-radius: 6px; overflow: hidden; }
        .preview-bg-switch button { background: transparent; color: #cbd5e1; border: 0; padding: 5px 12px; cursor: pointer; font-size: .8rem; }
        .preview-bg-switch button.active { background: #f59e0b; color: #0f172a; font-weight: 600; }
</style>
    <link rel="stylesheet" href="../assets/css/cookie_style.css">
    <!-- Note: using relative path logic for admin usually serving from gdpr/ -->
    <script>
        const GDPR_CSRF = <?php echo json_encode(gdpr_csrf_token()); ?>;
        function openTab(lang) {
            // Scope to Policy Edition
            document.querySelectorAll('.tab-content:not(.banner-tab-content)').forEach(d => d.style.display = 'none');
            document.querySelectorAll('.tab-btn:not([data-lang-banner-btn])').forEach(b => b.classList.remove('active'));

            document.getElementById('tab-' + lang).style.display = 'block';
            document.getElementById('btn-' + lang).classList.add('active');
        }

        function openBannerTab(lang) {
            // Scope to Banner Texts
            document.querySelectorAll('.banner-tab-content').forEach(d => d.style.display = 'none');
            document.querySelectorAll('[data-lang-banner-btn]').forEach(b => b.classList.remove('active'));

            document.getElementById('banner-tab-' + lang).style.display = 'block';
            document.getElementById('banner-btn-' + lang).classList.add('active');
        }

        function syncLanguageVisibility() {
            const checkboxes = document.querySelectorAll('input[name="enabled_languages[]"]');
            checkboxes.forEach(cb => {
                const lang = cb.value;
                const isEnabled = cb.checked;
                
                // Toggle banner text tabs
                const bannerBtn = document.querySelector(`[data-lang-banner-btn="${lang}"]`);
                if (bannerBtn) bannerBtn.style.display = isEnabled ? 'inline-block' : 'none';
                
                const bannerTab = document.querySelector(`[data-lang-banner-content="${lang}"]`);
                // if we disable the active banner tab, switch to another
                if (!isEnabled && document.getElementById('banner-btn-' + lang).classList.contains('active')) {
                    const firstEnabled = document.querySelector('input[name="enabled_languages[]"]:checked');
                    if (firstEnabled) openBannerTab(firstEnabled.value);
                }

                // Toggle policy tabs
                const tabBtn = document.querySelector(`[data-lang-tab-btn="${lang}"]`);
                if (tabBtn) tabBtn.style.display = isEnabled ? 'inline-block' : 'none';
                
                // If we disable the active policy tab, switch to another enabled one
                if (!isEnabled && document.getElementById('btn-' + lang).classList.contains('active')) {
                    const firstEnabled = document.querySelector('input[name="enabled_languages[]"]:checked');
                    if (firstEnabled) openTab(firstEnabled.value);
                }
            });
            // Update preview to reflect changes in available targets
            if (typeof updatePreview === 'function') updatePreview();
        }

        // Helper to convert hex to rgba
        function hexToRgba(hex, alpha) {
            let c;
            if (/^#([A-Fa-f0-9]{3}){1,2}$/.test(hex)) {
                c = hex.substring(1).split('');
                if (c.length == 3) {
                    c = [c[0], c[0], c[1], c[1], c[2], c[2]];
                }
                c = '0x' + c.join('');
                return 'rgba(' + [(c >> 16) & 255, (c >> 8) & 255, c & 255].join(',') + ',' + alpha + ')';
            }
            return hex; // fallback
        }
    </script>
</head>

<body>

    <div class="container">
        <header>
            <div style="flex:1;">
                <h1 style="margin-bottom: 5px;"><?php echo $t['title']; ?> ⚙️</h1>
                <p style="margin: 0; font-size: 0.8rem; color: #94a3b8; font-weight: 500;">
                    Madness GDPR v<?php echo $VERSION; ?> | Last Update: <?php echo date("d M Y", filemtime(__DIR__ . '/../VERSION')); ?>
                </p>
            </div>
            <nav class="nav-links" style="display:flex; align-items:center; gap:10px;">
                <a href="../docs/install_guide.php?lang=<?php echo h($ui_lang); ?>" style="color: #94a3b8; font-weight: 600; text-decoration: none; font-size: 0.9rem;">📖 <?php echo $t['install_guide']; ?></a>
                <a href="check_system.php?lang=<?php echo h($ui_lang); ?>" style="color: #94a3b8; font-weight: 600; text-decoration: none; font-size: 0.9rem; margin-left: 10px;">🔍 <?php echo $t['system_check']; ?></a>
                <a href="javascript:void(0)" id="update-nav-link" onclick="scrollToUpdate()" style="color: #94a3b8; font-weight: 600; text-decoration: none; font-size: 0.9rem; margin-left: 10px; display: none;">✨ <?php echo $t['update_available']; ?> <span style="display:inline-block; width:8px; height:8px; background:#ef4444; border-radius:50%; margin-left:2px;"></span></a>
                <a href="../docs/technical_compliance.php?lang=<?php echo h($ui_lang); ?>" style="color: #94a3b8; font-weight: 600; text-decoration: none; font-size: 0.9rem; margin-left: 10px;">🛠️ <?php echo $t['tech_doc']; ?></a>
                <select onchange="window.location.href='?lang='+this.value" style="background:#0f172a; color:#f59e0b; border:1px solid #f59e0b; padding:4px 8px; border-radius:6px; cursor:pointer; font-weight:600; outline:none; margin-left: 10px; width: auto !important;">
                    <?php foreach($available_langs as $code => $name): ?>
                        <option value="<?php echo h($code); ?>" <?php echo $ui_lang === $code ? 'selected' : ''; ?>>
                            <?php echo h(strtoupper($code)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <form method="POST" style="display:inline; margin:0;">
                    <?php echo gdpr_csrf_field(); ?>
                    <input type="hidden" name="logout" value="1">
                    <button type="submit" class="logout" style="margin-left:5px; background:none; border:none; padding:0; cursor:pointer; font-family:inherit; font-weight:500; font-size:0.9rem; color:#ef4444; width:auto;"><?php echo $t['logout']; ?></button>
                </form>
            </nav>
        </header>

        <?php if ($success_msg): ?>
            <div class="success"><?php echo $success_msg; ?></div>
        <?php endif; ?>
        <?php if ($error_msg): ?>
            <div class="card" style="border-color:#ef4444; background:rgba(239,68,68,0.1); color:#f87171; font-weight:bold;"><?php echo h($error_msg); ?></div>
        <?php endif; ?>
        <?php foreach ($save_warnings as $w): ?>
            <div class="card" style="border-color:#f59e0b; background:rgba(245,158,11,0.1); color:#fbbf24;"><?php echo h($w); ?></div>
        <?php endforeach; ?>

        <div id="update-alert" class="card" style="display:none; border:2px solid #ef4444; background: rgba(239, 68, 68, 0.05);">
            <h2 style="color: #ef4444; border-bottom-color: rgba(239, 68, 68, 0.2);">✨ <?php echo $t['update_title']; ?></h2>
            <div id="update-details" style="margin-bottom: 20px;">
                <p style="font-weight: bold; font-size: 1.1rem; color: #f87171;"><?php echo $t['update_ready']; ?></p>
                <div style="display:flex; gap: 20px; font-size: 0.9rem; color: #cbd5e1;">
                    <span><?php echo $t['update_current']; ?> <code id="local-v">...</code></span>
                    <span><?php echo $t['update_latest']; ?> <code id="remote-v" style="color:#34d399; background:rgba(52,211,153,0.1); padding:2px 6px; border-radius:4px;">...</code></span>
                </div>
                <p style="font-size: 0.85rem; color: #94a3b8; margin-top: 15px; background: rgba(0,0,0,0.2); padding: 10px; border-radius: 6px;">
                    <?php echo $t['update_warning']; ?>
                </p>
            </div>
            <?php if (!$gdpr_auto_update): ?>
            <p style="font-size: 0.9rem; color: #cbd5e1; background: rgba(0,0,0,0.2); padding: 10px; border-radius: 6px;">
                <?php echo $t['update_disabled_note'] ?? 'Automatic update is off. To update, copy the files of the new version from GitHub over the module, without config.php, logs/ and content/. To turn it on, write $gdpr_auto_update = true; in config.php.'; ?>
            </p>
            <?php else: ?>
            <button type="button" id="btn-perform-update" onclick="doUpdate()" style="background: #10b981; color: white; border:none; padding: 12px 24px; border-radius: 8px; font-weight: bold; cursor: pointer; transition: transform 0.2s;">
                🚀 <?php echo $t['update_btn']; ?>
            </button>
            <?php endif; ?>
        </div>

        <form method="POST">
            <?php echo gdpr_csrf_field(); ?>
            <input type="hidden" name="save_config" value="1">

            <div class="card">
                <h2>🏢 <?php echo $t['company_data']; ?></h2>
                <p style="font-size: 0.9rem; color: #94a3b8; margin-bottom: 20px;"><?php echo $t['company_desc']; ?></p>

                <div class="form-group">
                    <label><?php echo $t['company_name']; ?> <small>(Placeholder: {{company_name}})</small></label>
                    <input type="text" name="company_name" value="<?php echo htmlspecialchars($gdpr_company_name); ?>"
                        required>
                </div>
                <div class="form-group">
                    <label><?php echo $t['company_addr']; ?> <small>(Placeholder: {{company_address}})</small></label>
                    <input type="text" name="company_address"
                        value="<?php echo htmlspecialchars($gdpr_company_address); ?>" required>
                </div>
                <div class="form-group">
                    <label><?php echo $t['company_vat']; ?> <small>(Placeholder: {{company_vat}})</small></label>
                    <input type="text" name="company_vat" value="<?php echo htmlspecialchars($gdpr_company_vat); ?>"
                        required>
                </div>
                <div class="form-group">
                    <label><?php echo $t['company_email']; ?> <small>(Placeholder: {{company_email}})</small></label>
                    <input type="email" name="company_email"
                        value="<?php echo htmlspecialchars($gdpr_company_email); ?>" required>
                </div>
            </div>

            <!-- Auto Installer Card -->
            <div class="card">
                <h2>🤖 <?php echo $t['auto_install_title'] ?? 'Auto Installation'; ?></h2>
                <p style="font-size: 0.9rem; color: #94a3b8; margin-bottom: 20px;"><?php echo $t['auto_install_desc'] ?? 'Scan your site to automatically inject the banner.'; ?></p>

                <div id="scan-results" style="margin-bottom: 20px;">
                    <!-- Results will appear here -->
                    <div style="text-align: center; padding: 20px; background: rgba(0,0,0,0.2); border-radius: 8px; color: #64748b;">
                        Click "Scan" to find compatible files.
                    </div>
                </div>

                <div style="margin-bottom: 15px;">
                     <label style="font-size: 0.85rem; color: #94a3b8; display:block; margin-bottom:5px;"><?php echo $t['custom_path_label'] ?? 'Or enter a custom file path:'; ?></label>
                     <input type="text" id="custom-file-input" placeholder="path/to/file.php" style="width: 100%; max-width: 400px;">
                </div>

                <button type="button" id="btn-scan" class="btn-save" style="background: #3b82f6; color: white; margin-top: 10px;">
                    🔍 <?php echo $t['btn_scan'] ?? 'Scan Site'; ?>
                </button>
            </div>
            <!-- Security Card -->
            <div class="card">
                <h2>🔐 <?php echo $t['security_title']; ?></h2>
                <div class="form-group">
                    <label><?php echo $t['change_pass']; ?></label>
                    <input type="password" name="current_password" autocomplete="current-password" placeholder="<?php echo h($t['current_pass_placeholder'] ?? 'Current password'); ?>" style="width: 100%; padding: 10px; background: #0f172a; border: 1px solid #475569; color: white; border-radius: 6px;">
                    <input type="password" name="new_password" autocomplete="new-password" minlength="<?php echo GDPR_MIN_PASSWORD; ?>" placeholder="<?php echo $t['change_pass_placeholder']; ?>" style="width: 100%; padding: 10px; background: #0f172a; border: 1px solid #475569; color: white; border-radius: 6px;" >
                    <input type="password" name="new_password_confirm" autocomplete="new-password" placeholder="<?php echo h($t['confirm_pass_placeholder'] ?? 'Repeat the new password'); ?>" style="width: 100%; padding: 10px; background: #0f172a; border: 1px solid #475569; color: white; border-radius: 6px;" >
                    <div class="help-text"><?php echo $t['pass_help']; ?> <?php echo h(str_replace('{min}', (string) GDPR_MIN_PASSWORD, $t['pass_min_help'] ?? 'Minimum {min} characters. Leave empty to keep the current password.')); ?></div>
                </div>
            </div>
            <div class="card">
                <h2>⚙️ <?php echo $t['tech_settings']; ?></h2>

                <div class="form-group">
                    <label><?php echo $t['ga4_id']; ?></label>
                    <input type="text" name="ga4_id" value="<?php echo htmlspecialchars($gdpr_ga4_id); ?>"
                        placeholder="G-...">
                    <div class="help-text"><?php echo $t['ga4_help']; ?></div>
                </div>

                <div class="form-group">
                    <label><?php echo $t['google_ads_id']; ?></label>
                    <input type="text" name="google_ads_id" value="<?php echo htmlspecialchars($gdpr_google_ads_id); ?>"
                        placeholder="AW-...">
                    <div class="help-text"><?php echo $t['google_ads_help']; ?></div>
                </div>

                <div class="form-group">
                    <label><?php echo $t['cookie_dur']; ?></label>
                    <input type="number" name="cookie_duration"
                        value="<?php echo htmlspecialchars($gdpr_cookie_duration); ?>" min="1" max="395">
                </div>

                <div class="form-group">
                    <label><?php echo $t['default_lang']; ?></label>
                    <select name="default_lang">
                        <?php foreach ($available_langs as $code => $name): ?>
                            <option value="<?php echo h($code); ?>" <?php echo $gdpr_default_lang === $code ? 'selected' : ''; ?>>
                                <?php echo h($name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="help-text"><?php echo $t['lang_help']; ?></div>
                </div>

                <div class="form-group">
                    <label><?php echo $t['privacy_url_label'] ?? 'Privacy Policy URL'; ?></label>
                    <input type="text" name="privacy_url" value="<?php echo htmlspecialchars($gdpr_privacy_url ?? 'privacy.php'); ?>">
                    <div class="help-text"><?php echo $t['privacy_url_help'] ?? 'Specify the path from the site root.'; ?></div>
                </div>

                <div class="form-group">
                    <label><?php echo $t['enabled_langs']; ?></label>
                    <div style="display: flex; gap: 15px; flex-wrap: wrap;">
                        <?php foreach ($available_langs as $code => $name): ?>
                            <label style="display: flex; align-items: center; gap: 5px; font-weight: normal; color: #fff; cursor: pointer;">
                                <input type="checkbox" name="enabled_languages[]" value="<?php echo h($code); ?>"
                                    <?php echo in_array($code, $gdpr_enabled_languages) ? 'checked' : ''; ?>
                                    onchange="syncLanguageVisibility()">
                                <?php echo h($name); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="help-text"><?php echo $t['add_lang_help']; ?></div>
                </div>
            </div>

            <div class="card">
                <h2>📝 <?php echo $t['banner_text_title']; ?></h2>
                <p style="font-size: 0.9rem; color: #94a3b8;"><?php echo $t['banner_text_intro']; ?></p>

                <div class="tabs">
                    <?php 
                    $first = true;
                    foreach ($available_langs as $lang => $name): 
                        $isEnabled = in_array($lang, $gdpr_enabled_languages);
                    ?>
                    <button type="button" class="tab-btn <?php echo ($isEnabled && $first) ? 'active' : ''; ?>" 
                            id="banner-btn-<?php echo h($lang); ?>" 
                            style="<?php echo $isEnabled ? '' : 'display:none;'; ?>"
                            data-lang-banner-btn="<?php echo h($lang); ?>"
                            onclick="openBannerTab('<?php echo h($lang); ?>')">
                        <?php echo h($name); ?>
                    </button>
                    <?php if ($isEnabled) $first = false; endforeach; ?>
                </div>

                <?php 
                $first = true;
                foreach ($available_langs as $lang => $name): 
                    $isEnabled = in_array($lang, $gdpr_enabled_languages);
                    
                    // Load defaults from JSON if config variable doesn't exist
                    $lang_data = json_decode(file_get_contents(__DIR__ . "/../languages/$lang.json"), true);
                    $default_title = $lang_data['banner_title'] ?? '';
                    $default_desc = $lang_data['banner_text'] ?? '';
                    
                    $t_title = ${"gdpr_text_title_$lang"} ?? $default_title;
                    $t_desc = ${"gdpr_text_desc_$lang"} ?? $default_desc;
                ?>
                <div id="banner-tab-<?php echo h($lang); ?>" class="tab-content banner-tab-content" 
                     style="<?php echo ($isEnabled && $first) ? 'display:block;' : 'display:none;'; ?>"
                     data-lang-banner-content="<?php echo h($lang); ?>">
                    
                    <div class="form-group">
                        <label><?php echo $t['text_title']; ?></label>
                        <input type="text" name="text_title_<?php echo h($lang); ?>"
                            value="<?php echo htmlspecialchars($t_title); ?>">
                    </div>
                    <div class="form-group">
                        <label><?php echo $t['text_desc']; ?></label>
                        <textarea name="text_desc_<?php echo h($lang); ?>"
                            style="min-height: 150px;"><?php echo htmlspecialchars($t_desc); ?></textarea>
                        <div class="help-text">HTML allowed.</div>
                    </div>
                </div>
                <?php if($isEnabled) $first = false; endforeach; ?>
            </div>

            <div class="card">
                <h2>🎨 <?php echo $t['style_title']; ?></h2>
                <p style="font-size: 0.9rem; color: #94a3b8;"><?php echo $t['style_desc']; ?></p>
                <p style="font-size: 0.85rem; color: #cbd5e1; background: #0f172a; border-left: 3px solid #f59e0b; padding: 10px 12px; border-radius: 4px;"><?php echo $t['style_scope']; ?></p>

                <div class="responsive-flex" style="gap: 15px; margin-bottom: 20px;">
                    <div style="flex:1; min-width: 140px;">
                        <label style="font-size: 0.85rem;"><?php echo $t['col_primary']; ?></label>
                        <div style="display:flex; gap:5px;">
                            <input type="color" name="col_primary" id="col_primary"
                                value="<?php echo htmlspecialchars($gdpr_col_primary); ?>"
                                style="width: 35px; padding: 0; border: none; height: 35px; cursor: pointer; border-radius: 4px;">
                            <input type="text" name="col_primary_text"
                                value="<?php echo htmlspecialchars($gdpr_col_primary); ?>"
                                style="padding: 4px 8px; font-size: 0.85rem;"
                                onchange="document.getElementById('col_primary').value = this.value; updatePreview();">
                        </div>
                    </div>
                    <div style="flex:1; min-width: 140px;">
                        <label style="font-size: 0.85rem;"><?php echo $t['col_accept_1']; ?></label>
                        <div style="display:flex; gap:5px;">
                            <input type="color" name="col_accept_1" id="col_accept_1"
                                value="<?php echo htmlspecialchars($gdpr_col_accept_1 ?? $gdpr_col_primary); ?>"
                                style="width: 35px; padding: 0; border: none; height: 35px; cursor: pointer; border-radius: 4px;">
                            <input type="text" name="col_accept_1_text"
                                value="<?php echo htmlspecialchars($gdpr_col_accept_1 ?? $gdpr_col_primary); ?>"
                                style="padding: 4px 8px; font-size: 0.85rem;"
                                onchange="document.getElementById('col_accept_1').value = this.value; updatePreview();">
                        </div>
                    </div>
                    <div style="flex:1; min-width: 140px;">
                        <label style="font-size: 0.85rem;"><?php echo $t['col_accept_2']; ?></label>
                        <div style="display:flex; gap:5px;">
                            <input type="color" name="col_accept_2" id="col_accept_2"
                                value="<?php echo htmlspecialchars($gdpr_col_accept_2 ?? '#ff4d4d'); ?>"
                                style="width: 35px; padding: 0; border: none; height: 35px; cursor: pointer; border-radius: 4px;">
                            <input type="text" name="col_accept_2_text"
                                value="<?php echo htmlspecialchars($gdpr_col_accept_2 ?? '#ff4d4d'); ?>"
                                style="padding: 4px 8px; font-size: 0.85rem;"
                                onchange="document.getElementById('col_accept_2').value = this.value; updatePreview();">
                        </div>
                    </div>
                </div>

                <div class="responsive-flex" style="gap: 15px;">
                    <div style="flex:1; min-width: 140px;">
                        <label style="font-size: 0.85rem;"><?php echo $t['col_secondary']; ?></label>
                        <div style="display:flex; gap:5px;">
                            <input type="color" name="col_secondary" id="col_secondary"
                                value="<?php echo htmlspecialchars($gdpr_col_secondary); ?>"
                                style="width: 35px; padding: 0; border: none; height: 35px; cursor: pointer; border-radius: 4px;">
                            <input type="text" name="col_secondary_text"
                                value="<?php echo htmlspecialchars($gdpr_col_secondary); ?>"
                                style="padding: 4px 8px; font-size: 0.85rem;"
                                onchange="document.getElementById('col_secondary').value = this.value; updatePreview();">
                        </div>
                    </div>
                    <div style="flex:1; min-width: 140px;">
                        <label style="font-size: 0.85rem;"><?php echo $t['col_bg']; ?></label>
                        <div style="display:flex; gap:5px;">
                            <input type="color" name="col_bg" id="col_bg"
                                value="<?php echo htmlspecialchars($gdpr_col_bg); ?>"
                                style="width: 35px; padding: 0; border: none; height: 35px; cursor: pointer; border-radius: 4px;">
                            <input type="text" name="col_bg_text" 
                                value="<?php echo htmlspecialchars($gdpr_col_bg); ?>"
                                style="padding: 4px 8px; font-size: 0.85rem;"
                                onchange="document.getElementById('col_bg').value = this.value; updatePreview();">
                        </div>
                    </div>
                    <div style="flex:1; min-width: 140px;">
                        <label style="font-size: 0.85rem;"><?php echo $t['col_text']; ?></label>
                        <div style="display:flex; gap:5px;">
                            <input type="color" name="col_text" id="col_text"
                                value="<?php echo htmlspecialchars($gdpr_col_text); ?>"
                                style="width: 35px; padding: 0; border: none; height: 35px; cursor: pointer; border-radius: 4px;">
                            <input type="text" name="col_text_text"
                                value="<?php echo htmlspecialchars($gdpr_col_text); ?>"
                                style="padding: 4px 8px; font-size: 0.85rem;"
                                onchange="document.getElementById('col_text').value = this.value; updatePreview();">
                        </div>
                    </div>
                    <div style="flex:1; min-width: 140px;">
                        <label style="font-size: 0.85rem;"><?php echo $t['col_accent']; ?></label>
                        <div style="display:flex; gap:5px; align-items:center;">
                            <input type="color" name="col_accent" id="col_accent"
                                value="<?php echo htmlspecialchars($gdpr_col_accent !== '' ? $gdpr_col_accent : '#1de9b6'); ?>"
                                style="width: 35px; padding: 0; border: none; height: 35px; cursor: pointer; border-radius: 4px;">
                            <label style="font-size: 0.8rem; font-weight: normal; display:flex; gap:4px; align-items:center; margin:0;">
                                <input type="checkbox" name="col_accent_page" id="col_accent_page" value="1" <?php echo $gdpr_col_accent === '' ? 'checked' : ''; ?>>
                                <?php echo $t['col_accent_page']; ?>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="form-group" style="margin-top: 25px;">
                    <label><?php echo $t['bg_opacity']; ?>: <span
                            id="op_val"><?php echo $gdpr_bg_opacity; ?></span>%</label>
                    <input type="range" name="bg_opacity" id="bg_opacity" min="20" max="100"
                        value="<?php echo $gdpr_bg_opacity; ?>"
                        oninput="document.getElementById('op_val').innerText = this.value; updatePreview();">
                </div>

                <hr style="border: 0; border-top: 1px solid #334155; margin: 20px 0;">

                <div style="display:flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <h3 style="margin: 0;"><?php echo $t['preview_title']; ?></h3>
                    <div class="preview-bg-switch" role="group" aria-label="<?php echo htmlspecialchars($t['preview_title']); ?>">
                        <button type="button" data-bg="dark" class="active"><?php echo $t['preview_bg_dark']; ?></button>
                        <button type="button" data-bg="light"><?php echo $t['preview_bg_light']; ?></button>
                    </div>
                </div>
                <p style="font-size: 0.8rem; color: #94a3b8; margin: 6px 0 10px;"><?php echo $t['preview_note']; ?></p>
                <div id="preview-container" class="preview-dark"
                    style="position: relative; min-height: 340px; height: auto; border-radius: 8px; border: 1px dashed #666; display: flex; align-items: flex-end; justify-content: flex-end; padding: 20px; overflow: hidden; min-width: 320px;">
                    <!-- Mock page under the banner: text, image and cards show how much shows through -->
                    <div class="preview-page" aria-hidden="true">
                        <div class="pp-nav"><span class="pp-logo"></span><span></span><span></span><span></span><span class="pp-cta"></span></div>
                        <div class="pp-title">RESTITUIAMO SPAZIO</div>
                        <div class="pp-text">Lorem ipsum dolor sit amet, consectetur adipiscing elit. Sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat.</div>
                        <div class="pp-row">
                            <div class="pp-img"></div>
                            <div class="pp-card"><b>Padel</b><span>Duis aute irure dolor in reprehenderit in voluptate velit esse cillum dolore.</span></div>
                            <div class="pp-card"><b>Pickleball</b><span>Excepteur sint occaecat cupidatat non proident, sunt in culpa qui officia.</span></div>
                        </div>
                        <div class="pp-text">Sed ut perspiciatis unde omnis iste natus error sit voluptatem accusantium doloremque laudantium, totam rem aperiam, eaque ipsa quae ab illo inventore veritatis.</div>
                    </div>

                    <!-- Mock Banner -->
                    <div class="gdpr-banner"
                        style="display: block; position: relative; right: auto; bottom: auto; animation: none; z-index: 1;">
                        <div class="gdpr-content">
                            <div class="gdpr-text">
                                <h3><?php echo $t['preview_policy']; ?></h3>
                                <p><?php echo $t['preview_text']; ?></p>
                            </div>
                            <div class="gdpr-actions">
                                <button type="button"
                                    class="gdpr-btn gdpr-btn-accept"><?php echo $t['preview_accept']; ?></button>
                                <button type="button"
                                    class="gdpr-btn gdpr-btn-reject"><?php echo $t['preview_reject']; ?></button>
                                <a href="#" class="gdpr-btn-customize"><?php echo $t['preview_customize']; ?></a>
                            </div>
                            <div class="gdpr-system-info">
                                <?php echo $gdpr_brand_name; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <script>

                    const enabledLangs = <?php echo json_encode(array_keys($available_langs)); ?>;
                    function getEnabledLangs() {
                        return Array.from(document.querySelectorAll('input[name="enabled_languages[]"]:checked')).map(cb => cb.value);
                    }

                    function updatePreview() {
                        const colP = document.getElementById('col_primary').value;
                        const colA1 = document.getElementById('col_accept_1').value;
                        const colA2 = document.getElementById('col_accept_2').value;
                        const colS = document.getElementById('col_secondary').value;
                        const colB = document.getElementById('col_bg').value;
                        const colT = document.getElementById('col_text').value;
                        const op = document.getElementById('bg_opacity').value;

                        // Sync text inputs
                        document.getElementsByName('col_primary_text')[0].value = colP;
                        document.getElementsByName('col_accept_1_text')[0].value = colA1;
                        document.getElementsByName('col_accept_2_text')[0].value = colA2;
                        document.getElementsByName('col_secondary_text')[0].value = colS;
                        document.getElementsByName('col_bg_text')[0].value = colB;
                        document.getElementsByName('col_text_text')[0].value = colT;

                        const container = document.getElementById('preview-container');
                        container.style.setProperty('--gdpr-primary', colP);
                        container.style.setProperty('--gdpr-btn-accept-1', colA1);
                        container.style.setProperty('--gdpr-btn-accept-2', colA2);
                        container.style.setProperty('--gdpr-secondary', colS);
                        // With transparency
                        const rgbaBg = hexToRgba(colB, op / 100);
                        container.style.setProperty('--gdpr-bg', rgbaBg);

                        container.style.setProperty('--gdpr-text', colT);
                        // Accent: own colour, or the page's (here the default turquoise)
                        const accentPage = document.getElementById('col_accent_page').checked;
                        document.getElementById('col_accent').disabled = accentPage;
                        container.style.setProperty('--gdpr-accent', accentPage ? '#1de9b6' : document.getElementById('col_accent').value);

                        // Update Text Preview from Inputs
                        const adminUiLang = <?php echo json_encode($ui_lang); ?>;
                        const currentLangs = getEnabledLangs();
                        // Fallback to first enabled if current not active
                        let targetLang = currentLangs.includes(adminUiLang) ? adminUiLang : currentLangs[0];
                        
                        if (targetLang) {
                            const titleEl = document.getElementsByName('text_title_' + targetLang)[0];
                            const descEl = document.getElementsByName('text_desc_' + targetLang)[0];
                            
                            if (titleEl) container.querySelector('.gdpr-text h3').textContent = titleEl.value;
                            if (descEl) {
                                let descVal = descEl.value;
                                // Clean up display for preview (remove extra slashes if any)
                                descVal = descVal.replace(/\\'/g, "'").replace(/\\"/g, '"');
                                container.querySelector('.gdpr-text p').innerHTML = descVal;
                            }
                        }
                    }

                    // Listeners
                    document.getElementById('col_primary').addEventListener('input', updatePreview);
                    document.getElementById('col_accept_1').addEventListener('input', updatePreview);
                    document.getElementById('col_accept_2').addEventListener('input', updatePreview);
                    document.getElementById('col_secondary').addEventListener('input', updatePreview);
                    document.getElementById('col_bg').addEventListener('input', updatePreview);
                    document.getElementById('col_text').addEventListener('input', updatePreview);
                    document.getElementById('col_accent').addEventListener('input', updatePreview);
                    document.getElementById('col_accent_page').addEventListener('change', updatePreview);
                    document.querySelectorAll('.preview-bg-switch button').forEach(btn => {
                        btn.addEventListener('click', () => {
                            document.querySelectorAll('.preview-bg-switch button').forEach(b => b.classList.toggle('active', b === btn));
                            const c = document.getElementById('preview-container');
                            c.classList.toggle('preview-dark', btn.dataset.bg === 'dark');
                            c.classList.toggle('preview-light', btn.dataset.bg === 'light');
                        });
                    });

                    enabledLangs.forEach(lang => {
                         const t = document.getElementsByName('text_title_' + lang)[0];
                         const d = document.getElementsByName('text_desc_' + lang)[0];
                         if (t) t.addEventListener('input', updatePreview);
                         if (d) d.addEventListener('input', updatePreview);
                    });

                    // Init
                    updatePreview();
                </script>
            </div>

            <div class="card">
                <div
                    style="display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 1px solid #334155; padding-bottom: 10px; margin-bottom: 20px;">
                    <h2 style="border:none; padding:0; margin:0;">📄 <?php echo $t['edit_policy']; ?></h2>
                    <a href="preview.php" target="_blank"
                        style="background: #334155; color: #f59e0b; padding: 6px 12px; border-radius: 6px; text-decoration: none; font-size: 0.85rem; font-weight: 600; border: 1px solid #f59e0b;">👁️
                        Preview Policy</a>
                </div>
                <p style="font-size: 0.9rem; color: #94a3b8;"><?php echo $t['policy_desc']; ?></p>
                <div class="help-text" style="color: #f59e0b; font-weight: 600; margin-bottom: 20px;">
                    <?php echo $t['preview_help']; ?>
                </div>

                <div class="tabs">
                    <?php 
                    $first = true;
                    foreach ($available_langs as $lang => $name): 
                        $isEnabled = in_array($lang, $gdpr_enabled_languages);
                    ?>
                    <button type="button" class="tab-btn <?php echo ($isEnabled && $first) ? 'active' : ''; ?>" 
                            id="btn-<?php echo h($lang); ?>" 
                            style="<?php echo $isEnabled ? '' : 'display:none;'; ?>"
                            data-lang-tab-btn="<?php echo h($lang); ?>"
                            onclick="openTab('<?php echo h($lang); ?>')">
                        <?php echo h($name); ?>
                    </button>
                    <?php if ($isEnabled) $first = false; endforeach; ?>
                </div>

                <?php 
                $first = true;
                foreach ($available_langs as $lang => $name): 
                    $isEnabled = in_array($lang, $gdpr_enabled_languages);
                ?>
                <div id="tab-<?php echo h($lang); ?>" class="tab-content" 
                     style="<?php echo ($isEnabled && $first) ? 'display:block;' : 'display:none;'; ?>"
                     data-lang-tab-content="<?php echo h($lang); ?>">
                    <textarea name="policy_<?php echo h($lang); ?>"
                        spellcheck="false"><?php echo htmlspecialchars($policy_contents[$lang] ?? ''); ?></textarea>
                </div>
                <?php if($isEnabled) $first = false; endforeach; ?>

            </div>

            <div class="card">
                <h2>🏷️ <?php echo $t['license']; ?></h2>
                <div class="branding-notice">
                    <?php echo $t['branding_notice']; ?>
                    <br><br>
                    <div style="margin-bottom: 20px;">
                        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; color: #f59e0b; font-weight: 600;">
                            <input type="checkbox" name="enable_branding" <?php echo $gdpr_enable_branding ? 'checked' : ''; ?> style="width: 20px; height: 20px;">
                            <?php echo $t['enable_branding']; ?>
                        </label>
                        <div class="help-text" style="margin-left: 30px;"><?php echo $t['branding_help']; ?></div>
                    </div>
                    <a href="../LICENSE" target="_blank" style="color: #94a3b8; font-weight: 500; text-decoration: underline; font-size: 0.85rem;">📄 <?php echo $t['view_license']; ?></a>

                    <p style="margin-top: 20px; font-size: 0.85rem; color: #94a3b8; border-top: 1px solid #334155; padding-top: 10px;">
                        <?php echo $gdpr_brand_name; ?>
                    </p>
                </div>
            </div>

            <button type="submit" class="btn-save"><?php echo $t['btn_save']; ?></button>

            <!-- Support / Donation Card -->
            <div class="card" style="border: 1px solid var(--accent); background: rgba(240, 145, 0, 0.05); margin-top: 40px;">
                <h2>❤️ <?php echo $t['support_title']; ?></h2>
                <p style="font-size: 0.95rem; color: #cbd5e1; margin-bottom: 25px;">
                    <?php echo $t['support_text']; ?>
                </p>
                
                <div id="donation-container" style="display: flex; justify-content: center; min-height: 50px;">
                     <button type="button" id="load-donation-btn" 
                        style="background: #ef4444; color: white; border: none; padding: 12px 24px; border-radius: 8px; font-weight: bold; cursor: pointer; font-size: 1rem; display: flex; align-items: center; gap: 8px; transition: transform 0.2s;">
                        <?php echo $t['btn_donate']; ?>
                     </button>
                </div>
            </div>

        </form>
    </div>

    <!-- Auto Installer Script -->
    <script>
        const scanBtn = document.getElementById('btn-scan');
        const resultsContainer = document.getElementById('scan-results');

        // Translations from PHP
        const msgs = {
            scanning: "<?php echo $t['msg_scanning']; ?>",
            install_success: "<?php echo $t['msg_install_success']; ?>",
            restore_success: "<?php echo $t['msg_restore_success']; ?>",
            error: "<?php echo $t['msg_error']; ?>",
            btn_install: "<?php echo $t['btn_install']; ?>",
            btn_restore: "<?php echo $t['btn_restore']; ?>",
            installed: "<?php echo $t['status_installed']; ?>",
            not_installed: "<?php echo $t['status_not_installed']; ?>",
            not_writable: "<?php echo $t['status_not_writable']; ?>",
            file: "<?php echo $t['file_col']; ?>",
            status: "<?php echo $t['status_col']; ?>",
            action: "<?php echo $t['action_col']; ?>"
        };

        if(scanBtn) {
            scanBtn.addEventListener('click', async () => {
                scanBtn.disabled = true;
                scanBtn.textContent = msgs.scanning;
                
                try {
                    const formData = new FormData();
                    formData.append('action', 'scan');
                    
                    const customFile = document.getElementById('custom-file-input').value;
                    if(customFile) formData.append('custom_file', customFile);
                    
                    const res = await fetch('auto_install.php', { method: 'POST', headers: { 'X-CSRF-Token': GDPR_CSRF }, body: formData });
                    const data = await res.json();
                    
                    if(data.files) {
                        renderScanResults(data.files);
                    }
                } catch(e) {
                    console.error(e);
                    resultsContainer.innerHTML = '<p style="color:red">Error scanning.</p>';
                } finally {
                    scanBtn.disabled = false;
                    scanBtn.textContent = '🔍 ' + "<?php echo $t['btn_scan']; ?>";
                }
            });
        }

        function renderScanResults(files) {
            const el = (tag, css, text) => {
                const n = document.createElement(tag);
                if (css) n.style.cssText = css;
                if (text !== undefined) n.textContent = text;
                return n;
            };
            resultsContainer.textContent = '';
            if(!files || files.length === 0) {
                resultsContainer.appendChild(el('p', '', 'No compatible files found.'));
                return;
            }

            // check if any file is already installed
            const anyInstalled = files.some(f => f.installed);

            const info = el('p', 'font-size:0.85rem; color:#94a3b8; margin-bottom:15px;');
            info.appendChild(document.createTextNode('ℹ️ Choose '));
            info.appendChild(el('strong', '', 'only one'));
            info.appendChild(document.createTextNode(' file to install the banner (Best choice: '));
            info.appendChild(el('em', '', 'footer.php'));
            info.appendChild(document.createTextNode(').'));
            resultsContainer.appendChild(info);

            if (anyInstalled) {
                resultsContainer.appendChild(el('div', 'background:rgba(16, 185, 129, 0.1); border:1px solid #059669; color:#34d399; padding:10px; border-radius:6px; margin-bottom:15px; font-size:0.9rem;', "✅ The banner is already installed! You don't need to do anything else."));
            }

            const table = el('table', 'width:100%; border-collapse: collapse; color: #cbd5e1; font-size: 0.9rem;');
            const thead = el('thead');
            const hr = el('tr', 'border-bottom: 2px solid #334155; text-align: left;');
            [msgs.file, msgs.status, msgs.action].forEach(label => hr.appendChild(el('th', 'padding: 10px;', label)));
            thead.appendChild(hr);
            table.appendChild(thead);
            const tbody = el('tbody');

            files.forEach(f => {
                if(!f.exists) return; // Skip non-existent

                const name = String(f.file);
                const tdName = el('td', 'padding: 10px;');
                tdName.appendChild(el('b', '', name));
                if (name.includes('footer.php')) {
                    tdName.appendChild(el('span', 'font-size:0.75rem; background:#f59e0b; color:black; padding:2px 6px; border-radius:4px; margin-left:5px;', 'RECOMMENDED'));
                }

                const tdStatus = el('td', 'padding: 10px;');
                if(!f.writable) tdStatus.appendChild(el('span', 'color:#ef4444', msgs.not_writable));
                else if(f.installed) tdStatus.appendChild(el('span', 'color:#10b981', msgs.installed));
                else tdStatus.appendChild(el('span', 'color:#f59e0b', msgs.not_installed));

                const tdAct = el('td', 'padding: 10px;');
                if(f.writable) {
                    if(!f.installed) {
                        // Disable install button if ANY file is already installed (to prevent duplicates)
                        const btn = el('button', 'border:none; padding: 5px 10px; border-radius:4px;' + (anyInstalled ? 'opacity:0.5; cursor:not-allowed; background:#475569; color:#94a3b8;' : 'background:#10b981; color:white; cursor:pointer;'), msgs.btn_install);
                        btn.type = 'button';
                        btn.disabled = anyInstalled;
                        btn.addEventListener('click', () => runInstaller('install', name));
                        tdAct.appendChild(btn);
                    } else if(f.backup) {
                        const btn = el('button', 'background: #ef4444; border:none; color:white; padding: 5px 10px; border-radius:4px; cursor:pointer;', msgs.btn_restore);
                        btn.type = 'button';
                        btn.addEventListener('click', () => runInstaller('restore', name));
                        tdAct.appendChild(btn);
                    } else {
                        tdAct.appendChild(el('span', 'color:#64748b; font-style:italic;', 'No backup'));
                    }
                }

                const tr = el('tr', 'border-bottom: 1px solid #1e293b;');
                tr.append(tdName, tdStatus, tdAct);
                tbody.appendChild(tr);
            });

            table.appendChild(tbody);
            resultsContainer.appendChild(table);
        }

        async function runInstaller(action, file) {
            if(!confirm('Are you sure?')) return;
            
            try {
                const formData = new FormData();
                formData.append('action', action);
                formData.append('target_file', file);
                
                const res = await fetch('auto_install.php', { method: 'POST', headers: { 'X-CSRF-Token': GDPR_CSRF }, body: formData });
                const data = await res.json();
                
                if(data.success) {
                    alert(action === 'install' ? msgs.install_success : msgs.restore_success);
                    scanBtn.click(); // Refresh
                } else {
                    alert(msgs.error + (data.error || 'Unknown error'));
                }
            } catch(e) {
                alert(msgs.error + e);
            }
        }
    </script>

    <script>
        // Update Logic
        async function checkUpdate() {
            try {
                const res = await fetch('check_update.php');
                const data = await res.json();
                if(data.success && data.update_available) {
                    document.getElementById('update-nav-link').style.display = 'inline-block';
                    document.getElementById('update-alert').style.display = 'block';
                    document.getElementById('local-v').textContent = data.local_version;
                    document.getElementById('remote-v').textContent = data.remote_version;
                }
            } catch(e) { console.error('Update check failed', e); }
        }

        function scrollToUpdate() {
            document.getElementById('update-alert').scrollIntoView({ behavior: 'smooth' });
        }

        async function doUpdate() {
            const btn = document.getElementById('btn-perform-update');
            if(!confirm("<?php echo addslashes($t['update_warning']); ?>")) return;
            
            btn.disabled = true;
            btn.innerHTML = '<span>⌛ Updating...</span>';
            btn.style.opacity = '0.7';

            try {
                const res = await fetch('perform_update.php', { method: 'POST', headers: { 'X-CSRF-Token': GDPR_CSRF } });
                const data = await res.json();
                if(data.success) {
                    alert("<?php echo addslashes($t['update_success']); ?>");
                    window.location.reload();
                } else {
                    alert("<?php echo addslashes($t['update_error']); ?>: " + (data.error || 'Unknown error'));
                    btn.disabled = false;
                    btn.innerHTML = "🚀 <?php echo addslashes($t['update_btn']); ?>";
                    btn.style.opacity = '1';
                }
            } catch(e) {
                alert("Connection error: " + e);
                btn.disabled = false;
                btn.innerHTML = "🚀 <?php echo addslashes($t['update_btn']); ?>";
                btn.style.opacity = '1';
            }
        }

        document.addEventListener('DOMContentLoaded', checkUpdate);

        document.getElementById('load-donation-btn')?.addEventListener('click', function () {
            const btn = this;
            const container = document.getElementById('donation-container');

            // Visual feedback
            btn.innerHTML = '<span>...</span>';
            btn.style.opacity = '0.7';
            btn.disabled = true;

            if (!window._stripeBuyBtnScript) {
                const script = document.createElement('script');
                script.src = 'https://js.stripe.com/v3/buy-button.js';
                script.async = true;
                script.onload = () => {
                    window._stripeBuyBtnScript = true;
                    showStripeComponent();
                };
                document.head.appendChild(script);
            } else {
                showStripeComponent();
            }

            function showStripeComponent() {
                container.innerHTML = `
                    <stripe-buy-button
                        buy-button-id="buy_btn_1SpPILF9KWl6PM6DlsdKpz2m"
                        publishable-key="pk_live_51Ndc8HF9KWl6PM6DrbhJhBjTIbTUF4Q0jgF3Ok9sqepIdeYb4cfz6FX6J1jBYHgAO6vPSHBUBFkMArzlGexHvla100rrpU7GkX"
                    >
                    </stripe-buy-button>
            `;
            }
        });
    </script>
</body>

</html>