<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class NotContainsOperator extends ContainsOperator {

	protected const NAME = 'not-contains';

	public function matches( $actual, $expected ): bool {
		return ! parent::matches( $actual, $expected );
	}
}