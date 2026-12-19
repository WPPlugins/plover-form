<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\FieldBlock;
use Plover\Form\Fields\Url;

/**
 * @since 1.0.0
 */
class FieldUrl extends FieldBlock {

	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/field-url';
	}

	/**
	 * Field invalid value message
	 *
	 * @return string|null
	 */
	protected function get_invalid_message() {
		return __( 'Please enter a valid url.', 'plover-form' );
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
		return new Url( $attributes, $parsed_block, $form );
	}
}