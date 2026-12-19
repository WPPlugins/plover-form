<?php

namespace Plover\Form\Flows\TypedValues\Types;

use Plover\Form\Flows\TypedValues\Contracts\OperatorInterface;
use Plover\Form\Flows\TypedValues\Operators\BeginsWithOperator;
use Plover\Form\Flows\TypedValues\Operators\ContainsOperator;
use Plover\Form\Flows\TypedValues\Operators\EndsWithOperator;
use Plover\Form\Flows\TypedValues\Operators\EqualsOperator;
use Plover\Form\Flows\TypedValues\Operators\NotBeginWithOperator;
use Plover\Form\Flows\TypedValues\Operators\NotContainsOperator;
use Plover\Form\Flows\TypedValues\Operators\NotEndWithOperator;
use Plover\Form\Flows\TypedValues\Operators\NotEqualsOperator;
use Plover\Form\Flows\TypedValues\Operators\NotNullOperator;
use Plover\Form\Flows\TypedValues\Operators\NullOperator;

/**
 * @since 1.0.0
 */
class TextType extends AbstractType {
	/**
	 * @return string
	 */
	public function name(): string {
		return 'text';
	}

	/**
	 * @return array<OperatorInterface>
	 */
	protected function buildOperators(): array {
		return [
			new EqualsOperator(),
			new NotEqualsOperator(),
			new ContainsOperator(),
			new NotContainsOperator(),
			new BeginsWithOperator(),
			new NotBeginWithOperator(),
			new EndsWithOperator(),
			new NotEndWithOperator(),
			new NullOperator(),
			new NotNullOperator()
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
