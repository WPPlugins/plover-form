<?php

namespace Plover\Form\Fields;

use Plover\Form\Forms\Error;
use Plover\Form\Fields\Contracts\Field;
use Plover\Form\Forms\Form;
use Plover\Form\Toolkit\StyleEngine;

/**
 * General form field
 *
 * @since 1.0.0
 */
class GeneralField implements Field {

	/**
	 * Block attributes
	 *
	 * @var array
	 */
	protected $attributes;

	/**
	 * Current form instance
	 *
	 * @var Form
	 */
	protected $form;

	/**
	 * Current field valid result
	 *
	 * @var \WP_Error|null
	 */
	protected $error = null;

	/**
	 * Is current field has been validated or not
	 *
	 * @var bool
	 */
	protected $validated = false;

	/**
	 * @param array $attributes
	 * @param array $parsed_block
	 * @param Form $form
	 */
	public function __construct( $attributes, $parsed_block, $form ) {
		$field_type                = $attributes['type'] ?? 'text';
		$attributes['label']       = $attributes['label'] ?? $this->get_label_form_inner_blocks( $parsed_block['innerBlocks'] ?? [] );
		$attributes['placeholder'] = $this->get_placeholder_form_inner_blocks( $parsed_block['innerBlocks'] ?? [] );
		$attributes['options']     = $this->get_field_options( $attributes, $parsed_block['innerBlocks'] ?? [] );

		$base_id = $attributes['id'] ?? false;
		if ( empty( $base_id ) ) {
			$label   = str_replace( '%', '-', $attributes['label'] );
			$label   = preg_replace( '/[^a-zA-Z0-9.-_:]/', '', $label );
			$form_id = $form->get_attribute( 'id' );
			$base_id = sanitize_title_with_dashes( 'pf-' . $form_id . '-' . ( $label ?? $field_type ) );
		}

		$id        = $base_id;
		$i         = 0;
		$max_tries = 99;
		while ( $form->has_field( $id ) ) {
			++ $i;

			$id = $base_id . '-' . $i;

			if ( $i > $max_tries ) {
				break;
			}
		}

		$attributes['id'] = $id;

		$this->attributes = $attributes;
		$this->form       = $form;

		$this->form->add_field( $this );
	}

	/**
	 * @return Form
	 */
	public function get_form() {
		return $this->form;
	}

	/**
	 * Render field label content with required indicator
	 *
	 * @param string $label
	 *
	 * @return mixed|string
	 */
	public function render_label_with_required_indicator( $label ) {
		$required           = $this->get_attribute( 'required', false );
		$required_indicator = $this->get_attribute( 'requiredIndicator', true );
		if ( $required && $required_indicator !== 'none' ) {
			if ( $required_indicator === 'text' ) {
				$required_text = $attributes['requiredText'] ?? '';
				$required_text = ! empty( $required_text ) ? $required_text : __( '(required)', 'plover-form' );
				$label         .= '<span class="required">' . esc_html( $required_text ) . '</span>';
			} else {
				$label .= '<span class="required required-star">*</span>';
			}
		}

		return wp_kses_post( $label );
	}

	/**
	 * Get form attribute
	 *
	 * @param string $key
	 * @param mixed $default
	 */
	public function get_attribute( $key, $default = null ) {
		if ( $key === 'value' ) {
			return $this->get_value(); // Backward compatibility
		}

		return $this->attributes[ $key ] ?? $default;
	}

	/**
	 * Get field value
	 *
	 * @return mixed|string
	 */
	public function get_value() {
		$id = $this->get_attribute( 'id' );

		return $this->form->has_data( $id ) ? $this->sanitize_value( wp_unslash( $this->form->get_data( $id ) ) ) : '';
	}

	/**
	 * Set form attribute
	 *
	 * @param string $key
	 * @param mixed $value
	 */
	public function set_attribute( $key, $value ) {
		return $this->attributes[ $key ] = $value;
	}

	/**
	 * Is current field valid or not
	 *
	 * @return bool
	 */
	public function has_error() {
		return is_wp_error( $this->error );
	}

	/**
	 * Validate a form field and add error to the form.
	 *
	 * @return \WP_Error|null
	 */
	public function validate() {
		// If the field is already validated, don't validate it again.
		if ( $this->validated ) {
			return $this->error;
		}

		$this->validated = true;

		// If it's not required and don't have value, there is nothing to validate
		if ( ! $this->get_attribute( 'required' ) && ! $this->has_value() ) {
			return null;
		}

		$field_value = $this->get_attribute( 'value' );

		$this->error = $this->do_validate( $field_value );

		return $this->error;
	}

	/**
	 * Sanitize field value
	 *
	 * @param $value
	 *
	 * @return mixed
	 */
	protected function sanitize_value( $value ) {
		if ( is_array( $value ) ) {
			return array_filter( array_map( 'sanitize_text_field', $value ) );
		}

		if ( is_string( $value ) ) {
			$value = trim( $value );
		}

		return sanitize_text_field( $value );
	}

	/**
	 * Do field validate
	 *
	 * @param mixed $field_value
	 *
	 * @return \WP_Error|null
	 */
	protected function do_validate( $field_value ) {
		// Just check for presence of any text
		if ( ! is_string( $field_value ) || ! strlen( trim( $field_value ) ) ) {
			return $this->validate_error( sprintf(
			/* translators: %s is the name of a form field */
				__( '%s field is required.', 'plover-form' ),
				$this->get_attribute( 'label' )
			) );
		}

		return null;
	}

	/**
	 * This field's input is invalid. Flag as invalid and add an error to the parent form
	 *
	 * @param string $message The error message to display on the form.
	 */
	protected function validate_error( $message ) {
		return Error::validation_error( $this->get_attribute( 'id' ), $message );
	}

	/**
	 * Check if the field has a value.
	 *
	 * This is used to determine if the field has been filled out by the user.
	 *
	 * @return bool True if the field has a value, false otherwise.
	 */
	public function has_value() {
		return ! empty( $this->get_value() );
	}

	/**
	 * Determines if a form field is valid.
	 *
	 * Add checks here to confirm if current form field
	 * is configured correctly and thus should be rendered
	 * on the frontend.
	 *
	 * @return bool
	 */
	public function is_renderable() {
		// TODO: Check that radio, select, multiple choice, and image select
		// fields have at least one valid option.

		return true;
	}

	/**
	 * @param array $blocks
	 *
	 * @return false|string
	 */
	protected function get_label_form_inner_blocks( $blocks = array() ) {
		foreach ( $blocks as $inner_block ) {
			if ( $inner_block['blockName'] === 'plover-form/label' && isset( $inner_block['attrs']['label'] ) ) {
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
	 * @param array $blocks
	 *
	 * @return false|string
	 */
	protected function get_placeholder_form_inner_blocks( $blocks = array() ) {
		foreach ( $blocks as $inner_block ) {
			if ( $inner_block['blockName'] === 'plover-form/input' && isset( $inner_block['attrs']['placeholder'] ) ) {
				return trim( $inner_block['attrs']['placeholder'] );
			}

			if ( ! empty( $inner_block['innerBlocks'] ) ) {
				$placeholder = $this->get_placeholder_form_inner_blocks( $inner_block['innerBlocks'] );
				if ( ! empty( $placeholder ) ) {
					return $placeholder;
				}
			}
		}

		return '';
	}

	/**
	 * @param $attributes
	 * @param $inner_blocks
	 *
	 * @return array|mixed
	 */
	protected function get_field_options( $attributes, $inner_blocks ) {
		if ( isset( $attributes['optionsData'] ) && is_array( $attributes['optionsData'] ) ) {
			$options = array();

			foreach ( $attributes['optionsData'] as $option ) {
				if ( isset( $option['disabled'] ) && $option['disabled'] ) {
					continue;
				}

				$options[] = sanitize_text_field(
					html_entity_decode( trim( $option['value'] ?? '' ), ENT_COMPAT )
				);
			}

			return $options;
		}

		return $this->get_options_form_inner_blocks( $inner_blocks );
	}

	/**
	 * @param $blocks
	 * @param $options
	 *
	 * @return array|mixed
	 */
	protected function get_options_form_inner_blocks( $blocks = array(), $options = array() ) {
		foreach ( $blocks as $inner_block ) {
			if ( $inner_block['blockName'] === 'plover-form/option' && isset( $inner_block['attrs']['label'] ) ) {
				$options[] = sanitize_text_field(
					html_entity_decode( trim( $inner_block['attrs']['label'] ), ENT_COMPAT )
				);
			}

			if ( ! empty( $inner_block['innerBlocks'] ) ) {
				$options = $this->get_options_form_inner_blocks( $inner_block['innerBlocks'], $options );
			}
		}

		return $options;
	}
}
