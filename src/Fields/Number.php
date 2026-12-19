<?php

namespace Plover\Form\Fields;

/**
 * @since 1.0.0
 */
class Number extends GeneralField {

	/**
	 * Do field validate
	 *
	 * @param mixed $field_value
	 *
	 * @return \WP_Error|null
	 */
	protected function do_validate( $field_value ) {
		$field_label = $this->get_attribute( 'label' );
		if ( ! is_numeric( $field_value ) ) {
			return $this->validate_error(
			/* translators: %s is the name of a form field */
				sprintf( __( '%s requires a number.', 'plover-form' ), $field_label )
			);
		}

		$num_value = floatval( $field_value );

		$min = $this->get_attribute( 'min' );
		$max = $this->get_attribute( 'max' );
		if ( is_numeric( $min ) && $num_value < floatval( $min ) ) {
			return $this->validate_error(
			/* translators: 1: name of a form field, 2: minimum value. */
				sprintf( __( '%1$s requires a value that is no less than %2$d.', 'plover-form' ), $field_label, $min )
			);
		}

		if ( is_numeric( $max ) && $num_value > floatval( $max ) ) {
			return $this->validate_error(
			/* translators: 1: name of a form field, 2: maximum value. */
				sprintf( __( '%1$s requires a value that is no more than %2$d.', 'plover-form' ), $field_label, $max )
			);
		}

		return null;
	}

	/**
	 * @return array
	 */
	protected function get_interactive_context() {
		$context = parent::get_interactive_context();

		return array_merge( $context, array(
			'min'  => $this->get_attribute( 'min' ),
			'max'  => $this->get_attribute( 'max' ),
			'step' => $this->get_attribute( 'step' ),
		) );
	}
}
