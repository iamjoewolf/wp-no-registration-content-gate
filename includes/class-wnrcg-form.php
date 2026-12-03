<?php
/**
 * Form markup shared by the modal, the separate form page and page/section gates.
 *
 * @package WNRCG
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WNRCG_Form
 */
class WNRCG_Form {

	/**
	 * Instance counter so IDs stay unique if the form appears more than once.
	 */
	private static int $instance = 0;

	/**
	 * Render the form.
	 *
	 * @param array<string, mixed> $args {
	 *     @type string $context    modal|page.
	 *     @type int    $post_id    Gated post ID (page/section gates), 0 for downloads.
	 *     @type string $file_url   Download URL (page mode).
	 *     @type string $return_url Where to send the visitor afterwards (page mode).
	 * }
	 */
	public static function render( array $args = array() ): string {
		$args = wp_parse_args(
			$args,
			array(
				'context'    => 'modal',
				'post_id'    => 0,
				'file_url'   => '',
				'return_url' => '',
				'uid'        => '',
			)
		);

		++self::$instance;
		$uid      = $args['uid'] !== '' ? sanitize_html_class( (string) $args['uid'] ) : 'wnrcg-' . self::$instance;
		$settings = WNRCG_Settings::all();

		ob_start();
		?>
		<form class="wnrcg-form" id="<?php echo esc_attr( $uid ); ?>-form" novalidate
			data-context="<?php echo esc_attr( (string) $args['context'] ); ?>"
			data-post-id="<?php echo esc_attr( (string) absint( $args['post_id'] ) ); ?>"
			data-file-url="<?php echo esc_url( (string) $args['file_url'] ); ?>"
			data-return-url="<?php echo esc_url( (string) $args['return_url'] ); ?>">
			<h2 class="wnrcg-form__title" id="<?php echo esc_attr( $uid ); ?>-title"><?php echo esc_html( (string) $settings['form_title'] ); ?></h2>

			<?php if ( trim( (string) $settings['intro_text'] ) !== '' ) : ?>
				<div class="wnrcg-form__intro" id="<?php echo esc_attr( $uid ); ?>-intro">
					<?php if ( trim( (string) $settings['intro_title'] ) !== '' ) : ?>
						<p class="wnrcg-form__intro-title"><strong><?php echo esc_html( (string) $settings['intro_title'] ); ?></strong></p>
					<?php endif; ?>
					<?php echo wp_kses_post( wpautop( (string) $settings['intro_text'] ) ); ?>
				</div>
			<?php endif; ?>

			<div class="wnrcg-form__errors" role="alert" aria-live="assertive" hidden></div>

			<?php foreach ( WNRCG_Fields::all() as $field ) : ?>
				<?php self::render_field( $field, $uid ); ?>
			<?php endforeach; ?>

			<?php if ( WNRCG_Settings::get( 'honeypot', true ) ) : ?>
				<div class="wnrcg-hp" aria-hidden="true">
					<label for="<?php echo esc_attr( $uid ); ?>-hp"><?php esc_html_e( 'Leave this field empty', 'wp-no-registration-content-gate' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $uid ); ?>-hp" name="<?php echo esc_attr( WNRCG_Spam::HONEYPOT_FIELD ); ?>" value="" tabindex="-1" autocomplete="off" />
				</div>
			<?php endif; ?>

			<?php if ( WNRCG_Settings::turnstile_enabled() ) : ?>
				<div class="wnrcg-turnstile" data-sitekey="<?php echo esc_attr( (string) $settings['turnstile_site_key'] ); ?>"></div>
			<?php endif; ?>

			<p class="wnrcg-form__submit">
				<button type="submit" class="wnrcg-button"><?php echo esc_html( (string) $settings['submit_label'] ); ?></button>
			</p>
			<p class="wnrcg-form__status" role="status" aria-live="polite"></p>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * @param array<string, mixed> $field Field config.
	 * @param string               $uid   Instance prefix.
	 */
	private static function render_field( array $field, string $uid ): void {
		$id       = (string) $field['id'];
		$label    = (string) $field['label'];
		$required = ! empty( $field['required'] ) && $field['type'] !== WNRCG_Fields::TYPE_CHECKBOX;
		$help     = (string) $field['help'];
		$type     = (string) $field['type'];
		$name     = WNRCG_Fields::input_name( $id );
		$dom_id   = $uid . '-' . $id;
		$help_id  = $dom_id . '-help';
		$describe = $help !== '' ? ' aria-describedby="' . esc_attr( $help_id ) . '"' : '';

		if ( $type === WNRCG_Fields::TYPE_CHECKBOX ) {
			?>
			<p class="wnrcg-form__field wnrcg-form__field--checkbox">
				<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $dom_id ); ?>" value="1"<?php echo $describe; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> />
				<label for="<?php echo esc_attr( $dom_id ); ?>"><?php echo esc_html( $label ); ?></label>
				<?php if ( $help !== '' ) : ?>
					<span class="wnrcg-form__help" id="<?php echo esc_attr( $help_id ); ?>"><?php echo esc_html( $help ); ?></span>
				<?php endif; ?>
			</p>
			<?php
			return;
		}

		$req_attr = $required ? ' required aria-required="true"' : '';
		?>
		<p class="wnrcg-form__field" data-field="<?php echo esc_attr( $id ); ?>">
			<label for="<?php echo esc_attr( $dom_id ); ?>">
				<?php echo esc_html( $label ); ?>
				<?php if ( $required ) : ?>
					<span class="wnrcg-required" aria-hidden="true">*</span>
					<span class="screen-reader-text"><?php esc_html_e( '(required)', 'wp-no-registration-content-gate' ); ?></span>
				<?php endif; ?>
			</label>
			<?php
			if ( $type === WNRCG_Fields::TYPE_TEXTAREA ) {
				printf(
					'<textarea name="%1$s" id="%2$s" class="wnrcg-textarea" rows="3" maxlength="2000"%3$s%4$s></textarea>',
					esc_attr( $name ),
					esc_attr( $dom_id ),
					$req_attr, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					$describe // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				);
			} elseif ( $type === WNRCG_Fields::TYPE_SELECT ) {
				printf(
					'<select name="%1$s" id="%2$s" class="wnrcg-input"%3$s%4$s><option value=""></option>',
					esc_attr( $name ),
					esc_attr( $dom_id ),
					$req_attr, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					$describe // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				);
				foreach ( (array) $field['options'] as $option ) {
					printf( '<option value="%1$s">%2$s</option>', esc_attr( (string) $option ), esc_html( (string) $option ) );
				}
				echo '</select>';
			} else {
				$input_type   = $type === WNRCG_Fields::TYPE_EMAIL ? 'email' : 'text';
				$autocomplete = $type === WNRCG_Fields::TYPE_EMAIL ? 'email' : ( $id === 'name' ? 'name' : ( $id === 'vocation' ? 'organization-title' : 'off' ) );
				printf(
					'<input type="%1$s" name="%2$s" id="%3$s" class="wnrcg-input" maxlength="200" autocomplete="%4$s"%5$s%6$s />',
					esc_attr( $input_type ),
					esc_attr( $name ),
					esc_attr( $dom_id ),
					esc_attr( $autocomplete ),
					$req_attr, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					$describe // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				);
			}
			if ( $help !== '' ) {
				echo '<span class="wnrcg-form__help" id="' . esc_attr( $help_id ) . '">' . esc_html( $help ) . '</span>';
			}
			?>
		</p>
		<?php
	}

	/**
	 * Placeholder shown instead of gated page/section content.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $display modal|page.
	 * @param bool   $whole   Whole page (auto-opens in modal mode).
	 */
	public static function placeholder( int $post_id, string $display, bool $whole ): string {
		$text = $whole
			? __( 'This page is available after a short form.', 'wp-no-registration-content-gate' )
			: __( 'This section is available after a short form.', 'wp-no-registration-content-gate' );

		if ( $display === WNRCG_Settings::DISPLAY_PAGE ) {
			$url    = WNRCG_Frontend::form_url( '', (string) get_permalink( $post_id ), $post_id );
			$button = sprintf( '<a class="wnrcg-button" href="%1$s">%2$s</a>', esc_url( $url ), esc_html__( 'Continue', 'wp-no-registration-content-gate' ) );
		} else {
			$button = sprintf(
				'<button type="button" class="wnrcg-button wnrcg-open-gate" data-post-id="%1$d"%2$s>%3$s</button>',
				$post_id,
				$whole ? ' data-autoopen="1"' : '',
				esc_html__( 'Continue', 'wp-no-registration-content-gate' )
			);
		}

		return '<div class="wnrcg-placeholder"><p>' . esc_html( $text ) . '</p><p>' . $button . '</p></div>';
	}
}
