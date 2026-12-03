# Changelog

## 2.2.3 – 2026-12-03

* **New:** Settings → Username style for new visitor accounts (existing usernames are not changed). The WordPress login is never based on the email address, and the display name remains the name the visitor entered.
  * **Prefixed name** (default): `wnrcg-jane-smith`. Accents are transliterated. If that login is taken, `-2`, `-3` and so on are tried until one is free. If the name is empty or cannot be turned into a slug, the fallback is `wnrcg-visitor`, then `wnrcg-visitor-2`, and so on.
  * **Numbered:** `wnrcg-visitor-000123`, from a collision-safe sequential counter.
  * **Random:** the previous style, `wnrcg_xxxxxxxxxxxx`.


## 2.2.2 – 2026-12-02

* **New:** a reference-only log of blocked form submissions (honeypot, rate limit, Turnstile, or an invalid or missing nonce). Each row stores the time (UTC, shown in the site timezone), the reason, the page or referer URL, a partially masked IP address, and a truncated browser string. Names, email addresses and form answers are not stored.
* **New:** Download Gate → Blocked attempts (filter by reason, sort by time, pagination, and a nonce-protected Clear log action). The Dashboard shows blocked counts for today, 7 days and 30 days, broken down by reason.
* **New:** Settings to turn the log on or off (on by default) and to keep rows for a chosen number of days (default 30). The latest 1,000 rows are kept. Older rows are removed by the existing daily cron event. The table is created with a versioned schema upgrade on `init` (no reactivation needed) and is dropped on uninstall if “Delete visitor data on uninstall” is ticked.


## 2.2.1 – 2026-12-02

* **Changed:** all user-facing wording is now generic (default form heading “Download this file”; no site-specific names or examples).
* **Removed:** the deprecated opt-in CSS class alias and the 2.1.0 legacy role/meta migration from the previous prefix. The plugin now uses only `wnrcg` identifiers. Retention, privacy, uninstall and Ultimate Member exclusion look at the `wnrcg_downloader` role and `wnrcg_*` meta only.
* Sites still on 2.0.0 must install 2.1.0 or 2.2.0 first so existing visitor accounts are migrated, then update to 2.2.1.


## 2.2.0 – 2026-12-02

* **New:** Download Gate → Help, a translatable admin screen covering how the plugin works, how to gate a link, a set of links, part of a page or a whole page, shortcodes and display overrides, pop-up versus separate-page mode, spam protection (honeypot, REST nonce, rate limit, Cloudflare Turnstile setup), cookies and private-window testing, cache purging after updates, visitor data, consent, CSV export, retention, privacy export/erase, uninstall, and troubleshooting. A Help link is also added to Settings and to the plugin’s row on the Plugins screen.


## 2.1.0 – 2026-12-02

* **Fixed:** clicking a gated link before the page finished loading (for example a link inside `[wnrcg_download]` on a slow or cached page) went straight through with no pop-up. An inline, non-deferred capture-phase listener in `wp_head` now intercepts those clicks, queues them, and hands them to `gate.js` when it is ready. Links inside the shortcode and matching content links are marked with `data-wnrcg-gated="1"`.
* **Changed:** public names now use the `wnrcg` prefix consistently. A versioned, idempotent migration runs on plugin update without reactivation (batches of 80 users) and moves existing visitors over.
  * CSS class `pftw-download` → `wnrcg-download` (`pftw-download` kept as a deprecated alias)
  * Role `pftw_downloader` → `wnrcg_downloader`
  * User meta `pftw_*` → `wnrcg_*` (including `pftw_field_{id}` → `wnrcg_field_{id}`)
  * Default opt-in class setting `pftw-download` → `wnrcg-download`
  * New-user login prefix `pftw_` → `wnrcg_` (existing logins are not renamed)
  * Visitors CSV filename `pftw-visitors-…` → `wnrcg-visitors-…`
* Retention, privacy export/erase, uninstall and Ultimate Member directory exclusion recognise both the current and the legacy role/meta until (and after) migration has finished.


## 2.0.0 – 2026-12-02

Reworked into a download gate.

* **New: link-level gating (default).** Download links matching a configurable extension list, links with the `pftw-download` class, and links inside `[wnrcg_download]` show the form before the download starts. Pages stay open.
* **New: display mode.** Pop-up (accessible modal with focus trap, Esc, focus return, mobile layout) or a separate form page that then starts the download. There is a site-wide default with overrides per page, block, shortcode and link.
* **New:** “Why we ask” intro text (editable) and default fields: name, email, vocation/role, intended use, and an unticked consent box.
* **New:** visitors are stored with a no-capability `pftw_downloader` role and a random username. Login and password reset are blocked, and new-user and password emails are suppressed.
* **New:** `pftw_*` meta covering consent with date and wording version, download count, last download, download log, and vocation and intended-use history (append-only).
* **New:** a REST API (submit, track and nonce endpoints) replaces the admin-post handler. Repeat downloads by cookie are recorded.
* **New:** honeypot, per-IP rate limit, and optional Cloudflare Turnstile.
* **New:** admin screens in a card layout: Dashboard, Visitors (search, filter, sort, pagination, CSV), visitor detail, Settings, Retention (preview and confirmed purge), and Gated pages.
* **New:** WordPress personal data exporter and eraser, a retention setting (24 months) with an optional daily purge (off by default), and privacy-policy text.
* **New:** `uninstall.php` keeps visitor data unless “delete data on uninstall” is on.
* **New:** Ultimate Member isolation (excluded from directories, “hide in members” flag, no UM settings changed).
* **Changed:** whole-page and section gates (from 1.0) are kept but are off by default. They now show a “Continue” button that opens the same form (pop-up or separate page).
* **Fixed:** the block editor scripts declare their dependencies. The document panel no longer conflicts with the classic meta box. Saving form fields no longer clears the email label or the required flags.

## 1.0.0

* Initial page/section content gate (unreleased).
