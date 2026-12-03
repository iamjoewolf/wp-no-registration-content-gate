<?php
/**
 * Front end: link gating script, modal, separate form page, [wnrcg_download] and [wnrcg_form] shortcodes.
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Frontend
 */
class WNRCG_Frontend {

	public const QUERY_VAR = 'wnrcg_gate';

	private static bool $modal_printed = false;

	private static bool $form_page_rendered = false;

	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_head', array( __CLASS__, 'print_early_script' ), 0 );
		add_action( 'wp_footer', array( __CLASS__, 'print_modal' ), 5 );
		add_filter( 'the_content', array( __CLASS__, 'mark_content_links' ), 12 );
		add_filter( 'widget_text', array( __CLASS__, 'mark_content_links' ), 12 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render_builtin_form_page' ), 1 );
		add_shortcode( 'wnrcg_download', array( __CLASS__, 'shortcode_download' ) );
		add_shortcode( 'wnrcg_form', array( __CLASS__, 'shortcode_form' ) );
	}

	/**
	 * @param string[] $vars Vars.
	 * @return string[]
	 */
	public static function query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * Logged-in users are never gated (filterable).
	 */
	public static function bypass(): bool {
		return (bool) apply_filters( 'wnrcg_bypass_gate', is_user_logged_in() );
	}

	/**
	 * Separate form page URL.
	 *
	 * @param string $file_url   Download URL.
	 * @param string $return_url Page to return to.
	 * @param int    $post_id    Gated post (page/section gate).
	 */
	public static function form_url( string $file_url = '', string $return_url = '', int $post_id = 0 ): string {
		$page_id = (int) WNRCG_Settings::get( 'form_page_id', 0 );
		$base    = ( $page_id > 0 && get_post_status( $page_id ) === 'publish' ) ? (string) get_permalink( $page_id ) : home_url( '/' );
		$args    = array( self::QUERY_VAR => '1' );
		if ( $file_url !== '' ) {
			$args['wnrcg_file'] = rawurlencode( $file_url );
		}
		if ( $return_url !== '' ) {
			$args['wnrcg_return'] = rawurlencode( $return_url );
		}
		if ( $post_id > 0 ) {
			$args['wnrcg_post'] = $post_id;
		}
		return add_query_arg( $args, $base );
	}

	/**
	 * Whether this request is the separate form page.
	 */
	public static function is_form_page(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing flag.
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) ) {
			return false;
		}
		$page_id = (int) WNRCG_Settings::get( 'form_page_id', 0 );
		return $page_id < 1 || is_page( $page_id );
	}

	/**
	 * Page-level display override, or ''.
	 */
	private static function page_display_override(): string {
		if ( ! is_singular() ) {
			return '';
		}
		return WNRCG_Meta::display_override( (int) get_queried_object_id() );
	}

	/**
	 * Whether link gating runs on the current view.
	 */
	public static function link_gate_active(): bool {
		if ( ! WNRCG_Settings::get( 'link_gate_enabled', true ) ) {
			return false;
		}
		if ( is_singular() && WNRCG_Meta::link_gate_disabled( (int) get_queried_object_id() ) ) {
			return false;
		}
		return (bool) apply_filters( 'wnrcg_link_gate_active', true );
	}

	public static function enqueue(): void {
		if ( self::bypass() && ! self::is_form_page() ) {
			return;
		}

		wp_enqueue_style( 'wnrcg-gate', plugins_url( 'assets/gate.css', WNRCG_PLUGIN_FILE ), array(), WNRCG_VERSION );
		wp_enqueue_script( 'wnrcg-gate', plugins_url( 'assets/js/gate.js', WNRCG_PLUGIN_FILE ), array(), WNRCG_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );

		$config = array(
				'restUrl'       => esc_url_raw( rest_url( WNRCG_Rest::NAMESPACE . '/' ) ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'linkGate'      => self::link_gate_active() && ! self::bypass(),
				'extensions'    => WNRCG_Settings::extensions(),
				'optinClass'    => WNRCG_Settings::optin_class(),
				'optinClasses'  => WNRCG_Settings::optin_classes(),
				'display'       => WNRCG_Settings::display_for( self::page_display_override() ),
				'formUrl'       => self::form_url(),
				'flagCookie'    => WNRCG_FLAG_COOKIE_NAME,
				'turnstile'     => WNRCG_Settings::turnstile_enabled(),
				'i18n'          => array(
					/* translators: %s: field label */
					'required'     => __( 'Please complete: %s', 'wp-no-registration-content-gate' ),
					'email'        => __( 'Please enter a valid email address.', 'wp-no-registration-content-gate' ),
					'generic'      => __( 'Something went wrong. Please try again.', 'wp-no-registration-content-gate' ),
					'sending'      => __( 'Sending…', 'wp-no-registration-content-gate' ),
					'downloadNow'  => __( 'Download now', 'wp-no-registration-content-gate' ),
					'back'         => __( 'Back to the page you were on', 'wp-no-registration-content-gate' ),
					'invalidFile'  => __( 'This download link is not valid.', 'wp-no-registration-content-gate' ),
				),
		);
		wp_add_inline_script( 'wnrcg-gate', 'window.wnrcgConfig = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Modal container + form, once per page, for visitors who may need it.
	 */
	public static function print_modal(): void {
		if ( self::$modal_printed || self::bypass() || self::is_form_page() || self::$form_page_rendered ) {
			return;
		}
		if ( ! self::link_gate_active() && ! ( is_singular() && WNRCG_Content_Gate::post_has_any_gate( (int) get_queried_object_id() ) ) ) {
			return;
		}
		self::$modal_printed = true;
		?>
		<div class="wnrcg-modal" id="wnrcg-modal" hidden>
			<div class="wnrcg-modal__backdrop" data-wnrcg-close></div>
			<div class="wnrcg-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="wnrcg-modal-title" aria-describedby="wnrcg-modal-intro" tabindex="-1">
				<button type="button" class="wnrcg-modal__close" data-wnrcg-close aria-label="<?php esc_attr_e( 'Close', 'wp-no-registration-content-gate' ); ?>">
					<span aria-hidden="true">&times;</span>
				</button>
				<?php
				echo WNRCG_Form::render( array( 'context' => 'modal', 'uid' => 'wnrcg-modal' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Read and validate the form-page query parameters.
	 *
	 * @return array{file_url: string, return_url: string, post_id: int, error: string}
	 */
	private static function form_page_args(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only display parameters.
		$file   = isset( $_GET['wnrcg_file'] ) ? WNRCG_Rest::clean_url( wp_unslash( (string) $_GET['wnrcg_file'] ) ) : '';
		$return = isset( $_GET['wnrcg_return'] ) ? WNRCG_Rest::clean_url( wp_unslash( (string) $_GET['wnrcg_return'] ) ) : '';
		$post   = isset( $_GET['wnrcg_post'] ) ? absint( $_GET['wnrcg_post'] ) : 0;
		// phpcs:enable

		$error = '';
		if ( $file !== '' && ! WNRCG_Rest::is_local_url( $file ) ) {
			$file  = '';
			$error = __( 'This download link is not valid.', 'wp-no-registration-content-gate' );
		}
		$return = $return !== '' ? wp_validate_redirect( $return, home_url( '/' ) ) : '';
		if ( $post > 0 && ! WNRCG_Content_Gate::post_has_any_gate( $post ) ) {
			$post = 0;
		}
		if ( $return === '' && $post > 0 ) {
			$return = (string) get_permalink( $post );
		}

		return array(
			'file_url'   => $file,
			'return_url' => $return,
			'post_id'    => $post,
			'error'      => $error,
		);
	}

	/**
	 * Form markup for the separate page.
	 */
	public static function form_page_markup(): string {
		self::$form_page_rendered = true;
		$args                     = self::form_page_args();
		$html = '';
		if ( $args['error'] !== '' ) {
			$html .= '<div class="wnrcg-form__errors" role="alert"><p>' . esc_html( $args['error'] ) . '</p></div>';
		}
		if ( self::bypass() || ( WNRCG_Cookie::is_valid_for_request() && ( $args['file_url'] !== '' || $args['post_id'] > 0 ) ) ) {
			// Already known: go straight on.
			if ( $args['file_url'] !== '' ) {
				$html .= '<p><a class="wnrcg-button" href="' . esc_url( $args['file_url'] ) . '">' . esc_html__( 'Download now', 'wp-no-registration-content-gate' ) . '</a></p>';
			}
			if ( $args['return_url'] !== '' ) {
				$html .= '<p><a href="' . esc_url( $args['return_url'] ) . '">' . esc_html__( 'Back to the page you were on', 'wp-no-registration-content-gate' ) . '</a></p>';
			}
			return '<div class="wnrcg-page-form">' . $html . '</div>';
		}
		$html .= WNRCG_Form::render(
			array(
				'context'    => 'page',
				'post_id'    => $args['post_id'],
				'file_url'   => $args['file_url'],
				'return_url' => $args['return_url'],
			)
		);
		return '<div class="wnrcg-page-form">' . $html . '</div>';
	}

	/**
	 * [wnrcg_form] – place on the page chosen as "Form page" in settings.
	 */
	public static function shortcode_form(): string {
		return self::form_page_markup();
	}

	/**
	 * Built-in form page (no WordPress page needed): /?wnrcg_gate=1&wnrcg_file=…&wnrcg_return=…
	 */
	public static function maybe_render_builtin_form_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) ) {
			return;
		}
		$page_id = (int) WNRCG_Settings::get( 'form_page_id', 0 );
		if ( $page_id > 0 && get_post_status( $page_id ) === 'publish' ) {
			if ( ! is_page( $page_id ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$query = array_map( 'sanitize_text_field', wp_unslash( array_intersect_key( $_GET, array_flip( array( self::QUERY_VAR, 'wnrcg_file', 'wnrcg_return', 'wnrcg_post' ) ) ) ) );
				wp_safe_redirect( add_query_arg( $query, (string) get_permalink( $page_id ) ) );
				exit;
			}
			return; // The page's [wnrcg_form] shortcode renders the form.
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		status_header( 200 );
		$title = (string) WNRCG_Settings::get( 'form_title', '' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="robots" content="noindex, nofollow" />
	<title><?php echo esc_html( $title . ' – ' . get_bloginfo( 'name' ) ); ?></title>
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'wnrcg-standalone' ); ?>>
<?php wp_body_open(); ?>
<main class="wnrcg-standalone__main" id="main">
	<p class="wnrcg-standalone__site"><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></a></p>
	<?php echo self::form_page_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
</main>
<?php wp_footer(); ?>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Tiny matching config for the head-inlined early click listener.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function early_config(): ?array {
		if ( self::bypass() && ! self::is_form_page() ) {
			return null;
		}
		return array(
			'linkGate'      => self::link_gate_active() && ! self::bypass(),
			'extensions'    => WNRCG_Settings::extensions(),
			'optinClasses'  => WNRCG_Settings::optin_classes(),
			'flagCookie'    => WNRCG_FLAG_COOKIE_NAME,
		);
	}

	/**
	 * Inline a capture-phase click listener in wp_head (not deferred or async)
	 * so gated links cannot navigate away before gate.js loads. Works even when
	 * an optimisation plugin defers other scripts.
	 */
	public static function print_early_script(): void {
		$cfg = self::early_config();
		if ( $cfg === null ) {
			return;
		}

		$path = WNRCG_PLUGIN_DIR . 'assets/js/early.js';
		$body = is_readable( $path ) ? (string) file_get_contents( $path ) : '';
		$code = 'window.wnrcgEarly=window.wnrcgEarly||{q:[],ready:false,cfg:' . wp_json_encode( $cfg ) . '};' . $body;

		if ( function_exists( 'wp_print_inline_script_tag' ) ) {
			wp_print_inline_script_tag( $code, array( 'id' => 'wnrcg-early-js' ) );
			return;
		}

		echo '<script id="wnrcg-early-js">' . $code . '</script>' . "
"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Mark <a> tags that should be gated, so the early script can match cheaply.
	 *
	 * @param string $html HTML fragment.
	 * @param bool   $all  If true, mark every http(s) link (used inside [wnrcg_download]).
	 */
	public static function mark_anchors( string $html, bool $all = false ): string {
		if ( $html === '' || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $html;
		}

		$processor  = new WP_HTML_Tag_Processor( $html );
		$changed    = false;
		$extensions = WNRCG_Settings::extensions();
		$classes    = WNRCG_Settings::optin_classes();
		$link_gate  = self::link_gate_active();
		$home_host  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		while ( $processor->next_tag( 'a' ) ) {
			if ( $processor->get_attribute( 'data-wnrcg-gated' ) ) {
				continue;
			}
			$href = (string) $processor->get_attribute( 'href' );
			if ( $href === '' || str_starts_with( $href, '#' ) ) {
				continue;
			}

			$mark = $all;
			if ( ! $mark ) {
				$class_attr = ' ' . (string) $processor->get_attribute( 'class' ) . ' ';
				foreach ( $classes as $class ) {
					if ( $class !== '' && str_contains( $class_attr, ' ' . $class . ' ' ) ) {
						$mark = true;
						break;
					}
				}
			}
			if ( ! $mark && $link_gate ) {
				$parts = wp_parse_url( $href );
				$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : $home_host;
				$path  = (string) ( $parts['path'] ?? '' );
				if ( $path === '' && ! isset( $parts['host'] ) ) {
					$path = (string) strtok( $href, '?#' );
				}
				$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
				if ( $host === $home_host && $ext !== '' && in_array( $ext, $extensions, true ) ) {
					$mark = true;
				}
			}

			if ( $mark ) {
				$processor->set_attribute( 'data-wnrcg-gated', '1' );
				$changed = true;
			}
		}

		return $changed ? $processor->get_updated_html() : $html;
	}

	/**
	 * Flag same-origin download links and opt-in-class links in post/widget content.
	 */
	public static function mark_content_links( string $content ): string {
		if ( self::bypass() ) {
			return $content;
		}
		return self::mark_anchors( $content, false );
	}

	/**
	 * [wnrcg_download display="modal|page"] … links … [/wnrcg_download]
	 * Gates every link inside, whatever its file type.
	 *
	 * @param array<string, string>|string $atts    Attributes.
	 * @param string|null                  $content Enclosed content.
	 */
	public static function shortcode_download( $atts, ?string $content = null ): string {
		$atts    = shortcode_atts( array( 'display' => '' ), is_array( $atts ) ? $atts : array(), 'wnrcg_download' );
		$display = WNRCG_Settings::sanitize_display( $atts['display'], true );
		$inner   = self::mark_anchors( do_shortcode( (string) $content ), true );
		$tag     = preg_match( '/<(p|div|ul|ol|figure|table|h[1-6])[\s>]/i', $inner ) ? 'div' : 'span';

		return sprintf(
			'<%1$s class="wnrcg-download-group" data-wnrcg-gate="1"%2$s>%3$s</%1$s>',
			$tag,
			$display !== '' ? ' data-wnrcg-display="' . esc_attr( $display ) . '"' : '',
			$inner
		);
	}
}
