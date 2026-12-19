<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\Block;
use Plover\Form\Blocks\Traits\HasBlockArgs;

/**
 * @since 1.0.0
 */
class FormStepNavigation implements Block {

	use HasBlockArgs;

	/**
	 * Form step navigation render callback
	 *
	 * @param $attributes
	 * @param $content
	 * @param $block
	 *
	 * @return string
	 */
	public function render( $attributes, $content, $block ) {
		$html = new \Plover\Form\Toolkit\Html\Document( $content );
		$root = $html->get_root_element();
		if ( ! $root ) {
			return '';
		}

		$root->set_attribute( 'data-wp-interactive', 'plover-form/form' );
		$root->set_attribute( 'data-wp-watch', 'callbacks.updateUrl' );

		$nodes = $root->get_dom_element()->childNodes;
		foreach ( $nodes as $node ) {
			if ( $node->nodeType === XML_ELEMENT_NODE ) {
				$classes = $node->getAttribute( 'class' );
				if ( empty( $classes ) ) {
					continue;
				}

				$classes = preg_split( '/\s+/', $classes );
				if ( in_array( 'form-button-previous', $classes ) ) { // previous button
					$node->setAttribute( 'data-wp-class--is-hidden', 'state.isFirstStep' );
					$node->setAttribute( 'data-wp-on--click', 'actions.previousStep' );
				}

				if ( in_array( 'form-button-next', $classes ) ) { // next button
					$node->setAttribute( 'data-wp-class--is-hidden', 'state.isLastStep' );
					$node->setAttribute( 'data-wp-on--click', 'actions.nextStep' );
				}

				if ( in_array( 'form-button-submit', $classes ) ) { // submit button
					$node->setAttribute( 'data-wp-class--is-hidden', 'state.isNotLastStep' );
				}
			}
		}

		return $html->save_html();
	}

	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/form-step-navigation';
	}
}