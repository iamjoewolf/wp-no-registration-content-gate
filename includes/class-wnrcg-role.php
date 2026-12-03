<?php
/**
 * The no-capability wnrcg_downloader role, login blocking, email suppression,
 * and Ultimate Member isolation.
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Role
 */
class WNRCG_Role {

	/**
	 * Email addresses whose mail is suppressed for the rest of this request (new downloader accounts only).
	 *
	 * @var string[]
	 */
	private static array $suppressed_emails = array();

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'ensure_role' ), 5 );

		// Downloaders cannot log in or reset a password.
		add_filter( 'authenticate', array( __CLASS__, 'block_login' ), 999, 1 );
		add_filter( 'allow_password_reset', array( __CLASS__, 'block_password_reset' ), 10, 2 );

		// No new-user / password emails for downloader accounts.
		add_filter( 'wp_send_new_user_notification_to_user', array( __CLASS__, 'filter_new_user_notification' ), 10, 2 );
		add_filter( 'wp_send_new_user_notification_to_admin', array( __CLASS__, 'filter_new_user_notification' ), 10, 2 );
		add_filter( 'send_password_change_email', array( __CLASS__, 'filter_change_email' ), 10, 2 );
		add_filter( 'send_email_change_email', array( __CLASS__, 'filter_change_email' ), 10, 2 );
		add_filter( 'pre_wp_mail', array( __CLASS__, 'filter_pre_wp_mail' ), 10, 2 );

		// Ultimate Member: keep downloaders out of member directories. Does not change UM settings.
		add_filter( 'um_prepare_user_query_args', array( __CLASS__, 'um_exclude_from_directory' ), 99, 1 );
	}

	/**
	 * Downloader role slug(s).
	 *
	 * @return string[]
	 */
	public static function roles(): array {
		return array( WNRCG_ROLE );
	}

	/**
	 * Visible name of the downloader role.
	 */
	public static function role_label(): string {
		return __( 'Downloader (no access)', 'wp-no-registration-content-gate' );
	}

	/**
	 * Create the role if missing, and keep its display name up to date. No capabilities at all.
	 */
	public static function ensure_role(): void {
		$label = self::role_label();
		if ( ! get_role( WNRCG_ROLE ) ) {
			add_role( WNRCG_ROLE, $label, array() );
			return;
		}

		$wp_roles = wp_roles();
		if ( isset( $wp_roles->roles[ WNRCG_ROLE ] ) && $wp_roles->roles[ WNRCG_ROLE ]['name'] !== $label ) {
			$wp_roles->roles[ WNRCG_ROLE ]['name'] = $label;
			$wp_roles->role_names[ WNRCG_ROLE ]    = $label;
			update_option( $wp_roles->role_key, $wp_roles->roles );
		}
	}

	/**
	 * Whether the user's only role is the plugin downloader role.
	 *
	 * @param WP_User|int $user User.
	 */
	public static function is_downloader_only( $user ): bool {
		$user = $user instanceof WP_User ? $user : get_user_by( 'id', (int) $user );
		if ( ! $user ) {
			return false;
		}
		$roles  = array_values( array_unique( (array) $user->roles ) );
		$plugin = array_values( array_intersect( $roles, self::roles() ) );
		return $roles !== array() && $plugin === $roles;
	}

	/**
	 * Whether the user has the downloader role.
	 *
	 * @param WP_User|int $user User.
	 */
	public static function is_downloader( $user ): bool {
		$user = $user instanceof WP_User ? $user : get_user_by( 'id', (int) $user );
		return $user instanceof WP_User && in_array( WNRCG_ROLE, (array) $user->roles, true );
	}

	/**
	 * @param WP_User|WP_Error|null $user Result so far.
	 * @return WP_User|WP_Error|null
	 */
	public static function block_login( $user ) {
		if ( $user instanceof WP_User && self::is_downloader_only( $user ) ) {
			return new WP_Error( 'wnrcg_no_login', __( 'This account cannot be used to log in.', 'wp-no-registration-content-gate' ) );
		}
		return $user;
	}

	/**
	 * @param bool|WP_Error $allow   Allow.
	 * @param int           $user_id User ID.
	 * @return bool|WP_Error
	 */
	public static function block_password_reset( $allow, $user_id ) {
		if ( self::is_downloader_only( (int) $user_id ) ) {
			return false;
		}
		return $allow;
	}

	/**
	 * @param bool    $send Send.
	 * @param WP_User $user User.
	 */
	public static function filter_new_user_notification( $send, $user ): bool {
		if ( $user instanceof WP_User && self::is_downloader( $user ) ) {
			return false;
		}
		return (bool) $send;
	}

	/**
	 * @param bool                 $send Send.
	 * @param array<string, mixed> $user Old user data.
	 */
	public static function filter_change_email( $send, $user ): bool {
		$id = is_array( $user ) && isset( $user['ID'] ) ? (int) $user['ID'] : 0;
		if ( $id && self::is_downloader_only( $id ) ) {
			return false;
		}
		return (bool) $send;
	}

	/**
	 * Delete a download-only account without any email going to the visitor
	 * (e.g. Ultimate Member's "Your account has been deleted").
	 */
	public static function delete_downloader( WP_User $user ): bool {
		if ( ! self::is_downloader_only( $user ) ) {
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		self::suppress_mail_to( (string) $user->user_email );
		return (bool) wp_delete_user( (int) $user->ID );
	}

	/**
	 * Start suppressing mail to an address for this request (used while creating a downloader).
	 */
	public static function suppress_mail_to( string $email ): void {
		self::$suppressed_emails[] = strtolower( $email );
	}

	/**
	 * Short-circuit any mail addressed only to a just-created downloader (e.g. a third-party welcome email).
	 *
	 * @param null|bool            $return Short-circuit.
	 * @param array<string, mixed> $atts   wp_mail args.
	 * @return null|bool
	 */
	public static function filter_pre_wp_mail( $return, $atts ) {
		if ( $return !== null || empty( self::$suppressed_emails ) || ! is_array( $atts ) ) {
			return $return;
		}
		$to = $atts['to'] ?? array();
		$to = is_array( $to ) ? $to : explode( ',', (string) $to );
		$to = array_filter( array_map( static fn( $t ) => strtolower( trim( (string) preg_replace( '/^.*<([^>]+)>.*$/', '$1', (string) $t ) ) ), $to ) );
		if ( $to && ! array_diff( $to, self::$suppressed_emails ) ) {
			return true; // Pretend sent; nothing is delivered.
		}
		return $return;
	}

	/**
	 * @param array<string, mixed> $args UM directory WP_User_Query args.
	 * @return array<string, mixed>
	 */
	public static function um_exclude_from_directory( $args ): array {
		$args = is_array( $args ) ? $args : array();
		$not  = isset( $args['role__not_in'] ) ? (array) $args['role__not_in'] : array();
		$args['role__not_in'] = array_values( array_unique( array_merge( $not, self::roles() ) ) );
		return $args;
	}
}
