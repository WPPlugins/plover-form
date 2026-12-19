<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\Block;
use Plover\Form\Blocks\Traits\HasBlockArgs;

/**
 * @since 1.0.0
 */
class Input implements Block {

	use HasBlockArgs;

	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/input';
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

		$field_id    = $field->get_attribute( 'id' );
		$type        = $attributes['type'] ?? $field->get_attribute( 'type' );
		$placeholder = $attributes['placeholder'] ?? $field->get_attribute( 'placeholder' );

		$interactivity_attrs = array(
			'data-wp-on--input'          => 'actions.onFieldChange',
			'data-wp-on--blur'           => 'actions.onFieldBlur',
			'data-wp-class--has-value'   => 'state.hasFieldValue',
			'data-wp-bind--value'        => 'state.getFieldValue',
			'data-wp-bind--aria-invalid' => 'state.fieldAriaInvalid',
			'data-wp-bind--disabled'     => 'state.isSubmitting'
		);

		if ( $type === 'textarea' ) {
			$wrapper_attributes = get_block_wrapper_attributes( array_merge(
				array(
					'id'          => $field_id,
					'name'        => $field_id,
					'class'       => $this->get_input_class( $type ),
					'placeholder' => $placeholder,
				),
				$interactivity_attrs
			) );

			return sprintf(
				'<textarea %s></textarea>',
				$wrapper_attributes
			);
		}

		if ( $type === 'select' ) {
			$options_data = $field->get_attribute( 'optionsData', array() );
			$placeholder  = $placeholder ?? __( 'Select one option', 'plover-form' );

			// organize options by optgroup
			$options_group = array();
			foreach ( $options_data as $option ) {
				$group = $option['group'] ?? '__default__';
				if ( ! isset( $options_group[ $group ] ) ) {
					$options_group[ $group ] = '';
				}

				$disabled     = ( $option['disabled'] ?? false ) ? 'disabled' : '';
				$selected     = ( $option['selected'] ?? false ) ? 'selected' : '';
				$option_value = sanitize_text_field(
					html_entity_decode( trim( $option['value'] ?? '' ), ENT_COMPAT )
				);

				$options_group[ $group ] .= sprintf(
					'<option value="%s" %s>%s</option>',
					esc_attr( $option_value ),
					esc_attr( trim( $disabled . ' ' . $selected ) ),
					esc_html( $option['label'] ?? '' )
				);
			}

			$options_html = '<option selected value="">' . esc_html( $placeholder ) . '</option>';
			foreach ( $options_group as $group => $group_options ) {
				if ( $group === '__default__' ) {
					$options_html .= $group_options;
				} else {
					$options_html .= sprintf(
						'<optgroup label="%s">%s</optgroup>',
						esc_attr( $group ),
						$group_options
					);
				}
			}

			$wrapper_attributes = get_block_wrapper_attributes( array_merge(
				array(
					'id'    => $field_id,
					'name'  => $field_id,
					'class' => $this->get_input_class( $type ),
				),
				$interactivity_attrs
			) );

			return sprintf(
				'<div class="plover-form-field-select__wrapper">'
				. '<select %s>%s</select>'
				. '<span class="plover-form-field-select__icon"/>'
				. '</div>',
				$wrapper_attributes,
				$options_html
			);
		}

		$extra_attrs = array();

		$min  = $field->get_attribute( 'min' );
		$max  = $field->get_attribute( 'max' );
		$step = $field->get_attribute( 'step' );

		if ( $min ) {
			$extra_attrs['min'] = $min;
		}
		if ( $max ) {
			$extra_attrs['max'] = $max;
		}
		if ( $step ) {
			$extra_attrs['step'] = $step;
		}


		$wrapper_attributes = get_block_wrapper_attributes( array_merge(
			array(
				'id'          => $field_id,
				'name'        => $field_id,
				'class'       => $this->get_input_class( $type ),
				'type'        => $type,
				'placeholder' => $placeholder,
			),
			$extra_attrs,
			$interactivity_attrs
		) );

		return sprintf(
			'<input %s/>',
			$wrapper_attributes
		);
	}

	/**
	 * @param $type
	 *
	 * @return string
	 */
	protected function get_input_class( $type ) {
		$text_fields = [
			'number',
			'text',
			'email',
			'url',
			'tel',
			'time',
			'name',
			'select'
		];

		if ( $type && ! in_array( $type, $text_fields ) ) {
			return 'plover-form-field__' . $type;
		}

		return 'plover-form-field__input';
	}
}