<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\FieldBlock;
use Plover\Form\Fields\Email;

/**
 * @since 1.0.0
 */
class FieldEmail extends FieldBlock {

	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/field-email';
	}

	/**
	 * Field invalid value message
	 *
	 * @return string|null
	 */
	protected function get_invalid_message() {
		return __( 'Please enter a valid email address.', 'plover-form' );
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
		return new Email( $attributes, $parsed_block, $form );
	}
}