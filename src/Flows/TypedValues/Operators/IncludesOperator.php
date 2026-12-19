<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class IncludesOperator extends AbstractOperator {

	protected const NAME = 'includes';

	public function matches( $actual, $expected ): bool {
		// When `actual` is a multi-select array value, does it contain the specified option value?
		if ( is_array( $actual ) ) {
			return $this->matchAny( $actual, $expected, function ( array $actArray, $item ) {
				return in_array( $item, $actArray, false );
			} );
		}

		return $actual == $expected;
	}
}
