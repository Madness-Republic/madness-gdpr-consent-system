<?php
/**
 * Madness GDPR - Public settings
 *
 * Single source of the settings sent to the browser, used by banner.php (sites that
 * include PHP) and by embed_config.php (apps that load assets/js/embed.js).
 * Only public values: never the admin password or other private settings.
 */

if (!function_exists('gdpr_public_settings')) {

    function gdpr_valid_color($value, $fallback)
    {
        return (is_string($value) && preg_match('/^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/', $value)) ? $value : $fallback;
    }

    // Relative path or http(s) URL only (no javascript:, data:, ...); otherwise the default privacy page
    function gdpr_valid_privacy_url($value)
    {
        $default = '/privacy.php';
        if (!is_string($value) || trim($value) === '') {
            return $default;
        }
        $value = trim($value);
        if (preg_match('#^https?://[^\s]+$#i', $value)) {
            return $value;
        }
        // Relative: no scheme, no protocol-relative, no control chars or backslashes
        if (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $value) && strpos($value, '//') !== 0 &&
            !preg_match('#[\x00-\x1f\x7f\\\\]#', $value)) {
            return $value;
        }
        return $default;
    }

    // Hosts where Google tags may load: null = no restriction (option missing or empty list).
    // 'example.com' matches that host only; '.example.com' matches it and all its subdomains.
    // A list with no valid entry gives [] (tags load nowhere), not null.
    function gdpr_valid_tracking_hosts($value)
    {
        if (!is_array($value) || count($value) === 0) {
            return null;
        }
        $hosts = [];
        foreach ($value as $h) {
            if (!is_string($h)) {
                continue;
            }
            $h = rtrim(strtolower(trim($h)), '.');
            if (preg_match('/^\.?[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/', $h)) {
                $hosts[] = $h;
            }
        }
        return array_values(array_unique($hosts));
    }

    function gdpr_hex_to_rgb_list($hex)
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) == 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        return hexdec(substr($hex, 0, 2)) . ', ' . hexdec(substr($hex, 2, 2)) . ', ' . hexdec(substr($hex, 4, 2));
    }

    /**
     * @return array ['version' => string, 'config' => array, 'translations' => array]
     */
    function gdpr_public_settings()
    {
        // Included here (not include_once) so the values are available whatever the caller's scope;
        // buffered so that a stray newline after the closing tag of config.php cannot break later headers.
        ob_start();
        include __DIR__ . '/config.php';
        ob_end_clean();

        $version = trim(@file_get_contents(__DIR__ . '/VERSION') ?: '1.4.0');
        $languages = (isset($gdpr_enabled_languages) && is_array($gdpr_enabled_languages)) ? array_values($gdpr_enabled_languages) : ['it', 'en'];

        // Public translations only (the admin, guide and tech sections stay on the server)
        $translations = [];
        foreach ($languages as $lang) {
            if (!preg_match('/^[a-z]{2}$/', $lang)) {
                continue;
            }
            $file = __DIR__ . "/languages/$lang.json";
            if (file_exists($file)) {
                $data = json_decode(file_get_contents($file), true);
                if (is_array($data)) {
                    unset($data['admin'], $data['guide'], $data['tech']);
                    $translations[$lang] = $data;
                }
            }
        }

        $texts = [];
        foreach ($languages as $lang) {
            if (!is_string($lang) || !preg_match('/^[a-z]{2}$/', $lang)) {
                continue;
            }
            $texts[$lang] = [
                'title' => isset(${"gdpr_text_title_$lang"}) ? ${"gdpr_text_title_$lang"} : '',
                'description' => isset(${"gdpr_text_desc_$lang"}) ? ${"gdpr_text_desc_$lang"} : '',
            ];
        }

        $col_primary = gdpr_valid_color($gdpr_col_primary ?? null, '#f09100');
        $col_bg = gdpr_valid_color($gdpr_col_bg ?? null, '#1e1e1e');
        $opacity = isset($gdpr_bg_opacity) ? max(0, min(100, (int) $gdpr_bg_opacity)) : 95;

        $config = [
            'ga4_id' => (string) ($gdpr_ga4_id ?? ''),
            'google_ads_id' => (string) ($gdpr_google_ads_id ?? ''),
            'tracking_hosts' => gdpr_valid_tracking_hosts($gdpr_tracking_hosts ?? null),
            'cookie_duration' => max(1, (int) ($gdpr_cookie_duration ?? 180)),
            'default_lang' => (string) ($gdpr_default_lang ?? 'it'),
            'privacy_url' => gdpr_valid_privacy_url($gdpr_privacy_url ?? null),
            'policy_version' => (string) ($gdpr_policy_date ?? ''),
            'cookie_domain' => (string) ($gdpr_cookie_domain ?? ''),
            'floating_button' => true,
            'branding' => (!isset($gdpr_enable_branding) || $gdpr_enable_branding) ? 'Madness GDPR Consent System v' . $version : '',
            'style' => [
                'primary' => $col_primary,
                'accept_1' => gdpr_valid_color($gdpr_col_accept_1 ?? null, $col_primary),
                'accept_2' => gdpr_valid_color($gdpr_col_accept_2 ?? null, '#ff4d4d'),
                'secondary' => gdpr_valid_color($gdpr_col_secondary ?? null, '#cccccc'),
                'bg' => 'rgba(' . gdpr_hex_to_rgb_list($col_bg) . ', ' . ($opacity / 100) . ')',
                'text' => gdpr_valid_color($gdpr_col_text ?? null, '#ffffff'),
                'accent' => gdpr_valid_color($gdpr_col_accent ?? null, ''), // '' = accent of the page
            ],
            'texts' => $texts,
        ];

        return ['version' => $version, 'config' => $config, 'translations' => $translations];
    }

    /**
     * Days to keep the consent logs ($gdpr_log_retention_days); 0 = never delete (default).
     */
    function gdpr_log_retention_days()
    {
        ob_start();
        include __DIR__ . '/config.php';
        ob_end_clean();
        return isset($gdpr_log_retention_days) ? max(0, (int) $gdpr_log_retention_days) : 0;
    }

    /**
     * Deletes logs/consent_YYYY-MM-DD.csv files older than $days days (by the date in the name).
     * Runs at most once a day: logs/.last_prune holds the date of the last run.
     */
    function gdpr_prune_logs($log_dir, $days)
    {
        if ($days < 1 || !is_dir($log_dir)) {
            return 0;
        }
        $today = date('Y-m-d');
        $fp = @fopen($log_dir . '/.last_prune', 'c+');
        if (!$fp) {
            return 0;
        }
        $deleted = 0;
        if (flock($fp, LOCK_EX | LOCK_NB)) {
            if (trim((string) stream_get_contents($fp)) !== $today) {
                $cutoff = date('Y-m-d', strtotime("-$days days"));
                foreach (glob($log_dir . '/consent_*.csv') ?: [] as $file) {
                    if (preg_match('/^consent_(\d{4}-\d{2}-\d{2})\.csv$/', basename($file), $m) &&
                        strcmp($m[1], $cutoff) < 0 && is_file($file) && !is_link($file) && @unlink($file)) {
                        $deleted++;
                    }
                }
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, $today);
                fflush($fp);
            }
            flock($fp, LOCK_UN);
        }
        fclose($fp);
        return $deleted;
    }

    /**
     * Origins allowed to use the module from another site (CORS), e.g. 'https://community.example.com'.
     */
    function gdpr_allowed_origins()
    {
        ob_start();
        include __DIR__ . '/config.php';
        ob_end_clean();
        $origins = (isset($gdpr_allowed_origins) && is_array($gdpr_allowed_origins)) ? $gdpr_allowed_origins : [];
        return array_values(array_filter(array_map(function ($o) {
            return rtrim(trim((string) $o), '/');
        }, $origins)));
    }

    /**
     * Sends CORS headers when the request comes from an allowed origin.
     * Returns the allowed origin, '' for same-origin or no Origin header, false for a foreign origin.
     */
    function gdpr_cors($methods)
    {
        header('Vary: Origin');
        $origin = isset($_SERVER['HTTP_ORIGIN']) ? strtolower(rtrim($_SERVER['HTTP_ORIGIN'], '/')) : '';
        if ($origin === '') {
            return '';
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
        $own = strtolower($scheme . '://' . ($_SERVER['HTTP_HOST'] ?? ''));
        if ($origin === $own) {
            return '';
        }
        if (in_array($origin, array_map('strtolower', gdpr_allowed_origins()), true)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Access-Control-Allow-Methods: ' . $methods);
            header('Access-Control-Allow-Headers: Content-Type');
            header('Access-Control-Max-Age: 600');
            return $origin;
        }
        return false;
    }
}
