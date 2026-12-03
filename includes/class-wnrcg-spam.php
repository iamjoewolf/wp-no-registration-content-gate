<?php
/**
 * Honeypot, per-IP rate limit and optional Cloudflare Turnstile.
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Spam
 */
class WNRCG_Spam {

	/**
	 * Honeypot input name. Looks tempting to bots, hidden from humans.
	 */
	public const HONEYPOT_FIELD = 'wnrcg_website';

	/**
	 * Client IP (REMOTE_ADDR only; proxies can be handled with the wnrcg_client_ip filter).
	 */
	public static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		return (string) apply_filters( 'wnrcg_client_ip', $ip );
	}

	/**
	 * @param array<string, mixed> $params Request params.
	 */
	public static function honeypot_tripped( array $params ): bool {
		if ( ! WNRCG_Settings::get( 'honeypot', true ) ) {
			return false;
		}
		return isset( $params[ self::HONEYPOT_FIELD ] ) && trim( (string) $params[ self::HONEYPOT_FIELD ] ) !== '';
	}

	/**
	 * Count an attempt for this IP and bucket; true if over the limit.
	 *
	 * @param string $bucket  submit|track.
	 * @param int    $limit   Max attempts.
	 * @param int    $minutes Window.
	 */
	public static function rate_limited( string $bucket, int $limit, int $minutes ): bool {
		$key  = 'wnrcg_rl_' . $bucket . '_' . substr( hash_hmac( 'sha256', self::client_ip(), wp_salt( 'nonce' ) ), 0, 20 );
		$data = get_transient( $key );
		$now  = time();

		if ( ! is_array( $data ) || ( (int) ( $data['start'] ?? 0 ) + $minutes * MINUTE_IN_SECONDS ) < $now ) {
			$data = array( 'start' => $now, 'count' => 0 );
		}

		++$data['count'];
		set_transient( $key, $data, $minutes * MINUTE_IN_SECONDS );

		return $data['count'] > $limit;
	}

	/**
	 * Submit-form rate limit from settings.
	 */
	public static function submit_rate_limited(): bool {
		return self::rate_limited(
			'submit',
			max( 1, (int) WNRCG_Settings::get( 'rate_limit_count', 5 ) ),
			max( 1, (int) WNRCG_Settings::get( 'rate_limit_minutes', 10 ) )
		);
	}

	/**
	 * Verify a Turnstile token. Returns true when Turnstile is not configured (skipped).
	 */
	public static function turnstile_ok( string $token ): bool {
		if ( ! WNRCG_Settings::turnstile_enabled() ) {
			return true;
		}
		if ( $token === '' ) {
			return false;
		}

		$response = wp_remote_post(
			'https://challenges.cloudflare.com/turnstile/v0/siteverify',
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => (string) WNRCG_Settings::get( 'turnstile_secret_key', '' ),
					'response' => $token,
					'remoteip' => self::client_ip(),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return is_array( $body ) && ! empty( $body['success'] );
	}
}
