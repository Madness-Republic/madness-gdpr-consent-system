/**
 * Madness GDPR - Embed loader, for apps that cannot include banner.php.
 *
 * Usage (set the Consent Mode default before any Google tag, then load this script):
 *
 *   <script>
 *     window.dataLayer = window.dataLayer || [];
 *     function gtag(){dataLayer.push(arguments);}
 *     gtag('consent', 'default', {ad_storage: 'denied', ad_user_data: 'denied',
 *       ad_personalization: 'denied', analytics_storage: 'denied', wait_for_update: 500});
 *     window.MadnessGDPR = { floating_button: false, lang: 'it', privacy_url: '/privacy', theme: 'host' };
 *   </script>
 *   <script src="https://www.example.com/gdpr/assets/js/embed.js" async></script>
 *
 * The module URL is taken from this script's src. Google IDs, cookie duration and domain,
 * policy version and texts come from the site (embed_config.php); the page may only set
 * floating_button, lang, privacy_url and theme ('host': the site colours are not applied and the
 * page styles the module with the CSS variables listed in cookie_style.css, set on #gdpr-root).
 * Open the preferences from a link with
 * window.ConsentManager.openPreferences(); listen to 'gdpr-ready' and 'gdpr-consent-updated'.
 */
(function () {
    if (window.ConsentManager || window.__madnessGdprEmbed) return;
    window.__madnessGdprEmbed = true;

    var me = document.currentScript || document.querySelector('script[src*="assets/js/embed.js"]');
    if (!me || !me.src) {
        console.error('Madness GDPR embed: cannot find its own script tag');
        return;
    }
    var root = me.src.replace(/assets\/js\/embed\.js(\?.*)?$/, '');
    var pageOptions = window.MadnessGDPR || {};
    var allowed = ['floating_button', 'lang', 'privacy_url', 'theme'];

    fetch(root + 'embed_config.php', { credentials: 'omit' })
        .then(function (r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        })
        .then(function (data) {
            var config = data.config || {};
            allowed.forEach(function (key) {
                if (pageOptions[key] !== undefined) config[key] = pageOptions[key];
            });

            window.GDPR_ROOT = root;
            window.gdprTranslations = data.translations || {};
            window.MadnessGDPR = config;

            var version = encodeURIComponent(data.version || '');
            var css = document.createElement('link');
            css.rel = 'stylesheet';
            css.href = root + 'assets/css/cookie_style.css?v=' + version;
            document.head.appendChild(css);

            var js = document.createElement('script');
            js.src = root + 'assets/js/consent_manager.js?v=' + version;
            js.async = true;
            document.head.appendChild(js);
        })
        .catch(function (err) {
            console.error('Madness GDPR embed: settings not loaded', err);
        });
})();
