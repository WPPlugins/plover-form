<?php

namespace Plover\Form\Flows\TypedValues\Operators;

use Plover\Form\Utils\DateRangeResolver;

/**
 * @since 1.0.0
 */
class DatetimeLessThanOperator extends AbstractOperator {

	protected const NAME = '<';

	public function matches( $actual, $expected ): bool {
		$ts = is_string( $actual ) ? strtotime( $actual ) : false;
		if ( ! $ts ) {
			return false;
		}

		$range = DateRangeResolver::toTimestampRange( $expected );
		if ( ! $range ) {
			return false;
		}

		// Earlier than the start of this time range
		// (for example, earlier than “this week,” i.e., earlier than 00:00:00 on Monday of this week)
		return $ts < $range[0];
	}
}
