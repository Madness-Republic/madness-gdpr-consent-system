/**
 * GDPR Consent Manager
 * Handles cookie consent, Google Consent Mode V2, and UI triggers.
 */
class ConsentManager {
    constructor() {
        this.config = window.MadnessGDPR || {
            ga4_id: '',
            cookie_duration: 180,
            default_lang: 'en',
            privacy_url: 'privacy.php'
        };

        this.cookieName = 'madness_gdpr_consent';
        this.cookieDuration = this.config.cookie_duration; // days
        this.policyVersion = this.config.policy_version || '';
        this.configuredTags = {};
        this.consent = this.getStoredConsent();

        // Policy changed since the stored choice: ask again (Garante 10/06/2021).
        // Versioning is active only when $gdpr_policy_date is set in config.php.
        if (this.consent && this.policyVersion && this.consent.policy_version !== this.policyVersion) {
            this.consent = null;
        }

        // ONLY initialize Google Consent Mode if consent already exists
        // This satisfies strict "Prior Consent" scanners (Basic Consent Mode)
        if (this.consent) {
            this.initGoogleConsentMode();
            // FIX: For returning visitors, gtag is already defined by the host page so
            // initGoogleConsentMode() returns early without calling updateGCM().
            // We must explicitly restore the consent state here to avoid ad_storage
            // remaining 'denied' for users who had previously accepted cookies.
            this.updateGCM(this.consent);
            this.activateScripts(this.consent);
        }

        this.currentLang = this.detectLanguage();
    }

    // Generate UUIDv4 for Proof of Consent
    generateUUID() {
        return "10000000-1000-4000-8000-100000000000".replace(/[018]/g, c =>
            (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16)
        );
    }

    // Initialize Google Consent Mode Defaults
    initGoogleConsentMode() {
        if (window.gtag) return; // Already initialized

        window.dataLayer = window.dataLayer || [];
        function gtag() { dataLayer.push(arguments); }
        window.gtag = gtag;

        // Default state: Denied (always set first, then restored or updated)
        gtag('consent', 'default', {
            'ad_storage': 'denied',
            'ad_user_data': 'denied',
            'ad_personalization': 'denied',
            'analytics_storage': 'denied',
            'wait_for_update': 500
        });

        gtag('js', new Date());

        // Restore saved state (also loads the tags of the granted categories)
        if (this.consent) {
            this.updateGCM(this.consent);
        }
    }

    // Script injection and tag configuration, per category:
    // GA4 only with Analytics consent, Google Ads only with Marketing consent,
    // so a denied category never receives cookieless pings.
    loadGtagScript(prefs) {
        if (!prefs) return;
        const ga4Id = this.config.ga4_id;
        const adsId = this.config.google_ads_id;
        const wantGa4 = !!(ga4Id && prefs.analytics);
        const wantAds = !!(adsId && prefs.marketing);
        if (!wantGa4 && !wantAds) return;

        // The host page loads and configures gtag.js by itself: leave its tags alone.
        if (document.querySelector('script[src*="googletagmanager.com/gtag/js"]:not(#gdpr-gtag-script)')) return;

        if (!document.getElementById('gdpr-gtag-script')) {
            const script = document.createElement('script');
            script.id = 'gdpr-gtag-script';
            script.async = true;
            script.src = `https://www.googletagmanager.com/gtag/js?id=${wantGa4 ? ga4Id : adsId}`;
            document.head.appendChild(script);
        }

        if (wantGa4 && !this.configuredTags.ga4) {
            window.gtag('config', ga4Id, {
                'anonymize_ip': true,
                'cookie_flags': 'SameSite=Lax;Secure'
            });
            this.configuredTags.ga4 = true;
        }

        if (wantAds && !this.configuredTags.ads) {
            window.gtag('config', adsId);
            this.configuredTags.ads = true;
        }
    }

    // Remove Google cookies of the categories that are not (or no longer) granted
    clearDeniedCookies(prefs) {
        const host = window.location.hostname;
        const parts = host.split('.');
        const domains = ['', host, '.' + host];
        for (let i = 1; i < parts.length - 1; i++) {
            domains.push('.' + parts.slice(i).join('.'));
        }
        const expire = (name) => {
            domains.forEach(d => {
                document.cookie = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + (d ? '; domain=' + d : '');
            });
        };
        const isAnalytics = (n) => n === '_ga' || n.indexOf('_ga_') === 0 || n === '_gid' || n === '_gat' || n.indexOf('_gat_') === 0;
        const isMarketing = (n) => n.indexOf('_gcl_') === 0 || n === 'madness_gclid';

        document.cookie.split(';').forEach(c => {
            const name = c.trim().split('=')[0];
            if (!name) return;
            if ((!prefs.analytics && isAnalytics(name)) || (!prefs.marketing && isMarketing(name))) {
                expire(name);
            }
        });

        if (!prefs.marketing) {
            try { localStorage.removeItem('madness_gclid'); } catch (e) { /* storage unavailable */ }
        }
    }

    // Sync Checkboxes with current consent state
    syncUI() {
        if (!this.consent) return;

        const chkAnalytics = document.getElementById('chk-analytics');
        const chkMarketing = document.getElementById('chk-marketing');

        if (chkAnalytics) chkAnalytics.checked = this.consent.analytics;
        if (chkMarketing) chkMarketing.checked = this.consent.marketing;
    }

    // Check if user has already acted, or if a specific category is granted
    hasConsent(category = null) {
        if (!this.consent) return false;
        if (!category) return true;
        return !!this.consent[category];
    }

    getStoredConsent() {
        const nameEQ = this.cookieName + "=";
        const ca = document.cookie.split(';');
        for (let i = 0; i < ca.length; i++) {
            let c = ca[i];
            while (c.charAt(0) == ' ') c = c.substring(1, c.length);
            if (c.indexOf(nameEQ) == 0) {
                try {
                    return JSON.parse(decodeURIComponent(c.substring(nameEQ.length, c.length)));
                } catch (e) {
                    return null;
                }
            }
        }
        return null; // No consent found
    }

    // Save consent to cookie and update GCM
    saveConsent(preferences) {
        const previousId = this.consent && this.consent.consent_id;
        this.consent = preferences;

        // Ensure Consent ID exists (kept across changes of the same choice)
        if (!this.consent.consent_id) {
            this.consent.consent_id = previousId || this.generateUUID();
        }

        // Policy version shown when the choice was made (also stored in the consent log)
        if (this.policyVersion) {
            this.consent.policy_version = this.policyVersion;
        }

        const json = encodeURIComponent(JSON.stringify(this.consent));

        let expires = "";
        const date = new Date();
        date.setTime(date.getTime() + (this.cookieDuration * 24 * 60 * 60 * 1000));
        expires = "; expires=" + date.toUTCString();

        document.cookie = this.cookieName + "=" + json + expires + "; path=/; SameSite=Lax; Secure";

        // Ensure GCM is initialized before update
        this.initGoogleConsentMode();
        this.updateGCM(preferences);
        this.clearDeniedCookies(preferences); // Withdrawal: drop cookies already written
        this.activateScripts(preferences); // Activate generic scripts
        this.sendConsentLog(this.consent); // Send Proof of Consent

        this.syncUI(); // Update UI to reflect new state
        this.hideBanner();

        // Dispatch event for other scripts
        window.dispatchEvent(new CustomEvent('gdpr-consent-updated', { detail: preferences }));
    }

    // Send Log to Server
    sendConsentLog(prefs) {
        fetch(window.GDPR_ROOT + 'log_consent.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                consent_id: prefs.consent_id,
                preferences: prefs
              })
        }).catch(err => console.error("GDPR Log Error:", err));
    }

    // Generic Script Blocker
    // Activates scripts with type="text/plain" and data-category="analytics|marketing"
    activateScripts(prefs) {
        const categories = [];
        if (prefs.analytics) categories.push('analytics');
        if (prefs.marketing) categories.push('marketing');

        categories.forEach(cat => {
            const scripts = document.querySelectorAll(`script[type="text/plain"][data-category="${cat}"]`);
            scripts.forEach(script => {
                // Create a replacement script
                const newScript = document.createElement('script');
                newScript.type = 'text/javascript';

                if (script.src) {
                    newScript.src = script.src;
                    newScript.async = script.async;
                    newScript.defer = script.defer;
                } else {
                    newScript.innerHTML = script.innerHTML;
                }

                // Copy other attributes (e.g. ID, class)
                Array.from(script.attributes).forEach(attr => {
                    if (attr.name !== 'type' && attr.name !== 'data-category') {
                        newScript.setAttribute(attr.name, attr.value);
                    }
                });

                // Replace
                script.parentNode.replaceChild(newScript, script);
            });
        });
    }

    // Map internal categories to GCM types
    updateGCM(prefs) {
        const gcmState = {
            'ad_storage': prefs.marketing ? 'granted' : 'denied',
            'ad_user_data': prefs.marketing ? 'granted' : 'denied',
            'ad_personalization': prefs.marketing ? 'granted' : 'denied',
            'analytics_storage': prefs.analytics ? 'granted' : 'denied'
        };

        window.gtag('consent', 'update', gcmState);

        // Load and configure only the tags of the granted categories
        this.loadGtagScript(prefs);

        console.log("GCM Updated:", gcmState);
    }

    acceptAll() {
        this.saveConsent({
            necessary: true,
            analytics: true,
            marketing: true
        });
    }

    rejectAll() {
        this.saveConsent({
            necessary: true,
            analytics: false,
            marketing: false
        });
    }

    // UI Helpers
    showBanner() {
        const banner = document.getElementById('gdpr-banner');
        if (banner) banner.style.display = 'block';

        // Hide floating button when banner is open
        const floatBtn = document.getElementById('gdpr-floating-btn');
        if (floatBtn) floatBtn.style.display = 'none';
    }

    hideBanner() {
        const banner = document.getElementById('gdpr-banner');
        if (banner) banner.style.display = 'none';

        // Also close modal if open
        const modal = document.getElementById('gdpr-modal-overlay');
        if (modal) modal.style.display = 'none';

        // Show floating button
        const floatBtn = document.getElementById('gdpr-floating-btn');
        if (floatBtn) floatBtn.style.display = 'flex';
    }

    detectLanguage() {
        // 1. Check local override (site-wide key or gdpr specific)
        const stored = localStorage.getItem('mr_lang') || localStorage.getItem('gdpr_lang');
        if (stored) return stored;

        // 2. Prepare available languages
        const available = window.gdprTranslations ? Object.keys(window.gdprTranslations) : [];
        if (available.length === 0) return 'en'; // Extreme fallback

        // 3. Detect browser language
        const browserLang = (navigator.language || navigator.userLanguage || '').toLowerCase().split('-')[0];

        // 4. Match against available (only those enabled and sent to window.gdprTranslations)
        if (available.includes(browserLang)) {
            return browserLang;
        }

        // 5. Global fallback to the one set in Admin
        return (window.MadnessGDPR && window.MadnessGDPR.default_lang) || available[0] || 'en';
    }

    setLanguage(lang) {
        this.currentLang = lang;

        // Re-render Texts
        if (!window.gdprTranslations) return;
        const t = window.gdprTranslations[lang] || window.gdprTranslations['en'];

        // Merge Custom Texts from Config (Override only if not empty)
        const custom = window.MadnessGDPR && window.MadnessGDPR.texts ? window.MadnessGDPR.texts[lang] : null;
        if (custom) {
            if (custom.title && custom.title.trim() !== '') t.banner_title = custom.title;
            if (custom.description && custom.description.trim() !== '') t.banner_text = custom.description;
        }

        // Apply dynamic placeholders (e.g. {{privacy_url}})
        const privacy_url = this.config.privacy_url || 'privacy.php';
        const replacePlaceholders = (str) => {
            if (typeof str !== 'string') return str;
            return str.replace(/{{privacy_url}}/g, privacy_url);
        };

        // Helper to set text
        const setText = (id, text, isHtml = false) => {
            const el = document.getElementById(id);
            if (el) {
                if (isHtml) el.innerHTML = text;
                else el.textContent = text;
            }
        };

        // Banner Texts
        setText('gdpr-title', replacePlaceholders(t.banner_title));
        setText('gdpr-text', replacePlaceholders(t.banner_text), true);
        setText('btn-accept', t.btn_accept);
        setText('btn-reject', t.btn_reject);
        setText('btn-customize', t.btn_customize);
        setText('gdpr-close-note', t.banner_close_note);
        const closeBannerBtn = document.getElementById('btn-close-banner');
        if (closeBannerBtn && t.btn_close_banner) {
            closeBannerBtn.setAttribute('aria-label', t.btn_close_banner);
            closeBannerBtn.setAttribute('title', t.btn_close_banner);
        }

        // Modal Texts
        setText('modal-title', replacePlaceholders(t.modal_title));
        setText('modal-intro', replacePlaceholders(t.modal_intro), true); // HTML for link
        setText('cat-necessary', t.cat_necessary);
        setText('desc-necessary', t.desc_necessary);
        setText('cat-analytics', t.cat_analytics);
        setText('desc-analytics', t.desc_analytics);
        setText('cat-marketing', t.cat_marketing);
        setText('desc-marketing', t.desc_marketing);
        setText('btn-save-prefs', t.btn_save);
    }
}

// Global Instance
window.ConsentManager = new ConsentManager();

// Init Logic when DOM Ready
document.addEventListener('DOMContentLoaded', () => {
    // Inject Text based on Language
    const lang = window.ConsentManager.currentLang; // 'it', 'en', 'es'
    if (!window.gdprTranslations) {
        console.error("GDPR Translations not loaded!");
        return;
    }
    const t = window.gdprTranslations[lang] || window.gdprTranslations['en'];

    // Merge Custom Texts from Config
    const custom = window.MadnessGDPR && window.MadnessGDPR.texts ? window.MadnessGDPR.texts[lang] : null;
    if (custom) {
        if (custom.title) t.banner_title = custom.title;
        if (custom.description) t.banner_text = custom.description;
    }

    // Apply dynamic placeholders
    const privacy_url = window.ConsentManager.config.privacy_url || 'privacy.php';
    const replacePlaceholders = (str) => {
        if (typeof str !== 'string') return str;
        return str.replace(/{{privacy_url}}/g, privacy_url);
    };

    // Helper to set text
    const setText = (id, text, isHtml = false) => {
        const el = document.getElementById(id);
        if (el) {
            if (isHtml) el.innerHTML = text;
            else el.textContent = text;
        }
    };

    // Banner Texts
    setText('gdpr-title', replacePlaceholders(t.banner_title));
    setText('gdpr-text', replacePlaceholders(t.banner_text), true); // Allow HTML for link
    setText('btn-accept', t.btn_accept);
    setText('btn-reject', t.btn_reject);
    setText('btn-customize', t.btn_customize); // Link or button
    setText('gdpr-close-note', t.banner_close_note);
    const closeBannerBtn = document.getElementById('btn-close-banner');
    if (closeBannerBtn && t.btn_close_banner) {
        closeBannerBtn.setAttribute('aria-label', t.btn_close_banner);
        closeBannerBtn.setAttribute('title', t.btn_close_banner);
    }

    // Modal Texts
    setText('modal-title', replacePlaceholders(t.modal_title));
    setText('modal-intro', replacePlaceholders(t.modal_intro), true); // HTML for link
    setText('cat-necessary', t.cat_necessary);
    setText('desc-necessary', t.desc_necessary);
    setText('cat-analytics', t.cat_analytics);
    setText('desc-analytics', t.desc_analytics);
    setText('cat-marketing', t.cat_marketing);
    setText('desc-marketing', t.desc_marketing);
    setText('btn-save-prefs', t.btn_save);

    // Event Listeners
    document.getElementById('btn-accept').addEventListener('click', () => window.ConsentManager.acceptAll());
    document.getElementById('btn-reject').addEventListener('click', () => window.ConsentManager.rejectAll());
    // X: closes the banner keeping the default (no non-technical cookies), recorded like a rejection
    if (closeBannerBtn) closeBannerBtn.addEventListener('click', () => window.ConsentManager.rejectAll());

    // Customize / Modal
    const modal = document.getElementById('gdpr-modal-overlay');
    const openModalBtn = document.getElementById('btn-customize');
    const floatBtn = document.getElementById('gdpr-floating-btn');
    const closeModalBtn = document.getElementById('close-modal');
    const savePrefsBtn = document.getElementById('btn-save-prefs');

    if (openModalBtn) {
        openModalBtn.addEventListener('click', (e) => {
            e.preventDefault();
            window.ConsentManager.syncUI(); // Sync before showing
            modal.style.display = 'flex';
            if (floatBtn) floatBtn.style.display = 'none';
        });
    }

    if (floatBtn) {
        floatBtn.addEventListener('click', () => {
            window.ConsentManager.syncUI(); // Sync before showing
            modal.style.display = 'flex';
            floatBtn.style.display = 'none';
        });
    }

    if (closeModalBtn) {
        closeModalBtn.addEventListener('click', () => {
            modal.style.display = 'none';
            // If consent exists, show floating button again
            if (window.ConsentManager.hasConsent()) {
                floatBtn.style.display = 'flex';
            }
        });
    }

    if (savePrefsBtn) {
        savePrefsBtn.addEventListener('click', () => {
            const analytics = document.getElementById('chk-analytics').checked;
            const marketing = document.getElementById('chk-marketing').checked;

            window.ConsentManager.saveConsent({
                necessary: true,
                analytics: analytics,
                marketing: marketing
            });
        });
    }

    // Show banner if no consent, otherwise show floating button
    if (!window.ConsentManager.hasConsent()) {
        window.ConsentManager.showBanner();
    } else {
        const floatBtn = document.getElementById('gdpr-floating-btn');
        if (floatBtn) floatBtn.style.display = 'flex';
    }
});
