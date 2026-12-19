<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class EndsWithOperator extends AbstractOperator {

	/**
	 * Operator name
	 */
	protected const NAME = 'ends-with';

	/**
	 * @param $actual
	 * @param $expected
	 *
	 * @return bool
	 */
	public function matches( $actual, $expected ): bool {
		if ( ! is_string( $actual ) ) {
			return false;
		}

		return $this->matchAny( $actual, $expected, function ( $val, $item ) {
			if ( ! is_string( $item ) || $item === '' ) {
				return false;
			}

			return str_ends_with( $val, $item );
		} );
	}
}