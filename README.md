# WP No-Registration Content Gate (Download Gate)

A WordPress plugin that leaves your pages open and shows a short “Why we ask” form when someone clicks a gated download (PDF, Word file and so on). After they submit it, the download starts. A cookie remembers them, so later downloads start straight away and are still counted.

Visitors are saved as WordPress users with a **no-capability `wnrcg_downloader` role**. They cannot log in, and they get **no new-user or password emails**. Their answers, consent and downloads are kept in user meta (`wnrcg_*`).

* Version: 2.2.3
* Requires: WordPress 6.5+ (built and tested on 7.1.5), PHP 8.1+ (tested on 8.4)
* Licence: GPL-2.0-or-later

## Install

1. Plugins → Add New → Upload Plugin → choose `wp-no-registration-content-gate-2.2.3.zip` → Install → Activate.
2. Go to **Download Gate → Settings** and check the form text, file extensions and cookie days.
3. Go to **Download Gate → Form fields** to edit the field labels if you need to.
4. Read **Download Gate → Help** for a short guide, or open Help from the plugin’s row on the Plugins screen.

Activating the plugin creates the `wnrcg_downloader` role and a daily retention cron event. It changes no other settings.

If you are still on 2.0.0, install 2.1.0 or 2.2.0 first so existing visitor records are migrated, then update to 2.2.1. From 2.2.1 the plugin uses only the `wnrcg` prefix.

## How gating works

| What you want to gate | How |
|---|---|
| Download links site-wide (default) | Any link **on this site** whose address ends in one of the configured extensions (default `pdf, doc, docx, odt, rtf, zip, epub`). Matching ignores case and ignores `?query` and `#fragment`. Other links (external sites, normal pages, `mailto:`) are left alone. |
| One specific link, whatever its type | Give it the CSS class `wnrcg-download` (block editor: Advanced → Additional CSS class). Putting the class on a Button/File block wrapper also works. |
| A set of links | `[wnrcg_download]…links…[/wnrcg_download]`. Every link inside is gated. |
| Part of a page | **Gated content** block, or `[wnrcg_gated]…[/wnrcg_gated]`. |
| A whole page | Editor sidebar → **Download gate** → “Gate the whole page” (off by default). |
| Switch link gating off for one page | Editor sidebar → **Download gate** → turn off “Gate download links on this page”. |

### Pop-up or separate page

* The site-wide default is under **Settings → Show the form as**: *Pop-up (modal)* (the default) or *Separate page*.
* You can override it per page (Download gate panel → “Show the form as”), per Gated content block (block sidebar), per shortcode (`[wnrcg_download display="page"]`, `[wnrcg_gated display="modal"]`), or per link (`data-wnrcg-display="page"`).
* Separate-page mode uses a built-in page at `/?wnrcg_gate=1…` and needs no setup. To use your theme’s layout instead, create a page containing `[wnrcg_form]` and choose it under **Settings → Form page**.
* Separate-page mode only redirects to files on this site. A gated link to another site always uses the pop-up.

Logged-in users (admins, editors, members) are never gated. Test in a private window.

## Admin screens (Download Gate menu, administrators only)

* **Dashboard**: counts and a short how-to.
* **Visitors**: search by name or email, filter by consent, sort by last download or count, pagination, and **Export CSV** of the filtered list. Click a name to see the full profile: consent and date, vocation history, intended-use history and download log.
* **Form fields**: labels, help text and order. You can add custom questions. Name and email are always required. The consent box is always optional and unticked.
* **Settings**: form text (“Why we ask” intro, editable), links and display, cookie days (default 365), username style for new visitor accounts (prefixed name by default, or numbered, or random), spam protection (honeypot on, rate limit 5 per 10 minutes, optional Cloudflare Turnstile), retention months (default 24), automatic purge (default off), privacy text, and “delete data on uninstall” (default **off**).
* **Retention**: preview of download-only accounts with no recent activity for N months, then a confirmed purge. Accounts with any other role are never listed or deleted.
* **Gated pages**: pages using the whole-page gate.
* **Blocked attempts**: a reference log of form submissions that were blocked (honeypot, rate limit, Turnstile, or an invalid nonce). Times, reasons, page URLs, partially masked IP addresses and truncated browser strings are stored; names, email addresses and form answers are not. The Dashboard shows counts for today, 7 days and 30 days by reason. Logging is on by default; rows older than 30 days (configurable) are removed, and at most 1,000 rows are kept.
* **Help**: how to gate links and pages, shortcodes, cookies, spam protection (including Turnstile setup), the blocked-attempts log, visitor data and username styles, uninstall and troubleshooting. There is also a Help link on the Settings screen and in the plugin’s row on the Plugins screen.

## Data stored (user meta)

`wnrcg_vocation`, `wnrcg_vocation_history`, `wnrcg_consent` (1/0), `wnrcg_consent_date`, `wnrcg_consent_text_version`, `wnrcg_download_count`, `wnrcg_last_download`, `wnrcg_downloads` (list of `{url, file, page, date, use_answer}`, last 500 kept), `wnrcg_intended_uses` (append-only list of `{value, date, file, page}`), `wnrcg_first_seen`, `wnrcg_last_seen`, `wnrcg_last_submitted_name`, `wnrcg_page_unlocks`, and `wnrcg_field_{id}` for custom questions. All dates are UTC.

A returning visitor (same email, cookie cleared) is matched by email. Their counts go up and new answers are appended. Earlier answers are never overwritten. Existing accounts (members, editors) keep their role, login and password.

New visitor accounts get a WordPress username in one of three styles (Settings → Username style). The default is a prefixed form of their name, such as `wnrcg-jane-smith`. If that username is already taken, `-2`, `-3` and so on are tried until one is free. Accents are transliterated (for example José becomes jose). If the name cannot be turned into a slug, the fallback is `wnrcg-visitor`, then `wnrcg-visitor-2`, and so on. Numbered style uses `wnrcg-visitor-000123`. Random style uses a string such as `wnrcg_xxxxxxxxxxxx`. The email address is never used in the username or the nicename. The display name remains the name they typed. Existing usernames are not changed.

A small inline script in `wp_head` (not deferred) stops gated links being followed if someone clicks before `gate.js` has loaded. The click is queued and the pop-up opens once the main script is ready (or the download is replayed if the visitor already has the `wnrcg_known` cookie). Links inside the shortcode, and matching download links in content, are also marked with `data-wnrcg-gated="1"`.

## Cookies

* `wnrcg_unlocked_token`: HttpOnly, SameSite=Lax, Secure on HTTPS. HMAC-signed `user ID | expiry`. It never contains the email.
* `wnrcg_known=1`: readable by JavaScript so the form can be skipped without a server round trip. It holds no personal data and grants nothing on its own.

## Security and privacy

* REST endpoints only (`/wp-json/wnrcg/v1/submit`, `/track`, `/nonce`). Each write needs a `wp_rest` nonce.
* Spam protection: honeypot, per-IP rate limit, and optional Turnstile, which is skipped when no keys are set. Blocked submissions can be recorded in a reference log (on by default) that stores a partially masked IP address, never names or form answers.
* Inputs are sanitised and output is escaped. Admin screens and CSV export check `manage_options` and a nonce. CSV cells are protected against formula injection.
* Registered with WordPress’s personal data **exporter** and **eraser** (Tools → Export/Erase Personal Data). The eraser deletes download-only accounts. For other accounts it removes only this plugin’s data.
* File URLs are not changed. A direct file link still works if someone guesses it.

## Ultimate Member

The plugin changes no UM settings, forms or redirects. Downloader accounts:

* are created directly, not through UM registration
* are blocked from logging in (this also covers the UM login form, which uses `wp_signon`)
* are excluded from UM member directories (`um_prepare_user_query_args`)
* get UM’s own per-user “hide in members” flag

## Uninstall

Deleting the plugin removes its options, the field set and the cron event. **Visitor accounts and their meta are kept** unless “Delete visitor data on uninstall” was ticked. If it was, download-only accounts are deleted, `wnrcg_*` meta is removed from every user, `_wnrcg_*` post meta is removed, the blocked-attempts log table is dropped, and the `wnrcg_downloader` role is removed.

## Caching

Link gating works with full-page caching: the form is decided in the browser, and the nonce refreshes itself if a cached page is old. After you update the plugin, purge the page cache so visitors receive the new head script and assets. Whole-page and section gates still need those URLs excluded from page caches.

## Filters and actions

`wnrcg_bypass_gate`, `wnrcg_link_gate_active`, `wnrcg_allowed_download_hosts`, `wnrcg_client_ip`, `wnrcg_update_display_name`, `wnrcg_protected_post_types`; actions `wnrcg_downloader_created`, `wnrcg_download_recorded`, `wnrcg_unlocked`.

## Licence

GPL-2.0-or-later. See [LICENSE](LICENSE).
