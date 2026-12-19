<?php

namespace Plover\Form\Blocks\Contracts;

use Plover\Form\Blocks\Traits\HasBlockArgs;
use Plover\Form\Fields\Contracts\Field;
use Plover\Form\Fields\GeneralField;
use Plover\Form\Toolkit\StyleEngine;

/**
 * @since 1.0.0
 */
abstract class FieldBlock implements Block {

	use HasBlockArgs;

	/**
	 * Field type
	 *
	 * @var null|string
	 */
	protected $field_type = null;

	/**
	 * Construct field block
	 */
	public function __construct() {
		// Provide dynamic block context form child blocks
		add_filter( 'render_block_context', array( $this, 'provides_dynamic_context' ), 10, 2 );
	}

	/**
	 * @param $context
	 * @param $parsed_block
	 *
	 * @return mixed
	 */
	public function provides_dynamic_context( $context, $parsed_block ) {
		$block_name = 'plover-form/field-' . $this->get_field_type();
		if ( $block_name === $parsed_block['blockName'] ) {
			$form = $context['plover-form/form'] ?? null;
			if ( ! $form ) { // No form instance, something wrong happen.
				return $context;
			}

			$parsed_attrs = $parsed_block['attrs'] ?? array();
			$block_type   = \WP_Block_Type_Registry::get_instance()->get_registered( $parsed_block['blockName'] );
			if ( $block_type ) {
				$attributes = $block_type->prepare_attributes_for_render( $parsed_attrs );
			} else {
				$attributes = $parsed_attrs;
			}

			if ( ! isset( $attributes['type'] ) ) {
				$attributes['type'] = $this->get_field_type();
			}

			$context['plover-form/field'] = $this->get_field( $attributes, $parsed_block, $form );
		}

		return $context;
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

		$error_types = $this->get_error_types( $field );
		if ( ! empty( $error_types ) ) {
			wp_interactivity_config(
				'plover-form/form',
				array( 'error_types' => $error_types )
			);
		}

		$field_attributes = get_block_wrapper_attributes(
			$this->get_block_wrapper_attributes( $field )
		);

		$interactive_context = $this->get_interactive_context( $field );

		$content = $this->html(
			$field_attributes,
			$content
		);

		// Field error wrapper
		$content .= '<div class="plover-form-field__input-error" data-wp-class--has-errors="state.fieldHasErrors">'
		            . '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>'
		            . '<span data-wp-text="state.fieldErrorMessage"></span>'
		            . '</div>';

		$width      = $field->get_attribute( 'width' );
		$classnames = 'plover-form-field-wrap';

		if ( ! empty( $width ) ) {
			$classnames .= ' plover-form-field__width-' . $width;
		}

		$wrapper_attrs = 'class="' . esc_attr( $classnames ) . '" data-wp-interactive="plover-form/form" '
		                 . 'data-wp-init="callbacks.initializeField"';

		return sprintf(
			'<div %s1>%s</div>',
			$wrapper_attrs . wp_interactivity_data_wp_context( $interactive_context ),
			$content
		);
	}

	/**
	 * @param string $attributes
	 * @param string $content
	 *
	 * @return string
	 */
	protected function html( $attributes, $content ) {
		return sprintf(
			'<div %s1>%s</div>',
			$attributes,
			$content
		);
	}

	protected function get_interactive_context( $field ) {
		return array(
			'fieldId'         => $field->get_attribute( 'id' ),
			'fieldLabel'      => $field->get_attribute( 'label' ),
			'fieldType'       => $field->get_attribute( 'type', '' ),
			'fieldValue'      => $field->get_attribute( 'value' ),
			'fieldIsRequired' => $field->get_attribute( 'required' )
		);
	}

	/**
	 * @param $field
	 * @param array $extra_attrs
	 *
	 * @return array|string[]
	 */
	protected function get_block_wrapper_attributes( $field, $extra_attrs = array() ) {
		$type       = (string) $field->get_attribute( 'type', 'text' );
		$style      = array();
		$classnames = array( 'plover-form-field', 'plover-form-field-' . $type );

		if ( ! empty( $field->get_attribute( 'placeholder', '' ) ) ) {
			$classnames[] = 'has-placeholder';
		}

		if ( isset( $extra_attrs['style'] ) && is_array( $extra_attrs['style'] ) ) {
			$style = array_merge( $style, $extra_attrs['style'] );
		}

		if ( ! empty( $extra_attrs['class'] ) ) {
			if ( is_string( $extra_attrs['class'] ) ) {
				$classnames[] = $extra_attrs['class'];
			} else if ( is_array( $extra_attrs['class'] ) ) {
				$classnames = array_merge( $classnames, $extra_attrs['class'] );
			}
		}

		return array_merge(
			$extra_attrs,
			array(
				'class' => implode( ' ', $classnames ),
				'style' => StyleEngine::compile_css( $style ),
			)
		);
	}

	/**
	 * Create field instance
	 *
	 * @param mixed $attributes
	 * @param mixed $parsed_block
	 * @param mixed $form
	 *
	 * @return Field
	 */
	protected function get_field( $attributes, $parsed_block, $form ) {
		return new GeneralField( $attributes, $parsed_block, $form );
	}

	/**
	 * @param Field $field
	 *
	 * @return array
	 */
	protected function get_error_types( $field ) {
		$error_types = array();

		$invalid_message = $this->get_invalid_message();
		if ( $invalid_message ) {
			$type                              = $field->get_attribute( 'type' );
			$error_types[ 'invalid_' . $type ] = $invalid_message;
		}

		return $error_types;
	}

	/**
	 * Field invalid value message
	 *
	 * @return string|null
	 */
	protected function get_invalid_message() {
		return __( 'Please enter a valid value.', 'plover-form' );
	}

	/**
	 * Get current field type
	 *
	 * @return string
	 */
	public function get_field_type() {
		if ( $this->field_type !== null ) {
			return $this->field_type;
		}

		$full_class = get_class( $this );
		$base_class = substr( $full_class, strrpos( $full_class, '\\' ) + 1 );
		if ( strpos( $base_class, 'Field' ) === 0 ) {
			$base_class = substr( $base_class, 5 );
		}

		$slug = preg_replace( '/(?<!^)([A-Z])/', '-$1', $base_class );

		$this->field_type = strtolower( ltrim( $slug, '-' ) );

		return $this->field_type;
	}

	/**
	 * Field block uses_context
	 *
	 * @return string[]
	 */
	public function uses_context() {
		return array(
			'plover-form/form'
		);
	}

	/**
	 * Field block attributes
	 *
	 * @return array
	 */
	public function attributes() {
		return array(
			'id'                   => [
				'type' => 'string'
			],
			'required'             => [
				'type'    => 'boolean',
				'default' => false,
			],
			'requiredIndicator'    => [
				'type'    => 'string',
				'enum'    => [ 'default', 'text', 'none' ],
				'default' => 'default',
			],
			'width'                => [
				'type'    => [ 'string', 'number' ],
				'enum'    => [ 25, 33, 50, 75, 100, 'auto' ],
				'default' => 100,
			],
			'shareFieldAttributes' => [
				'type'    => 'boolean',
				'default' => true,
			],
		);
	}

	/**
	 * Field block supports
	 *
	 * @return array
	 */
	public function support() {
		return array(
			'reusable'                               => false,
			'html'                                   => false,
			'__experimentalExposeControlsToChildren' => true,
		);
	}

}