<?php

namespace Plover\Form\Nest\Assets;

use Plover\Form\Nest\Support\ServiceProvider;

/**
 * Assets service provider.
 *
 * @since 1.0.0
 */
class AssetsServiceProvider extends ServiceProvider {

	/**
	 * @var array
	 */
	public $singletons = [
		\Plover\Form\Nest\Assets\Scripts::class,
		\Plover\Form\Nest\Assets\Styles::class,
	];

	/**
	 * @var string[]
	 */
	public $aliases = [
		'scripts' => \Plover\Form\Nest\Assets\Scripts::class,
		'styles' => \Plover\Form\Nest\Assets\Styles::class,
	];

	/**
	 * After current service is registered
	 * 
	 * @return void
	 */
	public function register() {
		// Load default assets config after all services is registered
		$this->nest->registered( function () {
			\Plover\Form\Nest\Config\Facades\Config::addPath(
				__DIR__ . '/../config'
			);
		}, 5 );
	}

	/**
	 * Bootstrap assets enqueue
	 *
	 * @return void
	 */
	public function boot() {
		$this->nest->make( \Plover\Form\Nest\Assets\Enqueue::class);
	}
}