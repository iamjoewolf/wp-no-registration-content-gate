<?php
/**
 * Admin: Blocked attempts list.
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Admin_Spam_Log
 */
class WNRCG_Admin_Spam_Log {

	public const SLUG       = 'wnrcg-blocked';
	public const PER_PAGE   = 20;
	public const CLEAR_HOOK = 'wnrcg_clear_spam_log';

	public static function init(): void {
		add_action( 'admin_post_' . self::CLEAR_HOOK, array( __CLASS__, 'handle_clear' ) );
	}

	/**
	 * @return array{reason: string, orderby: string, order: string, paged: int}
	 */
	private static function filters(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$reason  = isset( $_GET['reason'] ) ? sanitize_key( wp_unslash( (string) $_GET['reason'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( (string) $_GET['orderby'] ) ) : 'created_at';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order   = isset( $_GET['order'] ) ? strtoupper( sanitize_text_field( wp_unslash( (string) $_GET['order'] ) ) ) : 'DESC';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;

		if ( ! in_array( $reason, WNRCG_Spam_Log::reasons(), true ) ) {
			$reason = '';
		}
		if ( ! in_array( $orderby, array( 'created_at', 'reason', 'ip_masked' ), true ) ) {
			$orderby = 'created_at';
		}
		$order = $order === 'ASC' ? 'ASC' : 'DESC';

		return compact( 'reason', 'orderby', 'order', 'paged' );
	}

	/**
	 * Render the Blocked attempts screen.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		WNRCG_Spam_Log::maybe_upgrade();

		$f     = self::filters();
		$query = WNRCG_Spam_Log::query(
			array(
				'reason'   => $f['reason'],
				'orderby'  => $f['orderby'],
				'order'    => $f['order'],
				'paged'    => $f['paged'],
				'per_page' => self::PER_PAGE,
			)
		);
		$rows  = $query['rows'];
		$total = $query['total'];
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$base  = admin_url( 'admin.php?page=' . self::SLUG );
		$keep  = array_filter(
			array(
				'reason'  => $f['reason'],
				'orderby' => $f['orderby'],
				'order'   => strtolower( $f['order'] ),
			)
		);

		$sort_link = static function ( string $col, string $label ) use ( $f, $keep, $base ): string {
			$order = ( $f['orderby'] === $col && $f['order'] === 'DESC' ) ? 'asc' : 'desc';
			$url   = add_query_arg( array_merge( $keep, array( 'orderby' => $col, 'order' => $order, 'paged' => 1 ) ), $base );
			$arrow = $f['orderby'] === $col ? ( $f['order'] === 'DESC' ? ' ↓' : ' ↑' ) : '';
			return '<a href="' . esc_url( $url ) . '">' . esc_html( $label . $arrow ) . '</a>';
		};

		$cleared = isset( $_GET['cleared'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap wnrcg-admin-wrap">
			<?php WNRCG_Admin::header( self::SLUG, __( 'Blocked attempts', 'wp-no-registration-content-gate' ) ); ?>

			<?php if ( $cleared ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'The blocked-attempts log has been cleared.', 'wp-no-registration-content-gate' ); ?></p></div>
			<?php endif; ?>

			<div class="wnrcg-panel">
				<p><?php esc_html_e( 'This is a reference log of form submissions that were blocked. It does not change how the form is protected. Names, email addresses and form answers are never stored. IP addresses are stored only in a partially masked form. Times are stored in UTC and shown in this site’s timezone.', 'wp-no-registration-content-gate' ); ?></p>

				<form method="get" class="wnrcg-filters">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
					<label class="screen-reader-text" for="wnrcg-block-reason"><?php esc_html_e( 'Reason', 'wp-no-registration-content-gate' ); ?></label>
					<select name="reason" id="wnrcg-block-reason">
						<option value=""><?php esc_html_e( 'All reasons', 'wp-no-registration-content-gate' ); ?></option>
						<?php foreach ( WNRCG_Spam_Log::reasons() as $reason ) : ?>
							<option value="<?php echo esc_attr( $reason ); ?>" <?php selected( $f['reason'], $reason ); ?>><?php echo esc_html( WNRCG_Spam_Log::reason_label( $reason ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<input type="hidden" name="orderby" value="<?php echo esc_attr( $f['orderby'] ); ?>" />
					<input type="hidden" name="order" value="<?php echo esc_attr( strtolower( $f['order'] ) ); ?>" />
					<button type="submit" class="button"><?php esc_html_e( 'Filter', 'wp-no-registration-content-gate' ); ?></button>
				</form>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wnrcg-filters" onsubmit="return confirm('<?php echo esc_js( __( 'Clear the whole blocked-attempts log? This cannot be undone.', 'wp-no-registration-content-gate' ) ); ?>');">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::CLEAR_HOOK ); ?>" />
					<?php wp_nonce_field( self::CLEAR_HOOK ); ?>
					<button type="submit" class="button" id="wnrcg-clear-log"><?php esc_html_e( 'Clear log', 'wp-no-registration-content-gate' ); ?></button>
				</form>

				<p class="wnrcg-muted">
					<?php
					/* translators: %s: number of rows */
					printf( esc_html( _n( '%s blocked attempt', '%s blocked attempts', $total, 'wp-no-registration-content-gate' ) ), esc_html( number_format_i18n( $total ) ) );
					?>
				</p>

				<?php if ( ! $rows ) : ?>
					<p><?php esc_html_e( 'No blocked attempts in the log.', 'wp-no-registration-content-gate' ); ?></p>
				<?php else : ?>
					<table class="widefat striped wnrcg-admin-table" id="wnrcg-blocked-table">
						<thead>
							<tr>
								<th scope="col"><?php echo $sort_link( 'created_at', __( 'Time', 'wp-no-registration-content-gate' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
								<th scope="col"><?php echo $sort_link( 'reason', __( 'Reason', 'wp-no-registration-content-gate' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
								<th scope="col"><?php esc_html_e( 'Page', 'wp-no-registration-content-gate' ); ?></th>
								<th scope="col"><?php echo $sort_link( 'ip_masked', __( 'IP (masked)', 'wp-no-registration-content-gate' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
								<th scope="col"><?php esc_html_e( 'Browser', 'wp-no-registration-content-gate' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $row ) : ?>
								<tr>
									<td><?php echo esc_html( self::format_time( (string) $row->created_at ) ); ?></td>
									<td><?php echo esc_html( WNRCG_Spam_Log::reason_label( (string) $row->reason ) ); ?></td>
									<td><?php echo $row->page_url !== '' ? esc_html( (string) $row->page_url ) : '—'; ?></td>
									<td><code><?php echo esc_html( (string) $row->ip_masked ); ?></code></td>
									<td><?php echo $row->user_agent !== '' ? esc_html( (string) $row->user_agent ) : '—'; ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<?php
					if ( $pages > 1 ) {
						echo '<div class="tablenav"><div class="tablenav-pages">';
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg( array_merge( $keep, array( 'paged' => '%#%' ) ), $base ),
									'format'    => '',
									'current'   => $f['paged'],
									'total'     => $pages,
									'prev_text' => '&laquo;',
									'next_text' => '&raquo;',
								)
							) ?: ''
						);
						echo '</div></div>';
					}
					?>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * UTC mysql datetime to a site-timezone display string.
	 */
	public static function format_time( string $utc ): string {
		$ts = strtotime( $utc . ' UTC' );
		if ( ! $ts ) {
			return $utc;
		}
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		return (string) wp_date( $format, $ts );
	}

	/**
	 * Nonce-protected clear action.
	 */
	public static function handle_clear(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'wp-no-registration-content-gate' ) );
		}
		check_admin_referer( self::CLEAR_HOOK );
		WNRCG_Spam_Log::clear();
		wp_safe_redirect( add_query_arg( 'cleared', '1', admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}
}
