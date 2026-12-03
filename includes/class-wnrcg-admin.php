<?php
/**
 * WordPress admin UI: menu, lists, block editor panel.
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Admin
 */
class WNRCG_Admin {

	/**
	 * Register admin hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_block_editor_assets' ) );

		add_filter( 'plugin_action_links_' . plugin_basename( WNRCG_PLUGIN_FILE ), array( __CLASS__, 'plugin_action_links' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'post_state_label' ), 10, 2 );

		foreach ( WNRCG_Meta::post_types() as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", array( __CLASS__, 'list_table_column' ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( __CLASS__, 'list_table_column_render' ), 10, 2 );
		}
	}

	/**
	 * @param string[] $links Plugin links.
	 * @return string[]
	 */
	public static function plugin_action_links( array $links ): array {
		$custom = array(
			'<a href="' . esc_url( admin_url( 'admin.php?page=wnrcg-gate' ) ) . '">' . esc_html__( 'Dashboard', 'wp-no-registration-content-gate' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=wnrcg-settings' ) ) . '">' . esc_html__( 'Settings', 'wp-no-registration-content-gate' ) . '</a>',
			'<a href="' . esc_url( WNRCG_Admin_Help::url() ) . '">' . esc_html__( 'Help', 'wp-no-registration-content-gate' ) . '</a>',
		);
		return array_merge( $custom, $links );
	}

	/**
	 * Admin menus.
	 */
	public static function register_menus(): void {
		add_menu_page(
			__( 'Download Gate', 'wp-no-registration-content-gate' ),
			__( 'Download Gate', 'wp-no-registration-content-gate' ),
			'manage_options',
			'wnrcg-gate',
			array( __CLASS__, 'render_dashboard' ),
			'dashicons-media-document',
			81
		);

		$pages = array(
			array( 'wnrcg-gate', __( 'Dashboard', 'wp-no-registration-content-gate' ), array( __CLASS__, 'render_dashboard' ) ),
			array( 'wnrcg-visitors', __( 'Visitors', 'wp-no-registration-content-gate' ), array( 'WNRCG_Admin_Visitors', 'render_page' ) ),
			array( 'wnrcg-blocked', __( 'Blocked attempts', 'wp-no-registration-content-gate' ), array( 'WNRCG_Admin_Spam_Log', 'render_page' ) ),
			array( 'wnrcg-form-fields', __( 'Form fields', 'wp-no-registration-content-gate' ), array( 'WNRCG_Admin_Form_Fields', 'render_page' ) ),
			array( 'wnrcg-settings', __( 'Settings', 'wp-no-registration-content-gate' ), array( __CLASS__, 'render_settings' ) ),
			array( 'wnrcg-retention', __( 'Retention', 'wp-no-registration-content-gate' ), array( 'WNRCG_Admin_Visitors', 'render_retention' ) ),
			array( 'wnrcg-protected', __( 'Gated pages', 'wp-no-registration-content-gate' ), array( __CLASS__, 'render_protected_list' ) ),
			array( 'wnrcg-help', __( 'Help', 'wp-no-registration-content-gate' ), array( 'WNRCG_Admin_Help', 'render_page' ) ),
		);
		foreach ( $pages as $page ) {
			add_submenu_page( 'wnrcg-gate', $page[1], $page[1], 'manage_options', $page[0], $page[2] );
		}
	}

	/**
	 * FormGlut-style header bar with navigation.
	 */
	public static function header( string $active, string $title ): void {
		$tabs = array(
			'wnrcg-gate'        => __( 'Dashboard', 'wp-no-registration-content-gate' ),
			'wnrcg-visitors'    => __( 'Visitors', 'wp-no-registration-content-gate' ),
			'wnrcg-blocked'     => __( 'Blocked attempts', 'wp-no-registration-content-gate' ),
			'wnrcg-form-fields' => __( 'Form fields', 'wp-no-registration-content-gate' ),
			'wnrcg-settings'    => __( 'Settings', 'wp-no-registration-content-gate' ),
			'wnrcg-retention'   => __( 'Retention', 'wp-no-registration-content-gate' ),
			'wnrcg-protected'   => __( 'Gated pages', 'wp-no-registration-content-gate' ),
			'wnrcg-help'        => __( 'Help', 'wp-no-registration-content-gate' ),
		);
		?>
		<div class="wnrcg-topbar">
			<div class="wnrcg-topbar__brand">
				<span class="dashicons dashicons-media-document" aria-hidden="true"></span>
				<?php esc_html_e( 'Download Gate', 'wp-no-registration-content-gate' ); ?>
				<span class="wnrcg-topbar__version">v<?php echo esc_html( WNRCG_VERSION ); ?></span>
			</div>
			<nav class="wnrcg-topbar__nav" aria-label="<?php esc_attr_e( 'Download Gate', 'wp-no-registration-content-gate' ); ?>">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" class="<?php echo $slug === $active ? 'is-active' : ''; ?>"<?php echo $slug === $active ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
		</div>
		<h1 class="wnrcg-page-title"><?php echo esc_html( $title ); ?></h1>
		<?php
	}

	/**
	 * Register option group.
	 */
	public static function register_settings(): void {
		WNRCG_Settings::register();
	}

	/**
	 * Admin styles on plugin screens.
	 *
	 * @param string $hook_suffix Current screen hook.
	 */
	public static function enqueue_admin_assets( string $hook_suffix ): void {
		if ( ! str_contains( $hook_suffix, 'wnrcg' ) ) {
			return;
		}
		if ( str_contains( $hook_suffix, 'wnrcg-settings' ) ) {
			wp_enqueue_editor();
		}

		wp_enqueue_style(
			'wnrcg-admin',
			plugins_url( 'assets/admin.css', WNRCG_PLUGIN_FILE ),
			array(),
			WNRCG_VERSION
		);
	}

	/**
	 * Block editor document sidebar toggle for protected meta.
	 */
	public static function enqueue_block_editor_assets(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->base !== 'post' ) {
			return;
		}

		if ( ! in_array( $screen->post_type, WNRCG_Meta::post_types(), true ) ) {
			return;
		}

		wp_enqueue_script(
			'wnrcg-block-editor',
			plugins_url( 'assets/js/editor-panel.js', WNRCG_PLUGIN_FILE ),
			array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-components', 'wp-data', 'wp-element', 'wp-i18n' ),
			WNRCG_VERSION,
			true
		);

		wp_localize_script(
			'wnrcg-block-editor',
			'wnrcgEditor',
			array(
				'metaKey'        => WNRCG_Meta::META_KEY,
				'displayMetaKey' => WNRCG_Meta::DISPLAY_META_KEY,
				'linkMetaKey'    => WNRCG_Meta::LINK_GATE_META_KEY,
				'postTypes'  => WNRCG_Meta::post_types(),
				'settingsUrl' => admin_url( 'admin.php?page=wnrcg-settings' ),
			)
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'wnrcg-block-editor', 'wp-no-registration-content-gate', WNRCG_PLUGIN_DIR . 'languages' );
		}
	}

	/**
	 * Dashboard overview.
	 */
	public static function render_dashboard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$stats     = WNRCG_Admin_Visitors::stats();
		$protected = self::get_protected_posts();
		$display   = WNRCG_Settings::display_for();
		?>
		<div class="wrap wnrcg-admin-wrap">
			<?php self::header( 'wnrcg-gate', __( 'Dashboard', 'wp-no-registration-content-gate' ) ); ?>

			<div class="wnrcg-admin-cards">
				<div class="wnrcg-admin-card">
					<p class="wnrcg-admin-card__label"><?php esc_html_e( 'Visitors', 'wp-no-registration-content-gate' ); ?></p>
					<p class="wnrcg-admin-card__value"><?php echo esc_html( number_format_i18n( $stats['visitors'] ) ); ?></p>
					<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=wnrcg-visitors' ) ); ?>"><?php esc_html_e( 'View visitors', 'wp-no-registration-content-gate' ); ?> &rarr;</a></p>
				</div>
				<div class="wnrcg-admin-card">
					<p class="wnrcg-admin-card__label"><?php esc_html_e( 'Downloads recorded', 'wp-no-registration-content-gate' ); ?></p>
					<p class="wnrcg-admin-card__value"><?php echo esc_html( number_format_i18n( $stats['downloads'] ) ); ?></p>
				</div>
				<div class="wnrcg-admin-card">
					<p class="wnrcg-admin-card__label"><?php esc_html_e( 'Happy to be contacted', 'wp-no-registration-content-gate' ); ?></p>
					<p class="wnrcg-admin-card__value"><?php echo esc_html( number_format_i18n( $stats['consented'] ) ); ?></p>
				</div>
				<div class="wnrcg-admin-card">
					<p class="wnrcg-admin-card__label"><?php esc_html_e( 'Form shows as', 'wp-no-registration-content-gate' ); ?></p>
					<p class="wnrcg-admin-card__value wnrcg-admin-card__value--small"><?php echo esc_html( $display === 'page' ? __( 'Separate page', 'wp-no-registration-content-gate' ) : __( 'Pop-up', 'wp-no-registration-content-gate' ) ); ?></p>
					<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=wnrcg-settings' ) ); ?>"><?php esc_html_e( 'Settings', 'wp-no-registration-content-gate' ); ?> &rarr;</a></p>
				</div>
			</div>

			<?php
			$blocked_windows = array(
				1  => __( 'Today', 'wp-no-registration-content-gate' ),
				7  => __( 'Last 7 days', 'wp-no-registration-content-gate' ),
				30 => __( 'Last 30 days', 'wp-no-registration-content-gate' ),
			);
			?>
			<div class="wnrcg-panel" id="wnrcg-blocked-summary">
				<h2><?php esc_html_e( 'Blocked attempts', 'wp-no-registration-content-gate' ); ?></h2>
				<p><?php esc_html_e( 'Reference counts of form submissions that were blocked. This log does not change how the form is protected.', 'wp-no-registration-content-gate' ); ?></p>
				<table class="widefat striped wnrcg-admin-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Period', 'wp-no-registration-content-gate' ); ?></th>
							<th scope="col" class="num"><?php esc_html_e( 'Total', 'wp-no-registration-content-gate' ); ?></th>
							<?php foreach ( WNRCG_Spam_Log::reasons() as $reason ) : ?>
								<th scope="col" class="num"><?php echo esc_html( WNRCG_Spam_Log::reason_label( $reason ) ); ?></th>
							<?php endforeach; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $blocked_windows as $days => $label ) : ?>
							<?php $counts = WNRCG_Spam_Log::counts_since( WNRCG_Spam_Log::window_start_utc( (int) $days ) ); ?>
							<tr>
								<th scope="row"><?php echo esc_html( $label ); ?></th>
								<td class="num"><?php echo esc_html( number_format_i18n( $counts['total'] ) ); ?></td>
								<?php foreach ( WNRCG_Spam_Log::reasons() as $reason ) : ?>
									<td class="num"><?php echo esc_html( number_format_i18n( (int) ( $counts['by_reason'][ $reason ] ?? 0 ) ) ); ?></td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=wnrcg-blocked' ) ); ?>"><?php esc_html_e( 'View blocked attempts', 'wp-no-registration-content-gate' ); ?> &rarr;</a></p>
			</div>

			<div class="wnrcg-panel">
				<h2><?php esc_html_e( 'How gating works', 'wp-no-registration-content-gate' ); ?></h2>
				<ol class="wnrcg-admin-steps">
					<li>
						<?php
						printf(
							/* translators: 1: extension list, 2: CSS class */
							esc_html__( 'Download links ending in %1$s, and any link with the class %2$s, show the form first. The rest of the page stays open.', 'wp-no-registration-content-gate' ),
							'<code>' . esc_html( implode( ', ', WNRCG_Settings::extensions() ) ) . '</code>',
							'<code>.' . esc_html( WNRCG_Settings::optin_class() ) . '</code>'
						);
						?>
					</li>
					<li><?php echo wp_kses( __( 'To gate a specific link or set of links whatever their type, wrap them in <code>[wnrcg_download]…[/wnrcg_download]</code> (add <code>display="page"</code> or <code>display="modal"</code> to override the default).', 'wp-no-registration-content-gate' ), array( 'code' => array() ) ); ?></li>
					<li><?php esc_html_e( 'To gate a whole page, edit it and turn on “Gate the whole page” in the Download gate panel. For part of a page, use the Gated content block or [wnrcg_gated]…[/wnrcg_gated].', 'wp-no-registration-content-gate' ); ?></li>
					<li><?php esc_html_e( 'After the form, a cookie remembers the visitor so later downloads start straight away (and are still counted).', 'wp-no-registration-content-gate' ); ?></li>
				</ol>
				<p class="description">
					<?php
					/* translators: %d: number of gated pages */
					printf( esc_html__( 'Whole-page gates in use: %d.', 'wp-no-registration-content-gate' ), (int) count( $protected ) );
					?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Table of protected content.
	 */
	public static function render_protected_list(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$posts = self::get_protected_posts();
		?>
		<div class="wrap wnrcg-admin-wrap">
			<?php self::header( 'wnrcg-protected', __( 'Gated pages', 'wp-no-registration-content-gate' ) ); ?>
			<p class="description">
				<?php esc_html_e( 'Whole pages gated with “Gate the whole page”. Download links are gated site-wide and are not listed here.', 'wp-no-registration-content-gate' ); ?>
			</p>

			<?php if ( empty( $posts ) ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'No whole pages are gated.', 'wp-no-registration-content-gate' ); ?></p></div>
			<?php else : ?>
				<table class="widefat striped wnrcg-admin-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Title', 'wp-no-registration-content-gate' ); ?></th>
							<th><?php esc_html_e( 'Type', 'wp-no-registration-content-gate' ); ?></th>
							<th><?php esc_html_e( 'Status', 'wp-no-registration-content-gate' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'wp-no-registration-content-gate' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $posts as $post ) : ?>
							<tr>
								<td>
									<strong>
										<a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ); ?>">
											<?php echo esc_html( get_the_title( $post ) ?: __( '(no title)', 'wp-no-registration-content-gate' ) ); ?>
										</a>
									</strong>
								</td>
								<td><?php echo esc_html( get_post_type_object( $post->post_type )->labels->singular_name ?? $post->post_type ); ?></td>
								<td><?php echo esc_html( get_post_status_object( $post->post_status )->label ?? $post->post_status ); ?></td>
								<td>
									<a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ); ?>"><?php esc_html_e( 'Edit', 'wp-no-registration-content-gate' ); ?></a>
									<?php if ( $post->post_status === 'publish' ) : ?>
										| <a href="<?php echo esc_url( get_permalink( $post ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View', 'wp-no-registration-content-gate' ); ?></a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Settings screen.
	 */
	public static function render_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$o   = WNRCG_Settings::all();
		$key = WNRCG_Settings::OPTION_KEY;
		$n   = static fn( string $k ): string => $key . '[' . $k . ']';
		?>
		<div class="wrap wnrcg-admin-wrap">
			<?php self::header( 'wnrcg-settings', __( 'Settings', 'wp-no-registration-content-gate' ) ); ?>
			<p class="wnrcg-help-jump"><a href="<?php echo esc_url( WNRCG_Admin_Help::url() ); ?>"><?php esc_html_e( 'Help: how gating, cookies, spam protection and privacy work', 'wp-no-registration-content-gate' ); ?> &rarr;</a></p>
			<?php settings_errors(); ?>
			<form method="post" action="options.php" class="wnrcg-settings-form">
				<?php settings_fields( 'wnrcg_settings_group' ); ?>
				<input type="hidden" name="<?php echo esc_attr( $n( '_checkboxes' ) ); ?>" value="1" />

				<div class="wnrcg-panel">
					<h2><?php esc_html_e( 'Form text', 'wp-no-registration-content-gate' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="wnrcg_form_title"><?php esc_html_e( 'Form heading', 'wp-no-registration-content-gate' ); ?></label></th>
							<td><input name="<?php echo esc_attr( $n( 'form_title' ) ); ?>" id="wnrcg_form_title" type="text" class="regular-text" value="<?php echo esc_attr( (string) $o['form_title'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="wnrcg_intro_title"><?php esc_html_e( 'Intro heading', 'wp-no-registration-content-gate' ); ?></label></th>
							<td><input name="<?php echo esc_attr( $n( 'intro_title' ) ); ?>" id="wnrcg_intro_title" type="text" class="regular-text" value="<?php echo esc_attr( (string) $o['intro_title'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="wnrcg_intro_text"><?php esc_html_e( 'Intro text (“Why we ask”)', 'wp-no-registration-content-gate' ); ?></label></th>
							<td>
								<?php
								wp_editor(
									(string) $o['intro_text'],
									'wnrcg_intro_text',
									array(
										'textarea_name' => $n( 'intro_text' ),
										'textarea_rows' => 6,
										'media_buttons' => false,
										'teeny'         => true,
									)
								);
								?>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wnrcg_submit_label"><?php esc_html_e( 'Button label', 'wp-no-registration-content-gate' ); ?></label></th>
							<td><input name="<?php echo esc_attr( $n( 'submit_label' ) ); ?>" id="wnrcg_submit_label" type="text" class="regular-text" value="<?php echo esc_attr( (string) $o['submit_label'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="wnrcg_success_message"><?php esc_html_e( 'Thank-you message', 'wp-no-registration-content-gate' ); ?></label></th>
							<td><input name="<?php echo esc_attr( $n( 'success_message' ) ); ?>" id="wnrcg_success_message" type="text" class="large-text" value="<?php echo esc_attr( (string) $o['success_message'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Field labels', 'wp-no-registration-content-gate' ); ?></th>
							<td><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wnrcg-form-fields' ) ); ?>"><?php esc_html_e( 'Edit form fields and labels', 'wp-no-registration-content-gate' ); ?></a></td>
						</tr>
					</table>
				</div>

				<div class="wnrcg-panel">
					<h2><?php esc_html_e( 'Download links and display', 'wp-no-registration-content-gate' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Gate download links', 'wp-no-registration-content-gate' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $n( 'link_gate_enabled' ) ); ?>" value="1" <?php checked( ! empty( $o['link_gate_enabled'] ) ); ?> /> <?php esc_html_e( 'Show the form before matching download links on any page', 'wp-no-registration-content-gate' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><label for="wnrcg_extensions"><?php esc_html_e( 'File extensions', 'wp-no-registration-content-gate' ); ?></label></th>
							<td>
								<input name="<?php echo esc_attr( $n( 'extensions' ) ); ?>" id="wnrcg_extensions" type="text" class="regular-text" value="<?php echo esc_attr( (string) $o['extensions'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Comma-separated. Links on this site whose address ends in one of these are gated (case-insensitive, query strings ignored).', 'wp-no-registration-content-gate' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wnrcg_optin_class"><?php esc_html_e( 'Opt-in CSS class', 'wp-no-registration-content-gate' ); ?></label></th>
							<td>
								<input name="<?php echo esc_attr( $n( 'optin_class' ) ); ?>" id="wnrcg_optin_class" type="text" class="regular-text code" value="<?php echo esc_attr( (string) $o['optin_class'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Any link with this class (or inside a block with this class) is gated whatever its file type.', 'wp-no-registration-content-gate' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Show the form as', 'wp-no-registration-content-gate' ); ?></th>
							<td>
								<fieldset>
									<label><input type="radio" name="<?php echo esc_attr( $n( 'display_mode' ) ); ?>" value="modal" <?php checked( $o['display_mode'], 'modal' ); ?> /> <?php esc_html_e( 'Pop-up (modal) on the same page', 'wp-no-registration-content-gate' ); ?></label><br />
									<label><input type="radio" name="<?php echo esc_attr( $n( 'display_mode' ) ); ?>" value="page" <?php checked( $o['display_mode'], 'page' ); ?> /> <?php esc_html_e( 'Separate page, then the download starts', 'wp-no-registration-content-gate' ); ?></label>
								</fieldset>
								<p class="description"><?php esc_html_e( 'Site-wide default. Each page, block or [wnrcg_download display="…"] shortcode can override it.', 'wp-no-registration-content-gate' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wnrcg_form_page_id"><?php esc_html_e( 'Form page', 'wp-no-registration-content-gate' ); ?></label></th>
							<td>
								<?php
								wp_dropdown_pages(
									array(
										'name'              => esc_attr( $n( 'form_page_id' ) ),
										'id'                => 'wnrcg_form_page_id',
										'selected'          => (int) $o['form_page_id'],
										'show_option_none'  => esc_html__( 'Built-in (no page needed)', 'wp-no-registration-content-gate' ),
										'option_none_value' => '0',
									)
								);
								?>
								<p class="description"><?php esc_html_e( 'Only used for “separate page” mode. Leave as built-in, or pick a page that contains the [wnrcg_form] shortcode to use your theme’s layout.', 'wp-no-registration-content-gate' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="wnrcg-panel">
					<h2><?php esc_html_e( 'Returning visitors', 'wp-no-registration-content-gate' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="wnrcg_cookie_days"><?php esc_html_e( 'Remember visitors for (days)', 'wp-no-registration-content-gate' ); ?></label></th>
							<td><input name="<?php echo esc_attr( $n( 'cookie_days' ) ); ?>" id="wnrcg_cookie_days" type="number" min="1" max="3650" class="small-text" value="<?php echo esc_attr( (string) $o['cookie_days'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Username style', 'wp-no-registration-content-gate' ); ?></th>
							<td>
								<fieldset>
									<legend class="screen-reader-text"><?php esc_html_e( 'Username style', 'wp-no-registration-content-gate' ); ?></legend>
									<label><input type="radio" name="<?php echo esc_attr( $n( 'username_style' ) ); ?>" value="prefixed" <?php checked( WNRCG_Settings::sanitize_username_style( $o['username_style'] ?? '' ), WNRCG_Settings::USERNAME_PREFIXED ); ?> /> <?php esc_html_e( 'Prefixed name (default), e.g. wnrcg-jane-smith', 'wp-no-registration-content-gate' ); ?></label><br />
									<label><input type="radio" name="<?php echo esc_attr( $n( 'username_style' ) ); ?>" value="numbered" <?php checked( WNRCG_Settings::sanitize_username_style( $o['username_style'] ?? '' ), WNRCG_Settings::USERNAME_NUMBERED ); ?> /> <?php esc_html_e( 'Numbered, e.g. wnrcg-visitor-000123', 'wp-no-registration-content-gate' ); ?></label><br />
									<label><input type="radio" name="<?php echo esc_attr( $n( 'username_style' ) ); ?>" value="random" <?php checked( WNRCG_Settings::sanitize_username_style( $o['username_style'] ?? '' ), WNRCG_Settings::USERNAME_RANDOM ); ?> /> <?php esc_html_e( 'Random, e.g. wnrcg_xxxxxxxxxxxx', 'wp-no-registration-content-gate' ); ?></label>
								</fieldset>
								<p class="description"><?php esc_html_e( 'Only new visitor accounts are affected; existing usernames are not changed. The WordPress login is never based on the email address, so it does not appear in author slugs or similar public URLs. The display name remains the name the visitor entered. If a prefixed name is already taken, -2, -3 and so on are tried until one is free. The “wnrcg-” prefix shows that the account was created by this plugin.', 'wp-no-registration-content-gate' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Existing accounts', 'wp-no-registration-content-gate' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $n( 'update_display_name' ) ); ?>" value="1" <?php checked( ! empty( $o['update_display_name'] ) ); ?> /> <?php esc_html_e( 'Update the display name of existing (non-downloader) accounts when they use the form', 'wp-no-registration-content-gate' ); ?></label>
							</td>
						</tr>
					</table>
				</div>

				<div class="wnrcg-panel">
					<h2><?php esc_html_e( 'Spam protection', 'wp-no-registration-content-gate' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Honeypot', 'wp-no-registration-content-gate' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $n( 'honeypot' ) ); ?>" value="1" <?php checked( ! empty( $o['honeypot'] ) ); ?> /> <?php esc_html_e( 'Add a hidden field that only bots fill in', 'wp-no-registration-content-gate' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Rate limit', 'wp-no-registration-content-gate' ); ?></th>
							<td>
								<?php
								printf(
									/* translators: 1: count input, 2: minutes input */
									esc_html__( '%1$s submissions per IP address every %2$s minutes', 'wp-no-registration-content-gate' ),
									'<input name="' . esc_attr( $n( 'rate_limit_count' ) ) . '" type="number" min="1" class="small-text" value="' . esc_attr( (string) $o['rate_limit_count'] ) . '" aria-label="' . esc_attr__( 'Submissions', 'wp-no-registration-content-gate' ) . '" />',
									'<input name="' . esc_attr( $n( 'rate_limit_minutes' ) ) . '" type="number" min="1" class="small-text" value="' . esc_attr( (string) $o['rate_limit_minutes'] ) . '" aria-label="' . esc_attr__( 'Minutes', 'wp-no-registration-content-gate' ) . '" />'
								);
								?>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wnrcg_ts_site"><?php esc_html_e( 'Cloudflare Turnstile site key', 'wp-no-registration-content-gate' ); ?></label></th>
							<td><input name="<?php echo esc_attr( $n( 'turnstile_site_key' ) ); ?>" id="wnrcg_ts_site" type="text" class="regular-text code" value="<?php echo esc_attr( (string) $o['turnstile_site_key'] ); ?>" autocomplete="off" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="wnrcg_ts_secret"><?php esc_html_e( 'Turnstile secret key', 'wp-no-registration-content-gate' ); ?></label></th>
							<td>
								<input name="<?php echo esc_attr( $n( 'turnstile_secret_key' ) ); ?>" id="wnrcg_ts_secret" type="password" class="regular-text code" value="<?php echo esc_attr( (string) $o['turnstile_secret_key'] ); ?>" autocomplete="new-password" />
								<p class="description"><?php esc_html_e( 'Optional. Turnstile is only used when both keys are filled in.', 'wp-no-registration-content-gate' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Blocked-attempts log', 'wp-no-registration-content-gate' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $n( 'spam_log_enabled' ) ); ?>" value="1" <?php checked( ! empty( $o['spam_log_enabled'] ) ); ?> /> <?php esc_html_e( 'Record blocked form submissions for reference (on by default)', 'wp-no-registration-content-gate' ); ?></label>
								<p class="description"><?php esc_html_e( 'Stores the time, the reason, the page URL, a partially masked IP address and a truncated browser string. Names, email addresses and form answers are not stored.', 'wp-no-registration-content-gate' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wnrcg_spam_log_days"><?php esc_html_e( 'Keep blocked-attempt rows for (days)', 'wp-no-registration-content-gate' ); ?></label></th>
							<td>
								<input name="<?php echo esc_attr( $n( 'spam_log_days' ) ); ?>" id="wnrcg_spam_log_days" type="number" min="1" max="365" class="small-text" value="<?php echo esc_attr( (string) $o['spam_log_days'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Older rows are deleted automatically, and at most the latest 1,000 rows are kept.', 'wp-no-registration-content-gate' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<div class="wnrcg-panel">
					<h2><?php esc_html_e( 'Privacy and data', 'wp-no-registration-content-gate' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="wnrcg_retention"><?php esc_html_e( 'Keep visitor data for (months)', 'wp-no-registration-content-gate' ); ?></label></th>
							<td>
								<input name="<?php echo esc_attr( $n( 'retention_months' ) ); ?>" id="wnrcg_retention" type="number" min="1" max="240" class="small-text" value="<?php echo esc_attr( (string) $o['retention_months'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Counted from the visitor’s last download. Only download-only accounts are ever removed.', 'wp-no-registration-content-gate' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Automatic purge', 'wp-no-registration-content-gate' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $n( 'auto_purge' ) ); ?>" value="1" <?php checked( ! empty( $o['auto_purge'] ) ); ?> /> <?php esc_html_e( 'Delete expired download-only accounts automatically once a day', 'wp-no-registration-content-gate' ); ?></label>
								<p class="description">
									<?php esc_html_e( 'Off by default. You can always preview and purge by hand on the Retention screen.', 'wp-no-registration-content-gate' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="wnrcg_privacy_text"><?php esc_html_e( 'Privacy policy text', 'wp-no-registration-content-gate' ); ?></label></th>
							<td>
								<textarea name="<?php echo esc_attr( $n( 'privacy_text' ) ); ?>" id="wnrcg_privacy_text" rows="5" class="large-text"><?php echo esc_textarea( (string) $o['privacy_text'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Suggested wording for your privacy policy. It also appears in Settings → Privacy → Policy guide.', 'wp-no-registration-content-gate' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'On uninstall', 'wp-no-registration-content-gate' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $n( 'delete_on_uninstall' ) ); ?>" value="1" <?php checked( ! empty( $o['delete_on_uninstall'] ) ); ?> /> <?php esc_html_e( 'Delete visitor data (download-only accounts and all form answers) when the plugin is deleted', 'wp-no-registration-content-gate' ); ?></label>
								<p class="description"><?php esc_html_e( 'Off by default: settings are removed but visitors and their answers are kept.', 'wp-no-registration-content-gate' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<?php submit_button( __( 'Save settings', 'wp-no-registration-content-gate' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * @return WP_Post[]
	 */
	private static function get_protected_posts(): array {
		$query = new WP_Query(
			array(
				'post_type'              => WNRCG_Meta::post_types(),
				'post_status'            => array( 'publish', 'draft', 'future', 'private', 'pending' ),
				'posts_per_page'         => -1,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'meta_key'               => WNRCG_Meta::META_KEY,
				'meta_value'             => '1',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return $query->posts;
	}

	/**
	 * Users with at least one unlock timestamp.
	 */
	private static function count_users_with_unlock_meta(): int {
		$user_query = new WP_User_Query(
			array(
				'meta_key'     => 'wnrcg_download_count',
				'meta_compare' => 'EXISTS',
				'fields'       => 'ID',
				'number'       => 1,
				'count_total'  => true,
			)
		);

		return (int) $user_query->get_total();
	}

	/**
	 * Show “Content gate” under title in Pages/Posts list.
	 *
	 * @param string[] $states States.
	 * @param WP_Post  $post   Post.
	 * @return string[]
	 */
	public static function post_state_label( array $states, WP_Post $post ): array {
		if ( ! in_array( $post->post_type, WNRCG_Meta::post_types(), true ) ) {
			return $states;
		}

		if ( WNRCG_Meta::is_protected( (int) $post->ID ) ) {
			$states['wnrcg_protected'] = __( 'Gated page', 'wp-no-registration-content-gate' );
		}

		return $states;
	}

	/**
	 * @param string[] $columns Columns.
	 * @return string[]
	 */
	public static function list_table_column( array $columns ): array {
		$columns['wnrcg_gate'] = __( 'Gate', 'wp-no-registration-content-gate' );
		return $columns;
	}

	/**
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function list_table_column_render( string $column, int $post_id ): void {
		if ( $column !== 'wnrcg_gate' ) {
			return;
		}

		if ( WNRCG_Meta::is_protected( $post_id ) ) {
			echo '<span class="wnrcg-admin-badge">' . esc_html__( 'Whole page', 'wp-no-registration-content-gate' ) . '</span>';
		} else {
			echo '<span class="wnrcg-admin-badge wnrcg-admin-badge--muted">' . esc_html__( 'Open', 'wp-no-registration-content-gate' ) . '</span>';
		}
	}
}