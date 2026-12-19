<?php

namespace Plover\Form\Flows\TypedValues\Operators;

use Plover\Form\Utils\Sanitizer;

/**
 * @since 1.0.0
 */
class CheckedOperator extends AbstractOperator {

	protected const NAME = 'checked';

	public function matches( $actual, $expected ): bool {
		return Sanitizer::sanitize_checkbox( $actual );
	}
}
