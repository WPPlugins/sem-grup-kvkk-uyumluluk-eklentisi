=== SEM GRUP KVKK Uyumluluk Eklentisi ===
Contributors: semgrup
Donate link: https://www.semgrup.com
Tags: privacy, cookies, compliance, kvkk, tourism
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

KVKK texts (privacy notice, cookie policy, cancellation, sustainability, sales terms) via shortcodes or pages, a cookie bar and a consent checkbox.

== Description ==

This plugin helps Turkish hotels and tourism sites surface common legal and informational pages required or expected under local practice (including KVKK-related notices), without replacing legal advice.

**Features**

* Shortcodes for privacy / KVKK notice, privacy policy, cookie policy, cancellation & refund rules, sustainability text, and general sales & service terms
* Optional **page linking**: compose content in the block or classic editor and select those pages in settings; shortcodes render `the_content` when a page is set
* **Cookie notice bar** with accept button (cookie stored client-side)
* **Consent checkbox** shortcode for forms
* **Multilingual-ready settings** (Turkish / English by default) with Polylang and WPML language detection when available

**Important**

This plugin does not provide legal services. Have your texts reviewed by qualified counsel.

= Looking for more? =

A paid Pro edition ("SEM GRUP KVKK Uyumluluk Eklentisi Pro") adds granular cookie consent (accept/reject/manage), script and map/video blocking until consent, Contact Form 7 consent, an encrypted consent log wired into WordPress's privacy tools, and a KVKK data-request form with 30-day SLA tracking. It is a separate plugin (folder `kvkk-uyumluluk-pro`) and is not distributed on WordPress.org. After purchase, SEM GRUP sends you the plugin ZIP and a license key. Upload the ZIP via **Plugins → Add New → Upload Plugin**, activate it, and activate your license on the plugin's own license screen. Your existing settings are kept. You do not need to run both: while Pro is active the free version does not run, and you can deactivate and delete it without losing your settings. See [semgrup.com](https://semgrup.com/temalar-eklentiler/sem-grup-kvkk-uyumluluk-eklentisi-pro-surum/) for details. This plugin remains fully functional on its own without it.

== Installation ==

1. Upload a ZIP whose root folder is named `sem-grup-kvkk-uyumluluk-eklentisi` and contains `kvkk-plugin.php`, `uninstall.php`, `readme.txt`, and the `assets` (CSS/JS only) and `languages` directories, via **Plugins → Add New → Upload Plugin**, or install via FTP/SFTP into `wp-content/plugins/`.
2. Activate the plugin through the **Plugins** screen.
3. Go to **Settings → KVKK Ayarları** (settings page title may appear in Turkish) and enter your texts or choose pages per language.
4. Add shortcodes to the relevant pages (for example `[kvkk_gizlilik]`, `[kvkk_aydinlatma]`).

== Frequently Asked Questions ==

= Does this work on single-language sites? =

Yes. Multilingual features are optional.

= Which multilingual plugins are supported? =

Polylang (`pll_current_language`) and WPML (`ICL_LANGUAGE_CODE` / `wpml_current_language`). Otherwise the plugin falls back to `get_locale()`.

= Are the default texts legally valid? =

No. Defaults are placeholders only. You must supply your own content and obtain professional legal review.

= Is there a paid Pro version? =

Yes. "SEM GRUP KVKK Uyumluluk Eklentisi Pro" is a paid, separate plugin with granular consent, script and map blocking, an encrypted consent log, Contact Form 7 support, and a KVKK data-request workflow. It is not distributed on WordPress.org: after purchase, SEM GRUP sends you the ZIP and a license key. Do not upload it over this plugin; install it as its own plugin and activate the license on its license screen. Your settings carry over. See https://semgrup.com/temalar-eklentiler/sem-grup-kvkk-uyumluluk-eklentisi-pro-surum/ for details.

== Screenshots ==

1. Settings screen with text fields and language selector.
2. Cookie notice bar on the front end.

== Changelog ==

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

= 1.0.7 =
Prevents a fatal error and settings loss when KVKK Pro is installed on the same site.

= 1.0.6 =
Fixes texts being wiped on the first save and replaces the default cookie bar / checkbox texts with KVKK-compliant wording. Please review your cookie bar text after updating.

= 1.0.4 =
Important packaging fix: 1.0.0-1.0.3 releases were missing the assets folder, so the cookie banner had no styling and the accept button did not save consent. Update to restore both.

= 1.0.3 =
WordPress.org compliance update: English readme, text domain alignment, and packaging notes. Please re-save settings once if your admin URL for the settings page changed.
