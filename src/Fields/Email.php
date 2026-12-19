<?php

namespace Plover\Form\Fields;

/**
 * @since 1.0.0
 */
class Email extends GeneralField {

	/**
	 * Do field validate
	 *
	 * @param mixed $field_value
	 *
	 * @return \WP_Error|null
	 */
	protected function do_validate( $field_value ) {
		$field_label = $this->get_attribute( 'label' );

		if ( ! is_string( $field_value ) || ! is_email( $field_value ) ) {
			return $this->validate_error(
				/* translators: %s is the name of a form field */
				sprintf( __( '%s requires a valid email address.', 'plover-form' ), $field_label )
			);
		}

		return null;
	}
}
