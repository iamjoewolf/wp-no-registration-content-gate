<?php
/**
 * Plugin Name:       WP No-Registration Content Gate
 * Plugin URI:        https://github.com/iamjoewolf/wp-no-registration-content-gate
 * Description:       Show a short form before gated downloads (modal or separate page), with optional page or section gating. Visitors are stored as no-capability users and are not sent registration emails.
 * Version:           2.2.3
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            iamjoewolf
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-no-registration-content-gate
 * Domain Path:       /languages
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WNRCG_VERSION', '2.2.3' );
define( 'WNRCG_PLUGIN_FILE', __FILE__ );
define( 'WNRCG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WNRCG_COOKIE_NAME', 'wnrcg_unlocked_token' );
define( 'WNRCG_FLAG_COOKIE_NAME', 'wnrcg_known' );
define( 'WNRCG_COOKIE_DAYS', 365 );
define( 'WNRCG_ROLE', 'wnrcg_downloader' );

require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-settings.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-cookie.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-role.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-fields.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-user-service.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-meta.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-form.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-spam.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-spam-log.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-rest.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-frontend.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-content-gate.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-blocks.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-privacy.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-retention.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-admin.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-admin-form-fields.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-admin-users.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-admin-visitors.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-admin-help.php';
require_once WNRCG_PLUGIN_DIR . 'includes/class-wnrcg-admin-spam-log.php';

/**
 * Load translations.
 */
function wnrcg_load_textdomain(): void {
	load_plugin_textdomain(
		'wp-no-registration-content-gate',
		false,
		dirname( plugin_basename( WNRCG_PLUGIN_FILE ) ) . '/languages'
	);
}
add_action( 'init', 'wnrcg_load_textdomain', 1 );

/**
 * Bootstrap plugin components.
 */
function wnrcg_bootstrap(): void {
	WNRCG_Role::init();
	WNRCG_Meta::init();
	WNRCG_Rest::init();
	WNRCG_Frontend::init();
	WNRCG_Content_Gate::init();
	WNRCG_Blocks::init();
	WNRCG_Privacy::init();
	WNRCG_Retention::init();
	WNRCG_Spam_Log::init();

	if ( is_admin() ) {
		WNRCG_Admin::init();
		WNRCG_Admin_Form_Fields::init();
		WNRCG_Admin_Users::init();
		WNRCG_Admin_Visitors::init();
		WNRCG_Admin_Spam_Log::init();
	}
}
add_action( 'plugins_loaded', 'wnrcg_bootstrap' );

/**
 * Activation: role, default fields, cron.
 */
function wnrcg_activate(): void {
	WNRCG_Role::ensure_role();
	WNRCG_Fields::maybe_seed();
	WNRCG_Retention::schedule();
	WNRCG_Spam_Log::maybe_upgrade();
}
register_activation_hook( WNRCG_PLUGIN_FILE, 'wnrcg_activate' );

/**
 * Deactivation: clear cron only (data and role are kept).
 */
function wnrcg_deactivate(): void {
	WNRCG_Retention::unschedule();
}
register_deactivation_hook( WNRCG_PLUGIN_FILE, 'wnrcg_deactivate' );
