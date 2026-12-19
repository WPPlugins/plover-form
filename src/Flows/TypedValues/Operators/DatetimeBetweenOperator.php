<?php

namespace Plover\Form\Flows\TypedValues\Operators;

use Plover\Form\Utils\DateRangeResolver;

/**
 * @since 1.0.0
 */
class DatetimeBetweenOperator extends AbstractOperator {

	protected const NAME = 'between';

	public function matches( $actual, $expected ): bool {
		$ts = is_string( $actual ) ? strtotime( $actual ) : false;
		if ( ! $ts ) {
			return false;
		}


		if ( $actual === null || ! is_array( $expected ) || count( $expected ) < 2 ) {
			return false;
		}

		$minRange = DateRangeResolver::toTimestampRange( $expected[0] );
		$maxRange = DateRangeResolver::toTimestampRange( $expected[1] );

		if ( ! $minRange || ! $maxRange ) {
			return false;
		}

		return $ts >= $minRange[0] && $ts <= $maxRange[1];
	}
}