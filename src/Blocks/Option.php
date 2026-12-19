<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\Block;
use Plover\Form\Blocks\Traits\HasBlockArgs;

class Option implements Block {

	use HasBlockArgs;

	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/option';
	}

	/**
	 * @param array $attributes
	 * @param string $content
	 * @param \WP_Block $block
	 *
	 * @return string
	 */
	public function render( $attributes, $content, $block ) {
		/** @var $field \Plover\Form\Fields\Contracts\Field */
		$field = $block->context['plover-form/field'] ?? null;
		if ( ! $field ) { // Outside the field block
			return '';
		}

		// plover-form/field-options-type context is only provided by plover-form/options block
		// If the `option` block is not nested within an `options` block,
		// it is treated as a standalone block.
		$is_standalone = ! isset( $block->context['plover-form/field-options-type'] );
		// Option type: checkbox/radio
		$type = $block->context['plover-form/field-options-type'] ?? 'checkbox';

		$field_id      = $field->get_attribute( 'id' );
		$label_content = esc_html( $attributes['label'] );
		if ( empty( $label_content ) ) {
			return '';
		}

		if ( $is_standalone ) {
			$label_content = $field->render_label_with_required_indicator( $label_content );

			$wrapper_attributes = get_block_wrapper_attributes( array(
				'class'                  => 'pf-' . $type,
				'id'                     => $field_id,
				'name'                   => $field_id,
				'value'                  => '1',
				'type'                   => $type,
				'data-wp-on--change'     => 'actions.onFieldChange',
				'data-wp-bind--disabled' => 'state.isSubmitting'
			) );

			$html = '<div class="plover-form-option">';
			$html .= '<input ' . $wrapper_attributes . '/>';
			$html .= '<label for="' . esc_attr( $field_id ) . '">' . $label_content . '</label>';
			$html .= '</div>';

			return $html;
		}


		$wrapper_attributes = get_block_wrapper_attributes( array(
			'class' => 'plover-form-option',
		) );

		$change_action = $type === 'checkbox' ? 'actions.onMultipleFieldChange' : 'actions.onFieldChange';

		$html = '<label ' . $wrapper_attributes . '>';
		$html .= '<input class="' . esc_attr( 'pf-' . $type ) . '" '
		         . 'data-wp-on--change="' . $change_action . '"'
		         . ' data-wp-bind--disabled="state.isSubmitting"'
		         . ' type="' . esc_attr( $type ) . '"'
		         . ' value="' . esc_attr( $attributes['label'] ) . '"'
		         . ' name="' . ( $type === 'radio' ? esc_attr( $field_id ) : esc_attr( $field_id . '[]' ) ) . '"'
		         . '/>';
		$html .= '<span class="plover-form-multiple-option-label">' . $label_content . '</span>';
		$html .= '</label>';

		return $html;
	}
}
