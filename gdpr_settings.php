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
            'cookie_duration' => (int) ($gdpr_cookie_duration ?? 180),
            'default_lang' => (string) ($gdpr_default_lang ?? 'it'),
            'privacy_url' => isset($gdpr_privacy_url) ? (string) $gdpr_privacy_url : null,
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
        $origin = isset($_SERVER['HTTP_ORIGIN']) ? rtrim($_SERVER['HTTP_ORIGIN'], '/') : '';
        if ($origin === '') {
            return '';
        }
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
        $own = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? '');
        if ($origin === $own) {
            return '';
        }
        if (in_array($origin, gdpr_allowed_origins(), true)) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Vary: Origin');
            header('Access-Control-Allow-Methods: ' . $methods);
            header('Access-Control-Allow-Headers: Content-Type');
            header('Access-Control-Max-Age: 600');
            return $origin;
        }
        return false;
    }
}
