<?php

namespace Plover\Form\Flows\TypedValues\Types;

use Plover\Form\Flows\TypedValues\Contracts\OperatorInterface;
use Plover\Form\Flows\TypedValues\Operators\CheckedOperator;
use Plover\Form\Flows\TypedValues\Operators\NotCheckedOperator;

/**
 * @since 1.0.0
 */
class CheckboxType extends AbstractType {

	/**
	 * @return string
	 */
	public function name(): string {
		return 'checkbox';
	}

	/**
	 * @return array<OperatorInterface>
	 */
	protected function buildOperators(): array {
		return [
			new CheckedOperator(),
			new NotCheckedOperator()
		];
	}

	/**
	 * @param $value
	 *
	 * @return float|int|null
	 */
	public function normalize( $value ) {
		return ! empty( $value ) && $value !== false && $value !== '0' && $value !== 0 && $value !== 'false';
	}
}