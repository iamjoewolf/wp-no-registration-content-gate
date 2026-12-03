<?php
/**
 * Plugin settings (Options API).
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Settings
 */
class WNRCG_Settings {

	public const OPTION_KEY = 'wnrcg_settings';

	public const DISPLAY_MODAL = 'modal';
	public const DISPLAY_PAGE  = 'page';

	public const USERNAME_PREFIXED = 'prefixed';
	public const USERNAME_NUMBERED = 'numbered';
	public const USERNAME_RANDOM   = 'random';

	/**
	 * Default "Why we ask" intro copy.
	 */
	public static function default_intro(): string {
		return __( 'We ask a few questions so we can understand who uses these downloads and how. We never sell, share or use your details for any commercial purpose. We’ll only contact you if you tick the box below, and you can ask us to delete your details at any time.', 'wp-no-registration-content-gate' );
	}

	/**
	 * Default privacy-policy text suggestion.
	 */
	public static function default_privacy_text(): string {
		return __( 'When you download a file we ask for your name, email address, your vocation or role and what you plan to use it for. We store these details, the date and the files you downloaded in our website’s user database so we understand who uses the resources. We do not sell or share your details or use them commercially. We only contact you if you ticked the consent box. A cookie remembers that you have filled in the form so you are not asked again. Details are deleted automatically after a period of inactivity, and you can ask us to export or delete them at any time.', 'wp-no-registration-content-gate' );
	}

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'form_title'           => __( 'Download this file', 'wp-no-registration-content-gate' ),
			'intro_title'          => __( 'Why we ask', 'wp-no-registration-content-gate' ),
			'intro_text'           => self::default_intro(),
			'submit_label'         => __( 'Download', 'wp-no-registration-content-gate' ),
			'success_message'      => __( 'Thank you. Your download is starting.', 'wp-no-registration-content-gate' ),
			'link_gate_enabled'    => true,
			'extensions'           => 'pdf, doc, docx, odt, rtf, zip, epub',
			'optin_class'          => 'wnrcg-download',
			'display_mode'         => self::DISPLAY_MODAL,
			'form_page_id'         => 0,
			'cookie_days'          => WNRCG_COOKIE_DAYS,
			'update_display_name'  => false,
			'honeypot'             => true,
			'rate_limit_count'     => 5,
			'rate_limit_minutes'   => 10,
			'turnstile_site_key'   => '',
			'turnstile_secret_key' => '',
			'retention_months'     => 24,
			'auto_purge'           => false,
			'privacy_text'         => self::default_privacy_text(),
			'delete_on_uninstall'  => false,
			'spam_log_enabled'     => true,
			'spam_log_days'        => 30,
			'username_style'       => self::USERNAME_PREFIXED,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$options = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $options ) ) {
			$options = array();
		}
		return wp_parse_args( $options, self::defaults() );
	}

	/**
	 * Get a setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Cookie lifetime in days.
	 */
	public static function cookie_days(): int {
		$days = (int) self::get( 'cookie_days', WNRCG_COOKIE_DAYS );
		if ( $days < 1 ) {
			$days = (int) WNRCG_COOKIE_DAYS;
		}
		return min( $days, 3650 );
	}

	/**
	 * Lower-case extension list.
	 *
	 * @return string[]
	 */
	public static function extensions(): array {
		$raw   = (string) self::get( 'extensions', '' );
		$parts = preg_split( '/[\s,]+/', strtolower( $raw ) ) ?: array();
		$parts = array_map(
			static function ( string $ext ): string {
				return preg_replace( '/[^a-z0-9]/', '', ltrim( $ext, '.' ) ) ?? '';
			},
			$parts
		);
		return array_values( array_unique( array_filter( $parts ) ) );
	}

	/**
	 * Opt-in CSS class (without leading dot).
	 */
	public static function optin_class(): string {
		$class = sanitize_html_class( ltrim( (string) self::get( 'optin_class', 'wnrcg-download' ), '.' ) );
		return $class !== '' ? $class : 'wnrcg-download';
	}

	/**
	 * CSS classes that opt a link in: the configured class, plus wnrcg-download.
	 *
	 * @return string[]
	 */
	public static function optin_classes(): array {
		$classes = array( self::optin_class(), 'wnrcg-download' );
		return array_values( array_unique( array_filter( $classes ) ) );
	}

	/**
	 * Normalise a display mode value; '' means "use global".
	 *
	 * @param mixed $mode Raw.
	 */
	public static function sanitize_display( $mode, bool $allow_default = false ): string {
		$mode = is_string( $mode ) ? strtolower( trim( $mode ) ) : '';
		if ( in_array( $mode, array( self::DISPLAY_MODAL, self::DISPLAY_PAGE ), true ) ) {
			return $mode;
		}
		return $allow_default ? '' : self::DISPLAY_MODAL;
	}

	/**
	 * Resolve a per-gate override against the global default.
	 *
	 * @param string $override modal|page|''.
	 */
	public static function display_for( string $override = '' ): string {
		$override = self::sanitize_display( $override, true );
		if ( $override !== '' ) {
			return $override;
		}
		return self::sanitize_display( self::get( 'display_mode', self::DISPLAY_MODAL ) );
	}

	/**
	 * Whether Turnstile keys are configured.
	 */
	public static function turnstile_enabled(): bool {
		return trim( (string) self::get( 'turnstile_site_key', '' ) ) !== ''
			&& trim( (string) self::get( 'turnstile_secret_key', '' ) ) !== '';
	}

	/**
	 * Short hash identifying the consent wording shown to the visitor.
	 */
	public static function consent_text_version(): string {
		$field = WNRCG_Fields::get_field_by_storage( WNRCG_Fields::STORAGE_COMMS_OPT_IN );
		$label = $field ? (string) $field['label'] : '';
		$intro = (string) self::get( 'intro_text', '' );
		return substr( hash( 'sha256', $label . '|' . $intro ), 0, 12 );
	}

	/**
	 * Register settings on admin.
	 */
	public static function register(): void {
		register_setting(
			'wnrcg_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Username style for newly created visitor accounts.
	 */
	public static function username_style(): string {
		$style   = sanitize_key( (string) self::get( 'username_style', self::USERNAME_PREFIXED ) );
		$allowed = array( self::USERNAME_PREFIXED, self::USERNAME_NUMBERED, self::USERNAME_RANDOM );
		return in_array( $style, $allowed, true ) ? $style : self::USERNAME_PREFIXED;
	}

	/**
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_username_style( $value ): string {
		$style   = sanitize_key( (string) $value );
		$allowed = array( self::USERNAME_PREFIXED, self::USERNAME_NUMBERED, self::USERNAME_RANDOM );
		return in_array( $style, $allowed, true ) ? $style : self::USERNAME_PREFIXED;
	}

	/**
	 * @param array<string, mixed>|mixed $input Raw input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ): array {
		$current = self::all();
		if ( ! is_array( $input ) ) {
			return $current;
		}

		$clean = $current;

		foreach ( array( 'form_title', 'intro_title', 'submit_label', 'success_message' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$clean[ $key ] = sanitize_text_field( (string) $input[ $key ] );
			}
		}

		if ( isset( $input['intro_text'] ) ) {
			$clean['intro_text'] = wp_kses_post( (string) $input['intro_text'] );
		}
		if ( isset( $input['privacy_text'] ) ) {
			$clean['privacy_text'] = sanitize_textarea_field( (string) $input['privacy_text'] );
		}
		if ( isset( $input['extensions'] ) ) {
			$exts                = preg_split( '/[\s,]+/', strtolower( sanitize_text_field( (string) $input['extensions'] ) ) ) ?: array();
			$exts                = array_filter( array_map( static fn( $e ) => preg_replace( '/[^a-z0-9]/', '', ltrim( (string) $e, '.' ) ), $exts ) );
			$clean['extensions'] = implode( ', ', array_unique( $exts ) );
		}
		if ( isset( $input['optin_class'] ) ) {
			$class                = sanitize_html_class( ltrim( (string) $input['optin_class'], '.' ) );
			$clean['optin_class'] = $class !== '' ? $class : 'wnrcg-download';
		}
		if ( isset( $input['display_mode'] ) ) {
			$clean['display_mode'] = self::sanitize_display( $input['display_mode'] );
		}
		if ( isset( $input['username_style'] ) ) {
			$clean['username_style'] = self::sanitize_username_style( $input['username_style'] );
		}
		if ( isset( $input['form_page_id'] ) ) {
			$clean['form_page_id'] = absint( $input['form_page_id'] );
		}

		$ints = array(
			'cookie_days'        => array( 1, 3650 ),
			'rate_limit_count'   => array( 1, 1000 ),
			'rate_limit_minutes' => array( 1, 1440 ),
			'retention_months'   => array( 1, 240 ),
			'spam_log_days'      => array( 1, 365 ),
		);
		foreach ( $ints as $key => $range ) {
			if ( isset( $input[ $key ] ) ) {
				$clean[ $key ] = max( $range[0], min( $range[1], absint( $input[ $key ] ) ) );
			}
		}

		foreach ( array( 'turnstile_site_key', 'turnstile_secret_key' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$clean[ $key ] = preg_replace( '/[^A-Za-z0-9_\-\.]/', '', (string) $input[ $key ] ) ?? '';
			}
		}

		// Checkboxes: the settings form always posts the hidden marker, so absent = off.
		if ( isset( $input['_checkboxes'] ) ) {
			foreach ( array( 'link_gate_enabled', 'update_display_name', 'honeypot', 'auto_purge', 'delete_on_uninstall', 'spam_log_enabled' ) as $key ) {
				$clean[ $key ] = ! empty( $input[ $key ] );
			}
		}

		unset( $clean['_checkboxes'] );

		return $clean;
	}
}
