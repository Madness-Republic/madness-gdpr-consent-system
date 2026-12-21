# Compliance & Technical Description

This document describes how the Madness GDPR system manages consent.

> **Legal disclaimer:** this document and the module are for technical reference only. Using the module alone does not make a site compliant with the GDPR, the ePrivacy rules or any other regulation: compliance depends on the whole site configuration, the privacy policy and how data is handled. Have it checked by a legal professional.

## 1. Regulatory Requirements
The system is designed to help a site meet GDPR (EU Regulation 2016/679) and the ePrivacy Directive (Cookie Law). It provides:

- **Prior Consent:** the module installs no non-essential cookie and loads no Google script before the user's choice.
- **Granularity:** Users can choose which categories to activate (Necessary, Analytics, Marketing).
- **Revocability:** Consent can be changed at any time via the floating button or preferences modal.
- **Transparency:** Direct link to the full policy and clear details in the banner.

## 2. Google Consent Mode v2 (Basic Mode)
The system natively implements Google Consent Mode v2 in **Basic Mode**:

> The Google tracking script (`gtag.js`) is not loaded until consent is given. Before that, no request goes to Google, not even cookieless pings.

Only Basic mode is implemented; Advanced mode is not.

Since v1.3.5 each tag follows its own category: GA4 is configured only with **Analytics** consent and Google Ads only with **Marketing** consent, so a denied category never receives cookieless pings, even when the other one is granted.

**Exception:** if the host page already loads `gtag.js` by itself, the module does not inject or configure any tag and only sends the consent signals; the host page is then responsible for its own Consent Mode (basic or advanced).

The module sends Google the `ad_storage`, `analytics_storage`, `ad_user_data` and `ad_personalization` signals according to the user's choices. Whether this is enough for the Digital Markets Act (DMA) and Google's rules for your site has to be checked by you.

## 3. Implementation Details
- **Storage:** Preferences are saved in a local, first-party cookie (`madness_gdpr_consent`) with a configurable duration (default 180 days).
- **Events and API:** `window` events `gdpr-ready` (once, when the UI is set up; `detail` = current consent or null) and `gdpr-consent-updated` (on every change; `detail` = preferences). Methods of `window.ConsentManager`: `openPreferences()`, `getConsent()`, `hasConsent(category)`, `acceptAll()`, `rejectAll()`. The consent ID stays the same when the same browser later changes its choice.
- **Script Blocking:** `gtag.js` (GA4, Google Ads) is loaded only after the matching consent, and only on the hosts in `$gdpr_tracking_hosts` when that list is not empty (e.g. never on `localhost`); other `<script>` tags marked `type="text/plain" data-category="..."` run only after consent for that category (see section 5 for the limits).
- **Close (X):** the banner has an X in the top-right corner with a visible notice; closing it keeps the default (only technical cookies) and is recorded like a rejection, so the banner does not come back before the cookie expires (Garante, cookie guidelines of 10/06/2021, par. 7.1).
- **Withdrawal:** when a category is denied or withdrawn, the Google cookies already written for it (`_ga`, `_ga_*`, `_gid`, `_gat*` for Analytics; `_gcl_*`, `madness_gclid` for Marketing) are deleted.
- **Policy version:** when `$gdpr_policy_date` (YYYY-MM-DD) is set in `config.php`, it is shown as the policy date, stored in the consent cookie and in the log, and the banner is shown again when it changes. Saving a changed policy text from the dashboard updates it automatically. Without it, the policy shows the template's last modification date and choices are not versioned.

- **Apps and subdomains:** `assets/js/embed.js` gives apps the same banner without PHP. With `$gdpr_cookie_domain` the consent cookie is shared by all subdomains (one choice for site and app, under the same controller); the banner states it. Cross-origin calls (`embed_config.php`, `log_consent.php`) are accepted only from `$gdpr_allowed_origins`. With `theme: 'host'` an app styles the module through the `--gdpr-*` CSS variables listed in `assets/css/cookie_style.css`; the admin colours then apply only to the site. Admin colours are injected as `:root:root{--gdpr-*}`: they override the defaults of `cookie_style.css` but not variables a page sets on `body` or `#gdpr-root`.
- **Floating button:** can be disabled (`floating_button: false`) only if the page offers a permanent "Cookie preferences" link calling `window.ConsentManager.openPreferences()`, so the choice can always be changed.

## 4. Consent Log
The system generates a unique **Consent ID** for every choice and logs it to server-side CSV files (`gdpr/logs/`, one per day).
Each row contains: date and time, consent ID, IP with the last part masked (IPv4 last octet; IPv6 keeps the first 32 bits), the choices with the policy version, the browser user agent and the site where the choice was made. These are **pseudonymised personal data, not anonymous data**: describe them in your privacy policy and keep them only as long as needed. Retention is the owner's decision: with `$gdpr_log_retention_days` (e.g. 730 = 2 years) daily files older than that are deleted, at most once a day when a consent is logged (by the date in the file name); with 0 (default) the module never deletes them.

## 5. Generic Script Blocking
To block other third-party `<script>` tags, modify their tags:

```html
<script type="text/plain" data-category="marketing">
  // Your tracking code here
</script>
```

These scripts run only after the user grants consent for the specific category.

**Limits:** this covers only `<script>` tags (inline or external). `<noscript>` pixels, `<img>` pixels, `<iframe>` and `preload`/`prefetch` are not blocked: remove them or handle them separately. If the host page loads `gtag.js` itself, remove that code from the site.

## 6. Security & Reliability
- **Admin Authentication**: there is no default password. The password is stored only as a `password_hash()` hash in `config.php` (`$gdpr_admin_pass`); create or recover it with `php -r 'echo password_hash("NEW-PASSWORD", PASSWORD_DEFAULT), PHP_EOL;'`.
- **Dashboard protections**: CSRF tokens on every action, session cookie HttpOnly and SameSite=Strict, session timeout, login blocked for 15 minutes after 5 failed attempts per IP, password change requiring the current password and at least 10 characters. The install guide and the technical documentation are visible only after login.
- **Log Security**: the `logs/` directory must not be downloadable from the web. On Apache the `.htaccess` in `logs/` denies access. On nginx `.htaccess` does nothing: the vhost needs `location ^~ /gdpr/logs/ { deny all; }` (adapt the path).
- **System Check**: the dashboard tool verifies PHP requirements and permissions, and tests the `logs/` protection with a real HTTP request (403/404 = protected, 200 = public, anything else = could not verify).
- **Updates**: automatic update from the dashboard is off unless `config.php` sets `$gdpr_auto_update = true;` (the package from GitHub is not signed). Manual update: copy the new files over the module, without `config.php`, `logs/` and `content/`.
- **Name-Agnostic Deployment**: the auto-installer detects the installation directory name and builds the include path from it.
- **IP masking**: as a data minimisation measure, the last octet of IPv4 addresses is masked and IPv6 addresses keep only the first 32 bits before they are written to the log. The result is still personal data (pseudonymised).

## 7. Licensing
The project is licensed under the **Apache License 2.0** (see the `LICENSE` file), a permissive license that:
- allows use, modification and redistribution, also for commercial projects, under the conditions of the license;
- includes a patent grant from contributors to users;
- contains disclaimer-of-warranty and limitation-of-liability clauses.
