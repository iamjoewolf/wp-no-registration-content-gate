<?php
/**
 * Reference-only log of blocked form submissions. Does not change blocking behaviour.
 * Stores no names, email addresses or form answers.
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Spam_Log
 */
class WNRCG_Spam_Log {

	public const SCHEMA_OPTION = 'wnrcg_schema_version';

	public const SCHEMA_VERSION = 1;

	public const MAX_ROWS = 1000;

	public const UA_MAX = 200;

	public const URL_MAX = 500;

	public const REASON_HONEYPOT    = 'honeypot';
	public const REASON_RATE_LIMIT  = 'rate_limit';
	public const REASON_TURNSTILE   = 'turnstile';
	public const REASON_NONCE       = 'nonce';

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 2 );
		add_action( WNRCG_Retention::CRON_HOOK, array( __CLASS__, 'purge' ), 5 );
	}

	/**
	 * Table name with the site prefix.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'wnrcg_spam_log';
	}

	/**
	 * Known reason slugs.
	 *
	 * @return string[]
	 */
	public static function reasons(): array {
		return array(
			self::REASON_HONEYPOT,
			self::REASON_RATE_LIMIT,
			self::REASON_TURNSTILE,
			self::REASON_NONCE,
		);
	}

	/**
	 * Translated label for a reason slug.
	 */
	public static function reason_label( string $reason ): string {
		$labels = array(
			self::REASON_HONEYPOT   => __( 'Honeypot', 'wp-no-registration-content-gate' ),
			self::REASON_RATE_LIMIT => __( 'Rate limit', 'wp-no-registration-content-gate' ),
			self::REASON_TURNSTILE  => __( 'Turnstile', 'wp-no-registration-content-gate' ),
			self::REASON_NONCE      => __( 'Invalid or missing nonce', 'wp-no-registration-content-gate' ),
		);
		return $labels[ $reason ] ?? $reason;
	}

	/**
	 * Create or update the log table. Safe to call on every request; no-ops when current.
	 */
	public static function maybe_upgrade(): void {
		if ( (int) get_option( self::SCHEMA_OPTION, 0 ) >= self::SCHEMA_VERSION ) {
			return;
		}
		self::install_table();
		update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION, true );
	}

	/**
	 * dbDelta install of the log table.
	 */
	public static function install_table(): void {
		global $wpdb;

		$table   = self::table();
		$collate = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			reason varchar(32) NOT NULL,
			page_url varchar(500) NOT NULL DEFAULT '',
			ip_masked varchar(45) NOT NULL DEFAULT '',
			user_agent varchar(200) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY reason (reason)
		) {$collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		if ( self::table_exists() ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			"CREATE TABLE IF NOT EXISTS {$table} (
				id INTEGER PRIMARY KEY AUTOINCREMENT,
				created_at TEXT NOT NULL,
				reason TEXT NOT NULL,
				page_url TEXT NOT NULL DEFAULT '',
				ip_masked TEXT NOT NULL DEFAULT '',
				user_agent TEXT NOT NULL DEFAULT ''
			)"
		);
	}

	/**
	 * Whether the log table is present.
	 */
	public static function table_exists(): bool {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $found === $table ) {
			return true;
		}
		// SQLite (and some hosts) may not emulate SHOW TABLES reliably.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "SELECT 1 FROM {$table} LIMIT 1" );
		return $wpdb->last_error === '';
	}

	/**
	 * Record a blocked submission. Stores no form answers. No-ops when logging is off.
	 *
	 * @param string               $reason  One of the REASON_* slugs.
	 * @param WP_REST_Request|null $request Current request, if any.
	 */
	public static function record( string $reason, $request = null ): void {
		if ( ! WNRCG_Settings::get( 'spam_log_enabled', true ) ) {
			return;
		}
		if ( ! in_array( $reason, self::reasons(), true ) ) {
			return;
		}
		if ( ! self::table_exists() ) {
			self::maybe_upgrade();
			if ( ! self::table_exists() ) {
				return;
			}
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			self::table(),
			array(
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'reason'     => $reason,
				'page_url'   => self::page_url_from( $request ),
				'ip_masked'  => self::mask_ip( WNRCG_Spam::client_ip() ),
				'user_agent' => self::user_agent(),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);

		self::purge();
	}

	/**
	 * Drop rows older than the retention setting, then keep only the latest MAX_ROWS.
	 */
	public static function purge(): void {
		if ( ! self::table_exists() ) {
			return;
		}

		global $wpdb;
		$table = self::table();
		$days  = max( 1, (int) WNRCG_Settings::get( 'spam_log_days', 30 ) );
		$cut   = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cut ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		if ( $count <= self::MAX_ROWS ) {
			return;
		}

		$drop = $count - self::MAX_ROWS;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ( SELECT id FROM ( SELECT id FROM {$table} ORDER BY created_at ASC, id ASC LIMIT %d ) AS oldrows )", $drop ) );

		// SQLite may not allow the nested alias form; fall back to a two-step delete.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		if ( $count <= self::MAX_ROWS ) {
			return;
		}
		$drop = $count - self::MAX_ROWS;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} ORDER BY created_at ASC, id ASC LIMIT %d", $drop ) );
		if ( $ids ) {
			$in = implode( ',', array_map( 'intval', $ids ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DELETE FROM {$table} WHERE id IN ({$in})" );
		}
	}

	/**
	 * Delete every log row.
	 */
	public static function clear(): void {
		if ( ! self::table_exists() ) {
			return;
		}
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM {$table}" );
	}

	/**
	 * Drop the table (uninstall).
	 */
	public static function drop_table(): void {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		delete_option( self::SCHEMA_OPTION );
	}

	/**
	 * @param array{reason?: string, orderby?: string, order?: string, paged?: int, per_page?: int} $args Query args.
	 * @return array{rows: object[], total: int}
	 */
	public static function query( array $args = array() ): array {
		if ( ! self::table_exists() ) {
			return array( 'rows' => array(), 'total' => 0 );
		}

		global $wpdb;
		$table   = self::table();
		$reason  = isset( $args['reason'] ) ? (string) $args['reason'] : '';
		$orderby = isset( $args['orderby'] ) ? (string) $args['orderby'] : 'created_at';
		$order   = isset( $args['order'] ) && strtoupper( (string) $args['order'] ) === 'ASC' ? 'ASC' : 'DESC';
		$paged   = max( 1, (int) ( $args['paged'] ?? 1 ) );
		$per     = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$allowed = array( 'created_at', 'reason', 'ip_masked' );
		if ( ! in_array( $orderby, $allowed, true ) ) {
			$orderby = 'created_at';
		}

		$where  = '1=1';
		$params = array();
		if ( $reason !== '' && in_array( $reason, self::reasons(), true ) ) {
			$where   .= ' AND reason = %s';
			$params[] = $reason;
		}

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );

		$offset    = ( $paged - 1 ) * $per;
		$order_sql = $orderby . ' ' . $order . ', id ' . $order;
		$list_sql  = "SELECT id, created_at, reason, page_url, ip_masked, user_agent FROM {$table} WHERE {$where} ORDER BY {$order_sql} LIMIT %d OFFSET %d";
		$list_args = array_merge( $params, array( $per, $offset ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_args ) );

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Counts since a UTC datetime, overall and by reason.
	 *
	 * @return array{total: int, by_reason: array<string, int>}
	 */
	public static function counts_since( string $utc_datetime ): array {
		$empty = array( 'total' => 0, 'by_reason' => array() );
		if ( ! self::table_exists() ) {
			return $empty;
		}
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT reason, COUNT(*) AS n FROM {$table} WHERE created_at >= %s GROUP BY reason", $utc_datetime ) );
		$out  = $empty;
		foreach ( (array) $rows as $row ) {
			$n = (int) $row->n;
			$out['by_reason'][ (string) $row->reason ] = $n;
			$out['total']                             += $n;
		}
		return $out;
	}

	/**
	 * UTC start of a site-timezone calendar window covering the last $days days (inclusive of today).
	 */
	public static function window_start_utc( int $days ): string {
		$days = max( 1, $days );
		$tz   = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		$start = ( new DateTimeImmutable( 'today', $tz ) )->modify( '-' . ( $days - 1 ) . ' days' );
		return $start->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Mask an IP: last IPv4 octet set to 0; last 80 bits of IPv6 set to 0.
	 */
	public static function mask_ip( string $ip ): string {
		$ip = trim( $ip );
		if ( $ip === '' ) {
			return '';
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$parts       = explode( '.', $ip );
			$parts[3]    = '0';
			return implode( '.', $parts );
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = inet_pton( $ip );
			if ( $packed === false || strlen( $packed ) !== 16 ) {
				return '';
			}
			$masked = substr( $packed, 0, 6 ) . str_repeat( "\0", 10 );
			$out    = inet_ntop( $masked );
			return $out !== false ? $out : '';
		}
		return '';
	}

	/**
	 * Truncated, sanitised user agent.
	 */
	public static function user_agent(): string {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( strlen( $ua ) > self::UA_MAX ) {
			$ua = substr( $ua, 0, self::UA_MAX );
		}
		return $ua;
	}

	/**
	 * Page or referer URL, sanitised and truncated. Never includes form fields.
	 *
	 * @param WP_REST_Request|null $request Request.
	 */
	public static function page_url_from( $request ): string {
		$url = '';
		if ( $request instanceof WP_REST_Request ) {
			$url = WNRCG_Rest::clean_url( (string) $request->get_param( 'page_url' ) );
		}
		if ( $url === '' && ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$url = WNRCG_Rest::clean_url( sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_REFERER'] ) ) );
		}
		if ( strlen( $url ) > self::URL_MAX ) {
			$url = substr( $url, 0, self::URL_MAX );
		}
		return $url;
	}
}
