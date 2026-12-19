<?php

namespace Plover\Form\Flows\TypedValues\Types;

use Plover\Form\Flows\TypedValues\Contracts\OperatorInterface;

/**
 * @since 1.0.0
 */
class RawType extends AbstractType {
	/**
	 * @return string
	 */
	public function name(): string {
		return 'raw';
	}

	/**
	 * @return array<OperatorInterface>
	 */
	protected function buildOperators(): array {
		return [];
	}

	/**
	 * @param $value
	 *
	 * @return string|null
	 */
	public function normalize( $value ) {
		return $value;
	}
}