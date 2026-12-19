<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class MultipleChoiceNotInOperator extends MultipleChoiceInOperator {

	protected const NAME = 'not-in';

	public function matches( $actual, $expected ): bool {
		return ! parent::matches( $actual, $expected );
	}
}
