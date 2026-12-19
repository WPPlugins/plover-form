<?php

namespace Plover\Form\Services;

use Plover\Form\Nest\Assets\Scripts;
use Plover\Form\Nest\Assets\Styles;
use Plover\Form\Nest\Nest;
use Plover\Form\Nest\Settings\Settings;
use Plover\Form\Nest\Support\ServiceProvider as NestServiceProvider;

abstract class ServiceProvider extends NestServiceProvider {

	/**
	 * Styles handler
	 *
	 * @var Styles
	 */
	protected $styles;

	/**
	 * Scripts handler
	 *
	 * @var Scripts
	 */
	protected $scripts;

	/**
	 * Global settings manager
	 * 
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Service provider
	 *
	 * @param Nest $nest
	 */
	public function __construct( Nest $nest ) {
		parent::__construct( $nest );
		$this->nest->registered( function() {
			$this->styles   = $this->nest->get( Styles::class );
			$this->scripts  = $this->nest->get( Scripts::class );
			$this->settings = $this->nest->get( Settings::class );
		} );
	}
}