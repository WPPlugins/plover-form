<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class DatetimeNotBetweenOperator extends DatetimeBetweenOperator {

	protected const NAME = 'not-between';

	public function matches( $actual, $expected ): bool {
		return ! parent::matches( $actual, $expected );
	}
}
