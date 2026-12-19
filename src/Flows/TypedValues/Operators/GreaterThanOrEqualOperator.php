<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class GreaterThanOrEqualOperator extends AbstractOperator {

	protected const NAME = '>=';

	public function matches( $actual, $expected ): bool {
		if ( $actual === null || $expected === null ) {
			return false;
		}

		return $actual >= $expected;
	}
}