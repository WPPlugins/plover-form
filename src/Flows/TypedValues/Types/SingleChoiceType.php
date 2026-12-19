<?php

namespace Plover\Form\Flows\TypedValues\Types;

use Plover\Form\Flows\TypedValues\Contracts\OperatorInterface;
use Plover\Form\Flows\TypedValues\Operators\EqualsOperator;
use Plover\Form\Flows\TypedValues\Operators\InOperator;
use Plover\Form\Flows\TypedValues\Operators\NotEqualsOperator;
use Plover\Form\Flows\TypedValues\Operators\NotInOperator;
use Plover\Form\Flows\TypedValues\Operators\NotNullOperator;
use Plover\Form\Flows\TypedValues\Operators\NullOperator;

/**
 * @since 1.0.0
 */
class SingleChoiceType extends AbstractType {

	/**
	 * @return string
	 */
	public function name(): string {
		return 'single-choice';
	}

	/**
	 * @return array<OperatorInterface>
	 */
	protected function buildOperators(): array {
		return [
			new EqualsOperator(),
			new NotEqualsOperator(),
			new InOperator(),
			new NotInOperator(),
			new NullOperator(),
			new NotNullOperator(),
		];
	}

	/**
	 * @param $value
	 *
	 * @return string|null
	 */
	public function normalize( $value ) {
		return $value === null ? null : (string) $value;
	}
}