<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\FieldBlock;
use Plover\Form\Fields\SingleChoice;

class FieldSelect extends FieldBlock {
	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/field-select';
	}

	/**
	 * @param array $attributes
	 * @param string $content
	 *
	 * @return string
	 */
	public function render( $attributes, $content, $block ) {
		/** @var $field \Plover\Form\Fields\Contracts\Field */
		$field = $block->context['plover-form/field'] ?? null;
		if ( ! $field ) { // No field instance, something wrong happen.
			return '';
		}

		$options = $field->get_attribute( 'options' );
		if ( ! is_array( $options ) || empty( $options ) ) {
			// Don't render empty select field
			return '';
		}

		return parent::render( $attributes, $content, $block );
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
		return new SingleChoice( $attributes, $parsed_block, $form );
	}
}