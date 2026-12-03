<?php
/**
 * Users list columns (Users → All Users).
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Admin_Users
 */
class WNRCG_Admin_Users {

	public static function init(): void {
		add_filter( 'manage_users_columns', array( __CLASS__, 'add_columns' ) );
		add_filter( 'manage_users_custom_column', array( __CLASS__, 'render_column' ), 10, 3 );
		add_filter( 'user_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
	}

	/**
	 * @param string[] $columns Columns.
	 * @return string[]
	 */
	public static function add_columns( array $columns ): array {
		foreach ( WNRCG_Fields::list_columns() as $field ) {
			$id = (string) $field['id'];
			$key = 'wnrcg_' . $id;
			$columns[ $key ] = (string) $field['label'];
		}
		return $columns;
	}

	public static function render_column( string $output, string $column_name, int $user_id ): string {
		if ( ! str_starts_with( $column_name, 'wnrcg_' ) ) {
			return $output;
		}

		$field_id = substr( $column_name, 6 );
		foreach ( WNRCG_Fields::list_columns() as $field ) {
			if ( (string) $field['id'] === $field_id ) {
				$value = WNRCG_Fields::value_for_user( $user_id, $field );
				if ( (string) $field['type'] === WNRCG_Fields::TYPE_TEXTAREA ) {
					return esc_html( wp_html_excerpt( $value, 80, '…' ) );
				}
				return esc_html( $value );
			}
		}

		return $output;
	}

	/**
	 * "Download history" link on Users → All Users.
	 *
	 * @param string[] $actions Actions.
	 * @param WP_User  $user    User.
	 * @return string[]
	 */
	public static function row_action( array $actions, $user ): array {
		if ( $user instanceof WP_User && current_user_can( 'manage_options' ) && metadata_exists( 'user', (int) $user->ID, 'wnrcg_download_count' ) ) {
			$actions['wnrcg'] = '<a href="' . esc_url( admin_url( 'admin.php?page=wnrcg-visitors&user=' . (int) $user->ID ) ) . '">' . esc_html__( 'Download history', 'wp-no-registration-content-gate' ) . '</a>';
		}
		return $actions;
	}
}