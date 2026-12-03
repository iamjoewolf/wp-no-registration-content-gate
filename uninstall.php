<?php
/**
 * Uninstall: remove options and cron. Visitor accounts and their meta are kept
 * unless "Delete visitor data on uninstall" was switched on in settings.
 *
 * @package WNRCG
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$wnrcg_settings = get_option( 'wnrcg_settings', array() );
$wnrcg_delete   = is_array( $wnrcg_settings ) && ! empty( $wnrcg_settings['delete_on_uninstall'] );

wp_clear_scheduled_hook( 'wnrcg_retention_purge' );
wp_clear_scheduled_hook( 'wnrcg_upgrade_batch' );

if ( $wnrcg_delete ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	global $wpdb;

	$wnrcg_roles    = array( 'wnrcg_downloader' );
	$wnrcg_seen     = array();
	$wnrcg_silenced = array();
	add_filter(
		'pre_wp_mail',
		static function ( $wnrcg_return, $wnrcg_atts ) use ( &$wnrcg_silenced ) {
			$wnrcg_to = is_array( $wnrcg_atts['to'] ?? null ) ? $wnrcg_atts['to'] : explode( ',', (string) ( $wnrcg_atts['to'] ?? '' ) );
			$wnrcg_to = array_filter( array_map( static fn( $t ) => strtolower( trim( (string) $t ) ), $wnrcg_to ) );
			return ( $wnrcg_to && ! array_diff( $wnrcg_to, $wnrcg_silenced ) ) ? true : $wnrcg_return;
		},
		10,
		2
	);

	foreach ( $wnrcg_roles as $wnrcg_role ) {
		foreach ( get_users( array( 'role' => $wnrcg_role, 'fields' => 'all' ) ) as $wnrcg_user ) {
			if ( isset( $wnrcg_seen[ $wnrcg_user->ID ] ) ) {
				continue;
			}
			$wnrcg_seen[ $wnrcg_user->ID ] = true;
			$wnrcg_only = array_values( array_diff( (array) $wnrcg_user->roles, $wnrcg_roles ) ) === array();
			if ( $wnrcg_only ) {
				$wnrcg_silenced[] = strtolower( (string) $wnrcg_user->user_email );
				wp_delete_user( (int) $wnrcg_user->ID );
			} else {
				foreach ( $wnrcg_roles as $wnrcg_remove ) {
					$wnrcg_user->remove_role( $wnrcg_remove );
				}
			}
		}
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'wnrcg_' ) . '%' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_wnrcg_' ) . '%' ) );

	foreach ( $wnrcg_roles as $wnrcg_role ) {
		remove_role( $wnrcg_role );
	}

	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'wnrcg_spam_log' );
	delete_option( 'wnrcg_schema_version' );
}

delete_option( 'wnrcg_settings' );
delete_option( 'wnrcg_form_fields' );
delete_option( 'wnrcg_fields_schema' );
delete_option( 'wnrcg_data_version' );
delete_option( 'wnrcg_visitor_seq' );

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_wnrcg_' ) . '%', $wpdb->esc_like( '_transient_timeout_wnrcg_' ) . '%' ) );
