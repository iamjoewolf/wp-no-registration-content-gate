<?php
/**
 * Protected page meta (Block + Classic editors).
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Meta
 */
class WNRCG_Meta {

	public const META_KEY = '_wnrcg_protected_page';

	public const DISPLAY_META_KEY = '_wnrcg_display';

	public const LINK_GATE_META_KEY = '_wnrcg_link_gate_off';

	/**
	 * Post types that can be protected.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		$types = array( 'page', 'post' );

		/**
		 * Filter post types that support the content gate.
		 *
		 * @param string[] $types Post type names.
		 */
		return apply_filters( 'wnrcg_protected_post_types', $types );
	}

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_meta' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ), 10, 2 );
	}

	/**
	 * Register post meta for REST (block editor).
	 */
	public static function register_meta(): void {
		foreach ( self::post_types() as $post_type ) {
			register_post_meta(
				$post_type,
				self::META_KEY,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '0',
					'show_in_rest'      => true,
					'sanitize_callback' => array( __CLASS__, 'sanitize_meta' ),
					'auth_callback'     => static function (): bool {
						return current_user_can( 'edit_posts' );
					},
				)
			);
			register_post_meta(
				$post_type,
				self::DISPLAY_META_KEY,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'show_in_rest'      => true,
					'sanitize_callback' => static fn( $v ) => WNRCG_Settings::sanitize_display( $v, true ),
					'auth_callback'     => static function (): bool {
						return current_user_can( 'edit_posts' );
					},
				)
			);
			register_post_meta(
				$post_type,
				self::LINK_GATE_META_KEY,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '0',
					'show_in_rest'      => true,
					'sanitize_callback' => array( __CLASS__, 'sanitize_meta' ),
					'auth_callback'     => static function (): bool {
						return current_user_can( 'edit_posts' );
					},
				)
			);
		}
	}

	/**
	 * Per-page display override (modal|page) or '' for the global default.
	 */
	public static function display_override( int $post_id ): string {
		return WNRCG_Settings::sanitize_display( get_post_meta( $post_id, self::DISPLAY_META_KEY, true ), true );
	}

	/**
	 * Whether download-link gating is switched off for this page.
	 */
	public static function link_gate_disabled( int $post_id ): bool {
		return get_post_meta( $post_id, self::LINK_GATE_META_KEY, true ) === '1';
	}

	/**
	 * Sanitize protected flag.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_meta( $value ): string {
		return ( $value === '1' || $value === 1 || $value === true ) ? '1' : '0';
	}

	/**
	 * Whether a post is protected.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function is_protected( int $post_id ): bool {
		return get_post_meta( $post_id, self::META_KEY, true ) === '1';
	}

	/**
	 * Meta boxes for classic and block editor screens.
	 */
	public static function add_meta_boxes(): void {
		foreach ( self::post_types() as $post_type ) {
			add_meta_box(
				'wnrcg_protected',
				__( 'Content gate', 'wp-no-registration-content-gate' ),
				array( __CLASS__, 'render_meta_box' ),
				$post_type,
				'side',
				'default',
				array( '__back_compat_meta_box' => true ) // Block editor uses the document panel instead.
			);
		}
	}

	/**
	 * Meta box UI.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( 'wnrcg_save_protected', 'wnrcg_protected_nonce' );
		$checked  = self::is_protected( (int) $post->ID );
		$display  = self::display_override( (int) $post->ID );
		$link_off = self::link_gate_disabled( (int) $post->ID );
		?>
		<p>
			<label>
				<input type="checkbox" name="wnrcg_link_gate_off" value="1" <?php checked( $link_off ); ?> />
				<?php esc_html_e( 'Don’t gate download links on this page', 'wp-no-registration-content-gate' ); ?>
			</label>
		</p>
		<p>
			<label>
				<input type="checkbox" name="wnrcg_protected_page" value="1" <?php checked( $checked ); ?> />
				<?php esc_html_e( 'Gate the whole page (hide content until the form is completed)', 'wp-no-registration-content-gate' ); ?>
			</label>
		</p>
		<p>
			<label for="wnrcg_display"><?php esc_html_e( 'Show the form as', 'wp-no-registration-content-gate' ); ?></label><br />
			<select name="wnrcg_display" id="wnrcg_display">
				<option value="" <?php selected( $display, '' ); ?>><?php esc_html_e( 'Site default', 'wp-no-registration-content-gate' ); ?></option>
				<option value="modal" <?php selected( $display, 'modal' ); ?>><?php esc_html_e( 'Pop-up (modal)', 'wp-no-registration-content-gate' ); ?></option>
				<option value="page" <?php selected( $display, 'page' ); ?>><?php esc_html_e( 'Separate page', 'wp-no-registration-content-gate' ); ?></option>
			</select>
		</p>
		<p class="description">
			<?php esc_html_e( 'Download links (PDF, DOC…) are gated automatically. To gate only part of a page use the Gated content block or [wnrcg_gated] shortcode.', 'wp-no-registration-content-gate' ); ?>
		</p>
		<?php if ( current_user_can( 'manage_options' ) ) : ?>
			<p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wnrcg-protected' ) ); ?>">
					<?php esc_html_e( 'View all protected content', 'wp-no-registration-content-gate' ); ?>
				</a>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Save meta box.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function save_meta_box( int $post_id, WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! in_array( $post->post_type, self::post_types(), true ) ) {
			return;
		}

		if ( ! isset( $_POST['wnrcg_protected_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wnrcg_protected_nonce'] ) ), 'wnrcg_save_protected' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$protected = isset( $_POST['wnrcg_protected_page'] ) ? '1' : '0';
		update_post_meta( $post_id, self::META_KEY, $protected );
		update_post_meta( $post_id, self::LINK_GATE_META_KEY, isset( $_POST['wnrcg_link_gate_off'] ) ? '1' : '0' );
		$display = isset( $_POST['wnrcg_display'] ) ? WNRCG_Settings::sanitize_display( sanitize_text_field( wp_unslash( (string) $_POST['wnrcg_display'] ) ), true ) : '';
		update_post_meta( $post_id, self::DISPLAY_META_KEY, $display );
	}
}