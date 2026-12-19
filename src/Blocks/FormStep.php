<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\Block;
use Plover\Form\Blocks\Traits\HasBlockArgs;

/**
 * @since 1.0.0
 */
class FormStep implements Block {

	use HasBlockArgs;

	/**
	 * Track current step index
	 *
	 * @var array
	 */
	private $rendered_steps = array();

	/**
	 * Form step block render callback
	 *
	 * @param $attributes
	 * @param $content
	 * @param $block
	 *
	 * @return string
	 */
	public function render( $attributes, $content, $block ) {
		/** @var $form \Plover\Form\Forms\Form|null */
		$form = $block->context['plover-form/form'] ?? null;
		if ( ! $form ) { // No form instance, something wrong happen.
			return '';
		}

		$form_id = $form->get_attribute( 'id' );

		$is_current_step_class = '';
		if ( ! isset( $this->rendered_steps[ $form_id ] ) ) { // First step of the current form
			$is_current_step_class = ' is-current-step';

			$this->rendered_steps[ $form_id ] = 1;
		}

		return '<div data-wp-interactive="plover-form/form" '
		       . 'class="plover-form-step' . esc_attr( $is_current_step_class ) . '" '
		       . 'data-wp-class--is-before-current="state.isBeforeCurrent" '
		       . 'data-wp-class--is-after-current="state.isAfterCurrent" '
		       . 'data-wp-class--is-current-step="state.isCurrentStep" '
		       . wp_interactivity_data_wp_context( array( 'step' => $this->rendered_steps[ $form_id ] ++ ) )
		       . '>'
		       . $content
		       . '</div>';
	}

	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/form-step';
	}
}