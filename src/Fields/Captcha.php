<?php

namespace Plover\Form\Fields;

/**
 * @since 1.0.0
 */
class Captcha extends GeneralField {

	const TRANSIENT_PREFIX = 'plover_form_legacy_captcha_';

	/**
	 * Always validate captcha field.
	 *
	 * @return bool
	 */
	public function has_value() {
		return true;
	}

	/**
	 * Don't store this field in record
	 *
	 * @return false
	 */
	public function is_renderable() {
		return false;
	}

	/**
	 * Do field validate
	 *
	 * @param mixed $field_value
	 *
	 * @return \WP_Error|null
	 */
	protected function do_validate( $answer ) {
		$provider = $this->get_attribute( 'provider' );

		$result = $this->validate_error( __( 'Invalid captcha provider.', 'plover-form' ) );
		if ( empty( $provider ) ) {
			return $result;
		}

		$result = apply_filters( 'plover-form/validate_captcha', $result, $answer, $provider, $this );
		if ( is_wp_error( $result ) ) {
			return $this->validate_error( $result->get_error_message() );
		}

		return null;
	}
}