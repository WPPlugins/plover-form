<?php

namespace Plover\Form\Flows\TypedValues\Types;

use Plover\Form\Flows\TypedValues\Contracts\OperatorInterface;
use Plover\Form\Flows\TypedValues\Operators\DatetimeBetweenOperator;
use Plover\Form\Flows\TypedValues\Operators\DatetimeEqualsOperator;
use Plover\Form\Flows\TypedValues\Operators\DatetimeNotEqualsOperator;
use Plover\Form\Flows\TypedValues\Operators\DatetimeGreaterThanOperator;
use Plover\Form\Flows\TypedValues\Operators\DatetimeGreaterThanOrEqualOperator;
use Plover\Form\Flows\TypedValues\Operators\DatetimeLessThanOperator;
use Plover\Form\Flows\TypedValues\Operators\DatetimeLessThanOrEqualOperator;
use Plover\Form\Flows\TypedValues\Operators\DatetimeNotBetweenOperator;
use Plover\Form\Flows\TypedValues\Operators\NotNullOperator;
use Plover\Form\Flows\TypedValues\Operators\NullOperator;

/**
 * @since 1.0.0
 */
class DatetimeType extends AbstractType {
	/**
	 * @return string
	 */
	public function name(): string {
		return 'datetime';
	}

	/**
	 * @return array<OperatorInterface>
	 */
	protected function buildOperators(): array {
		return [
			new DatetimeEqualsOperator(),
			new DatetimeNotEqualsOperator(),
			new DatetimeGreaterThanOperator(),
			new DatetimeLessThanOperator(),
			new DatetimeGreaterThanOrEqualOperator(),
			new DatetimeLessThanOrEqualOperator(),
			new DatetimeBetweenOperator(),
			new DatetimeNotBetweenOperator(),
			new NullOperator(),
			new NotNullOperator(),
		];
	}

	/**
	 * @param $value
	 *
	 * @return string|null
	 */
	public function normalize( $value ) {
		if ( empty( $value ) ) {
			return null;
		}
		if ( $value instanceof \DateTimeInterface ) {
			return $value->format( 'Y-m-d H:i:s T' );
		}
		$ts = strtotime( (string) $value );

		return $ts === false ? null : gmdate( 'Y-m-d H:i:s T', $ts );
	}
}