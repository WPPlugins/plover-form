<?php

namespace Plover\Form\Fields;

/**
 * @since 1.0.0
 */
class MultipleChoice extends GeneralField {

	/**
	 * Do field validate
	 *
	 * @param mixed $field_value
	 *
	 * @return \WP_Error|null
	 */
	protected function do_validate( $field_value ) {
		$field_label = $this->get_attribute( 'label' );

		if ( empty( $field_value ) ) {
			return $this->validate_error(
				/* translators: %s is the name of a form field */
				sprintf( __( '%s requires at least one selection.', 'plover-form' ), $field_label )
			);
		}

		$options = (array) $this->get_attribute( 'options' );
		foreach ( $field_value as $field_value_item ) {
			if ( ! in_array( $field_value_item, $options ) ) {
				return $this->validate_error(
					/* translators: %s is the name of a form field */
					sprintf( __( '%s requires at least one selection.', 'plover-form' ), $field_label )
				);
			}
		}

		return null;
	}
}
