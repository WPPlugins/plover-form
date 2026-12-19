<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class InOperator extends AbstractOperator {

	protected const NAME = 'in';

	public function matches( $actual, $expected ): bool {
		return $this->matchAny( $actual, $expected, function ( $val, $item ) {
			if ( is_array( $item ) ) {
				return in_array( $val, $item, false );
			}

			return $val == $item;
		} );
	}
}
