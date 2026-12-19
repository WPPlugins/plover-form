<?php

namespace Plover\Form\Flows\TypedValues\Operators;

/**
 * @since 1.0.0
 */
class NullOperator extends AbstractOperator {

	protected const NAME = 'null';

	public function matches( $actual, $expected ): bool {
		return $actual === null || $actual === '' || $actual === [];
	}
}