<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class NotEndWithOperator extends EndsWithOperator {

	protected const NAME = 'not-end-with';

	public function matches( $actual, $expected ): bool {
		return ! parent::matches( $actual, $expected );
	}
}
