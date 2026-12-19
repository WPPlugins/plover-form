<?php

namespace Plover\Form\Fields;

use Plover\Form\Utils\Sanitizer;

/**
 * @since 1.0.0
 */
class Checkbox extends GeneralField {

	/**
	 * @param array $blocks
	 *
	 * @return false|string
	 */
	protected function get_label_form_inner_blocks( $blocks = array() ) {
		foreach ( $blocks as $inner_block ) {
			if ( $inner_block['blockName'] === 'plover-form/option' && isset( $inner_block['attrs']['label'] ) ) {
				return trim( $inner_block['attrs']['label'] );
			}

			if ( ! empty( $inner_block['innerBlocks'] ) ) {
				$label = $this->get_label_form_inner_blocks( $inner_block['innerBlocks'] );
				if ( ! empty( $label ) ) {
					return $label;
				}
			}
		}

		return '';
	}

	/**
	 * Sanitize field value
	 *
	 * @param $value
	 *
	 * @return mixed
	 */
	protected function sanitize_value( $value ) {
		return Sanitizer::sanitize_checkbox( $value ) ? 'yes' : 'no';
	}
}
