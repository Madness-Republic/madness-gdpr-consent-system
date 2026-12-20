# Madness GDPR Consent System
![Version](https://img.shields.io/badge/version-1.4.5-orange.svg)
![Last Update](https://img.shields.io/github/last-commit/Madness-Republic/madness-gdpr-consent-system)

Lightweight, dependency-free, and modular GDPR Cookie Consent system with multi-language support, Admin Panel, and Proof of Consent.

> [!IMPORTANT]
> **LEGAL DISCLAIMER**: Use of this module does not automatically guarantee GDPR compliance. Compliance depends on the entire site configuration, privacy policy, and data handling practices. The author assumes NO responsibility for fines, damages, or disputes arising from the use of this software. Always consult with a legal expert.

## Features
- **Strict Compliance (Basic Mode)**: Blocks Google Analytics and third-party scripts totally until explicit consent is given (satisfies Cookiebot/Iubenda scanners).
- **Google Ads Integration**: Built-in support for Google Ads (AW-...) alongside GA4.
- **Branding Toggle**: Conditional display of system branding based on your license and preferences.
- **Proof of Consent Logging**: Server-side CSV logging of consent actions (Timestamp, Masked IP, Consent ID) for legal compliance.
- **Auto-Installation**: One-click, name-agnostic banner injection for non-technical users. Automatically detects folder names and uses robust `__DIR__` based pathing.
- **Equal Prominence UI**: Compliant design with identical "Accept" and "Reject" buttons to avoid "dark patterns".
- **Google Consent Mode v2**: Full support for both Basic and Advanced GCM v2 signals.
- **Generic Script Blocking**: Easily block any 3rd party script (Pixel, LinkedIn, etc.) using `type="text/plain"`.
- **Dynamic Language Support**: Multi-language support out of the box (IT, EN, ES, etc.).
- **Admin Panel**: Full control over settings, styles, and policy content without touching code.
- **System Self-Test**: Built-in tool to verify server environment, folder permissions, and security settings with one-click "Auto-Fix" for missing protections.
- **Security Hardening**: Admin passwords are encrypted using Bcrypt (password_hash), and security warnings alert admins if they are using default credentials.
- **Apache License 2.0**: Open-source license that provides stronger legal protection and explicit indemnity for the author.
- **Universal Integration**: Automatically handles paths to work from root or subdirectories (e.g., `/pixelwall/`). Supports custom Privacy Policy paths via configuration.

📄 **[Read Technical & Compliance Specs](TECHNICAL_SPECS.md)**


## Installation

1. Create a folder named `gdpr` in your website's root directory and upload all the repository files into it.
   *Note: The system is designed to run from within the `/gdpr/` directory.*
2. Ensure `gdpr/logs/` has write permissions (chmod 755/775).
3. Access the Admin Panel at yourdomain.com/gdpr/dashboard/index.php (Default password: `password`).
    *   *Security Note: Change the password immediately in settings.*
4. Configure your settings (Company info, GA4 ID, Google Ads ID, Enabled Languages).
5. **Integrate the Banner**:
   *   **Option A (Automatic)**: In the Admin Dashboard, look for the "Auto Installation" card. Click **Scan Site**, choose the file where you want to inject the banner (usually `footer.php`), and click **Install**.
   *   **Option B (Manual)**: Manually include the banner in your main layout file (e.g., `footer.php` or `index.php`) right before the closing `</body>` tag:
       ```php
       <?php include_once 'gdpr/banner.php'; ?>
       ```
6. **Run System Check**: Login to the dashboard, go to the top bar, and click **🔍 System Check**. Fix any reported errors (red marks) to ensure logs are protected and writable.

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
For scripts that don't support Consent Mode (like Facebook Pixel), modify the tag:
```html
<script type="text/plain" data-category="marketing">
  // Your tracking code
</script>
```

### App Integration (embed.js)
For apps that cannot include `banner.php` (e.g. a Next.js app on a subdomain):

1. In the site's `gdpr/config.php` set `$gdpr_allowed_origins = ['https://app.example.com'];` and, for one consent across subdomains, `$gdpr_cookie_domain = '.example.com';`.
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
Consent logs are stored daily in `gdpr/logs/` as CSV files. These logs are protected by an `.htaccess` file and contain anonymized data to prove compliance during audits.

### Policy Templates Warning
> [!WARNING]
> The HTML templates provided in the `gdpr/content/` folder (Privacy & Cookie Policy) are **generic examples** only. You **must** review, edit, and validate them with your legal counsel to ensure they accurately reflect your specific data treatments and local regulations.

## CSS Customization
The system uses CSS variables. You can override them in your main CSS:
```css
:root {
    --gdpr-primary: #f09100;
    --gdpr-btn-accept-1: #f09100;
    --gdpr-btn-accept-2: #ff4d4d;
}
```

## Update Log

### v1.4.5 (Latest) - System Check, Updater and Docs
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
port.
