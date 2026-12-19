<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\FieldBlock;
use Plover\Form\Fields\Contracts\Field;
use Plover\Form\Fields\Number;

/**
 * @since 1.0.0
 */
class FieldNumber extends FieldBlock {

	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/field-number';
	}

	/**
	 * Create field instance
	 *
	 * @param mixed $attributes
	 * @param mixed $parsed_block
	 * @param mixed $form
	 *
	 * @return \Plover\Form\Fields\Contracts\Field
	 */
	protected function get_field( $attributes, $parsed_block, $form ) {
		return new Number( $attributes, $parsed_block, $form );
	}

	/**
	 * @param Field $field
	 *
	 * @return array
	 */
	protected function get_error_types( $field ) {
		$error_types = parent::get_error_types( $field );

		return array_merge( $error_types, array(
			'invalid_min_number' =>
			/* translators: %d minmium number */
				__( 'Please select a value that is no less than %d.', 'plover-form' ),
			'invalid_max_number' =>
			/* translators: %d maxmium number */
				__( 'Please select a value that is no more than %d.', 'plover-form' ),
		) );
	}
}