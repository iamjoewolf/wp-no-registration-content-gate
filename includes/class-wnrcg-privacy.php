<?php
/**
 * WordPress personal data exporter / eraser and privacy-policy text.
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Privacy
 */
class WNRCG_Privacy {

	public static function init(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	/**
	 * @param array<string, mixed> $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public static function register_exporter( array $exporters ): array {
		$exporters['wnrcg-download-gate'] = array(
			'exporter_friendly_name' => __( 'Download form', 'wp-no-registration-content-gate' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * @param array<string, mixed> $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public static function register_eraser( array $erasers ): array {
		$erasers['wnrcg-download-gate'] = array(
			'eraser_friendly_name' => __( 'Download form', 'wp-no-registration-content-gate' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( string $email, int $page = 1 ): array {
		unset( $page );
		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array( 'data' => array(), 'done' => true );
		}

		$id    = (int) $user->ID;
		$items = array();
		$data  = array(
			array( 'name' => __( 'Name', 'wp-no-registration-content-gate' ), 'value' => (string) $user->display_name ),
			array( 'name' => __( 'Email', 'wp-no-registration-content-gate' ), 'value' => (string) $user->user_email ),
			array( 'name' => __( 'Vocation / role', 'wp-no-registration-content-gate' ), 'value' => (string) get_user_meta( $id, 'wnrcg_vocation', true ) ),
			array( 'name' => __( 'Happy to be contacted', 'wp-no-registration-content-gate' ), 'value' => get_user_meta( $id, 'wnrcg_consent', true ) ? __( 'Yes', 'wp-no-registration-content-gate' ) : __( 'No', 'wp-no-registration-content-gate' ) ),
			array( 'name' => __( 'Consent last changed', 'wp-no-registration-content-gate' ), 'value' => (string) get_user_meta( $id, 'wnrcg_consent_date', true ) ),
			array( 'name' => __( 'Download count', 'wp-no-registration-content-gate' ), 'value' => (string) (int) get_user_meta( $id, 'wnrcg_download_count', true ) ),
			array( 'name' => __( 'Last download', 'wp-no-registration-content-gate' ), 'value' => (string) get_user_meta( $id, 'wnrcg_last_download', true ) ),
		);
		foreach ( WNRCG_Fields::all() as $field ) {
			if ( (string) $field['storage'] === WNRCG_Fields::STORAGE_META ) {
				$data[] = array( 'name' => (string) $field['label'], 'value' => (string) get_user_meta( $id, WNRCG_Fields::meta_key( (string) $field['id'] ), true ) );
			}
		}
		$items[] = array(
			'group_id'    => 'wnrcg-profile',
			'group_label' => __( 'Download form', 'wp-no-registration-content-gate' ),
			'item_id'     => 'wnrcg-profile-' . $id,
			'data'        => $data,
		);

		foreach ( self::as_array( get_user_meta( $id, 'wnrcg_vocation_history', true ) ) as $i => $row ) {
			$items[] = array(
				'group_id'    => 'wnrcg-vocations',
				'group_label' => __( 'Vocation history', 'wp-no-registration-content-gate' ),
				'item_id'     => 'wnrcg-vocation-' . $id . '-' . $i,
				'data'        => array(
					array( 'name' => __( 'Vocation / role', 'wp-no-registration-content-gate' ), 'value' => (string) ( $row['value'] ?? '' ) ),
					array( 'name' => __( 'Date', 'wp-no-registration-content-gate' ), 'value' => (string) ( $row['date'] ?? '' ) ),
				),
			);
		}
		foreach ( self::as_array( get_user_meta( $id, 'wnrcg_intended_uses', true ) ) as $i => $row ) {
			$items[] = array(
				'group_id'    => 'wnrcg-uses',
				'group_label' => __( 'What you said you would use this for', 'wp-no-registration-content-gate' ),
				'item_id'     => 'wnrcg-use-' . $id . '-' . $i,
				'data'        => array(
					array( 'name' => __( 'Answer', 'wp-no-registration-content-gate' ), 'value' => (string) ( $row['value'] ?? '' ) ),
					array( 'name' => __( 'Date', 'wp-no-registration-content-gate' ), 'value' => (string) ( $row['date'] ?? '' ) ),
					array( 'name' => __( 'File', 'wp-no-registration-content-gate' ), 'value' => (string) ( $row['file'] ?? '' ) ),
				),
			);
		}
		foreach ( self::as_array( get_user_meta( $id, 'wnrcg_downloads', true ) ) as $i => $row ) {
			$items[] = array(
				'group_id'    => 'wnrcg-downloads',
				'group_label' => __( 'Downloads', 'wp-no-registration-content-gate' ),
				'item_id'     => 'wnrcg-download-' . $id . '-' . $i,
				'data'        => array(
					array( 'name' => __( 'File', 'wp-no-registration-content-gate' ), 'value' => (string) ( $row['file'] ?? '' ) ),
					array( 'name' => __( 'URL', 'wp-no-registration-content-gate' ), 'value' => (string) ( $row['url'] ?? '' ) ),
					array( 'name' => __( 'Page', 'wp-no-registration-content-gate' ), 'value' => (string) ( $row['page'] ?? '' ) ),
					array( 'name' => __( 'Date', 'wp-no-registration-content-gate' ), 'value' => (string) ( $row['date'] ?? '' ) ),
				),
			);
		}

		return array( 'data' => $items, 'done' => true );
	}

	/**
	 * Remove this plugin's data. Accounts that exist only because of the form (wnrcg_downloader only) are deleted;
	 * other accounts (members, editors…) keep their account and lose only this plugin's meta.
	 *
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( string $email, int $page = 1 ): array {
		unset( $page );
		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
		}

		$removed  = self::delete_plugin_meta( (int) $user->ID );
		$messages = array();

		if ( WNRCG_Role::is_downloader_only( $user ) ) {
			$removed    = WNRCG_Role::delete_downloader( $user ) || $removed;
			$messages[] = __( 'Download-only account deleted.', 'wp-no-registration-content-gate' );
		}

		return array( 'items_removed' => $removed, 'items_retained' => false, 'messages' => $messages, 'done' => true );
	}

	/**
	 * Delete all wnrcg_* meta (and custom form answers) for a user.
	 */
	public static function delete_plugin_meta( int $user_id ): bool {
		$removed = false;
		$keys    = WNRCG_User_Service::meta_keys();
		foreach ( WNRCG_Fields::all() as $field ) {
			$keys[] = WNRCG_Fields::meta_key( (string) $field['id'] );
		}
		foreach ( array_unique( $keys ) as $key ) {
			$removed = delete_user_meta( $user_id, $key ) || $removed;
		}
		return $removed;
	}

	/**
	 * @param mixed $value Meta.
	 * @return array<int, array<string, mixed>>
	 */
	private static function as_array( $value ): array {
		return is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : array();
	}

	/**
	 * Suggested text for Settings → Privacy.
	 */
	public static function policy_text(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				__( 'Download form', 'wp-no-registration-content-gate' ),
				wp_kses_post( wpautop( (string) WNRCG_Settings::get( 'privacy_text', '' ) ) )
			);
		}
	}
}
