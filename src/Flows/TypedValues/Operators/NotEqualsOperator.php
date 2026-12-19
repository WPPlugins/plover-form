<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class NotEqualsOperator extends AbstractOperator {

	protected const NAME = '!=';

	public function matches( $actual, $expected ): bool {
		// If `expected` is an array,
		// this means it must not equal any of the elements in the array (None of)
		return ! $this->matchAny( $actual, $expected, function ( $val, $item ) {
			return $val == $item;
		} );
	}
}