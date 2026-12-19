<?php

namespace Plover\Form\Flows;

use Plover\Form\Flows\Contracts\TriggerInterface;
use Plover\Form\Nest\Nest;

/**
 * @since 1.0.0
 */
class TriggerManager {
	/**
	 * @var array <string, TriggerInterface>
	 */
	private array $triggers = [];

	/**
	 * @var Nest
	 */
	private Nest $nest;

	public function __construct( Nest $nest ) {
		$this->nest = $nest;
	}

	/**
	 * Register flow trigger
	 *
	 * @param string $type
	 * @param string $class
	 *
	 * @return void
	 */
	public function register( string $type, string $class ): void {
		$trigger = $this->nest->make( $class );
		if ( $trigger instanceof TriggerInterface ) {
			$this->triggers[ $type ] = $trigger;
			$trigger->boot( $type );
		}
	}
}
