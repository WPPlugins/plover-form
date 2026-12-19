<?php

namespace Plover\Form\Nest\Assets\Traits;

/**
 * @since 1.0.1
 */
trait HasPrefixedHandle {
    /**
     * Get prefixed asset handle name
     * 
     * @param mixed $handle
     * @return string
     */
	protected function prefixed_handle( $handle ) {
		return \Plover\Form\Nest\Config\Facades\Config::get( 'assets.handle_prefix' ) . $handle;
	}
}

