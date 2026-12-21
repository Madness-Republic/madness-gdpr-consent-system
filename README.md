# Madness GDPR Consent System
![Version](https://img.shields.io/badge/version-1.4.5-orange.svg)
![Last Update](https://img.shields.io/github/last-commit/Madness-Republic/madness-gdpr-consent-system)

Lightweight, dependency-free, and modular cookie consent module with multi-language support, Admin Panel, and a consent log.

> [!IMPORTANT]
> **LEGAL DISCLAIMER**: Using this module alone does not make a site GDPR compliant. Compliance depends on the entire site configuration, privacy policy, and data handling practices. The author assumes NO responsibility for fines, damages, or disputes arising from the use of this software. Always consult with a legal expert.

## Features
- **Prior consent (Basic Mode)**: `gtag.js` (GA4, Google Ads) is loaded only after the matching consent. Other `<script>` tags marked `type="text/plain"` run only after consent (see the limits below).
- **Google Ads Integration**: Built-in support for Google Ads (AW-...) alongside GA4.
- **Branding Toggle**: Conditional display of system branding based on your license and preferences.
- **Consent log**: server-side CSV log of consent actions (date/time, consent ID, masked IP, choices, browser user agent, site). These are pseudonymised personal data, not anonymous data.
- **Auto-Installation**: One-click, name-agnostic banner injection for non-technical users. Automatically detects folder names and uses robust `__DIR__` based pathing.
- **Equal Prominence UI**: identical "Accept" and "Reject" buttons, to avoid "dark patterns".
- **Google Consent Mode v2 (Basic mode only)**: the module sends the consent signals and loads `gtag.js` only after consent. Advanced mode is not implemented; if the host page loads `gtag.js` itself, that page is responsible for its own Consent Mode.
- **Generic Script Blocking**: block third-party `<script>` tags with `type="text/plain" data-category="..."` (limits below).
- **Dynamic Language Support**: Multi-language support out of the box (IT, EN, ES, etc.).
- **Admin Panel**: Full control over settings, styles, and policy content without touching code.
- **System Self-Test**: built-in tool that checks the server environment, folder permissions and security settings, and tests the `logs/` protection with a real HTTP request (403/404 = protected, 200 = public, anything else = could not verify).
- **Dashboard security**: there is no default password; only a `password_hash()` hash in `config.php`. CSRF tokens on every action, session cookie HttpOnly and SameSite=Strict, session timeout, login blocked for 15 minutes after 5 failed attempts per IP, password change needs the current password and at least 10 characters. The install guide and the technical documentation are visible only after login.
- **Apache License 2.0**: permissive license with a patent grant and no-warranty / limitation-of-liability clauses (read the `LICENSE` file).
- **Universal Integration**: Automatically handles paths to work from root or subdirectories (e.g., `/pixelwall/`). Supports custom Privacy Policy paths via configuration.

📄 **[Read Technical & Compliance Specs](TECHNICAL_SPECS.md)**


## Installation

1. Create a folder named `gdpr` in your website's root directory and upload all the repository files into it.
   *Note: The system is designed to run from within the `/gdpr/` directory.*
2. Ensure `gdpr/logs/` has write permissions (chmod 755/775).
3. Create the admin password (there is no default one). Copy `config.php.sample` to `config.php` if it is missing, then on the server run:
   ```bash
   php -r 'echo password_hash("NEW-PASSWORD", PASSWORD_DEFAULT), PHP_EOL;'
   ```
   and put the result in `config.php` as `$gdpr_admin_pass = '<hash>';`. The same procedure recovers a lost password. Then open the Admin Panel at yourdomain.com/gdpr/dashboard/index.php.
4. Configure your settings (Company info, GA4 ID, Google Ads ID, Enabled Languages).
5. **Integrate the Banner**:
   *   **Option A (Automatic)**: In the Admin Dashboard, look for the "Auto Installation" card. Click **Scan Site**, choose the file where you want to inject the banner (usually `footer.php`), and click **Install**.
   *   **Option B (Manual)**: Manually include the banner in your main layout file (e.g., `footer.php` or `index.php`) right before the closing `</body>` tag:
       ```php
       <?php include_once 'gdpr/banner.php'; ?>
       ```
6. **Run System Check**: Login to the dashboard, go to the top bar, and click **🔍 System Check**. Fix any reported errors (red marks). The check must show the `logs/` folder writable and not downloadable from the web.
7. **Protect `logs/`**: on Apache the `.htaccess` in `logs/` is enough. On nginx `.htaccess` does nothing: add to the vhost `location ^~ /gdpr/logs/ { deny all; }` (adapt the path) and run the System Check again.

### WordPress Integration
The module works perfectly with WordPress. Since it is not a plugin, you need to install it manually:

1.  Upload the `gdpr` folder to your site root (where `wp-config.php` is located).
2.  Edit your theme's `footer.php` file (preferably in a Child Theme).
3.  Add this code before the closing `</body>` tag:
    ```php
    <?php
    if (file_exists(ABSPATH . 'gdpr/banner.php')) {
        include_once ABSPATH . 'gdpr/banner.php';
    }
    ?>
    ```
4.  **Note**: Do NOT use the Auto-Installer on WordPress, as theme updates might overwrite the changes. Always edit the Child Theme.

## Usage

### Third-Party Script Blocking
For other third-party scripts, modify the tag:
```html
<script type="text/plain" data-category="marketing">
  // Your tracking code
</script>
```
**Limits:** this only covers `<script>` tags (inline or external). `<noscript>` pixels, `<img>` pixels, `<iframe>` and `preload`/`prefetch` are not blocked: remove them or handle them separately. If the site loads Google Analytics / Google Ads itself, remove that code: the module loads `gtag.js` after consent, and a `gtag.js` loaded by the page is outside the module's control.

### App Integration (embed.js)
For apps that cannot include `banner.php` (e.g. a Next.js app on a subdomain):

1. In the site's `gdpr/config.php` set `$gdpr_allowed_origins = ['https://app.example.com'];` and, for one consent across subdomains, `$gdpr_cookie_domain = '.example.com';`. If `$gdpr_tracking_hosts` is set, add the app host to it (e.g. `'app.example.com'`), or the app shows the banner but sends nothing to Google.
2. In the app, before any Google tag:
```html
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('consent', 'default', {ad_storage: 'denied', ad_user_data: 'denied',
    ad_personalization: 'denied', analytics_storage: 'denied', wait_for_update: 500});
  window.MadnessGDPR = { floating_button: false, lang: 'it', privacy_url: '/privacy', theme: 'host' };
</script>
<script src="https://www.example.com/gdpr/assets/js/embed.js" async></script>
```
3. Add a "Cookie preferences" link on every page: `onclick="window.ConsentManager && window.ConsentManager.openPreferences()"` (required when the floating button is hidden).
4. Do not load `gtag.js` in the app: the module loads it after consent. The app's CSP must allow `https://www.example.com` (script, style, connect) and the Google domains.

Only `floating_button`, `lang`, `privacy_url` and `theme` can be set by the app; Google IDs, cookie duration and domain, policy version and texts come from the site, so site and app never disagree.

In the configured banner texts use `{{privacy_url}}` for the policy link (e.g. `<a href='{{privacy_url}}'>Cookie Policy</a>`): each page, site or app, fills in its own `privacy_url`.

**Theme.** With `theme: 'host'` the site colours from the admin panel are not applied and the app styles the module with CSS variables set on `#gdpr-root` (the style does not touch the consent). Example for a light theme:
```css
#gdpr-root {
  --gdpr-bg: #fff; --gdpr-text: #1d1d1f; --gdpr-primary: #1d1d1f; --gdpr-secondary: #5f5f66;
  --gdpr-accent: #2563eb; --gdpr-link: #2563eb; --gdpr-modal-bg: #fff; --gdpr-modal-text: #1d1d1f;
  --gdpr-overlay: rgba(20,20,30,.45); --gdpr-category-bg: #f6f3ec; --gdpr-border: #e3ded3;
  --gdpr-btn-bg: #2563eb; --gdpr-btn-text: #fff; --gdpr-switch-off: #c9c4b8;
  --gdpr-font: inherit; --gdpr-font-heading: inherit; --gdpr-font-button: inherit;
  --gdpr-title-transform: none; --gdpr-button-transform: none;
  --gdpr-radius: 14px; --gdpr-button-radius: 999px; --gdpr-shadow: 0 8px 30px rgba(0,0,0,.12); --gdpr-backdrop: none;
}
#gdpr-root .gdpr-btn-reject { --gdpr-btn-bg: #fff; --gdpr-btn-text: #2563eb; --gdpr-btn-border: 1px solid #2563eb; }
```
The full list of variables and the stable class names are at the top of `assets/css/cookie_style.css`. A dark theme only needs a different set of values (e.g. under `[data-theme=dark] #gdpr-root`).

### Admin Panel
The admin panel (`gdpr/dashboard/index.php`) allows you to:
- Manage **Company Data** (automatically injected into policies).
- Toggle **Google Analytics 4** and **Google Ads** integration.
- Control **Branding Visibility** via the `$gdpr_enable_branding` setting.
- Configure **Custom Privacy Policy URL** for dynamic linking.
- Enable/Disable supported languages.
- Customize **Banner Texts** for each language.
- Edit **Privacy & Cookie Policy** templates.
- Adjust **Styles & Colors** with live preview and **Equal Prominence** enforcement.
   
### How to Add a New Language
1.  Navigate to `gdpr/languages/` and duplicate an existing JSON file (e.g., `en.json`).
2.  Rename the new file with the desired language code (e.g., `fr.json`).
3.  Edit the file and translate the content.
4.  The system will automatically detect the new language. Go to the **Admin Dashboard** and select it in the "Enabled Languages" section.

### Proof of Consent
Consent logs are stored daily in `gdpr/logs/` as CSV files. They contain date/time, consent ID, IP with the last part masked (IPv4 last octet; IPv6 keeps the first 32 bits), the choices, the browser user agent and the site. These are **pseudonymised personal data, not anonymous data**: mention them in your privacy policy. On Apache the `.htaccess` in `logs/` protects them; on nginx add the `location ^~ /gdpr/logs/ { deny all; }` rule. How long to keep them is the owner's decision: set `$gdpr_log_retention_days` in `config.php` (e.g. `730` = 2 years) and the module deletes the older daily files, at most once a day when a consent is logged; with `0` (default) it never deletes them.

### Policy Templates Warning
> [!WARNING]
> The HTML templates provided in the `gdpr/content/` folder (Privacy & Cookie Policy) are **generic examples** only. You **must** review, edit, and validate them with your legal counsel to ensure they accurately reflect your specific data treatments and local regulations.

## CSS Customization
The system uses CSS variables. Override them on `body` or `#gdpr-root` (not on `:root`: the admin colours are injected as `:root:root` and win over a plain `:root` rule):
```css
body {
    --gdpr-primary: #f09100;
    --gdpr-btn-accept-1: #f09100;
    --gdpr-btn-accept-2: #ff4d4d;
}
```

## Updating the Module
Automatic update from the dashboard is **off by default**: the package is downloaded from the GitHub `main` branch and is not signed, so whoever controls that branch would control the code running on your site.
- **Manual update (recommended)**: copy the files of the new version over the module folder, without `config.php`, `logs/` and `content/`.
- **Automatic update**: write `$gdpr_auto_update = true;` in `config.php` (it cannot be turned on from the dashboard). The dashboard then shows the "Update now" button when a newer version exists; it backs up the current files in `logs/` before copying.

**Floating button position.** A page with its own fixed bar at the bottom can move the cookie button with `--gdpr-fab-bottom` and `--gdpr-fab-right` (default `20px`), set on `body` or `#gdpr-root`, also inside a media query:
```css
@media (max-width: 767px) { body { --gdpr-fab-bottom: 72px; } }
```

## Tracking Hosts
`$gdpr_tracking_hosts` lists the hosts where GA4 and Google Ads may load, e.g. `['www.example.com', 'example.com']`; `'.example.com'` covers the domain and all its subdomains. On any other host (a copy on `localhost` or `127.0.0.1`, a test server) banner, consent log and consent cookie work as usual but `gtag.js` is never loaded, even after "Accept all", so tests do not reach your analytics. An empty or missing list keeps the old behaviour (every host). The same list applies to apps using `embed.js`. Only tags loaded by the module are affected: a page that loads `gtag.js` by itself is not.

## Update Log

### v1.4.11 (Latest) - Log Retention and IPv6 /32
- **Automatic log retention**: new `$gdpr_log_retention_days` in `config.php` (not editable from the dashboard, which keeps it on save). Daily `logs/consent_YYYY-MM-DD.csv` files older than that many days are deleted, at most once a day, when a consent is logged. `0` or missing = never delete (previous behaviour).
- **IPv6 masked to /32**: the consent log keeps only the first 32 bits of IPv6 addresses (was 48).

### v1.4.10 - Floating Button Position
- **Floating button can be moved per page**: new CSS variables `--gdpr-fab-bottom` and `--gdpr-fab-right` (default `20px`, so nothing changes unless a page sets them), e.g. to keep the button clear of a toolbar fixed at the bottom on phones.

### v1.4.9 - Tracking Hosts
- **Google tags only on listed hosts**: new `$gdpr_tracking_hosts` in `config.php` (not editable from the dashboard, which keeps it on save). On hosts not in the list, `gtag.js` is not loaded at all; banner, log and consent cookie are unchanged. Empty or missing list = previous behaviour. See "Tracking Hosts".

### v1.4.8 - Automatic Update Off by Default
- **Automatic update off by default**: new `$gdpr_auto_update` setting, `false` unless set to `true` in `config.php`. When it is off, `perform_update.php` refuses to run and the dashboard only tells that a new version exists, with the manual steps. The dashboard keeps the value when it saves the configuration but cannot change it.


### v1.4.7 - Privacy URL Check Fixed
- **Regex fixed in `gdpr_settings.php`**: the pattern that rejects control characters and backslashes in the privacy URL was invalid (`\\]` inside single quotes became `\]`), so PHP logged a warning on every page and the check was skipped. Every literal regex in the PHP code now compiles.

### v1.4.6 - Security Fixes from External Review
- **No default password**: the admin password exists only in `config.php`. The login page explains how to create or reset it on the server (`php -r 'echo password_hash(...)'`).
- **Dashboard hardening**: CSRF token on every action (logout is now a POST), session cookie `HttpOnly` and `SameSite=Strict`, new session id at login, idle and maximum session time, login blocked for 15 minutes after 5 wrong passwords, password change needs the current password and at least 10 characters and closes the other sessions.
- **No code injection in `config.php`**: every saved value goes through `var_export()`, languages are limited to the existing files, and colours, IDs, email, privacy URL, cookie duration and opacity are checked on the server (invalid values keep the previous ones). `config.php` and policies are written atomically.
- **Consent log**: only valid consent IDs and known categories are accepted (max 4 KB), values that a spreadsheet would read as formulas are neutralised, IPv6 masking fixed (first 48 bits), file lock on write. The browser sends the log with `keepalive`.
- **Consent runtime**: leftover Google cookies (`_ga`, `_gcl_`, `_gac_`...) are removed when there is no valid consent; `text/plain` scripts later in the page are activated once at DOM ready.
- **Auto install**: path check fixed, module files and `config.php` refused, backups moved to `logs/install_backups/`.
- **Updater**: POST + CSRF, https only, size and time limits, zip entries checked before extraction, every copy checked, last 3 backups kept.
- **System Check**: only 401/403/404/410 count as protected; other answers are reported as not verifiable; the fix is re-tested.
- **Second external review (Gemini)**: saving the dashboard no longer changes the policy date when only the line endings differ (CRLF from the browser vs LF on disk), so visitors are not asked again for nothing; the log probe has no leading dot (a dotfile rule no longer gives a false "protected"); auto install refuses files without `</body>` and `.html` files; disabling a language keeps its banner texts; login attempts are counted before the password check, also for the password change; session cookie limited to the module folder; update lock and backup of empty folders fixed; `Vary: Origin` on every CORS answer; privacy URL limited to relative paths and http/https; revoking a category reloads the page so running scripts stop.
- **Docs**: install guide and preview only after login; Basic Consent Mode only; logs described as pseudonymised personal data; script blocking limits; neutral licence wording; `config.php.sample` and policy templates without real data, Facebook Pixel or the community section.

### v1.4.5 - System Check, Updater and Docs
- **Real log protection test**: the System Check writes a probe file in `logs/`, tries to download it over HTTP and deletes it. The old check only looked for `logs/.htaccess`, which protects nothing on nginx. The fix hint includes the nginx rule.
- **Updater fixed**: update check and download use the `main` branch (they pointed to a `master` branch that does not exist). Before overwriting, the package is checked (it must contain the module and a newer version) and the current files are zipped to `logs/backup_before_<version>_<date>.zip`. `config.php`, `logs/` and `content/` are still never overwritten.
- **Installation guide and technical documentation** updated to v1.4: X close, Google tags only after consent, colours as defaults, nginx protection, apps and subdomains (`embed.js`), policy updates and re-consent, log retention left to the controller.

### v1.4.4 - Admin Colours Applied Again
- **Fix (regression from v1.4.0)**: the colours and opacity set in the admin panel were overridden by the module's own CSS defaults whenever `banner.php` is included in `<body>` (only the button gradient was applied). They now win over the defaults, while a page that sets the `--gdpr-*` variables itself (on `body` or `#gdpr-root`, e.g. to follow a light/dark theme) still wins over them.
- **Admin colours are the default**: the admin panel now says so; sites with their own theme and apps with `theme: 'host'` keep their own colours.
- **Accent colour**: new optional `$gdpr_col_accent` (links, switches); empty = the page's accent.
- **Realistic live preview**: the banner is shown over a sample page, dark or light, so opacity and contrast can be judged.

### v1.4.3 - Preferences Window Polish
- **Title**: "Cookie Preferences" is bold and spaced from the text below (new `--gdpr-title-weight`, `--gdpr-modal-title-size`).
- **Links**: the policy links in the preferences window use `--gdpr-link` like the banner; fixed inline colours removed (site defaults unchanged: accent in the intro, secondary colour in the footer).

### v1.4.2 - App Theme and Clearer Categories
- **Theme for apps**: `theme: 'host'` in `window.MadnessGDPR` (embed.js) skips the site colours; the app restyles banner and preferences with documented CSS variables (`--gdpr-*`) and stable class names. The site look is unchanged.
- **Variables instead of fixed values**: fonts, uppercase, radii, borders, shadows, overlay, button background and switch colours are now `--gdpr-*` variables, with the previous values as defaults.
- **Readable links**: the policy link in the banner no longer has a fixed white colour (new `--gdpr-link`, default: text colour); older configured texts with an inline colour are overridden too.
- **Category texts**: Statistics names Google Analytics 4 and no longer says the data are anonymous; Marketing names Google Ads instead of Facebook Pixel (it/en/es).

### v1.4.1 - Shared Cookie Fix
- **Two copies of the consent cookie**: when an old host-only cookie and a newer one on the common domain coexist (choice made on another subdomain), the module reads both, keeps the one on the common domain (the most recent) and deletes the host-only copy, whatever order the browser returns them in.

### v1.4.0 - Embed for Apps and Shared Consent
- **Embed without PHP**: `assets/js/embed.js` loads the settings from `embed_config.php` and builds banner and preferences by itself, for apps (e.g. Next.js) that cannot include `banner.php`. See "App Integration (embed.js)" below.
- **Optional floating button**: `floating_button: false` hides the 🍪 icon; `window.ConsentManager.openPreferences()` opens the preferences from any link.
- **One consent for all subdomains**: new `$gdpr_cookie_domain` (e.g. `.example.com`); an existing host-only cookie is moved to the common domain with its original expiry. The banner says the choice applies to all sites of the domain.
- **CORS for allowed apps**: new `$gdpr_allowed_origins`; `embed_config.php` and `log_consent.php` answer only those origins. The consent log has a new `Site` column.
- **Single source for the UI**: banner and preferences markup are now created by `consent_manager.js`; `banner.php` and `embed_config.php` share `gdpr_settings.php`. New `gdpr-ready` event and `getConsent()` method.

### v1.3.5 - Consent Compliance Fixes
- **Close (X) on the banner**: closes without consent (only technical cookies), with a notice in the banner, as required by the Italian Garante cookie guidelines (10/06/2021).
- **Per-category tags**: GA4 loads only with Analytics consent, Google Ads only with Marketing consent: no cookieless pings for a denied category. If the host page loads `gtag.js` itself, the module leaves its tags alone.
- **Real withdrawal**: denying or withdrawing a category deletes the Google cookies already written for it.
- **Policy date and version**: new `$gdpr_policy_date` setting; the policy no longer shows today's date as "last updated", and a new date asks visitors for consent again. The version is saved in the consent cookie and in the log.
- **Same Consent ID**: changes of preferences keep the visitor's Consent ID, so the log shows the history of one choice.

### v1.3.4 - Dashboard & Deployment Optimization
- **UI Configuration**: Added Google Ads ID and Branding Toggle directly in the Admin Dashboard.
- **Improved Auto-Installer**: Re-engineered the installation script to be name-agnostic (automatically detects the GDPR folder name) and uses more robust PHP inclusion logic (`__DIR__`).
- **Standardized Sample**: Cleaned up `config.php.sample` to reflect the latest standard configuration.

### v1.3.3 - Conversion & Branding Optimization
- **Google Ads Support**: Added integrated support for Google Ads Measurement IDs (`AW-...`) in `config.php` and `consent_manager.js`.
- **Branding Toggle**: Added `$gdpr_enable_branding` configuration to conditionally show/hide system credits in the banner and modal.
- **Stability Fixes**: Resolved critical HTML structural bugs and JavaScript syntax errors affecting banner visibility.

### v1.3.2 - Reliability & Security Hardening
- **System Self-Test Tool**: Added `check_system.php` dashboard utility to verify PHP version, folder permissions, and security.
- **Security Fixes**: Implemented Bcrypt password hashing for the admin dashboard.
- **One-Click Repair**: Added "Auto-Fix" functionality to the system check for missing `.htaccess` files.
- **Apache License 2.0**: Migrated to Apache License 2.0 for better legal clarity and liability protection.
- **Full Localization**: Localized the entire admin toolset (System Check, Security Warnings, and Manuals) into IT, EN, and ES.

### v1.3.1 - Community & Donations
- **Donation Block**: Added a support/donation block in the Dashboard.
- **Dynamic Documentation**: `install_guide.php` and `technical_compliance.php` now show dynamic versioning.
- **Branding Freedom**: Refactored branding logic to be internal.

### v1.3.0 - Auto-Installation
- **One-Click Installer**: Added an auto-install card in the Dashboard.
- **Smart Restore**: Ability to restore original files from backup.

### v1.2.1 - Transparency & Hardening
- **Dynamic Privacy Linking**: Added support for `{{privacy_url}}` placeholder in translation files and a configurable privacy URL in the Admin.
- **Prior Consent Hardening**: Ensured zero-tracking on landing pages; GCM and dataLayer are initialized only after explicit consent.
- **Rich Text Banner**: Modified `consent_manager.js` to support HTML in banner title and description for policy links.
- **Transparency**: Added direct links to the Privacy Policy within the main banner and the Preferences Modal.
- **Optimization**: Reduced non-essential storage writes to minimize the digital footprint.

### v1.2.1 - Compliance Pack
- **Total Script Blocking**: Switched to "Basic Consent Mode" for GA4. Tracking scripts are now injected only POST-consent.
- **Proof of Consent**: Implemented server-side logging of consent actions with IP anonymization.
- **Equal Prominence**: Updated UI to ensure Accept and Reject buttons have identical visual weight.
- **Path Auto-Detection**: Rewrote `banner.php` to handle universal paths, allowing the banner to work from any subdirectory.
- **Security**: Added `.htaccess` log protection and server-side session checks for all admin tools.
- **Generic Blocker**: Added a dynamic script loader for non-GCM scripts.

### v1.1.0
- **Generic Identity**: Removed all project-specific references.
- **Technical Documentation**: Added `technical_compliance.php`.
- **Admin UI Overhaul**: Improved style section and live preview.
- **Installation Guide**: Added internal `install_guide.php`.

### v1.0.0
- Initial release.
- Core cookie consent logic & GCM v2 support.
- JSON-based multi-language support.
