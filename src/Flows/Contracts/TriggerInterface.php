<?php

namespace Plover\Form\Flows\Contracts;

interface TriggerInterface {
	/**
	 * @param string $type
	 *
	 * @return void
	 */
	public function boot( $type );
}
