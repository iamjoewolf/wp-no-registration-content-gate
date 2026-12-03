<?php
/**
 * Download Gate → Help screen.
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Admin_Help
 */
class WNRCG_Admin_Help {

	public const SLUG = 'wnrcg-help';

	/**
	 * URL of this screen.
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * Render the Help page.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$extensions = implode( ', ', WNRCG_Settings::extensions() );
		$optin      = WNRCG_Settings::optin_class();
		$cookie     = (int) WNRCG_Settings::cookie_days();
		$rate_n     = max( 1, (int) WNRCG_Settings::get( 'rate_limit_count', 5 ) );
		$rate_m     = max( 1, (int) WNRCG_Settings::get( 'rate_limit_minutes', 10 ) );
		$retention  = max( 1, (int) WNRCG_Settings::get( 'retention_months', 24 ) );
		$auto       = (bool) WNRCG_Settings::get( 'auto_purge', false );
		$honeypot   = (bool) WNRCG_Settings::get( 'honeypot', true );
		$link_gate  = (bool) WNRCG_Settings::get( 'link_gate_enabled', true );
		$display    = WNRCG_Settings::display_for();
		$turnstile  = WNRCG_Settings::turnstile_enabled();
		$log_on     = (bool) WNRCG_Settings::get( 'spam_log_enabled', true );
		$log_days   = max( 1, (int) WNRCG_Settings::get( 'spam_log_days', 30 ) );
		$u_style    = WNRCG_Settings::username_style();
		$u_labels   = array(
			WNRCG_Settings::USERNAME_PREFIXED => __( 'Prefixed name (e.g. wnrcg-jane-smith)', 'wp-no-registration-content-gate' ),
			WNRCG_Settings::USERNAME_NUMBERED => __( 'Numbered (e.g. wnrcg-visitor-000123)', 'wp-no-registration-content-gate' ),
			WNRCG_Settings::USERNAME_RANDOM   => __( 'Random (e.g. wnrcg_xxxxxxxxxxxx)', 'wp-no-registration-content-gate' ),
		);
		$u_label    = $u_labels[ $u_style ] ?? $u_labels[ WNRCG_Settings::USERNAME_PREFIXED ];
		$code       = array( 'code' => array() );
		$dash_url   = 'https://dash.cloudflare.com/?to=/:account/turnstile';
		?>
		<div class="wrap wnrcg-admin-wrap wnrcg-help">
			<?php WNRCG_Admin::header( self::SLUG, __( 'Help', 'wp-no-registration-content-gate' ) ); ?>

			<nav class="wnrcg-panel wnrcg-help__toc" aria-label="<?php esc_attr_e( 'On this page', 'wp-no-registration-content-gate' ); ?>">
				<h2><?php esc_html_e( 'On this page', 'wp-no-registration-content-gate' ); ?></h2>
				<ul class="wnrcg-help__toc-list">
					<li><a href="#wnrcg-help-overview"><?php esc_html_e( 'Overview', 'wp-no-registration-content-gate' ); ?></a></li>
					<li><a href="#wnrcg-help-gate"><?php esc_html_e( 'How to gate content', 'wp-no-registration-content-gate' ); ?></a></li>
					<li><a href="#wnrcg-help-shortcodes"><?php esc_html_e( 'Shortcode reference', 'wp-no-registration-content-gate' ); ?></a></li>
					<li><a href="#wnrcg-help-display"><?php esc_html_e( 'Pop-up or separate page', 'wp-no-registration-content-gate' ); ?></a></li>
					<li><a href="#wnrcg-help-spam"><?php esc_html_e( 'Spam protection', 'wp-no-registration-content-gate' ); ?></a></li>
					<li><a href="#wnrcg-help-spam-log"><?php esc_html_e( 'Blocked-attempts log', 'wp-no-registration-content-gate' ); ?></a></li>
					<li><a href="#wnrcg-help-cookies"><?php esc_html_e( 'Cookies and testing', 'wp-no-registration-content-gate' ); ?></a></li>
					<li><a href="#wnrcg-help-cache"><?php esc_html_e( 'Caching', 'wp-no-registration-content-gate' ); ?></a></li>
					<li><a href="#wnrcg-help-data"><?php esc_html_e( 'Visitor data and privacy', 'wp-no-registration-content-gate' ); ?></a></li>
					<li><a href="#wnrcg-help-uninstall"><?php esc_html_e( 'Uninstall', 'wp-no-registration-content-gate' ); ?></a></li>
					<li><a href="#wnrcg-help-trouble"><?php esc_html_e( 'Troubleshooting', 'wp-no-registration-content-gate' ); ?></a></li>
				</ul>
			</nav>

			<div class="wnrcg-panel" id="wnrcg-help-overview">
				<h2><?php esc_html_e( 'Overview', 'wp-no-registration-content-gate' ); ?></h2>
				<p><?php esc_html_e( 'Pages stay open. When someone clicks a gated download, a short “Why we ask” form appears first. After they submit it, the download starts. A cookie remembers them, so later downloads start straight away and are still counted.', 'wp-no-registration-content-gate' ); ?></p>
				<p><?php esc_html_e( 'Visitors are saved as WordPress users with a no-capability wnrcg_downloader role. They cannot log in, and they are not sent new-user or password emails. Their answers, consent and download history are stored in user meta.', 'wp-no-registration-content-gate' ); ?></p>
				<p>
					<?php
					echo wp_kses(
						sprintf(
							/* translators: 1: current display mode, 2: whether site-wide link gating is on */
							__( 'The form currently shows as a <strong>%1$s</strong>. Site-wide gating of matching download links is <strong>%2$s</strong>. You can change both under Settings.', 'wp-no-registration-content-gate' ),
							esc_html( $display === 'page' ? __( 'separate page', 'wp-no-registration-content-gate' ) : __( 'pop-up', 'wp-no-registration-content-gate' ) ),
							esc_html( $link_gate ? __( 'on', 'wp-no-registration-content-gate' ) : __( 'off', 'wp-no-registration-content-gate' ) )
						),
						array( 'strong' => array() )
					);
					?>
				</p>
			</div>

			<div class="wnrcg-panel" id="wnrcg-help-gate">
				<h2><?php esc_html_e( 'How to gate content', 'wp-no-registration-content-gate' ); ?></h2>

				<h3><?php esc_html_e( 'A single link', 'wp-no-registration-content-gate' ); ?></h3>
				<p>
					<?php
					printf(
						/* translators: %s: CSS class name */
						esc_html__( 'Give the link the CSS class %s (in the block editor: select the block → Advanced → Additional CSS class). Putting the class on a Button or File block wrapper also works: any link inside that wrapper is gated, whatever its file type.', 'wp-no-registration-content-gate' ),
						'<code>' . esc_html( $optin ) . '</code>'
					);
					?>
				</p>
				<p>
					<?php
					printf(
						/* translators: %s: extension list */
						esc_html__( 'When “Gate download links” is on (the default), any link on this site whose address ends in one of the configured extensions is also gated automatically. The list is currently: %s. Matching ignores case and ignores query strings and #fragments. Links to other websites, ordinary pages and mailto: links are left alone unless you opt them in with the class or a shortcode.', 'wp-no-registration-content-gate' ),
						'<code>' . esc_html( $extensions ) . '</code>'
					);
					?>
				</p>

				<h3><?php esc_html_e( 'A set of links', 'wp-no-registration-content-gate' ); ?></h3>
				<p><?php echo wp_kses( __( 'Wrap them in <code>[wnrcg_download]…links…[/wnrcg_download]</code>. Every http(s) link inside is gated, including links to other sites. This is the usual approach for a links page.', 'wp-no-registration-content-gate' ), $code ); ?></p>

				<h3><?php esc_html_e( 'Part of a page', 'wp-no-registration-content-gate' ); ?></h3>
				<p><?php echo wp_kses( __( 'Use the <strong>Gated content</strong> block, or the shortcode <code>[wnrcg_gated]…[/wnrcg_gated]</code>. Visitors see a short placeholder and a Continue button instead of the enclosed content, until they have completed the form.', 'wp-no-registration-content-gate' ), array( 'code' => array(), 'strong' => array() ) ); ?></p>

				<h3><?php esc_html_e( 'A whole page', 'wp-no-registration-content-gate' ); ?></h3>
				<p><?php esc_html_e( 'In the editor sidebar, open the Download gate panel and turn on “Gate the whole page” (off by default). The page content is replaced with a placeholder until the form is completed. You can also turn off “Gate download links on this page” from the same panel if this page should not intercept downloads.', 'wp-no-registration-content-gate' ); ?></p>
			</div>

			<div class="wnrcg-panel" id="wnrcg-help-shortcodes">
				<h2><?php esc_html_e( 'Shortcode reference', 'wp-no-registration-content-gate' ); ?></h2>
				<table class="widefat striped wnrcg-help__table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Shortcode or attribute', 'wp-no-registration-content-gate' ); ?></th>
							<th scope="col"><?php esc_html_e( 'What it does', 'wp-no-registration-content-gate' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr>
							<td><code>[wnrcg_download]…[/wnrcg_download]</code></td>
							<td><?php esc_html_e( 'Gates every link inside, whatever its type.', 'wp-no-registration-content-gate' ); ?></td>
						</tr>
						<tr>
							<td><code>[wnrcg_gated]…[/wnrcg_gated]</code></td>
							<td><?php esc_html_e( 'Gates the enclosed content (the same idea as the Gated content block).', 'wp-no-registration-content-gate' ); ?></td>
						</tr>
						<tr>
							<td><code>[wnrcg_form]</code></td>
							<td><?php esc_html_e( 'Prints the form on a page of your own. Create that page, then choose it under Settings → Form page if you want separate-page mode to use your theme’s layout instead of the built-in form page.', 'wp-no-registration-content-gate' ); ?></td>
						</tr>
						<tr>
							<td><code>display="modal"</code> or <code>display="page"</code></td>
							<td><?php echo wp_kses( __( 'Optional override on <code>[wnrcg_download]</code> or <code>[wnrcg_gated]</code> (and on the Gated content block sidebar). Example: <code>[wnrcg_download display="page"]</code>.', 'wp-no-registration-content-gate' ), $code ); ?></td>
						</tr>
						<tr>
							<td><code>data-wnrcg-display="modal"</code> or <code>data-wnrcg-display="page"</code></td>
							<td><?php esc_html_e( 'Optional override on an individual link, or on a wrapper around links.', 'wp-no-registration-content-gate' ); ?></td>
						</tr>
						<tr>
							<td><code>wnrcg-no-gate</code></td>
							<td><?php esc_html_e( 'CSS class for a link or wrapper that should not be gated, even inside a gated group.', 'wp-no-registration-content-gate' ); ?></td>
						</tr>
					</tbody>
				</table>
			</div>

			<div class="wnrcg-panel" id="wnrcg-help-display">
				<h2><?php esc_html_e( 'Pop-up or separate page', 'wp-no-registration-content-gate' ); ?></h2>
				<ul>
					<li><?php esc_html_e( 'The site-wide default is under Settings → Show the form as: Pop-up (modal), which is the default, or Separate page.', 'wp-no-registration-content-gate' ); ?></li>
					<li><?php esc_html_e( 'You can override that per page (Download gate panel → “Show the form as”), per Gated content block, per shortcode, or per link with data-wnrcg-display.', 'wp-no-registration-content-gate' ); ?></li>
					<li><?php echo wp_kses( __( 'Separate-page mode uses a built-in page at <code>/?wnrcg_gate=1</code> and needs no setup. To use your theme’s layout instead, add <code>[wnrcg_form]</code> to a published page and choose it under Settings → Form page.', 'wp-no-registration-content-gate' ), $code ); ?></li>
					<li><?php esc_html_e( 'Separate-page mode only redirects to files on this site. A gated link to another site always uses the pop-up.', 'wp-no-registration-content-gate' ); ?></li>
				</ul>
			</div>

			<div class="wnrcg-panel" id="wnrcg-help-spam">
				<h2><?php esc_html_e( 'Spam protection', 'wp-no-registration-content-gate' ); ?></h2>
				<p><?php esc_html_e( 'Form submissions go to a REST endpoint and must include a valid WordPress REST nonce (wp_rest). The front-end refreshes that nonce if a cached page has gone stale.', 'wp-no-registration-content-gate' ); ?></p>
				<ul>
					<li>
						<?php
						printf(
							/* translators: %s: on or off */
							esc_html__( 'Honeypot: a hidden field that only bots fill in. It is currently %s (on by default).', 'wp-no-registration-content-gate' ),
							esc_html( $honeypot ? __( 'on', 'wp-no-registration-content-gate' ) : __( 'off', 'wp-no-registration-content-gate' ) )
						);
						?>
					</li>
					<li>
						<?php
						printf(
							/* translators: 1: number of submissions, 2: number of minutes */
							esc_html__( 'Rate limit: at most %1$s submissions per IP address every %2$s minutes (the default is 5 per 10 minutes). You can change both numbers under Settings.', 'wp-no-registration-content-gate' ),
							esc_html( (string) $rate_n ),
							esc_html( (string) $rate_m )
						);
						?>
					</li>
					<li><?php esc_html_e( 'Cloudflare Turnstile is optional and is only used when both the site key and the secret key are filled in under Settings. If either key is empty, the widget is not shown and not required.', 'wp-no-registration-content-gate' ); ?></li>
				</ul>
				<p>
					<?php
					printf(
						/* translators: %s: on or off */
						esc_html__( 'Turnstile is currently %s on this site.', 'wp-no-registration-content-gate' ),
						esc_html( $turnstile ? __( 'on', 'wp-no-registration-content-gate' ) : __( 'off', 'wp-no-registration-content-gate' ) )
					);
					?>
				</p>
				<h3><?php esc_html_e( 'Set up Cloudflare Turnstile', 'wp-no-registration-content-gate' ); ?></h3>
				<ol>
					<li>
						<?php
						printf(
							/* translators: %s: Cloudflare Turnstile dashboard URL */
							esc_html__( 'Open the Cloudflare Turnstile dashboard (%s) and sign in, or create a Cloudflare account if you do not have one.', 'wp-no-registration-content-gate' ),
							'<a href="' . esc_url( $dash_url ) . '" target="_blank" rel="noopener noreferrer">dash.cloudflare.com</a>'
						);
						?>
					</li>
					<li><?php esc_html_e( 'Add a Turnstile widget for this website’s hostname and copy the site key and the secret key that Cloudflare gives you.', 'wp-no-registration-content-gate' ); ?></li>
					<li><?php esc_html_e( 'In Download Gate → Settings, paste the site key into “Cloudflare Turnstile site key” and the secret key into “Turnstile secret key”, then save.', 'wp-no-registration-content-gate' ); ?></li>
					<li><?php esc_html_e( 'Test the form in a private window. The Turnstile widget should appear on the form, and a submission should succeed when the widget is completed.', 'wp-no-registration-content-gate' ); ?></li>
				</ol>
			</div>

			<div class="wnrcg-panel" id="wnrcg-help-spam-log">
				<h2><?php esc_html_e( 'Blocked-attempts log', 'wp-no-registration-content-gate' ); ?></h2>
				<p><?php esc_html_e( 'Download Gate → Blocked attempts is a reference log of form submissions that were blocked (honeypot, rate limit, Turnstile, or an invalid or missing nonce). It does not change how the form is protected. The Dashboard shows totals for today, the last 7 days and the last 30 days, broken down by reason.', 'wp-no-registration-content-gate' ); ?></p>
				<p><?php esc_html_e( 'Each row stores the time (UTC, shown in this site’s timezone), the reason, the page or referer URL, a partially masked IP address and a truncated browser string. Names, email addresses and form answers are never stored. IPv4 addresses have the last octet set to 0; IPv6 addresses have the last 80 bits set to 0. Only those masked IP addresses are stored.', 'wp-no-registration-content-gate' ); ?></p>
				<p>
					<?php
					printf(
						/* translators: 1: on or off, 2: number of days */
						esc_html__( 'Logging is currently %1$s (on by default). Rows are kept for %2$s days (default 30), and at most the latest 1,000 rows are kept. Older rows are removed by the same daily cron event as visitor retention. You can turn the log off or change the number of days under Settings, and clear the log from the Blocked attempts screen.', 'wp-no-registration-content-gate' ),
						esc_html( $log_on ? __( 'on', 'wp-no-registration-content-gate' ) : __( 'off', 'wp-no-registration-content-gate' ) ),
						esc_html( (string) $log_days )
					);
					?>
				</p>
				<p><?php esc_html_e( 'If “Delete visitor data on uninstall” is ticked, the blocked-attempts log table is dropped when the plugin is deleted.', 'wp-no-registration-content-gate' ); ?></p>
			</div>

			<div class="wnrcg-panel" id="wnrcg-help-cookies">
				<h2><?php esc_html_e( 'Cookies and testing', 'wp-no-registration-content-gate' ); ?></h2>
				<ul>
					<li><?php esc_html_e( 'wnrcg_unlocked_token: an HttpOnly, SameSite=Lax cookie (Secure on HTTPS). It is an HMAC-signed user ID and expiry. It never contains the email address.', 'wp-no-registration-content-gate' ); ?></li>
					<li><?php esc_html_e( 'wnrcg_known=1: a cookie the browser can read, so the form can be skipped without a server round trip. It holds no personal data and grants nothing on its own.', 'wp-no-registration-content-gate' ); ?></li>
					<li>
						<?php
						printf(
							/* translators: %s: number of days */
							esc_html__( 'Both cookies last for the number of days set under Settings → Remember visitors for (currently %s days, default 365).', 'wp-no-registration-content-gate' ),
							esc_html( (string) $cookie )
						);
						?>
					</li>
				</ul>
				<p><?php esc_html_e( 'Logged-in users (administrators, editors, members and anyone else who is signed in) are never shown the gate. To test the form, use a private or incognito window while logged out.', 'wp-no-registration-content-gate' ); ?></p>
			</div>

			<div class="wnrcg-panel" id="wnrcg-help-cache">
				<h2><?php esc_html_e( 'Caching', 'wp-no-registration-content-gate' ); ?></h2>
				<p><?php esc_html_e( 'Link gating is decided in the browser, so it works with full-page caching. An inline script in the page head intercepts gated clicks even if other scripts are deferred, and the REST nonce refreshes itself if a cached page is old.', 'wp-no-registration-content-gate' ); ?></p>
				<p><?php esc_html_e( 'After you update this plugin, purge the page cache (and any optimisation plugin cache) so visitors receive the new head script and assets. Whole-page and section gates still need those URLs excluded from page caches, because their placeholder is rendered on the server.', 'wp-no-registration-content-gate' ); ?></p>
			</div>

			<div class="wnrcg-panel" id="wnrcg-help-data">
				<h2><?php esc_html_e( 'Visitor data and privacy', 'wp-no-registration-content-gate' ); ?></h2>
				<p><?php esc_html_e( 'Download Gate → Visitors lists everyone who has used the form. You can search by name or email, filter by consent, sort by last download or count, and export the filtered list as CSV. Click a name to see consent and its date, vocation history, intended-use history and the download log.', 'wp-no-registration-content-gate' ); ?></p>
				<p><?php esc_html_e( 'Name and email are always required. The “happy to be contacted” box is always optional and left unticked. A returning visitor with the same email (even if the cookie was cleared) is matched by email; counts go up and new answers are appended. Earlier answers are not overwritten. Existing accounts such as members or editors keep their role, login and password.', 'wp-no-registration-content-gate' ); ?></p>
				<p>
					<?php
					printf(
						/* translators: %s: current username style label */
						esc_html__( 'New visitor accounts get a WordPress username in the style set under Settings → Username style (currently %s). The default is a prefixed form of their name, such as wnrcg-jane-smith. If that username is already taken, -2, -3 and so on are tried until one is free. Accents are transliterated (for example José becomes jose). If the name cannot be turned into a slug, the fallback is wnrcg-visitor, then wnrcg-visitor-2, and so on. Numbered style uses wnrcg-visitor-000123. Random style uses a string such as wnrcg_xxxxxxxxxxxx. The email address is never used in the username or the nicename, so it does not appear in author slugs or similar public URLs. The display name remains the name they typed. Existing usernames are not changed.', 'wp-no-registration-content-gate' ),
						esc_html( $u_label )
					);
					?>
				</p>
				<p>
					<?php
					printf(
						/* translators: 1: number of months, 2: whether auto-purge is on or off */
						esc_html__( 'Retention is currently %1$s months. Automatic daily purge of expired download-only accounts is %2$s (off by default). The Retention screen lets you preview those accounts and purge them by hand, with a confirmation. Accounts that have any other role are never listed or deleted there.', 'wp-no-registration-content-gate' ),
						esc_html( (string) $retention ),
						esc_html( $auto ? __( 'on', 'wp-no-registration-content-gate' ) : __( 'off', 'wp-no-registration-content-gate' ) )
					);
					?>
				</p>
				<p><?php esc_html_e( 'The plugin is registered with WordPress’s personal data exporter and eraser (Tools → Export/Erase Personal Data). The eraser deletes download-only accounts. For other accounts it removes only this plugin’s data. Suggested privacy-policy wording is under Settings and also appears in Settings → Privacy → Policy guide.', 'wp-no-registration-content-gate' ); ?></p>
			</div>

			<div class="wnrcg-panel" id="wnrcg-help-uninstall">
				<h2><?php esc_html_e( 'Uninstall', 'wp-no-registration-content-gate' ); ?></h2>
				<p><?php esc_html_e( 'Deleting the plugin removes its settings, the form field set and its cron events. Visitor accounts and their answers are kept, unless “Delete visitor data on uninstall” was ticked in Settings (off by default). If that box was ticked, download-only accounts are deleted, this plugin’s user meta is removed, gated-page post meta is removed, the blocked-attempts log table is dropped, and the downloader role is removed.', 'wp-no-registration-content-gate' ); ?></p>
			</div>

			<div class="wnrcg-panel" id="wnrcg-help-trouble">
				<h2><?php esc_html_e( 'Troubleshooting', 'wp-no-registration-content-gate' ); ?></h2>
				<ul>
					<li><?php esc_html_e( 'The form never appears while you are signed in. That is expected. Test in a private window, logged out.', 'wp-no-registration-content-gate' ); ?></li>
					<li><?php esc_html_e( 'A click goes through before the page has finished loading, with no pop-up. Purge the page cache after updating the plugin so the early click script in the page head is included. After a full load, the pop-up should appear as usual.', 'wp-no-registration-content-gate' ); ?></li>
					<li><?php esc_html_e( 'A link to another website is not gated. Only same-site files with a matching extension are gated automatically. To gate any other link, add the opt-in class or wrap it in [wnrcg_download].', 'wp-no-registration-content-gate' ); ?></li>
					<li><?php esc_html_e( 'Someone can still open a PDF if they know the direct file address. The plugin does not change file URLs or hide the uploads folder.', 'wp-no-registration-content-gate' ); ?></li>
					<li><?php esc_html_e( 'Separate-page mode sent the visitor to the pop-up instead. That happens when the file is on another website; the separate page only redirects to files on this site.', 'wp-no-registration-content-gate' ); ?></li>
					<li><?php esc_html_e( 'Submissions are rejected as too many. Wait for the rate-limit window to pass, or raise the limit under Settings. The default is 5 submissions per IP every 10 minutes.', 'wp-no-registration-content-gate' ); ?></li>
					<li><?php esc_html_e( 'The Turnstile widget is missing. Both keys must be saved under Settings. If only one key is present, Turnstile stays off.', 'wp-no-registration-content-gate' ); ?></li>
					<li><?php esc_html_e( 'A custom form page is not used. The page must be published, contain [wnrcg_form], and be selected under Settings → Form page.', 'wp-no-registration-content-gate' ); ?></li>
				</ul>
			</div>
		</div>
		<?php
	}
}
