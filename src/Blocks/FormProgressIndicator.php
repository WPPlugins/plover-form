<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\Block;
use Plover\Form\Blocks\Traits\HasBlockArgs;
use Plover\Form\Toolkit\StyleEngine;

/**
 * @since 1.0.0
 */
class FormProgressIndicator implements Block {

	use HasBlockArgs;

	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/form-progress-indicator';
	}

	/**
	 * @param $attributes
	 * @param $content
	 * @param \WP_Block $block
	 *
	 * @return string
	 */
	public function render( $attributes, $content, $block ) {
		/** @var $form \Plover\Form\Forms\Form|null */
		$form = $block->context['plover-form/form'] ?? null;
		if ( ! $form ) { // No form instance, something wrong happen.
			return '';
		}

		$steps = $form->get_attribute( 'steps' );
		if ( ! is_array( $steps ) || empty( $steps ) ) { // No steps
			return '';
		}

		$variant = $attributes['variant'] ?? 'line';
		$styles  = wp_style_engine_get_styles( array(
			'color' => StyleEngine::get_block_color_styles( $attributes )
		) );

		$wrapper_attributes = get_block_wrapper_attributes( [
			'style' => StyleEngine::compile_css(
				array(
					'--plover-form-progress-active-color' => $attributes['progressColor'] ?? '',
					'--plover-form-progress-track-color'  => $attributes['progressBackgroundColor'] ?? '',
					'--plover-form-progress-text-color'   => $styles['declarations']['color'] ?? '',
				)
			),
			'class' => 'is-variant-' . $variant,
		] );

		$step_indicator = '';
		foreach ( $steps as $index => $step ) {
			$step_context   = wp_json_encode( array( 'stepIndex' => $index ), JSON_HEX_AMP | JSON_UNESCAPED_SLASHES );
			$step_indicator .= '<div data-wp-context="' . esc_attr( $step_context ) . '" '
			                   . 'class="plover-form-progress-indicator-step" '
			                   . 'data-wp-class--is-active="state.isStepActive" '
			                   . 'data-wp-class--is-completed="state.isStepCompleted" '
			                   . '>';
			$step_indicator .= '<div class="plover-form-progress-indicator-line"></div>';
			if ( $variant === 'dots' ) {
				$step_indicator .= '<div class="plover-form-progress-indicator-dot">';
				$step_indicator .= '<span class="plover-form-progress-indicator-step-number">';
				$step_indicator .= '<span class="step-number">' . esc_html( $index + 1 ) . '</span>';
				$step_indicator .= '<span class="step-completed" aria-label="' . esc_attr__( 'Completed', 'plover-form' ) . '">'
				                   . '<svg width="24" height="24" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">'
				                   . '<path d="M16.7 7.1l-6.3 8.5-3.3-2.5-.9 1.2 4.5 3.4L17.9 8z" fill="currentColor"/>'
				                   . '</svg>'
				                   . '</span>';
				$step_indicator .= '</span>';
				$step_indicator .= '</div>';
			}

			$step_indicator .= '</div>';
		}

		$progress_state = $variant === 'dots' ? 'state.getDotsProgress' : 'state.getStepProgress';
		$step_indicator .= '<div class="plover-form-progress-indicator-progress" data-wp-style--width="' . esc_attr( $progress_state ) . '"></div>';

		return sprintf(
			'<div %s><div class="plover-form-progress-indicator-steps">%s</div></div>',
			$wrapper_attributes,
			$step_indicator
		);
	}
}