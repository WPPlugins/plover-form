<?php

namespace Plover\Form\Integrations;

use Plover\Form\Nest\Assets\Scripts;
use Plover\Form\Nest\Assets\Styles;
use Plover\Form\Nest\Nest;
use Plover\Form\Nest\Settings\Settings;

/**
 * @since 1.0.0
 */
abstract class AbstractIntegration {

	/**
	 * @var Nest
	 */
	protected $nest;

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
	 * Create new extension instance.
	 *
	 * @param Nest $nest
	 */
	public function __construct( Nest $nest ) {
		$this->nest     = $nest;
		$this->styles   = $this->nest->get( Styles::class );
		$this->scripts  = $this->nest->get( Scripts::class );
		$this->settings = $this->nest->get( Settings::class );
	}
}