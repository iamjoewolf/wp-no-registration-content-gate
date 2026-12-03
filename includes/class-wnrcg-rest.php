<?php
/**
 * REST endpoints: submit the form, track a repeat download, refresh a nonce.
 *
 * Every write endpoint requires a wp_rest nonce (X-WP-Nonce header or _wpnonce param).
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Rest
 */
class WNRCG_Rest {

	public const NAMESPACE = 'wnrcg/v1';

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/submit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'submit' ),
				'permission_callback' => array( __CLASS__, 'check_nonce_submit' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/track',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'track' ),
				'permission_callback' => array( __CLASS__, 'check_nonce' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/nonce',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'nonce' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Nonce check for logged-out visitors (core only checks X-WP-Nonce for logged-in cookie auth).
	 *
	 * @return true|WP_Error
	 */
	public static function check_nonce( WP_REST_Request $request ) {
		$nonce = (string) $request->get_header( 'X-WP-Nonce' );
		if ( $nonce === '' ) {
			$nonce = (string) $request->get_param( '_wpnonce' );
		}
		if ( $nonce === '' || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'wnrcg_bad_nonce', __( 'Your session has expired. Please try again.', 'wp-no-registration-content-gate' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Nonce check for /submit, logging a failure without changing the response.
	 *
	 * @return true|WP_Error
	 */
	public static function check_nonce_submit( WP_REST_Request $request ) {
		$result = self::check_nonce( $request );
		if ( is_wp_error( $result ) ) {
			WNRCG_Spam_Log::record( WNRCG_Spam_Log::REASON_NONCE, $request );
		}
		return $result;
	}

	public static function nonce(): WP_REST_Response {
		$response = new WP_REST_Response( array( 'nonce' => wp_create_nonce( 'wp_rest' ) ) );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * Build a sanitised download context from request params.
	 *
	 * @return array{url: string, file: string, page: string}
	 */
	public static function context_from( WP_REST_Request $request ): array {
		$url  = self::clean_url( (string) $request->get_param( 'file_url' ) );
		$page = self::clean_url( (string) $request->get_param( 'page_url' ) );
		if ( $page !== '' && ! self::is_local_url( $page ) ) {
			$page = '';
		}
		$path = $url !== '' ? (string) wp_parse_url( $url, PHP_URL_PATH ) : '';
		return array(
			'url'  => $url,
			'file' => $path !== '' ? sanitize_file_name( rawurldecode( wp_basename( $path ) ) ) : '',
			'page' => $page,
		);
	}

	/**
	 * http(s) URL or ''.
	 */
	public static function clean_url( string $url ): string {
		$url = esc_url_raw( trim( $url ), array( 'http', 'https' ) );
		return strlen( $url ) > 2000 ? '' : $url;
	}

	/**
	 * Same host as the site (or an allowed extra host).
	 */
	public static function is_local_url( string $url ): bool {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( $host === '' ) {
			return false;
		}
		$allowed = array(
			strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
			strtolower( (string) wp_parse_url( site_url(), PHP_URL_HOST ) ),
		);
		$uploads = wp_get_upload_dir();
		if ( ! empty( $uploads['baseurl'] ) ) {
			$allowed[] = strtolower( (string) wp_parse_url( $uploads['baseurl'], PHP_URL_HOST ) );
		}
		/**
		 * Extra hosts that may serve gated downloads (used for the page-mode redirect).
		 *
		 * @param string[] $allowed Hosts.
		 */
		$allowed = (array) apply_filters( 'wnrcg_allowed_download_hosts', array_filter( $allowed ) );
		return in_array( $host, array_map( 'strtolower', $allowed ), true );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function submit( WP_REST_Request $request ) {
		$params = $request->get_params();

		if ( WNRCG_Spam::honeypot_tripped( $params ) ) {
			WNRCG_Spam_Log::record( WNRCG_Spam_Log::REASON_HONEYPOT, $request );
			return new WP_Error( 'wnrcg_spam', __( 'Your submission could not be accepted.', 'wp-no-registration-content-gate' ), array( 'status' => 400 ) );
		}

		if ( WNRCG_Spam::submit_rate_limited() ) {
			WNRCG_Spam_Log::record( WNRCG_Spam_Log::REASON_RATE_LIMIT, $request );
			return new WP_Error( 'wnrcg_rate_limited', __( 'Too many attempts. Please wait a few minutes and try again.', 'wp-no-registration-content-gate' ), array( 'status' => 429 ) );
		}

		if ( ! WNRCG_Spam::turnstile_ok( (string) ( $params['cf-turnstile-response'] ?? '' ) ) ) {
			WNRCG_Spam_Log::record( WNRCG_Spam_Log::REASON_TURNSTILE, $request );
			return new WP_Error( 'wnrcg_turnstile', __( 'Please complete the security check.', 'wp-no-registration-content-gate' ), array( 'status' => 400 ) );
		}

		$values = WNRCG_Fields::parse_submission( $params );
		$errors = WNRCG_Fields::validate( $values );
		if ( $errors ) {
			return new WP_Error(
				'wnrcg_invalid',
				__( 'Please check the form.', 'wp-no-registration-content-gate' ),
				array(
					'status' => 400,
					'errors' => $errors,
				)
			);
		}

		$context = self::context_from( $request );
		$post_id = absint( $request->get_param( 'post_id' ) );

		// A page/section unlock must target a real gate; a download must carry a file URL.
		if ( $context['url'] === '' ) {
			if ( $post_id < 1 || ! WNRCG_Content_Gate::post_has_any_gate( $post_id ) ) {
				return new WP_Error( 'wnrcg_no_target', __( 'Something went wrong. Please try again.', 'wp-no-registration-content-gate' ), array( 'status' => 400 ) );
			}
			if ( $context['page'] === '' ) {
				$context['page'] = (string) get_permalink( $post_id );
			}
		}

		$user_id = WNRCG_User_Service::upsert_from_submission( $values, $context );
		if ( is_wp_error( $user_id ) ) {
			$user_id->add_data( array( 'status' => 400 ) );
			return $user_id;
		}

		WNRCG_Cookie::set_for_user( (int) $user_id );

		do_action( 'wnrcg_unlocked', (int) $user_id, $post_id, $context );

		$response = new WP_REST_Response(
			array(
				'success' => true,
				'message' => (string) WNRCG_Settings::get( 'success_message', '' ),
			)
		);
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * Repeat download by a visitor with a valid cookie.
	 */
	public static function track( WP_REST_Request $request ): WP_REST_Response {
		$user_id = WNRCG_Cookie::current_user_id();
		if ( $user_id < 1 ) {
			WNRCG_Cookie::clear();
			return new WP_REST_Response( array( 'known' => false ), 200 );
		}

		if ( WNRCG_Spam::rate_limited( 'track', 60, 10 ) ) {
			return new WP_REST_Response( array( 'known' => true, 'recorded' => false ), 429 );
		}

		$context = self::context_from( $request );
		if ( $context['url'] !== '' ) {
			WNRCG_User_Service::record_download( $user_id, $context );
		}

		$response = new WP_REST_Response( array( 'known' => true, 'recorded' => $context['url'] !== '' ) );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
}
