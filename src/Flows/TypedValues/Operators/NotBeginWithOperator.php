<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class NotBeginWithOperator extends BeginsWithOperator {

	protected const NAME = 'not-begin-with';

	public function matches( $actual, $expected ): bool {
		return ! parent::matches( $actual, $expected );
	}
}
