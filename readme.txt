=== SEM GRUP KVKK Uyumluluk Eklentisi ===
Contributors: semgrup
Donate link: https://www.semgrup.com
Tags: kvkk, cookie consent, privacy, gdpr, compliance
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free cookie consent and KVKK toolkit: equal accept/reject, granular consent, script and map blocking, encrypted consent log, data requests.

== Description ==

This plugin helps Turkish companies, online shops, hotels, associations and other sites meet KVKK (the Turkish personal data protection law) obligations around cookies and personal data: not just display legal text, but actually enforce and record consent. Everything is free; there is no paid edition and no license key.

**Consent banner**

* **Accept / Reject** with identical styling (an unequal reject button is the kind of "dark pattern" that can invalidate consent); button and banner colours are configurable, button text colour is picked automatically for contrast
* **Category-based (granular) consent**: Necessary (always on) / Analytics / Marketing, with a "Manage preferences" panel — a single "accept everything" checkbox is not purpose-specific consent
* A persistent **"Cookie settings" button** so a visitor can change their mind just as easily as they gave consent
* **Script blocking**: third-party scripts (Analytics, ad pixels, …) render as inert `<script type="text/plain">` tags and only activate — live, no page reload — once the matching category is consented to. A `kvkk_plugin_gated_scripts` filter gates any `wp_enqueue_script()` handle
* **Maps and external content blocking**: Google Maps — and, optionally, YouTube / Vimeo — embeds are held back behind a placeholder with a "Show content" button until the visitor consents to the "Maps & external content" category. Works on post content, page builders and theme widgets alike (the whole front-end output is filtered), and is cache-safe
* Optional **built-in Google Analytics (GA4)** integration (just paste a Measurement ID) plus **Google Consent Mode v2** signals, both gated the same way
* **Automatic cookie/script scanner** (KVKK → Çerez Taraması): crawls your own site, detects cookies and ~15 known third-party services (Google, Meta, Hotjar, TikTok, LinkedIn, HubSpot, …), and suggests a category — a starting point for your policy text, not a substitute for review

**Proof and data rights**

* **Encrypted, append-only consent log** (AES-256-CBC, hashed IP/user agent): every banner choice and submitted `[kvkk_checkbox]` is actually recorded, with a read-only **KVKK → Rıza Kayıtları** screen (search, a 30-day summary report, and a one-click printable/PDF proof page per record)
* A request to be forgotten **unlinks** a record from the person rather than deleting it — the row remains as proof that consent was given at a given time
* Configurable **retention period** (default 24 months): older records are permanently deleted by a nightly scheduled task
* **Built into WordPress's own privacy tools**: Tools → Export/Erase Personal Data finds and unlinks matching consent records; a `kvkk_privacy_export_items` / `kvkk_privacy_erase_result` filter lets other plugins add their own KVKK-relevant data to the same request
* A dedicated **`[kvkk_veri_talep_formu]`** data-subject request form (name, email, request type, identity note, details) with identity-verification fields and automatic 30-day SLA tracking — the KVKK Board's own application procedure, which is different from (and not covered by) WordPress's generic privacy tools

**Content**

* **Contact Form 7**: put `[kvkk_checkbox]` inside a CF7 form. It is validated on the server, and the consent is logged with the form's email address so it shows up in export/erase requests. `[kvkk_checkbox optional]` makes it optional
* Shortcodes for privacy / KVKK notice, privacy policy, cookie policy, cancellation & refund rules, sustainability text, general sales & service terms, and cross-border data transfer disclosure
* Optional **page linking**: compose content in the block or classic editor and select those pages in settings; shortcodes render `the_content` when a page is set
* **Multilingual settings** (English / Turkish by default) with Polylang and WPML language detection. Every visitor-facing text — banner buttons, category names, placeholder, data-request form — is editable per language; a Turkish site shows Turkish defaults out of the box
* Legal texts are edited with the WordPress visual editor (headings, bold, lists, links)

**Important**

This plugin does not provide legal services. Have your texts reviewed by qualified counsel.

== External services ==

This plugin connects to an external service only when you turn it on:

* **Google Analytics 4 (Google Tag Manager script)**: if you enter a GA4 Measurement ID under KVKK → Ayarlar, the plugin adds Google's `gtag.js` script from `https://www.googletagmanager.com/` to your pages. The script is held back and only loads after a visitor accepts the "Analytics" cookie category. Once loaded, Google receives the visitor's page views, IP address and browser information as described in Google's documentation. If you leave the Measurement ID empty, nothing is loaded. Google Terms of Service: https://policies.google.com/terms , Privacy Policy: https://policies.google.com/privacy

The **cookie scanner** (KVKK → Çerez Taraması) only requests pages of your own site to see which cookies and third-party scripts they set; it does not send data to any other server. It runs once a day by default and can also be started manually.

No other data leaves your site. The consent log and data requests are stored, encrypted, in your own database.

== Installation ==

1. Install the plugin from **Plugins → Add New** (search for "SEM GRUP KVKK"), or upload the ZIP via **Plugins → Add New → Upload Plugin**.
2. Activate the plugin through the **Plugins** screen.
3. Go to **KVKK → Ayarlar** in the admin menu (also reachable from the "Ayarlar" link on the Plugins screen) and enter your texts or choose pages per language.
4. Add shortcodes to the relevant pages (for example `[kvkk_aydinlatma]`, `[kvkk_gizlilik]`, `[kvkk_cerez_politikasi]`, `[kvkk_veri_talep_formu]`).

**Moving from the old "KVKK Pro" plugin:** deactivate KVKK Pro first, then install and activate this plugin. Your settings, consent log and data requests are kept, because both use the same storage. You can then delete KVKK Pro from the Plugins screen; this plugin protects your settings and consent log while it is being deleted.

== Frequently Asked Questions ==

= Is there a paid version? =

No. As of 2.0.0 every feature, including the consent log, the data-request form and the cookie scanner, is in this free plugin. The former paid "KVKK Pro" plugin is discontinued.

= I used version 1.0.x. What happens when I update? =

Your texts and page selections are kept. The settings screen moves from Settings → KVKK Ayarları to a top-level **KVKK** menu (the old address redirects). The cookie bar gets separate Accept / Reject / Manage buttons and categories; visitors who already accepted under 1.0.x are not asked again.

= Does this work on single-language sites? =

Yes. Multilingual features are optional.

= Which multilingual plugins are supported? =

Polylang (`pll_current_language`) and WPML (`ICL_LANGUAGE_CODE` / `wpml_current_language`). Otherwise the plugin falls back to `get_locale()`.

= Are the default texts legally valid? =

No. Defaults are placeholders only. You must supply your own content and obtain professional legal review.

== Screenshots ==

1. KVKK settings screen with language selector and editable texts.
2. Cookie banner on the front end with equal Accept / Reject / Manage buttons.
3. The Manage panel with cookie categories.
4. Consent log with proof records.
5. Data requests screen with 30-day tracking.

== Changelog ==

= 2.0.0 =
* Every feature of the former paid "KVKK Pro" is now included for free: equal Accept / Reject / Manage buttons, cookie categories, script blocking, map and video embed blocking, Google Consent Mode v2 and optional GA4, an encrypted consent log with a proof screen and retention period, WordPress privacy tools integration, a `[kvkk_veri_talep_formu]` data-request form with 30-day tracking, Contact Form 7 consent, an automatic cookie scanner, colour settings and editable visitor texts.
* New shortcodes: `[kvkk_yurtdisi_aktarim]` (cross-border data transfer disclosure) and `[kvkk_veri_talep_formu]`.
* Settings moved to a top-level **KVKK** menu; the old Settings → KVKK Ayarları address redirects.
* Existing 1.0.x texts, page selections and visitor consent cookies are kept.
* Sites moving from KVKK Pro keep their settings, consent log and data requests; deleting KVKK Pro afterwards no longer removes the shared settings or the consent log.
* Removed the "Pro Sürüm" link from the Plugins screen.

= 1.0.7 =
* Fixed: activating this plugin while KVKK Pro was active caused a fatal error. The free version now stays idle and shows a notice instead.
* Fixed: deleting this plugin no longer removes the shared settings when KVKK Pro is installed.
* Added a languages folder with a Turkish translation for the new notice.
* Tested up to WordPress 7.2.
* Readme: KVKK Pro is now a separate plugin, not an in-place upgrade; updated how to get and install it.

= 1.0.6 =
* Fixed: on a fresh install, the very first "Save Changes" could wipe the text fields, leaving the cookie bar and consent checkbox blank. Fields are now kept, and blank texts fall back to the defaults.
* Changed the default cookie bar text: it no longer says that continuing to browse means consent (implied consent is not valid under the KVKK Board's cookie guidance).
* Changed the default consent checkbox text to a privacy-notice acknowledgement ("Aydınlatma Metni'ni okudum."). The settings screen now notes that real explicit consent (for example marketing permission) needs a separate checkbox. Stored copies of the old default texts are replaced automatically; custom texts are untouched.
* Clarified in this readme that the Pro edition is an in-place upgrade of this plugin, not a separate add-on.
* Code: output escaping in the settings screen (Plugin Check), tested up to WordPress 7.1.

= 1.0.5 =
* Added a "Pro Sürüm" link to this plugin's row on the Plugins screen, pointing to the separate, licensed Pro add-on. No change to this plugin's own functionality.

= 1.0.4 =
* Fixed: the `assets` directory (cookie banner CSS and JS) was missing from the packaged plugin, so the cookie notice bar rendered unstyled and the accept button did not persist consent. The assets are now included in the package.

= 1.0.3 =
* readme.txt description, installation, and FAQ translated to English (WordPress.org requirement).
* All gettext strings use the plugin slug as text domain; settings screen slug aligned with the plugin slug.
* readme.txt Tags limited to five (WordPress.org guideline).
* Added `uninstall.php` to remove stored options when the plugin is deleted.
* Removed misleading directory-style screenshot files from the plugin package guidance; enqueue script/style handles renamed (no functional change for users).
* Fixed a small HTML typo in an admin template.

= 1.0.2 =
* Optional page selection for long-form content; multilingual page IDs.
* PHPDoc comments for the main class.

= 1.0.1 =
* Multilingual (TR/EN) settings storage and admin language switcher.
* Legacy single-locale options preserved on upgrade.

= 1.0.0 =
* Initial release: shortcodes, cookie bar, consent checkbox, settings UI.

== Upgrade Notice ==

= 2.0.0 =
Major update: cookie categories, encrypted consent log and data-request form added for free; settings moved to the KVKK menu. Your texts are kept. Please review the cookie bar after updating.

= 1.0.7 =
Prevents a fatal error and settings loss when KVKK Pro is installed on the same site.

= 1.0.6 =
Fixes texts being wiped on the first save and replaces the default cookie bar / checkbox texts with KVKK-compliant wording. Please review your cookie bar text after updating.

= 1.0.4 =
Important packaging fix: 1.0.0-1.0.3 releases were missing the assets folder, so the cookie banner had no styling and the accept button did not save consent. Update to restore both.

= 1.0.3 =
WordPress.org compliance update: English readme, text domain alignment, and packaging notes. Please re-save settings once if your admin URL for the settings page changed.
