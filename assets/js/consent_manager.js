/**
 * GDPR Consent Manager
 * Handles cookie consent, Google Consent Mode V2, and UI triggers.
 *
 * Settings come from window.MadnessGDPR (written by banner.php or by embed.js;
 * with embed.js the page may set floating_button, lang, privacy_url and theme: 'host'),
 * texts from window.gdprTranslations, the module URL from window.GDPR_ROOT.
 *
 * Public API (window.ConsentManager):
 *   openPreferences()      opens the preferences window
 *   getConsent()           {necessary, analytics, marketing, consent_id, policy_version, ...} or null
 *   hasConsent(category)   true if the visitor chose (no category) or granted that category
 *   acceptAll(), rejectAll()
 * Events on window: 'gdpr-ready' (once, when the UI is set up), 'gdpr-consent-updated' (detail: preferences).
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
        this.cookieDuration = this.config.cookie_duration || 180; // days
        this.policyVersion = this.config.policy_version || '';
        this.cookieDomain = this.applicableCookieDomain(this.config.cookie_domain);
        this.showFloatingButton = this.config.floating_button !== false;
        this.configuredTags = {};
        this.trackingAllowed = this.isTrackingHost();
        this.consent = this.getStoredConsent();

        // Policy changed since the stored choice: ask again (Garante 10/06/2021).
        // Versioning is active only when $gdpr_policy_date is set in config.php.
        if (this.consent && this.policyVersion && this.consent.policy_version !== this.policyVersion) {
            this.consent = null;
        }

        // Shared consent across subdomains: move a host-only cookie to the common domain once
        if (this.consent && this.cookieDomain && this.consent.cookie_domain !== this.cookieDomain) {
            this.migrateCookieDomain();
        }

        // No valid choice (never made, expired, or discarded by a policy change):
        // remove Google analytics/marketing cookies left over
        if (!this.consent) {
            this.clearDeniedCookies({ analytics: false, marketing: false });
        }

        // ONLY initialize Google Consent Mode if consent already exists
        // This satisfies strict "Prior Consent" scanners (Basic Consent Mode)
        if (this.consent) {
            this.initGoogleConsentMode();
            // For returning visitors gtag may already be defined by the host page, so
            // initGoogleConsentMode() returns early: restore the consent state explicitly.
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

    // Cookie domain from the settings, only if the current host belongs to it (e.g. '.example.com')
    applicableCookieDomain(domain) {
        if (!domain) return '';
        const d = domain.charAt(0) === '.' ? domain : '.' + domain;
        return ('.' + window.location.hostname).slice(-d.length) === d ? d : '';
    }

    // Google tags load only on the hosts in $gdpr_tracking_hosts (tracking_hosts);
    // missing (null) = every host. '.example.com' also matches the subdomains.
    isTrackingHost() {
        const list = this.config.tracking_hosts;
        if (!Array.isArray(list)) return true;
        const host = window.location.hostname.toLowerCase().replace(/\.$/, '');
        return list.some(h => typeof h === 'string' && h !== '' &&
            (h.charAt(0) === '.' ? (host === h.slice(1) || host.endsWith(h)) : host === h));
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

        // Host not in tracking_hosts (e.g. localhost): banner, log and consent cookie work,
        // but nothing is sent to Google
        if (!this.trackingAllowed) {
            if (!this.trackingNoticeShown) {
                console.info('Madness GDPR: Google tags are not loaded on ' + window.location.hostname + ' (not in $gdpr_tracking_hosts)');
                this.trackingNoticeShown = true;
            }
            return;
        }

        // The host page loads and configures gtag.js by itself: leave its tags alone.
        if (document.querySelector('script[src*="googletagmanager.com/gtag/js"]:not(#gdpr-gtag-script):not([type="text/plain"])')) return;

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
        const isAnalytics = (n) => n === '_ga' || n.indexOf('_ga_') === 0 || n === '_gid' || n === '_gat' || n.indexOf('_gat_') === 0 || n.indexOf('_gac_') === 0;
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

    // Copy of the current choice, or null
    getConsent() {
        return this.consent ? JSON.parse(JSON.stringify(this.consent)) : null;
    }

    // All copies of the consent cookie: with a shared domain there can be two with the same
    // name (the old host-only one and the one on the common domain), in no guaranteed order.
    getStoredConsents() {
        const nameEQ = this.cookieName + "=";
        const found = [];
        document.cookie.split(';').forEach(c => {
            c = c.replace(/^\s+/, '');
            if (c.indexOf(nameEQ) !== 0) return;
            try {
                const value = JSON.parse(decodeURIComponent(c.substring(nameEQ.length)));
                if (value && typeof value === 'object' && !Array.isArray(value) &&
                    typeof value.analytics === 'boolean' && typeof value.marketing === 'boolean') found.push(value);
            } catch (e) { /* unreadable copy: ignored */ }
        });
        return found;
    }

    getStoredConsent() {
        const all = this.getStoredConsents();
        if (all.length === 0) return null; // No consent found

        const newest = (list) => list.reduce((a, b) => ((b.saved_at || 0) > (a.saved_at || 0) ? b : a));
        let chosen;
        if (this.cookieDomain) {
            // Prefer the copy on the common domain (the most recent choice, possibly made on another subdomain)
            const shared = all.filter(c => c.cookie_domain === this.cookieDomain);
            chosen = shared.length ? newest(shared) : newest(all);
            if (all.length > 1) {
                // Drop the host-only copy, so later reads cannot pick it by chance
                document.cookie = this.cookieName + "=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/";
                if (!shared.length) chosen.cookie_domain = ''; // still to migrate
            }
        } else {
            chosen = newest(all);
        }
        return chosen;
    }

    writeConsentCookie(expiresAt) {
        const json = encodeURIComponent(JSON.stringify(this.consent));
        const domain = this.cookieDomain ? '; domain=' + this.cookieDomain : '';
        document.cookie = this.cookieName + "=" + json + "; expires=" + new Date(expiresAt).toUTCString() +
            "; path=/" + domain + "; SameSite=Lax; Secure";
    }

    // Rewrite the stored choice on the common domain (same expiry) and drop the host-only copy
    migrateCookieDomain() {
        const duration = this.cookieDuration * 24 * 60 * 60 * 1000;
        const expiresAt = this.consent.saved_at ? this.consent.saved_at + duration : Date.now() + duration;
        if (expiresAt <= Date.now()) {
            this.consent = null;
        } else {
            this.consent.cookie_domain = this.cookieDomain;
            this.writeConsentCookie(expiresAt);
        }
        document.cookie = this.cookieName + "=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/";
    }

    // Save consent to cookie and update GCM
    saveConsent(preferences) {
        const previousId = this.consent && this.consent.consent_id;
        // Revocation of a category already granted: scripts and gtag already running need a reload to stop
        const revoked = !!(this.consent && ((this.consent.analytics === true && !preferences.analytics) ||
            (this.consent.marketing === true && !preferences.marketing)));
        this.consent = preferences;

        // Ensure Consent ID exists (kept across changes of the same choice)
        if (!this.consent.consent_id) {
            this.consent.consent_id = previousId || this.generateUUID();
        }

        // Policy version shown when the choice was made (also stored in the consent log)
        if (this.policyVersion) {
            this.consent.policy_version = this.policyVersion;
        }
        this.consent.saved_at = Date.now();
        if (this.cookieDomain) {
            this.consent.cookie_domain = this.cookieDomain;
        }

        this.writeConsentCookie(this.consent.saved_at + this.cookieDuration * 24 * 60 * 60 * 1000);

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

        if (revoked) window.location.reload(); // the log request (keepalive) has already been sent
    }

    // Send Log to Server (the server records which site it comes from)
    sendConsentLog(prefs) {
        fetch((window.GDPR_ROOT || '/gdpr/') + 'log_consent.php', {
            method: 'POST',
            keepalive: true, // the log survives a navigation right after the choice
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                consent_id: prefs.consent_id,
                preferences: prefs
            })
        }).then(res => {
            if (!res.ok) console.warn("GDPR Log: server answered " + res.status);
        }).catch(err => console.error("GDPR Log Error:", err));
    }

    // Generic Script Blocker
    // Activates scripts with type="text/plain" and data-category="analytics|marketing"
    activateScripts(prefs) {
        const categories = [];
        if (prefs.analytics) categories.push('analytics');
        if (prefs.marketing) categories.push('marketing');

        categories.forEach(cat => {
            const scripts = document.querySelectorAll(`script[type="text/plain"][data-category="${cat}"]:not([data-gdpr-activated])`);
            scripts.forEach(script => {
                script.setAttribute('data-gdpr-activated', '1');
                // Create a replacement script
                const newScript = document.createElement('script');
                newScript.type = 'text/javascript';
                if (script.nonce) newScript.nonce = script.nonce;

                if (script.src) {
                    newScript.src = script.src;
                    newScript.async = script.async;
                    newScript.defer = script.defer;
                } else {
                    newScript.innerHTML = script.innerHTML;
                }

                // Copy other attributes (e.g. ID, class)
                Array.from(script.attributes).forEach(attr => {
                    if (attr.name !== 'type' && attr.name !== 'data-category' && attr.name !== 'data-gdpr-activated') {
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
    setFloatingButton(visible) {
        const floatBtn = document.getElementById('gdpr-floating-btn');
        if (floatBtn) floatBtn.style.display = (visible && this.showFloatingButton) ? 'flex' : 'none';
    }

    showBanner() {
        const banner = document.getElementById('gdpr-banner');
        if (banner) banner.style.display = 'block';
        // Hide floating button when banner is open
        this.setFloatingButton(false);
    }

    hideBanner() {
        const banner = document.getElementById('gdpr-banner');
        if (banner) banner.style.display = 'none';

        // Also close modal if open
        const modal = document.getElementById('gdpr-modal-overlay');
        if (modal) modal.style.display = 'none';

        this.setFloatingButton(true);
    }

    // Opens the preferences window (for "Cookie preferences" links of the host page)
    openPreferences() {
        const modal = document.getElementById('gdpr-modal-overlay');
        if (!modal) return;
        this.syncUI();
        modal.style.display = 'flex';
        this.setFloatingButton(false);
    }

    closePreferences() {
        const modal = document.getElementById('gdpr-modal-overlay');
        if (modal) modal.style.display = 'none';
        if (this.hasConsent()) this.setFloatingButton(true);
    }

    detectLanguage() {
        const available = window.gdprTranslations ? Object.keys(window.gdprTranslations) : [];

        // 0. Language forced by the host page (embed option `lang`)
        if (this.config.lang && available.includes(this.config.lang)) return this.config.lang;

        // 1. Check local override (site-wide key or gdpr specific)
        let stored = null;
        try { stored = localStorage.getItem('mr_lang') || localStorage.getItem('gdpr_lang'); } catch (e) { /* storage unavailable */ }
        if (stored && (available.length === 0 || available.includes(stored))) return stored;

        // 2. Prepare available languages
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

    // CSS variables from the settings (colours of the admin panel).
    // With theme: 'host' the page styles the module itself (see the contract in cookie_style.css).
    applyStyle() {
        const s = this.config.style;
        if (this.config.theme === 'host') return;
        if (!s || document.getElementById('gdpr-style-vars')) return;
        const safe = (v) => (typeof v === 'string' && /^[#(),.\s\w]+$/.test(v)) ? v : '';
        const vars = {
            '--gdpr-primary': safe(s.primary),
            '--gdpr-btn-accept-1': safe(s.accept_1),
            '--gdpr-btn-accept-2': safe(s.accept_2),
            '--gdpr-secondary': safe(s.secondary),
            '--gdpr-bg': safe(s.bg),
            '--gdpr-text': safe(s.text),
            '--gdpr-accent': safe(s.accent)
        };
        const style = document.createElement('style');
        style.id = 'gdpr-style-vars';
        // ':root:root' beats the defaults in cookie_style.css (':root', which may load later, e.g. from
        // banner.php in <body>) but not a page that sets the variables on body or #gdpr-root.
        style.textContent = ':root:root{' + Object.keys(vars).filter(k => vars[k]).map(k => k + ':' + vars[k]).join(';') + '}';
        document.head.appendChild(style);
    }

    // Banner, floating button and preferences window (created once, if the page has none)
    ensureMarkup() {
        if (document.getElementById('gdpr-banner')) return;
        const brand = this.config.branding ? '<div class="gdpr-system-info"></div>' : '';
        const wrap = document.createElement('div');
        wrap.id = 'gdpr-root';
        if (this.config.theme === 'host') wrap.className = 'gdpr-theme-host';
        wrap.innerHTML = `
<div id="gdpr-banner" class="gdpr-banner" role="dialog" aria-labelledby="gdpr-title">
    <button type="button" id="btn-close-banner" class="gdpr-banner-close" aria-label="Close">&times;</button>
    <div class="gdpr-content">
        <div class="gdpr-text">
            <h3 id="gdpr-title">Privacy</h3>
            <p id="gdpr-text">This website uses cookies.</p>
            <p id="gdpr-close-note" class="gdpr-close-note"></p>
            <p id="gdpr-scope-note" class="gdpr-close-note" hidden></p>
        </div>
        <div class="gdpr-actions">
            <button type="button" id="btn-accept" class="gdpr-btn gdpr-btn-accept">Accept</button>
            <button type="button" id="btn-reject" class="gdpr-btn gdpr-btn-reject">Reject</button>
            <button type="button" id="btn-customize" class="gdpr-btn gdpr-btn-customize">Customize</button>
        </div>
        ${brand}
    </div>
</div>
<button type="button" id="gdpr-floating-btn" class="gdpr-floating-btn" title="Cookie Preferences" style="display:none">🍪</button>
<div id="gdpr-modal-overlay" class="gdpr-modal-overlay">
    <div class="gdpr-modal" role="dialog" aria-labelledby="modal-title">
        <button type="button" id="close-modal" class="gdpr-modal-close" aria-label="Close">&times;</button>
        <div class="gdpr-modal-header">
            <h2 id="modal-title">Cookie Preferences</h2>
            <p id="modal-intro">Manage your settings.</p>
        </div>
        <div class="gdpr-modal-body">
            <div class="gdpr-category">
                <div class="gdpr-cat-info">
                    <h4 id="cat-necessary">Strictly Necessary</h4>
                    <p id="desc-necessary">Essential for the website to function.</p>
                </div>
                <label class="gdpr-switch">
                    <input type="checkbox" checked disabled>
                    <span class="gdpr-slider"></span>
                </label>
            </div>
            <div class="gdpr-category">
                <div class="gdpr-cat-info">
                    <h4 id="cat-analytics">Analytics</h4>
                    <p id="desc-analytics">Anonymous usage statistics.</p>
                </div>
                <label class="gdpr-switch">
                    <input type="checkbox" id="chk-analytics">
                    <span class="gdpr-slider"></span>
                </label>
            </div>
            <div class="gdpr-category">
                <div class="gdpr-cat-info">
                    <h4 id="cat-marketing">Marketing</h4>
                    <p id="desc-marketing">Targeted advertising.</p>
                </div>
                <label class="gdpr-switch">
                    <input type="checkbox" id="chk-marketing">
                    <span class="gdpr-slider"></span>
                </label>
            </div>
        </div>
        <div class="gdpr-modal-footer">
            <div style="font-size: 0.8rem;">
                <a id="gdpr-modal-privacy" href="#">Privacy Policy</a>
            </div>
            ${brand}
            <button type="button" id="btn-save-prefs" class="gdpr-btn gdpr-btn-accept">Save Preferences</button>
        </div>
    </div>
</div>`;
        document.body.appendChild(wrap);
        wrap.querySelectorAll('.gdpr-system-info').forEach(el => { el.textContent = this.config.branding; });
        const privacyLink = document.getElementById('gdpr-modal-privacy');
        if (privacyLink) privacyLink.href = this.config.privacy_url || 'privacy.php';
    }

    setLanguage(lang) {
        this.currentLang = lang;
        this.renderTexts();
    }

    // Texts of the current language, with the custom texts of the admin panel
    renderTexts() {
        if (!window.gdprTranslations) return;
        const lang = this.currentLang;
        const t = Object.assign({}, window.gdprTranslations[lang] || window.gdprTranslations['en'] || {});

        // Merge Custom Texts from Config (Override only if not empty)
        const custom = this.config.texts ? this.config.texts[lang] : null;
        if (custom) {
            if (custom.title && custom.title.trim() !== '') t.banner_title = custom.title;
            if (custom.description && custom.description.trim() !== '') t.banner_text = custom.description;
        }

        // Apply dynamic placeholders (e.g. {{privacy_url}}, {{domain}})
        const privacy_url = this.config.privacy_url || 'privacy.php';
        const domain = this.cookieDomain ? this.cookieDomain.replace(/^\./, '') : window.location.hostname;
        const replacePlaceholders = (str) => {
            if (typeof str !== 'string') return str;
            return str.replace(/{{privacy_url}}/g, privacy_url).replace(/{{domain}}/g, domain);
        };

        // Helper to set text
        const setText = (id, text, isHtml = false) => {
            const el = document.getElementById(id);
            if (el && typeof text === 'string') {
                if (isHtml) el.innerHTML = text;
                else el.textContent = text;
            }
        };

        // Banner Texts
        setText('gdpr-title', replacePlaceholders(t.banner_title));
        setText('gdpr-text', replacePlaceholders(t.banner_text), true);
        setText('gdpr-close-note', t.banner_close_note);
        setText('btn-accept', t.btn_accept);
        setText('btn-reject', t.btn_reject);
        setText('btn-customize', t.btn_customize);

        const scopeNote = document.getElementById('gdpr-scope-note');
        if (scopeNote) {
            scopeNote.hidden = !(this.cookieDomain && t.banner_scope_note);
            if (!scopeNote.hidden) scopeNote.textContent = replacePlaceholders(t.banner_scope_note);
        }

        const closeBannerBtn = document.getElementById('btn-close-banner');
        if (closeBannerBtn && t.btn_close_banner) {
            closeBannerBtn.setAttribute('aria-label', t.btn_close_banner);
            closeBannerBtn.setAttribute('title', t.btn_close_banner);
        }
        const floatBtn = document.getElementById('gdpr-floating-btn');
        if (floatBtn && t.modal_title) floatBtn.setAttribute('title', t.modal_title);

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
        const closeModalBtn = document.getElementById('close-modal');
        if (closeModalBtn && t.btn_close) closeModalBtn.setAttribute('aria-label', t.btn_close);
    }

    // Builds the UI, binds the buttons, shows the banner or the floating button
    start() {
        if (this.started) return;
        this.started = true;

        // Scripts placed after the constructor ran (async embed) are parsed by now
        if (this.consent) this.activateScripts(this.consent);

        if (!window.gdprTranslations) {
            console.error("GDPR Translations not loaded!");
            return;
        }

        this.applyStyle();
        this.ensureMarkup();
        this.renderTexts();

        const on = (id, fn) => {
            const el = document.getElementById(id);
            if (el) el.addEventListener('click', fn);
        };

        on('btn-accept', () => this.acceptAll());
        on('btn-reject', () => this.rejectAll());
        // X: closes the banner keeping the default (no non-technical cookies), recorded like a rejection
        on('btn-close-banner', () => this.rejectAll());
        on('btn-customize', (e) => { e.preventDefault(); this.openPreferences(); });
        on('gdpr-floating-btn', () => this.openPreferences());
        on('close-modal', () => this.closePreferences());
        on('btn-save-prefs', () => {
            const analytics = document.getElementById('chk-analytics').checked;
            const marketing = document.getElementById('chk-marketing').checked;
            this.saveConsent({
                necessary: true,
                analytics: analytics,
                marketing: marketing
            });
        });

        // Show banner if no consent, otherwise show floating button
        if (!this.hasConsent()) {
            this.showBanner();
        } else {
            this.setFloatingButton(true);
        }

        window.dispatchEvent(new CustomEvent('gdpr-ready', { detail: this.getConsent() }));
    }
}

// Global Instance
if (!window.ConsentManager) {
    window.ConsentManager = new ConsentManager();
}

// Init when the DOM is ready (or now, if the script is loaded after it, as with embed.js)
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => window.ConsentManager.start());
} else {
    window.ConsentManager.start();
}
