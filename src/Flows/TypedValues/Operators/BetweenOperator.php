<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class BetweenOperator extends AbstractOperator {

	protected const NAME = 'between';

	public function matches( $actual, $expected ): bool {
		if ( ! is_array( $expected ) || count( $expected ) < 2 ) {
			return false;
		}

		$min = $expected[0];
		$max = $expected[1];

		if ( $actual === null || $min === null || $max === null ) {
			return false;
		}

		return $actual >= $min && $actual <= $max;
	}
}