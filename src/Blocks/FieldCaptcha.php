<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\FieldBlock;
use Plover\Form\Fields\Captcha;

/**
 * @since 1.0.0
 */
class FieldCaptcha extends FieldBlock {
	/**
	 * @var string
	 */
	protected $field_type = 'captcha';

	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/field-captcha';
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
		return new Captcha( $attributes, $parsed_block, $form );
	}

	/**
	 * Field block attributes
	 *
	 * @return array
	 */
	public function attributes() {
		$attributes = parent::attributes();

		$attributes['required']['default'] = true;
		$attributes['provider']            = array(
			'type'    => 'string',
			'default' => 'legacy-captcha',
		);
		$attributes['mode']                = array(
			'type'    => 'string',
			'enum'    => [ 'string', 'math' ],
			'default' => 'string',
		);

		return $attributes;
	}

	/**
	 * @param $field
	 *
	 * @return array
	 */
	protected function get_interactive_context( $field ) {
		$context                    = parent::get_interactive_context( $field );
		$context['inputOffsetLeft'] = '0px';

		return $context;
	}

	/**
	 * @param $field
	 * @param $extra_attrs
	 *
	 * @return array|string[]
	 */
	protected function get_block_wrapper_attributes( $field, $extra_attrs = array() ) {
		return parent::get_block_wrapper_attributes( $field, array_merge( $extra_attrs, array(
			'data-wp-style----plover-form--input-offset-left' => 'context.inputOffsetLeft'
		) ) );
	}
}