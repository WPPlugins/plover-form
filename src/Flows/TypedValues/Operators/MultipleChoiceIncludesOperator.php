<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class MultipleChoiceIncludesOperator extends AbstractOperator {

	protected const NAME = 'includes';

	public function matches( $actual, $expected ): bool {
		$actual   = is_array( $actual ) ? $actual : [ $actual ];
		$expected = is_array( $expected ) ? $expected : [ $expected ];

		$diff = array_diff( $expected, $actual );

		return empty( $diff );
	}
}