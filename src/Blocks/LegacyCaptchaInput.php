<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\Block;
use Plover\Form\Blocks\Traits\HasBlockArgs;

/**
 * @since 1.0.0
 */
class LegacyCaptchaInput implements Block {

	const TRANSIENT_PREFIX = 'plover_form_legacy_captcha_';

	use HasBlockArgs;

	/**
	 * Captcha provider
	 *
	 * @var null|string
	 */
	protected $provider = 'legacy-captcha';

	public function __construct() {
		add_action( 'wp_ajax_plover_form_refresh_legacy_captcha', [
			$this,
			'ajax_refresh_legacy_captcha'
		] );

		add_action( 'wp_ajax_nopriv_plover_form_refresh_legacy_captcha', [
			$this,
			'ajax_refresh_legacy_captcha'
		] );

		add_filter( 'plover-form/validate_captcha', [ $this, 'validate_captcha' ], 10, 4 );
	}

	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/legacy-captcha-input';
	}

	/**
	 * @param array $attributes
	 * @param string $content
	 * @param \WP_Block $block
	 *
	 * @return string
	 */
	public function render( $attributes, $content, $block ) {
		/** @var $field \Plover\Form\Fields\Contracts\Field */
		$field = $block->context['plover-form/field'] ?? null;
		if ( ! $field ) { // Outside the field block
			return '';
		}

		$field_id    = $field->get_attribute( 'id' );
		$placeholder = $attributes['placeholder'] ?? $field->get_attribute( 'placeholder' );

		$mode        = (string) $attributes['mode'] === 'math' ? 'math' : 'string';
		$char_length = max( 4, min( 8, intval( $attributes['charLength'] ?? 5 ) ) );
		$challenge   = $this->create_challenge( $mode, $char_length );
		// Unable to generate a verification code; PHP extensions may be missing.
		if ( is_wp_error( $challenge ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<p>' . esc_html( $challenge->get_error_message() ) . '</p>';
			}

			return '';
		}

		wp_interactivity_config( 'plover-form/form', [
			// Refresh nonce
			'legacy_captcha_nonce' => wp_create_nonce( 'plover_form_refresh_legacy_captcha' ),
		] );

		$interactive_context = array(
			'captchaProvider'    => $this->provider,
			'captchaMode'        => $mode,
			'captchaCharLength'  => $char_length,
			'captchaChallengeId' => $challenge['id'],
			'captchaExpression'  => $challenge['expression'],
			'captchaImage'       => $challenge['image'],
			'captchaRefreshing'  => false,
		);

		$input_attributes = get_block_wrapper_attributes( [
			'class'                      => 'plover-form-field__input',
			'type'                       => $mode === 'math' ? 'number' : 'text',
			'id'                         => $field_id,
			'name'                       => $field_id,
			'placeholder'                => $placeholder,
			'data-wp-on--input'          => 'actions.onFieldChange',
			'data-wp-on--blur'           => 'actions.onFieldBlur',
			'data-wp-class--has-value'   => 'state.hasFieldValue',
			'data-wp-bind--value'        => 'state.getFieldValue',
			'data-wp-bind--aria-invalid' => 'state.fieldAriaInvalid',
			'data-wp-bind--disabled'     => 'state.isSubmitting',
			'data-wp-init'               => 'callbacks.measureInputLeft',
		] );

		$html = '<div class="plover-form-field__legacy-captcha-input" ' . wp_interactivity_data_wp_context( $interactive_context ) . '>';
		$html .= '<input type="hidden" name="' . esc_attr( $field_id . '-id' ) . '" value="" data-wp-bind--value="context.captchaChallengeId" />';

		if ( $mode === 'string' ) {
			$html .= '<img class="plover-form-field__legacy-captcha-image"'
			         . ' alt="' . esc_attr__( 'Captcha image', 'plover-form' ) . '"'
			         . ' src="' . esc_attr( $challenge['image'] ) . '"'
			         . ' data-wp-bind--src="context.captchaImage"'
			         . ' data-wp-class--is-refreshing="context.captchaRefreshing"'
			         . ' data-wp-on--click="actions.refreshLegacyCaptcha"'
			         . ' />';
		} else {
			$html .= '<span class="plover-form-field__legacy-captcha-math"'
			         . ' data-wp-text="context.captchaExpression"'
			         . ' data-wp-class--is-refreshing="context.captchaRefreshing"'
			         . ' data-wp-on--click="actions.refreshLegacyCaptcha">'
			         . '</span>';
		}

		$html .= '<input ' . $input_attributes . '/>';

		$html .= '</div>';

		return $html;
	}

	/**
	 * @param \WP_Error|null $result
	 * @param string $answer
	 * @param string|null $provider
	 * @param \Plover\Form\Fields\Captcha $field
	 *
	 * @return null
	 */
	public function validate_captcha( $result, $answer, $provider, $field ) {
		if ( $provider !== $this->provider ) {
			return $result;
		}

		$answer       = trim( $answer );
		$field_id     = $field->get_attribute( 'id' );
		$challenge_id = sanitize_text_field( (string) $field->get_form()->get_data( $field_id . '-id' ) );

		if ( empty( $challenge_id ) || '' === $answer ) {
			return new \WP_Error( 'verification_failed', __( 'Please complete the verification.', 'plover-form' ) );
		}

		$transient_key = self::TRANSIENT_PREFIX . $challenge_id;
		$stored        = get_transient( $transient_key );
		delete_transient( $transient_key );

		if ( ! is_array( $stored ) || empty( $stored['expected'] ) ) {
			return new \WP_Error( 'verification_expired', __( 'Verification code expired. Please refresh and try again.', 'plover-form' ) );
		}

		$expected_hash  = (string) $stored['expected'];
		$submitted_hash = hash( 'sha256', strtolower( $answer ) );

		if ( ! hash_equals( $expected_hash, $submitted_hash ) ) {
			return new \WP_Error( 'verification_failed', __( 'Incorrect verification code. Please try again.', 'plover-form' ) );
		}

		return null;
	}

	/**
	 * Generate a verification code challenge and store it in Transient
	 *
	 * @return array|\WP_Error
	 */
	protected function create_challenge( string $mode = 'string', int $length = 5 ) {
		$id   = wp_generate_uuid4();
		$mode = $mode === 'string' ? 'string' : 'math';

		if ( $mode === 'math' ) {
			$a  = random_int( 1, 9 );
			$b  = random_int( 1, 9 );
			$op = random_int( 0, 1 ) === 0 ? '+' : '-';

			if ( '-' === $op && $a < $b ) {
				[ $a, $b ] = [ $b, $a ];
			}

			$answer = (string) ( '+' === $op ? ( $a + $b ) : ( $a - $b ) );
			set_transient( self::TRANSIENT_PREFIX . $id, [
				'expected' => hash( 'sha256', strtolower( $answer ) ),
			], 10 * MINUTE_IN_SECONDS );

			return [
				'id'         => $id,
				'mode'       => 'math',
				'expression' => "{$a} {$op} {$b} = ?",
				'image'      => '',
			];
		}

		if ( ! extension_loaded( 'gd' ) ) {
			return new \WP_Error( 'missing_gd_extension', 'Please enable the PHP GD extension to generate the CAPTCHA image.' );
		}

		$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$code  = '';
		$max   = strlen( $chars ) - 1;
		for ( $i = 0; $i < $length; $i ++ ) {
			$code .= $chars[ random_int( 0, $max ) ];
		}

		set_transient( self::TRANSIENT_PREFIX . $id, [
			'expected' => hash( 'sha256', strtolower( $code ) ),
		], 10 * MINUTE_IN_SECONDS );

		return [
			'id'         => $id,
			'mode'       => 'string',
			'expression' => '',
			'image'      => $this->render_string_data_uri( $code ),
		];
	}

	private function render_string_data_uri( string $code ): string {
		$width  = 140;
		$height = 42;
		$img    = imagecreatetruecolor( $width, $height );

		$bg    = imagecolorallocate( $img, 248, 250, 252 );
		$fg    = imagecolorallocate( $img, 15, 23, 42 );
		$noise = imagecolorallocate( $img, 148, 163, 184 );

		imagefilledrectangle( $img, 0, 0, $width, $height, $bg );

		for ( $i = 0; $i < 6; $i ++ ) {
			imageline(
				$img,
				random_int( 0, $width ),
				random_int( 0, $height ),
				random_int( 0, $width ),
				random_int( 0, $height ),
				$noise
			);
		}

		for ( $i = 0; $i < 120; $i ++ ) {
			imagesetpixel( $img, random_int( 0, $width - 1 ), random_int( 0, $height - 1 ), $noise );
		}

		$len     = max( 1, strlen( $code ) );
		$spacing = intdiv( max( 1, $width - 20 ), $len );
		for ( $i = 0; $i < $len; $i ++ ) {
			imagestring( $img, 5, 10 + $i * $spacing, random_int( 10, 18 ), $code[ $i ], $fg );
		}

		ob_start();
		imagepng( $img );
		$png = (string) ob_get_clean();
		imagedestroy( $img );

		return 'data:image/png;base64,' . base64_encode( $png );
	}

	/**
	 * @return void
	 */
	public function ajax_refresh_legacy_captcha() {
		check_ajax_referer( 'plover_form_refresh_legacy_captcha', 'nonce' );

		$mode        = isset( $_POST['mode'] ) && sanitize_key( wp_unslash( $_POST['mode'] ) ) === 'string' ? 'string' : 'math';
		$char_length = isset( $_POST['char_length'] ) ? max( 4, min( 8, absint( wp_unslash( $_POST['char_length'] ) ) ) ) : 5;

		wp_send_json_success( $this->create_challenge( $mode, $char_length ) );
	}
}
