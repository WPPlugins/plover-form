<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\Block;
use Plover\Form\Blocks\Traits\HasBlockArgs;

/**
 * @since 1.0.0
 */
class Label implements Block {

	use HasBlockArgs;

	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/label';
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

		$field_id = $field->get_attribute( 'id' );

		$label_content = esc_html( $attributes['label'] );
		if ( empty( $label_content ) ) {
			return '';
		}

		$label_content = $field->render_label_with_required_indicator( $label_content );

		$field_type = $field->get_attribute( 'type' );
		if ( in_array( $field_type, array( 'multiple-choice', 'single-choice' ) ) ) {
			$wrapper_attributes = get_block_wrapper_attributes( [
				'class' => 'plover-form-label'
			] );

			return sprintf(
				'<legend %s>%s</legend>',
				$wrapper_attributes,
				$label_content
			);
		}

		$wrapper_attributes = get_block_wrapper_attributes( [
			'for'   => $field_id,
			'class' => 'plover-form-label'
		] );

		return sprintf(
			'<label %s>%s</label>',
			$wrapper_attributes,
			$label_content
		);
	}
}