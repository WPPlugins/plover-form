<?php

namespace Plover\Form\Nest\Assets\Traits;

/**
 * @since 1.0.1
 */
trait HasHooks {

	/**
	 * Prefixed WordPress do_action function
	 * 
	 * @param string $hook_name
	 * @param array $arg
	 * @return void
	 */
	protected function do_action( string $hook_name, ...$arg ) {
		$prefix = \Plover\Form\Nest\Config\Facades\Config::get( 'assets.hook_prefix' );

		do_action( $prefix . $hook_name, ...$arg );
	}

	/**
	 * Prefixed WordPress apply_filters function
	 * 
	 * @param string $hook_name
	 * @param array $arg
	 * @return mixed
	 */
	protected function apply_filters( string $hook_name, $value, ...$args ) {
		$prefix = \Plover\Form\Nest\Config\Facades\Config::get( 'assets.hook_prefix' );

		return apply_filters( $prefix . $hook_name, $value, ...$args );
	}
}
