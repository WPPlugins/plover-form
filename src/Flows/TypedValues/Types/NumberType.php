<?php

namespace Plover\Form\Flows\TypedValues\Types;

use Plover\Form\Flows\TypedValues\Contracts\OperatorInterface;
use Plover\Form\Flows\TypedValues\Operators\BetweenOperator;
use Plover\Form\Flows\TypedValues\Operators\EqualsOperator;
use Plover\Form\Flows\TypedValues\Operators\GreaterThanOperator;
use Plover\Form\Flows\TypedValues\Operators\GreaterThanOrEqualOperator;
use Plover\Form\Flows\TypedValues\Operators\InOperator;
use Plover\Form\Flows\TypedValues\Operators\LessThanOperator;
use Plover\Form\Flows\TypedValues\Operators\LessThanOrEqualOperator;
use Plover\Form\Flows\TypedValues\Operators\NotBetweenOperator;
use Plover\Form\Flows\TypedValues\Operators\NotEqualsOperator;
use Plover\Form\Flows\TypedValues\Operators\NotInOperator;
use Plover\Form\Flows\TypedValues\Operators\NotNullOperator;
use Plover\Form\Flows\TypedValues\Operators\NullOperator;

/**
 * @since 1.0.0
 */
class NumberType extends AbstractType {

	/**
	 * @return string
	 */
	public function name(): string {
		return 'number';
	}

	/**
	 * @return array<OperatorInterface>
	 */
	protected function buildOperators(): array {
		return [
			new EqualsOperator(),
			new NotEqualsOperator(),
			new GreaterThanOperator(),
			new LessThanOperator(),
			new GreaterThanOrEqualOperator(),
			new LessThanOrEqualOperator(),
			new BetweenOperator(),
			new NotBetweenOperator(),
			new NullOperator(),
			new NotNullOperator(),
		];
	}

	/**
	 * @param $value
	 *
	 * @return float|int|null
	 */
	public function normalize( $value ) {
		if ( $value === null || $value === '' || ! is_numeric( $value ) ) {
			return null;
		}

		return $value + 0;
	}
}