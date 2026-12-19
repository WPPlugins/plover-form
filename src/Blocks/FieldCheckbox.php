<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\FieldBlock;
use Plover\Form\Fields\Checkbox;

class FieldCheckbox extends FieldBlock {
	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/field-checkbox';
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
		return new Checkbox( $attributes, $parsed_block, $form );
	}
}
