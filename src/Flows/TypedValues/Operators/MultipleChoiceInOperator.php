<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class MultipleChoiceInOperator extends AbstractOperator {

	protected const NAME = 'in';

	public function matches( $actual, $expected ): bool {
		$actual   = is_array( $actual ) ? $actual : [ $actual ];
		$expected = is_array( $expected ) ? $expected : [ $expected ];

		return ! empty( array_intersect( $actual, $expected ) );
	}
}
