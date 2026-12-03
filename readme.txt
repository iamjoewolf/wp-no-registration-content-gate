=== WP No-Registration Content Gate ===
Contributors: YOUR-WORDPRESS-ORG-USERNAME
Tags: download, form, gate, privacy, lead capture
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 2.2.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show a short form before gated downloads. Visitors are stored as no-capability users and are not sent registration emails.

== Description ==

Pages stay open. When someone clicks a gated download (a PDF, a Word file and so on), a short “Why we ask” form appears first. After they submit it, the download starts. A cookie remembers them, so later downloads start straight away and are still counted.

You can gate:

* same-site links whose address ends in a configured extension (default: pdf, doc, docx, odt, rtf, zip, epub)
* any specific link with the CSS class `wnrcg-download`
* a set of links with the `[wnrcg_download]` shortcode
* part of a page with the Gated content block or `[wnrcg_gated]`
* a whole page from the editor’s Download gate panel

The form can appear as a pop-up or on a separate page. Logged-in users are never gated.

Visitors are saved as WordPress users with a no-capability `wnrcg_downloader` role. They cannot log in, and they are not sent new-user or password emails. New accounts get a plugin-prefixed username (for example `wnrcg-jane-smith`, or a numbered or random style if you choose). The email address is never used in the username. Administrators can search, filter and export visitors, set a retention period, and use WordPress’s personal data exporter and eraser.

Spam protection includes a honeypot, a per-IP rate limit, a REST nonce, and optional Cloudflare Turnstile. Blocked submissions can be recorded in a reference log that stores a time, a reason, a page URL, a partially masked IP address and a truncated browser string — never names, email addresses or form answers.

See Download Gate → Help in wp-admin, and the plugin README, for shortcodes, cookies, caching and uninstall behaviour.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or use Plugins → Add New → Upload Plugin.
2. Activate the plugin through the Plugins screen.
3. Go to Download Gate → Settings and review the form text, file extensions and cookie days.
4. Optionally edit labels under Download Gate → Form fields.

== Frequently Asked Questions ==

= Why doesn’t the form appear when I click a download? =

Logged-in users are never gated. Test in a private or incognito window while logged out.

= Can I gate a link to another website? =

Yes, by giving it the `wnrcg-download` class or wrapping it in `[wnrcg_download]`. Only same-site files with a matching extension are gated automatically.

= Does this hide the file itself? =

No. Direct file URLs are not changed. Anyone who already has the address can still open the file.

= What happens if I delete the plugin? =

Settings and the field set are removed. Visitor accounts are kept unless you ticked “Delete visitor data on uninstall” in Settings.

= I am updating from version 2.0.0 =

Install 2.1.0 or 2.2.0 first so existing visitor records are migrated, then update to 2.2.1.

== Changelog ==

= 2.2.3 =

* Added a Username style setting for new visitor accounts (prefixed name by default, e.g. wnrcg-jane-smith; or numbered; or random). Existing usernames are not changed. Email is never used in the username.

= 2.2.2 =

* Added a reference log of blocked form submissions (Dashboard counts and a Blocked attempts screen). Logging does not change how the form is protected.

= 2.2.1 =

* User-facing wording is now generic and suitable for any site.
* Removed a deprecated opt-in CSS class alias and the 2.1.0 legacy data migration. Identifiers use the `wnrcg` prefix only.
* Sites still on 2.0.0 must install 2.1.0 or 2.2.0 first, then 2.2.1.

= 2.2.0 =

* Added the Download Gate → Help screen, plus Help links on Settings and the Plugins screen.

= 2.1.0 =

* Fixed gated clicks that happened before the page finished loading.
* Public identifiers were moved to the `wnrcg` prefix, with a one-time migration.

= 2.0.0 =

* Reworked into a download gate with link-level gating, a pop-up or separate page, visitor accounts, admin screens, privacy tools and optional retention.

== Upgrade Notice ==

= 2.2.1 =

If you are still on 2.0.0, install 2.1.0 or 2.2.0 first so visitor records are migrated, then update to 2.2.1.
