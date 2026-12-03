<?php
/**
 * Signed "already filled in the form" cookie.
 *
 * Two cookies are set:
 * - wnrcg_unlocked_token: HttpOnly, HMAC-signed "user ID | expiry | mac". Never contains the email.
 * - wnrcg_known: readable by JS, value "1" only, so the front end can skip the form without a round trip.
 *   It carries no personal data and grants nothing on its own; the server always checks the signed token.
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Cookie
 */
class WNRCG_Cookie {

	/**
	 * Signed cookie name.
	 */
	public static function name(): string {
		return WNRCG_COOKIE_NAME;
	}

	/**
	 * Issue cookies for a user ID.
	 *
	 * @param int $user_id User ID.
	 */
	public static function set_for_user( int $user_id ): void {
		$expires = time() + ( DAY_IN_SECONDS * WNRCG_Settings::cookie_days() );
		$token   = self::build_token( $user_id, $expires );

		self::send( self::name(), $token, $expires, true );
		self::send( WNRCG_FLAG_COOKIE_NAME, '1', $expires, false );

		$_COOKIE[ self::name() ] = $token;
	}

	/**
	 * Remove both cookies.
	 */
	public static function clear(): void {
		self::send( self::name(), '', time() - YEAR_IN_SECONDS, true );
		self::send( WNRCG_FLAG_COOKIE_NAME, '', time() - YEAR_IN_SECONDS, false );
		unset( $_COOKIE[ self::name() ] );
	}

	/**
	 * @param string $name     Name.
	 * @param string $value    Value.
	 * @param int    $expires  Expiry timestamp.
	 * @param bool   $httponly HttpOnly flag.
	 */
	private static function send( string $name, string $value, int $expires, bool $httponly ): void {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			$name,
			$value,
			array(
				'expires'  => $expires,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => $httponly,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Build HMAC-signed token.
	 *
	 * @param int $user_id User ID.
	 * @param int $expires Unix timestamp.
	 */
	public static function build_token( int $user_id, int $expires ): string {
		$payload = $user_id . '|' . $expires;
		$mac     = hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) );

		return $payload . '|' . $mac;
	}

	/**
	 * Parse and verify cookie value; return user ID or 0.
	 *
	 * @param string $raw Raw cookie.
	 */
	public static function verify_token( string $raw ): int {
		$parts = explode( '|', $raw, 3 );
		if ( count( $parts ) !== 3 ) {
			return 0;
		}

		$user_id = (int) $parts[0];
		$expires = (int) $parts[1];
		$mac     = $parts[2];

		if ( $user_id < 1 || $expires < time() ) {
			return 0;
		}

		$expected = hash_hmac( 'sha256', $user_id . '|' . $expires, wp_salt( 'auth' ) );
		if ( ! hash_equals( $expected, $mac ) ) {
			return 0;
		}

		if ( ! get_user_by( 'id', $user_id ) ) {
			return 0;
		}

		return $user_id;
	}

	/**
	 * Whether the current request has a valid unlock cookie.
	 */
	public static function is_valid_for_request(): bool {
		return self::current_user_id() > 0;
	}

	/**
	 * User ID from cookie, if valid.
	 */
	public static function current_user_id(): int {
		if ( ! isset( $_COOKIE[ self::name() ] ) || ! is_string( $_COOKIE[ self::name() ] ) ) {
			return 0;
		}

		$raw = sanitize_text_field( wp_unslash( $_COOKIE[ self::name() ] ) );
		if ( $raw === '' ) {
			return 0;
		}

		return self::verify_token( $raw );
	}
}
