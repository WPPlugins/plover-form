<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 *
 * @since 1.0.0
 */
class EqualsOperator extends AbstractOperator {

	protected const NAME = '=';

	public function matches( $actual, $expected ): bool {
		return $this->matchAny( $actual, $expected, function ( $val, $item ) {
			return $val == $item;
		} );
	}
}