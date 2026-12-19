<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\FieldBlock;
use Plover\Form\Fields\MultipleChoice;

class FieldMultipleChoice extends FieldBlock {
	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/field-multiple-choice';
	}

	/**
	 * @param string $attributes
	 * @param string $content
	 *
	 * @return string
	 */
	public function html( $attributes, $content ) {
		return sprintf(
			'<fieldset %s1>%s</fieldset>',
			$attributes,
			$content
		);
	}

	/**
	 * @param $field
	 * @param $extra_attrs
	 *
	 * @return array|string[]
	 */
	protected function get_block_wrapper_attributes( $field, $extra_attrs = array() ) {
		$field_id = $field->get_attribute( 'id' );

		$extra_attrs['id'] = esc_attr( $field_id );

		return parent::get_block_wrapper_attributes( $field, $extra_attrs );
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
		return new MultipleChoice( $attributes, $parsed_block, $form );
	}
}