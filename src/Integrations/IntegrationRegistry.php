<?php

namespace Plover\Form\Integrations;

use Plover\Form\Nest\Nest;

/**
 * Manage all integrations
 *
 * @since 1.0.0
 */
class IntegrationRegistry {

	/**
	 * @var bool
	 */
	protected $booted = false;

	/**
	 * All registered integrations.
	 *
	 * @var array
	 */
	protected $integrations = [];

	/**
	 * @var Nest
	 */
	protected $nest;

	/**
	 * Create integrations instance.
	 *
	 * @param array $nest
	 */
	public function __construct( Nest $nest ) {
		$this->nest = $nest;
	}

	/**
	 * Register an integration.
	 *
	 * @param string $abs
	 * @param $integration
	 * @param $override
	 *
	 * @return mixed|object|string|null
	 */
	public function register( $abs, $integration = null, $override = false ) {
		if ( is_null( $integration ) ) {
			$integration = $abs;
		}

		if ( isset( $this->integrations[ $abs ] ) && ! $override ) {
			return $this->integrations[ $abs ];
		}

		if ( is_string( $integration ) ) {
			$integration = $this->nest->make( $integration );
		}

		if ( method_exists( $integration, 'register' ) ) {
			$this->nest->call( [ $integration, 'register' ] );
		}

		if ( $this->is_booted() ) {
			$this->boot_integration( $integration );
		}

		$this->integrations[ $abs ] = $integration;

		return $integration;
	}

	/**
	 * @param $integration
	 *
	 * @return mixed|null
	 */
	public function get( $integration ) {
		return $this->integrations[ $integration ] ?? null;
	}

	/**
	 * Boot the given integration.
	 *
	 * @param $integration
	 *
	 * @return void
	 */
	protected function boot_integration( $integration ) {
		if ( method_exists( $integration, 'boot' ) ) {
			$this->nest->call( [ $integration, 'boot' ] );
		}
	}

	/**
	 * Unregister exists integration.
	 *
	 * @param $abs
	 *
	 * @return void
	 */
	public function unregister( $abs ) {
		unset( $this->integrations[ $abs ] );
	}

	/**
	 * Determine if all integrations has booted.
	 *
	 * @return bool
	 */
	public function is_booted(): bool {
		return $this->booted;
	}

	/**
	 * Boot all integrations.
	 *
	 * @return void
	 */
	public function boot() {
		if ( $this->is_booted() ) {
			return;
		}

		foreach ( $this->integrations as $abs => $integration ) {
			if ( method_exists( $integration, 'boot' ) ) {
				$this->nest->call( [ $integration, 'boot' ] );
			}
		}

		$this->booted = true;
	}
}