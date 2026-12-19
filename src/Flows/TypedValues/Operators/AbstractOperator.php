<?php

namespace Plover\Form\Flows\TypedValues\Operators;

use Plover\Form\Flows\TypedValues\Contracts\OperatorInterface;

/**
 * Typed value operator
 *
 * @since 1.0.0
 */
abstract class AbstractOperator implements OperatorInterface {

	/**
	 * Operator name
	 */
	protected const NAME = null;

	/**
	 * Using class name to infer operator name
	 *
	 * @return string
	 */
	public function name(): string {
		if ( static::NAME !== null ) {
			return static::NAME;
		}

		$short = ( new \ReflectionClass( $this ) )->getShortName();

		return strtolower(
			preg_replace( '/([a-z0-9])([A-Z])/', '$1-$2', preg_replace( '/Operator$/', '', $short ) )
		);
	}

	/**
	 * Handle $expected is an array or a scalar consistently
	 *
	 * @param mixed $actual Actual value (from Context)
	 * @param mixed $expected Expected value (from QueryBuilder's `value`)
	 * @param callable $matcher Closure for comparing a single value function($actual, $singleExpected): bool
	 *
	 * @return bool
	 */
	protected function matchAny( $actual, $expected, callable $matcher ): bool {
		if ( is_array( $expected ) ) {
			// If the expected value is an array, by default,
			// the function returns `true` as long as any one of the values in the array is satisfied (OR logic).
			foreach ( $expected as $item ) {
				if ( $matcher( $actual, $item ) ) {
					return true;
				}
			}

			return false;
		}

		return $matcher( $actual, $expected );
	}
}