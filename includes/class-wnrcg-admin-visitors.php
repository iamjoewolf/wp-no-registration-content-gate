<?php
/**
 * Visitors list, per-visitor detail, CSV export and retention preview/purge.
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Admin_Visitors
 */
class WNRCG_Admin_Visitors {

	private const PER_PAGE = 20;

	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'maybe_export_csv' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_purge' ) );
	}

	/**
	 * Dashboard numbers.
	 *
	 * @return array{visitors: int, downloads: int, consented: int}
	 */
	public static function stats(): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$visitors  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key = %s", 'wnrcg_download_count' ) );
		$downloads = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(CAST(meta_value AS UNSIGNED)),0) FROM {$wpdb->usermeta} WHERE meta_key = %s", 'wnrcg_download_count' ) );
		$consented = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s", 'wnrcg_consent', '1' ) );
		// phpcs:enable
		return compact( 'visitors', 'downloads', 'consented' );
	}

	/**
	 * Current filters from the query string.
	 *
	 * @return array{s: string, consent: string, orderby: string, order: string, paged: int}
	 */
	private static function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$s       = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '';
		$consent = isset( $_GET['consent'] ) ? sanitize_key( wp_unslash( (string) $_GET['consent'] ) ) : '';
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( (string) $_GET['orderby'] ) ) : 'last_download';
		$order   = isset( $_GET['order'] ) && strtolower( sanitize_key( wp_unslash( (string) $_GET['order'] ) ) ) === 'asc' ? 'ASC' : 'DESC';
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$consent = in_array( $consent, array( 'yes', 'no' ), true ) ? $consent : '';
		$orderby = in_array( $orderby, array( 'last_download', 'count', 'name', 'email' ), true ) ? $orderby : 'last_download';
		return compact( 's', 'consent', 'orderby', 'order', 'paged' );
	}

	/**
	 * Build WP_User_Query args for the filtered list.
	 *
	 * @param array<string, mixed> $f Filters.
	 * @return array<string, mixed>
	 */
	private static function query_args( array $f, int $number, int $paged ): array {
		$meta = array(
			'relation' => 'AND',
			'count'    => array(
				'key'     => 'wnrcg_download_count',
				'compare' => 'EXISTS',
				'type'    => 'NUMERIC',
			),
			'last_set' => array(
				'key'     => 'wnrcg_last_seen',
				'compare' => 'EXISTS',
				'type'    => 'DATETIME',
			),
		);
		if ( $f['consent'] === 'yes' ) {
			$meta[] = array( 'key' => 'wnrcg_consent', 'value' => '1' );
		} elseif ( $f['consent'] === 'no' ) {
			$meta[] = array(
				'relation' => 'OR',
				array( 'key' => 'wnrcg_consent', 'value' => '1', 'compare' => '!=' ),
				array( 'key' => 'wnrcg_consent', 'compare' => 'NOT EXISTS' ),
			);
		}

		$orderby = array(
			'last_download' => array( 'last_set' => $f['order'] ),
			'count'         => array( 'count' => $f['order'] ),
			'name'          => array( 'display_name' => $f['order'] ),
			'email'         => array( 'user_email' => $f['order'] ),
		)[ $f['orderby'] ];

		$args = array(
			'meta_query'  => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'orderby'     => $orderby,
			'number'      => $number,
			'paged'       => $paged,
			'count_total' => true,
		);
		if ( $f['s'] !== '' ) {
			$args['search']         = '*' . $f['s'] . '*';
			$args['search_columns'] = array( 'user_email', 'display_name', 'user_nicename', 'user_login' );
		}
		return $args;
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$user_id = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0;
		if ( $user_id > 0 ) {
			self::render_detail( $user_id );
			return;
		}

		$f     = self::filters();
		$query = new WP_User_Query( self::query_args( $f, self::PER_PAGE, $f['paged'] ) );
		$users = $query->get_results();
		$total = (int) $query->get_total();
		$pages = (int) ceil( $total / self::PER_PAGE );
		$base  = admin_url( 'admin.php?page=wnrcg-visitors' );
		$keep  = array_filter( array( 's' => $f['s'], 'consent' => $f['consent'], 'orderby' => $f['orderby'], 'order' => strtolower( $f['order'] ) ) );

		$export = wp_nonce_url( add_query_arg( array_merge( $keep, array( 'wnrcg_visitors_csv' => '1' ) ), $base ), 'wnrcg_visitors_csv', 'wnrcg_nonce' );

		$sort_link = static function ( string $col, string $label ) use ( $f, $keep, $base ): string {
			$order = ( $f['orderby'] === $col && $f['order'] === 'DESC' ) ? 'asc' : 'desc';
			$url   = add_query_arg( array_merge( $keep, array( 'orderby' => $col, 'order' => $order, 'paged' => 1 ) ), $base );
			$arrow = $f['orderby'] === $col ? ( $f['order'] === 'DESC' ? ' ↓' : ' ↑' ) : '';
			return '<a href="' . esc_url( $url ) . '">' . esc_html( $label . $arrow ) . '</a>';
		};
		?>
		<div class="wrap wnrcg-admin-wrap">
			<?php WNRCG_Admin::header( 'wnrcg-visitors', __( 'Visitors', 'wp-no-registration-content-gate' ) ); ?>

			<div class="wnrcg-panel">
				<form method="get" class="wnrcg-filters">
					<input type="hidden" name="page" value="wnrcg-visitors" />
					<label class="screen-reader-text" for="wnrcg-search"><?php esc_html_e( 'Search name or email', 'wp-no-registration-content-gate' ); ?></label>
					<input type="search" id="wnrcg-search" name="s" value="<?php echo esc_attr( $f['s'] ); ?>" placeholder="<?php esc_attr_e( 'Search name or email', 'wp-no-registration-content-gate' ); ?>" />
					<label class="screen-reader-text" for="wnrcg-consent"><?php esc_html_e( 'Consent', 'wp-no-registration-content-gate' ); ?></label>
					<select name="consent" id="wnrcg-consent">
						<option value=""><?php esc_html_e( 'Any consent', 'wp-no-registration-content-gate' ); ?></option>
						<option value="yes" <?php selected( $f['consent'], 'yes' ); ?>><?php esc_html_e( 'Happy to be contacted', 'wp-no-registration-content-gate' ); ?></option>
						<option value="no" <?php selected( $f['consent'], 'no' ); ?>><?php esc_html_e( 'Not to be contacted', 'wp-no-registration-content-gate' ); ?></option>
					</select>
					<input type="hidden" name="orderby" value="<?php echo esc_attr( $f['orderby'] ); ?>" />
					<input type="hidden" name="order" value="<?php echo esc_attr( strtolower( $f['order'] ) ); ?>" />
					<button type="submit" class="button"><?php esc_html_e( 'Filter', 'wp-no-registration-content-gate' ); ?></button>
					<a class="button button-primary wnrcg-filters__export" href="<?php echo esc_url( $export ); ?>"><?php esc_html_e( 'Export CSV', 'wp-no-registration-content-gate' ); ?></a>
				</form>

				<p class="wnrcg-muted">
					<?php
					/* translators: %s: number of visitors */
					printf( esc_html( _n( '%s visitor', '%s visitors', $total, 'wp-no-registration-content-gate' ) ), esc_html( number_format_i18n( $total ) ) );
					?>
				</p>

				<table class="widefat striped wnrcg-admin-table">
					<thead>
						<tr>
							<th scope="col"><?php echo $sort_link( 'name', __( 'Name', 'wp-no-registration-content-gate' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
							<th scope="col"><?php echo $sort_link( 'email', __( 'Email', 'wp-no-registration-content-gate' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
							<th scope="col"><?php esc_html_e( 'Vocation / role', 'wp-no-registration-content-gate' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Contact', 'wp-no-registration-content-gate' ); ?></th>
							<th scope="col" class="num"><?php echo $sort_link( 'count', __( 'Downloads', 'wp-no-registration-content-gate' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
							<th scope="col"><?php echo $sort_link( 'last_download', __( 'Last download', 'wp-no-registration-content-gate' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( ! $users ) : ?>
							<tr><td colspan="6"><?php esc_html_e( 'No visitors yet.', 'wp-no-registration-content-gate' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $users as $user ) : ?>
							<?php $id = (int) $user->ID; ?>
							<tr>
								<td><strong><a href="<?php echo esc_url( add_query_arg( 'user', $id, $base ) ); ?>"><?php echo esc_html( (string) $user->display_name ); ?></a></strong>
									<?php if ( ! WNRCG_Role::is_downloader_only( $user ) ) : ?>
										<span class="wnrcg-admin-badge wnrcg-admin-badge--muted"><?php esc_html_e( 'Site account', 'wp-no-registration-content-gate' ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( (string) $user->user_email ); ?></td>
								<td><?php echo esc_html( (string) get_user_meta( $id, 'wnrcg_vocation', true ) ); ?></td>
								<td><?php echo self::consent_badge( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
								<td class="num"><?php echo esc_html( number_format_i18n( (int) get_user_meta( $id, 'wnrcg_download_count', true ) ) ); ?></td>
								<td><?php echo esc_html( self::format_date( (string) get_user_meta( $id, 'wnrcg_last_download', true ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<?php if ( $pages > 1 ) : ?>
					<div class="tablenav"><div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							(string) paginate_links(
								array(
									'base'      => add_query_arg( array_merge( $keep, array( 'paged' => '%#%' ) ), $base ),
									'format'    => '',
									'current'   => $f['paged'],
									'total'     => $pages,
									'prev_text' => '&lsaquo;',
									'next_text' => '&rsaquo;',
								)
							)
						);
						?>
					</div></div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	private static function consent_badge( int $user_id ): string {
		return get_user_meta( $user_id, 'wnrcg_consent', true )
			? '<span class="wnrcg-admin-badge wnrcg-admin-badge--yes">' . esc_html__( 'Yes', 'wp-no-registration-content-gate' ) . '</span>'
			: '<span class="wnrcg-admin-badge wnrcg-admin-badge--muted">' . esc_html__( 'No', 'wp-no-registration-content-gate' ) . '</span>';
	}

	/**
	 * Stored dates are UTC mysql; show in the site's timezone.
	 */
	public static function format_date( string $utc ): string {
		if ( $utc === '' ) {
			return '—';
		}
		return get_date_from_gmt( $utc, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
	}

	/**
	 * @param mixed $value Meta.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( $value ): array {
		return is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : array();
	}

	private static function render_detail( int $user_id ): void {
		$user = get_user_by( 'id', $user_id );
		$back = admin_url( 'admin.php?page=wnrcg-visitors' );
		?>
		<div class="wrap wnrcg-admin-wrap">
			<?php WNRCG_Admin::header( 'wnrcg-visitors', $user ? (string) $user->display_name : __( 'Visitor not found', 'wp-no-registration-content-gate' ) ); ?>
			<p><a href="<?php echo esc_url( $back ); ?>">&larr; <?php esc_html_e( 'All visitors', 'wp-no-registration-content-gate' ); ?></a></p>
			<?php
			if ( ! $user ) {
				echo '</div>';
				return;
			}
			$downloads = array_reverse( self::rows( get_user_meta( $user_id, 'wnrcg_downloads', true ) ) );
			$uses      = array_reverse( self::rows( get_user_meta( $user_id, 'wnrcg_intended_uses', true ) ) );
			$vocations = array_reverse( self::rows( get_user_meta( $user_id, 'wnrcg_vocation_history', true ) ) );
			?>
			<div class="wnrcg-detail-grid">
				<div class="wnrcg-panel">
					<h2><?php esc_html_e( 'Profile', 'wp-no-registration-content-gate' ); ?></h2>
					<table class="wnrcg-kv">
						<tr><th><?php esc_html_e( 'Name', 'wp-no-registration-content-gate' ); ?></th><td><?php echo esc_html( (string) $user->display_name ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Email', 'wp-no-registration-content-gate' ); ?></th><td><a href="mailto:<?php echo esc_attr( (string) $user->user_email ); ?>"><?php echo esc_html( (string) $user->user_email ); ?></a></td></tr>
						<tr><th><?php esc_html_e( 'Vocation / role', 'wp-no-registration-content-gate' ); ?></th><td><?php echo esc_html( (string) get_user_meta( $user_id, 'wnrcg_vocation', true ) ?: '—' ); ?></td></tr>
						<?php foreach ( WNRCG_Fields::all() as $field ) : ?>
							<?php if ( (string) $field['storage'] === WNRCG_Fields::STORAGE_META ) : ?>
								<tr><th><?php echo esc_html( (string) $field['label'] ); ?></th><td><?php echo esc_html( WNRCG_Fields::value_for_user( $user_id, $field ) ?: '—' ); ?></td></tr>
							<?php endif; ?>
						<?php endforeach; ?>
						<tr><th><?php esc_html_e( 'Account type', 'wp-no-registration-content-gate' ); ?></th><td><?php echo esc_html( WNRCG_Role::is_downloader_only( $user ) ? __( 'Download only (cannot log in)', 'wp-no-registration-content-gate' ) : implode( ', ', (array) $user->roles ) ); ?></td></tr>
						<tr><th><?php esc_html_e( 'First seen', 'wp-no-registration-content-gate' ); ?></th><td><?php echo esc_html( self::format_date( (string) get_user_meta( $user_id, 'wnrcg_first_seen', true ) ?: (string) $user->user_registered ) ); ?></td></tr>
					</table>
				</div>
				<div class="wnrcg-panel">
					<h2><?php esc_html_e( 'Consent and activity', 'wp-no-registration-content-gate' ); ?></h2>
					<table class="wnrcg-kv">
						<tr><th><?php esc_html_e( 'Happy to be contacted', 'wp-no-registration-content-gate' ); ?></th><td><?php echo self::consent_badge( $user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td></tr>
						<tr><th><?php esc_html_e( 'Consent last changed', 'wp-no-registration-content-gate' ); ?></th><td><?php echo esc_html( self::format_date( (string) get_user_meta( $user_id, 'wnrcg_consent_date', true ) ) ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Consent wording version', 'wp-no-registration-content-gate' ); ?></th><td><code><?php echo esc_html( (string) get_user_meta( $user_id, 'wnrcg_consent_text_version', true ) ?: '—' ); ?></code></td></tr>
						<tr><th><?php esc_html_e( 'Downloads', 'wp-no-registration-content-gate' ); ?></th><td><?php echo esc_html( number_format_i18n( (int) get_user_meta( $user_id, 'wnrcg_download_count', true ) ) ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Last download', 'wp-no-registration-content-gate' ); ?></th><td><?php echo esc_html( self::format_date( (string) get_user_meta( $user_id, 'wnrcg_last_download', true ) ) ); ?></td></tr>
					</table>
				</div>
			</div>

			<div class="wnrcg-panel">
				<h2><?php esc_html_e( 'What they said they would use this for', 'wp-no-registration-content-gate' ); ?></h2>
				<?php self::history_table( $uses, array( 'date' => __( 'Date', 'wp-no-registration-content-gate' ), 'value' => __( 'Answer', 'wp-no-registration-content-gate' ), 'file' => __( 'File', 'wp-no-registration-content-gate' ) ) ); ?>
			</div>
			<div class="wnrcg-panel">
				<h2><?php esc_html_e( 'Vocation history', 'wp-no-registration-content-gate' ); ?></h2>
				<?php self::history_table( $vocations, array( 'date' => __( 'Date', 'wp-no-registration-content-gate' ), 'value' => __( 'Vocation / role', 'wp-no-registration-content-gate' ) ) ); ?>
			</div>
			<div class="wnrcg-panel">
				<h2><?php esc_html_e( 'Download log', 'wp-no-registration-content-gate' ); ?></h2>
				<?php self::history_table( $downloads, array( 'date' => __( 'Date', 'wp-no-registration-content-gate' ), 'file' => __( 'File', 'wp-no-registration-content-gate' ), 'page' => __( 'From page', 'wp-no-registration-content-gate' ), 'use_answer' => __( 'Use given', 'wp-no-registration-content-gate' ) ) ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @param array<string, string>            $cols Column key => label.
	 */
	private static function history_table( array $rows, array $cols ): void {
		if ( ! $rows ) {
			echo '<p class="wnrcg-muted">' . esc_html__( 'Nothing recorded yet.', 'wp-no-registration-content-gate' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped wnrcg-admin-table"><thead><tr>';
		foreach ( $cols as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( array_keys( $cols ) as $key ) {
				$val = (string) ( $row[ $key ] ?? '' );
				if ( $key === 'date' ) {
					$val = self::format_date( $val );
				}
				if ( $key === 'file' && ! empty( $row['url'] ) ) {
					echo '<td><a href="' . esc_url( (string) $row['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $val !== '' ? $val : (string) $row['url'] ) . '</a></td>';
					continue;
				}
				if ( $key === 'page' && $val !== '' ) {
					echo '<td><a href="' . esc_url( $val ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) wp_parse_url( $val, PHP_URL_PATH ) ?: $val ) . '</a></td>';
					continue;
				}
				echo '<td>' . esc_html( $val !== '' ? $val : '—' ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * CSV of the filtered visitors list.
	 */
	public static function maybe_export_csv(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified below.
		if ( ! isset( $_GET['page'], $_GET['wnrcg_visitors_csv'] ) || $_GET['page'] !== 'wnrcg-visitors' ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to export visitors.', 'wp-no-registration-content-gate' ), 403 );
		}
		check_admin_referer( 'wnrcg_visitors_csv', 'wnrcg_nonce' );

		$f     = self::filters();
		$args  = self::query_args( $f, -1, 1 );
		$args['count_total'] = false;
		$users = get_users( $args );

		$custom = array_filter( WNRCG_Fields::all(), static fn( $fld ) => (string) $fld['storage'] === WNRCG_Fields::STORAGE_META && ! empty( $fld['show_in_export'] ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=wnrcg-visitors-' . gmdate( 'Y-m-d' ) . '.csv' );

		$out = fopen( 'php://output', 'w' );
		if ( $out === false ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM for Excel.

		$header = array( 'ID', 'Name', 'Email', 'Vocation', 'Latest intended use', 'Consent', 'Consent date (UTC)', 'Download count', 'Last download (UTC)', 'First seen (UTC)', 'Account type' );
		foreach ( $custom as $fld ) {
			$header[] = (string) $fld['label'];
		}
		fputcsv( $out, $header, ',', '"', '\\' );

		foreach ( $users as $user ) {
			$id   = (int) $user->ID;
			$uses = self::rows( get_user_meta( $id, 'wnrcg_intended_uses', true ) );
			$last = $uses ? (string) ( end( $uses )['value'] ?? '' ) : '';
			$row  = array(
				$id,
				(string) $user->display_name,
				(string) $user->user_email,
				(string) get_user_meta( $id, 'wnrcg_vocation', true ),
				$last,
				get_user_meta( $id, 'wnrcg_consent', true ) ? 'yes' : 'no',
				(string) get_user_meta( $id, 'wnrcg_consent_date', true ),
				(int) get_user_meta( $id, 'wnrcg_download_count', true ),
				(string) get_user_meta( $id, 'wnrcg_last_download', true ),
				(string) get_user_meta( $id, 'wnrcg_first_seen', true ),
				WNRCG_Role::is_downloader_only( $user ) ? 'downloader' : implode( '|', (array) $user->roles ),
			);
			foreach ( $custom as $fld ) {
				$row[] = WNRCG_Fields::value_for_user( $id, $fld );
			}
			fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), $row ), ',', '"', '\\' );
		}
		fclose( $out );
		exit;
	}

	/**
	 * Stop spreadsheet formula injection.
	 *
	 * @param mixed $value Cell.
	 */
	public static function csv_safe( $value ): string {
		$value = (string) $value;
		return ( $value !== '' && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) ? "'" . $value : $value;
	}

	/**
	 * Retention purge (POST with nonce + capability).
	 */
	public static function maybe_purge(): void {
		if ( ! isset( $_POST['wnrcg_purge'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'wp-no-registration-content-gate' ), 403 );
		}
		check_admin_referer( 'wnrcg_purge', 'wnrcg_purge_nonce' );
		if ( empty( $_POST['wnrcg_confirm'] ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wnrcg-retention' ) );
			exit;
		}

		$ids     = isset( $_POST['wnrcg_ids'] ) && is_array( $_POST['wnrcg_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['wnrcg_ids'] ) ) : array();
		$deleted = WNRCG_Retention::purge( $ids );

		wp_safe_redirect( add_query_arg( 'purged', $deleted, admin_url( 'admin.php?page=wnrcg-retention' ) ) );
		exit;
	}

	public static function render_retention(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$candidates = WNRCG_Retention::candidates( 500 );
		$months     = (int) WNRCG_Settings::get( 'retention_months', 24 );
		?>
		<div class="wrap wnrcg-admin-wrap">
			<?php WNRCG_Admin::header( 'wnrcg-retention', __( 'Retention', 'wp-no-registration-content-gate' ) ); ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<?php if ( isset( $_GET['purged'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					/* translators: %d: number of accounts deleted */
					printf( esc_html__( '%d visitor accounts deleted.', 'wp-no-registration-content-gate' ), absint( $_GET['purged'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					?>
				</p></div>
			<?php endif; ?>

			<div class="wnrcg-panel">
				<p>
					<?php
					/* translators: %d: months */
					printf( esc_html__( 'Download-only accounts with no download in the last %d months. Accounts with any other role (members, editors, administrators) are never listed or deleted.', 'wp-no-registration-content-gate' ), (int) $months );
					?>
				</p>
				<p class="wnrcg-muted">
					<?php
					echo esc_html(
						WNRCG_Settings::get( 'auto_purge', false )
							? __( 'Automatic purge is ON: these accounts will also be deleted by the daily job.', 'wp-no-registration-content-gate' )
							: __( 'Automatic purge is off: nothing is deleted unless you confirm below.', 'wp-no-registration-content-gate' )
					);
					?>
				</p>

				<?php if ( ! $candidates ) : ?>
					<p><strong><?php esc_html_e( 'No accounts are past the retention period.', 'wp-no-registration-content-gate' ); ?></strong></p>
				<?php else : ?>
					<form method="post">
						<?php wp_nonce_field( 'wnrcg_purge', 'wnrcg_purge_nonce' ); ?>
						<table class="widefat striped wnrcg-admin-table">
							<thead><tr>
								<th scope="col"><?php esc_html_e( 'Name', 'wp-no-registration-content-gate' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Email', 'wp-no-registration-content-gate' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Last activity', 'wp-no-registration-content-gate' ); ?></th>
								<th scope="col" class="num"><?php esc_html_e( 'Downloads', 'wp-no-registration-content-gate' ); ?></th>
							</tr></thead>
							<tbody>
								<?php foreach ( $candidates as $user ) : ?>
									<tr>
										<td><?php echo esc_html( (string) $user->display_name ); ?><input type="hidden" name="wnrcg_ids[]" value="<?php echo esc_attr( (string) $user->ID ); ?>" /></td>
										<td><?php echo esc_html( (string) $user->user_email ); ?></td>
										<td><?php echo esc_html( self::format_date( WNRCG_Retention::last_activity( $user ) ) ); ?></td>
										<td class="num"><?php echo esc_html( (string) (int) get_user_meta( (int) $user->ID, 'wnrcg_download_count', true ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<p>
							<label><input type="checkbox" name="wnrcg_confirm" value="1" required /> <?php esc_html_e( 'I understand these accounts and their answers will be permanently deleted.', 'wp-no-registration-content-gate' ); ?></label>
						</p>
						<p><button type="submit" name="wnrcg_purge" value="1" class="button button-primary wnrcg-button-danger">
							<?php
							/* translators: %d: count */
							printf( esc_html__( 'Delete %d accounts', 'wp-no-registration-content-gate' ), count( $candidates ) );
							?>
						</button></p>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
