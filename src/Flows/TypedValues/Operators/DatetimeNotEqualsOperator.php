<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class DatetimeNotEqualsOperator extends DatetimeEqualsOperator {

	protected const NAME = '!=';

	public function matches( $actual, $expected ): bool {
		return ! parent::matches( $actual, $expected );
	}
}