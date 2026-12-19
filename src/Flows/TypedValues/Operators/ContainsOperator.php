<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class ContainsOperator extends AbstractOperator {

	protected const NAME = 'contains';

	public function matches( $actual, $expected ): bool {
		if ( ! is_string( $actual ) && ! is_array( $actual ) ) {
			return false;
		}

		return $this->matchAny( $actual, $expected, function ( $val, $item ) {
			if ( is_array( $val ) ) {
				return in_array( $item, $val, false );
			}

			return is_string( $item ) && str_contains( $val, $item );
		} );
	}
}