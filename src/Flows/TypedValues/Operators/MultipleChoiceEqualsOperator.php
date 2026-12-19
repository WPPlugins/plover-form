<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class MultipleChoiceEqualsOperator extends AbstractOperator {

	protected const NAME = '=';

	public function matches( $actual, $expected ): bool {
		$actual   = is_array( $actual ) ? $actual : [ $actual ];
		$expected = is_array( $expected ) ? $expected : [ $expected ];

		sort( $actual );
		sort( $expected );

		return $actual === $expected;
	}

}