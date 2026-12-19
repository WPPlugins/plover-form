<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\FieldBlock;
use Plover\Form\Fields\Contracts\Field;

/**
 * @since 1.0.0
 */
class FieldHidden extends FieldBlock {
	/**
	 * @var string
	 */
	protected $field_type = 'hidden';

	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/field-hidden';
	}

	/**
	 * Field block attributes
	 *
	 * @return array
	 */
	public function attributes() {
		return array(
			'id'      => array(
				'type' => 'string'
			),
			'label'   => array(
				'type'    => 'string',
				'default' => ''
			),
			'default' => array(
				'type'    => 'string',
				'default' => '',
			)
		);
	}


	/**
	 * @param array $attributes
	 * @param string $content
	 *
	 * @return string
	 */
	public function render( $attributes, $content, $block ) {
		/** @var $field Field */
		$field = $block->context['plover-form/field'] ?? null;
		if ( ! $field ) { // No field instance, something wrong happen.
			return '';
		}

		$field_id = $field->get_attribute( 'id' );
		$value    = $field->get_attribute( 'default' );

		$field_attributes = get_block_wrapper_attributes(
			array_merge(
				$this->get_block_wrapper_attributes( $field ),
				array(
					'id'                  => $field_id,
					'name'                => $field_id,
					'value'               => $value,
					'type'                => 'hidden',
					'data-wp-interactive' => 'plover-form/form',
					'data-wp-init'        => 'callbacks.initializeField',
				),
			)
		);

		$interactive_context = array(
			'fieldId'         => $field_id,
			'fieldLabel'      => $field->get_attribute( 'label' ),
			'fieldType'       => $field->get_attribute( 'type', '' ),
			'fieldValue'      => $value,
			'fieldIsRequired' => false
		);

		return '<input ' . $field_attributes . wp_interactivity_data_wp_context( $interactive_context ) . '>';
	}
}