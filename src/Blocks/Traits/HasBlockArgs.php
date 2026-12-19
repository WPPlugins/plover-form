<?php

namespace Plover\Form\Blocks\Traits;

/**
 * @since 1.0.0
 */
trait HasBlockArgs {
	/**
	 * Generating block args using class dynamic methods
	 *
	 * @return array
	 */
	public function block_args() {
		$args = array();

		if ( method_exists( $this, 'render' ) ) {
			$args['render_callback'] = array( $this, 'render' );
		}
		if ( method_exists( $this, 'supports' ) ) {
			$args['supports'] = $this->supports();
		}
		if ( method_exists( $this, 'attributes' ) ) {
			$args['attributes'] = $this->attributes();
		}
		if ( method_exists( $this, 'uses_context' ) ) {
			$args['uses_context'] = $this->uses_context();
		}

		return $args;
	}
}
