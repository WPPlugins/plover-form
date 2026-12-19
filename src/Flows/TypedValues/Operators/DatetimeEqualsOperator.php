<?php

namespace Plover\Form\Flows\TypedValues\Operators;

use Plover\Form\Utils\DateRangeResolver;

/**
 * @since 1.0.0
 */
class DatetimeEqualsOperator extends AbstractOperator {

	protected const NAME = '=';

	public function matches( $actual, $expected ): bool {
		$ts = is_string( $actual ) ? strtotime( $actual ) : false;
		if ( ! $ts ) {
			return false;
		}

		$range = DateRangeResolver::toTimestampRange( $expected );
		if ( ! $range ) {
			return false;
		}

		// Does the actual time fall within this time range
		// (e.g., is it “today” or equal to a specific second)?
		return $ts >= $range[0] && $ts <= $range[1];
	}
}