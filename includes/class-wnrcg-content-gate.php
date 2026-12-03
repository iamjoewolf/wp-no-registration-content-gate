<?php
/**
 * Optional whole-page gating (off by default; link gating is the default).
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Content_Gate
 */
class WNRCG_Content_Gate {

	/**
	 * Register content filters.
	 */
	public static function init(): void {
		add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 1 );
		add_filter( 'the_excerpt', array( __CLASS__, 'filter_excerpt' ), 1 );
		add_filter( 'render_block', array( __CLASS__, 'filter_post_content_block' ), 1, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect_to_form_page' ), 5 );
	}

	/**
	 * Whole-page gate in "separate page" mode: send the visitor to the form, then back.
	 */
	public static function maybe_redirect_to_form_page(): void {
		if ( ! is_singular( WNRCG_Meta::post_types() ) ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( ! WNRCG_Meta::is_protected( $post_id ) || self::access_granted( $post_id ) ) {
			return;
		}
		if ( WNRCG_Settings::display_for( WNRCG_Meta::display_override( $post_id ) ) !== WNRCG_Settings::DISPLAY_PAGE ) {
			return;
		}
		nocache_headers();
		wp_safe_redirect( WNRCG_Frontend::form_url( '', (string) get_permalink( $post_id ), $post_id ) );
		exit;
	}

	/**
	 * Placeholder for a gated whole page.
	 */
	private static function whole_page_placeholder( int $post_id ): string {
		return WNRCG_Form::placeholder( $post_id, WNRCG_Settings::display_for( WNRCG_Meta::display_override( $post_id ) ), true );
	}

	/**
	 * Whether the post has a whole-page gate or gated sections.
	 */
	public static function post_has_any_gate( int $post_id ): bool {
		return $post_id > 0 && ( WNRCG_Meta::is_protected( $post_id ) || self::post_has_gated_sections( $post_id ) );
	}

	/**
	 * Whether the current visitor may see protected content for a post.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function access_granted( int $post_id ): bool {
		if ( WNRCG_Frontend::bypass() ) {
			return true;
		}

		return WNRCG_Cookie::is_valid_for_request();
	}

	/**
	 * Strip protected body content from the_content.
	 *
	 * @param string $content Post content.
	 */
	public static function filter_content( string $content ): string {
		$post = get_post();
		if ( ! $post instanceof WP_Post ) {
			return $content;
		}

		if ( ! WNRCG_Meta::is_protected( (int) $post->ID ) ) {
			return $content;
		}

		if ( self::access_granted( (int) $post->ID ) ) {
			return $content;
		}

		if ( ! is_main_query() && ! apply_filters( 'wnrcg_gate_filter_secondary_loops', false, $post ) ) {
			return $content;
		}

		if ( ! in_the_loop() ) {
			return $content;
		}

		return self::whole_page_placeholder( (int) $post->ID );
	}

	/**
	 * Avoid leaking protected text in excerpts.
	 *
	 * @param string $excerpt Excerpt.
	 */
	public static function filter_excerpt( string $excerpt ): string {
		$post = get_post();
		if ( ! $post instanceof WP_Post || ! WNRCG_Meta::is_protected( (int) $post->ID ) ) {
			return $excerpt;
		}

		if ( self::access_granted( (int) $post->ID ) ) {
			return $excerpt;
		}

		if ( self::post_has_gated_sections( (int) $post->ID ) ) {
			return '';
		}

		return '';
	}

	/**
	 * Hide core/post-content block output when gated.
	 *
	 * @param string $block_content Rendered block.
	 * @param array  $block         Block data.
	 */
	public static function filter_post_content_block( string $block_content, array $block ): string {
		if ( ( $block['blockName'] ?? '' ) !== 'core/post-content' ) {
			return $block_content;
		}

		$post_id = get_queried_object_id();
		if ( $post_id < 1 || ! WNRCG_Meta::is_protected( $post_id ) ) {
			return $block_content;
		}

		if ( self::access_granted( $post_id ) ) {
			return $block_content;
		}

		return self::whole_page_placeholder( $post_id );
	}

	/**
	 * Whether the post uses block-level or shortcode-level gates.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function post_has_gated_sections( int $post_id ): bool {
		$content = (string) get_post_field( 'post_content', $post_id );
		if ( $content === '' ) {
			return false;
		}

		if ( str_contains( $content, 'wp:wnrcg/gated-content' ) ) {
			return true;
		}

		return (bool) preg_match( '/\[wnrcg_gated[\]\s]/', $content );
	}

	/**
	 * Whether the front end should load gate styles for this post.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function needs_gate_assets( int $post_id ): bool {
		if ( self::access_granted( $post_id ) ) {
			return false;
		}

		return WNRCG_Meta::is_protected( $post_id ) || self::post_has_gated_sections( $post_id );
	}
}