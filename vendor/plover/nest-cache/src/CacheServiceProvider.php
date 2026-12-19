<?php

namespace Plover\Form\Nest\Cache;

use Plover\Form\Nest\Support\ServiceProvider;

/**
 * @since 1.0.0
 */
class CacheServiceProvider extends ServiceProvider {

	/**
	 * @var array
	 */
	public $singletons = [
		\Plover\Form\Nest\Cache\CacheManager::class,
	];

    /**
     * @var array
     */
	public $aliases = [
		'cache' => \Plover\Form\Nest\Cache\CacheManager::class
	];
}
