<?php
/**
 * Find-or-create visitors and record answers, consent and downloads.
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_User_Service
 */
class WNRCG_User_Service {

	/**
	 * Max entries kept in the per-user download log (the count keeps going up regardless).
	 */
	public const MAX_LOG_ENTRIES = 500;

	/**
	 * Every user meta key this plugin writes (used by privacy export/erase and uninstall).
	 *
	 * @return string[]
	 */
	public static function meta_keys(): array {
		return array(
			'wnrcg_vocation',
			'wnrcg_vocation_history',
			'wnrcg_consent',
			'wnrcg_consent_date',
			'wnrcg_consent_text_version',
			'wnrcg_download_count',
			'wnrcg_last_download',
			'wnrcg_downloads',
			'wnrcg_intended_uses',
			'wnrcg_first_seen',
			'wnrcg_last_seen',
			'wnrcg_last_submitted_name',
			'wnrcg_page_unlocks',
		);
	}

	/**
	 * @param array<string, mixed> $values  Parsed field submission keyed by field id.
	 * @param array<string, string> $context { url, file, page } of the download (url may be '' for a page unlock).
	 * @return int|WP_Error User ID.
	 */
	public static function upsert_from_submission( array $values, array $context ) {
		$email = sanitize_email( self::value_for_storage( $values, WNRCG_Fields::STORAGE_USER_EMAIL ) );
		if ( $email === '' || ! is_email( $email ) ) {
			return new WP_Error( 'wnrcg_invalid_email', __( 'Please enter a valid email address.', 'wp-no-registration-content-gate' ) );
		}

		$name = self::value_for_storage( $values, WNRCG_Fields::STORAGE_DISPLAY_NAME );

		$user_id = email_exists( $email );
		if ( $user_id ) {
			$user_id = self::update_existing_user( (int) $user_id, $name );
		} else {
			$user_id = self::create_new_user( $name, $email );
		}

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		self::persist_answers( (int) $user_id, $values, $context );
		add_user_meta( (int) $user_id, 'wnrcg_download_count', 0, true ); // Ensures the visitor is listed even before a file download.

		if ( ! empty( $context['url'] ) ) {
			self::record_download( (int) $user_id, $context, self::value_for_storage( $values, WNRCG_Fields::STORAGE_INTENDED_USE ) );
		} else {
			update_user_meta( (int) $user_id, 'wnrcg_page_unlocks', (int) get_user_meta( (int) $user_id, 'wnrcg_page_unlocks', true ) + 1 );
		}

		return (int) $user_id;
	}

	/**
	 * @param array<string, mixed> $values  Values.
	 * @param string               $storage Storage key.
	 */
	public static function value_for_storage( array $values, string $storage ): string {
		$field = WNRCG_Fields::get_field_by_storage( $storage );
		if ( ! $field ) {
			return '';
		}
		$id = (string) $field['id'];
		if ( $field['type'] === WNRCG_Fields::TYPE_CHECKBOX ) {
			return ! empty( $values[ $id ] ) ? '1' : '';
		}
		return trim( (string) ( $values[ $id ] ?? '' ) );
	}

	/**
	 * Existing account (downloader, UM member, editor…): never change role, login or password.
	 *
	 * @return int|WP_Error
	 */
	private static function update_existing_user( int $user_id, string $name ) {
		$user = get_user_by( 'id', $user_id );
		if ( ! $user ) {
			return new WP_Error( 'wnrcg_user_missing', __( 'Something went wrong. Please try again.', 'wp-no-registration-content-gate' ) );
		}

		if ( $name !== '' ) {
			$default_update = (bool) WNRCG_Settings::get( 'update_display_name', false );
			// Downloader-only accounts are ours, so keeping their name current is safe.
			$default_update = $default_update || WNRCG_Role::is_downloader_only( $user );
			$update_display = (bool) apply_filters( 'wnrcg_update_display_name', $default_update, $user_id, $name );

			if ( $update_display ) {
				$parts = self::split_name( $name );
				wp_update_user(
					array(
						'ID'           => $user_id,
						'display_name' => $name,
						'first_name'   => $parts[0],
						'last_name'    => $parts[1],
					)
				);
			}
			update_user_meta( $user_id, 'wnrcg_last_submitted_name', $name );
		}

		return $user_id;
	}

	/**
	 * @return int|WP_Error
	 */
	private static function create_new_user( string $name, string $email ) {
		WNRCG_Role::ensure_role();
		WNRCG_Role::suppress_mail_to( $email );

		$login    = self::generate_username( $name );
		$nicename = sanitize_title( $login );
		$display  = $name !== '' ? $name : __( 'Visitor', 'wp-no-registration-content-gate' );
		$parts    = self::split_name( $name );
		$user_id  = wp_insert_user(
			array(
				'user_login'           => $login,
				'user_nicename'        => $nicename,
				'user_pass'            => wp_generate_password( 32, true, true ),
				'user_email'           => $email,
				'display_name'         => $display,
				'nickname'             => $name !== '' ? $name : 'downloader',
				'first_name'           => $parts[0],
				'last_name'            => $parts[1],
				'role'                 => WNRCG_ROLE,
				'show_admin_bar_front' => 'false',
			)
		);

		if ( is_wp_error( $user_id ) ) {
			return new WP_Error( 'wnrcg_create_failed', __( 'Something went wrong. Please try again.', 'wp-no-registration-content-gate' ) );
		}

		$now = current_time( 'mysql', true );
		update_user_meta( (int) $user_id, 'wnrcg_first_seen', $now );

		// Ultimate Member: mark the profile "hidden from member directories" (UM's own per-user flag).
		if ( function_exists( 'UM' ) ) {
			update_user_meta( (int) $user_id, 'hide_in_members', array( 'Yes' ) );
		}
		update_user_meta( (int) $user_id, 'wnrcg_last_submitted_name', $name );

		do_action( 'wnrcg_downloader_created', (int) $user_id );

		return (int) $user_id;
	}

	/**
	 * Save vocation, intended use, consent and custom answers. Never overwrites history.
	 *
	 * @param array<string, mixed>  $values  Submission.
	 * @param array<string, string> $context Download context.
	 */
	private static function persist_answers( int $user_id, array $values, array $context ): void {
		$now = current_time( 'mysql', true );

		// Vocation: latest value + history of changes.
		$vocation = self::value_for_storage( $values, WNRCG_Fields::STORAGE_VOCATION );
		if ( $vocation !== '' ) {
			$previous = (string) get_user_meta( $user_id, 'wnrcg_vocation', true );
			$history  = get_user_meta( $user_id, 'wnrcg_vocation_history', true );
			$history  = is_array( $history ) ? $history : array();
			if ( $previous !== '' && ! $history ) {
				$history[] = array( 'value' => $previous, 'date' => '' );
			}
			if ( $vocation !== $previous ) {
				$history[] = array( 'value' => $vocation, 'date' => $now );
				update_user_meta( $user_id, 'wnrcg_vocation_history', $history );
			}
			update_user_meta( $user_id, 'wnrcg_vocation', $vocation );
		}

		// Intended use: append-only history.
		$use = self::value_for_storage( $values, WNRCG_Fields::STORAGE_INTENDED_USE );
		if ( $use !== '' ) {
			$uses   = get_user_meta( $user_id, 'wnrcg_intended_uses', true );
			$uses   = is_array( $uses ) ? $uses : array();
			$uses[] = array(
				'value' => $use,
				'date'  => $now,
				'file'  => (string) ( $context['file'] ?? '' ),
				'page'  => (string) ( $context['page'] ?? '' ),
			);
			update_user_meta( $user_id, 'wnrcg_intended_uses', $uses );
		}

		// Consent: store the latest choice; date only changes when the choice changes.
		if ( WNRCG_Fields::get_field_by_storage( WNRCG_Fields::STORAGE_COMMS_OPT_IN ) ) {
			$consent     = self::value_for_storage( $values, WNRCG_Fields::STORAGE_COMMS_OPT_IN ) === '1';
			$had_consent = metadata_exists( 'user', $user_id, 'wnrcg_consent' );
			$previous    = (bool) get_user_meta( $user_id, 'wnrcg_consent', true );
			if ( ! $had_consent || $previous !== $consent ) {
				update_user_meta( $user_id, 'wnrcg_consent', $consent ? 1 : 0 );
				update_user_meta( $user_id, 'wnrcg_consent_date', $now );
				update_user_meta( $user_id, 'wnrcg_consent_text_version', WNRCG_Settings::consent_text_version() );
			}
		}

		// Custom questions added in the form builder.
		foreach ( WNRCG_Fields::all() as $field ) {
			if ( (string) $field['storage'] !== WNRCG_Fields::STORAGE_META ) {
				continue;
			}
			$id  = (string) $field['id'];
			$val = $values[ $id ] ?? '';
			if ( $field['type'] === WNRCG_Fields::TYPE_CHECKBOX ) {
				$val = ! empty( $values[ $id ] ) ? 'yes' : 'no';
			}
			if ( is_scalar( $val ) && (string) $val !== '' ) {
				update_user_meta( $user_id, WNRCG_Fields::meta_key( $id ), (string) $val );
			}
		}

		update_user_meta( $user_id, 'wnrcg_last_seen', $now );
	}

	/**
	 * Record one download (form submit or cookie repeat).
	 *
	 * @param array<string, string> $context    { url, file, page }.
	 * @param string                $use_answer Intended-use answer given with this download ('' on repeats).
	 */
	public static function record_download( int $user_id, array $context, string $use_answer = '' ): void {
		$now = current_time( 'mysql', true );

		$log   = get_user_meta( $user_id, 'wnrcg_downloads', true );
		$log   = is_array( $log ) ? $log : array();
		$log[] = array(
			'url'        => (string) ( $context['url'] ?? '' ),
			'file'       => (string) ( $context['file'] ?? '' ),
			'page'       => (string) ( $context['page'] ?? '' ),
			'date'       => $now,
			'use_answer' => $use_answer,
		);
		if ( count( $log ) > self::MAX_LOG_ENTRIES ) {
			$log = array_slice( $log, -self::MAX_LOG_ENTRIES );
		}

		update_user_meta( $user_id, 'wnrcg_downloads', $log );
		update_user_meta( $user_id, 'wnrcg_download_count', (int) get_user_meta( $user_id, 'wnrcg_download_count', true ) + 1 );
		update_user_meta( $user_id, 'wnrcg_last_download', $now );
		update_user_meta( $user_id, 'wnrcg_last_seen', $now );

		do_action( 'wnrcg_download_recorded', $user_id, $context );
	}

	/**
	 * @return array{0: string, 1: string}
	 */
	private static function split_name( string $name ): array {
		$name  = trim( preg_replace( '/\s+/', ' ', $name ) ?? '' );
		$parts = explode( ' ', $name, 2 );
		return array( $parts[0] ?? '', $parts[1] ?? '' );
	}

	/**
	 * Option that holds the last used numbered-username sequence value.
	 */
	public const SEQ_OPTION = 'wnrcg_visitor_seq';

	public const LOGIN_MAX = 60;

	public const SLUG_MAX = 30;

	/**
	 * Allocate a unique login for a new visitor. Existing usernames are never changed.
	 * The email address is never used in the login or nicename.
	 */
	public static function generate_username( string $name ): string {
		$style = WNRCG_Settings::username_style();
		if ( $style === WNRCG_Settings::USERNAME_NUMBERED ) {
			return self::numbered_username();
		}
		if ( $style === WNRCG_Settings::USERNAME_RANDOM ) {
			return self::random_username();
		}
		return self::prefixed_username( $name );
	}

	/**
	 * Sanitised name slug for a prefixed login (accents transliterated, lowercase, hyphens).
	 */
	public static function name_to_slug( string $name ): string {
		$slug = sanitize_title( remove_accents( $name ) );
		$slug = strtolower( $slug );
		$slug = sanitize_user( $slug, true );
		$slug = strtr( $slug, array( '_' => '-', '.' => '-', '@' => '-' ) );
		$slug = preg_replace( '/[^a-z0-9-]+/', '-', $slug ) ?? '';
		$slug = trim( $slug, '-' );
		if ( strlen( $slug ) > self::SLUG_MAX ) {
			$slug = rtrim( substr( $slug, 0, self::SLUG_MAX ), '-' );
		}
		return $slug;
	}

	/**
	 * Prefixed name: wnrcg-jane-smith, or wnrcg-jane-smith-2, -3, ... if taken.
	 * Empty or unsanitisable names fall back to wnrcg-visitor (then -2, -3, ...).
	 */
	private static function prefixed_username( string $name ): string {
		$slug = self::name_to_slug( $name );
		$base = $slug !== '' ? 'wnrcg-' . $slug : 'wnrcg-visitor';
		if ( strlen( $base ) > self::LOGIN_MAX ) {
			$base = rtrim( substr( $base, 0, self::LOGIN_MAX ), '-' );
		}
		return self::first_free_login( $base );
	}

	/**
	 * Return $base if it is free, otherwise the first free $base-2, $base-3, ...
	 */
	private static function first_free_login( string $base ): string {
		$base = rtrim( $base, '-' );
		if ( $base !== '' && ! username_exists( $base ) ) {
			return $base;
		}
		$n = 2;
		while ( $n < 1000000 ) {
			$suffix = '-' . (string) $n;
			$allow  = self::LOGIN_MAX - strlen( $suffix );
			$stem   = $base;
			if ( strlen( $stem ) > $allow ) {
				$stem = rtrim( substr( $stem, 0, max( 1, $allow ) ), '-' );
			}
			$login = $stem . $suffix;
			if ( ! username_exists( $login ) ) {
				return $login;
			}
			++$n;
		}
		return self::random_username();
	}

	/**
	 * Numbered: wnrcg-visitor-000123, from a persistent counter. Skips taken logins.
	 */
	private static function numbered_username(): string {
		$n = (int) get_option( self::SEQ_OPTION, 0 );
		do {
			++$n;
			$login = sprintf( 'wnrcg-visitor-%06d', $n );
		} while ( username_exists( $login ) );
		update_option( self::SEQ_OPTION, $n, false );
		return $login;
	}

	/**
	 * Random, non-identifying login (the previous default). Email is never used.
	 */
	private static function random_username(): string {
		do {
			$username = 'wnrcg_' . strtolower( wp_generate_password( 12, false, false ) );
		} while ( username_exists( $username ) );
		return $username;
	}
}
