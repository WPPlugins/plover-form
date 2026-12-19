<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class BeginsWithOperator extends AbstractOperator {

	protected const NAME = 'begins-with';

	public function matches( $actual, $expected ): bool {
		if ( ! is_string( $actual ) ) {
			return false;
		}

		return $this->matchAny( $actual, $expected, function ( $val, $item ) {
			return is_string( $item ) && str_starts_with( $val, $item );
		} );
	}
}