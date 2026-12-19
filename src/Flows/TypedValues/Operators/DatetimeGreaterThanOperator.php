<?php

namespace Plover\Form\Flows\TypedValues\Operators;

use Plover\Form\Utils\DateRangeResolver;

/**
 * @since 1.0.0
 */
class DatetimeGreaterThanOperator extends AbstractOperator {

	protected const NAME = '>';

	public function matches( $actual, $expected ): bool {
		$ts = is_string( $actual ) ? strtotime( $actual ) : false;
		if ( ! $ts ) {
			return false;
		}

		$range = DateRangeResolver::toTimestampRange( $expected );
		if ( ! $range ) {
			return false;
		}

		// Later than the end of that time range
		// (for example, later than “this week,” i.e., later than 23:59:59 on Sunday of this week)
		return $ts > $range[1];
	}
}