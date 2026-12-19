<?php

namespace Plover\Form\Flows\TypedValues\Types;

use Plover\Form\Flows\TypedValues\Contracts\OperatorInterface;
use Plover\Form\Flows\TypedValues\Operators\MultipleChoiceEqualsOperator;
use Plover\Form\Flows\TypedValues\Operators\MultipleChoiceIncludesOperator;
use Plover\Form\Flows\TypedValues\Operators\MultipleChoiceInOperator;
use Plover\Form\Flows\TypedValues\Operators\MultipleChoiceNotEqualsOperator;
use Plover\Form\Flows\TypedValues\Operators\MultipleChoiceNotInOperator;
use Plover\Form\Flows\TypedValues\Operators\NotNullOperator;
use Plover\Form\Flows\TypedValues\Operators\NullOperator;

/**
 * @since 1.0.0
 */
class MultipleChoiceType extends AbstractType {

	/**
	 * @return string
	 */
	public function name(): string {
		return 'multiple-choice';
	}

	/**
	 * @return array<OperatorInterface>
	 */
	protected function buildOperators(): array {
		return [
			new MultipleChoiceEqualsOperator(),
			new MultipleChoiceNotEqualsOperator(),
			new MultipleChoiceInOperator(),
			new MultipleChoiceNotInOperator(),
			new MultipleChoiceIncludesOperator(),
			new NullOperator(),
			new NotNullOperator()
		];
	}

	/**
	 * @param mixed $value
	 *
	 * @return array
	 */
	public function normalize( $value ) {
		if ( empty( $value ) ) {
			return [];
		}

		if ( is_string( $value ) ) {
			$parts = explode( ',', $value );

			return array_values( array_filter( array_map( 'trim', $parts ), fn( $v ) => $v !== '' ) );
		}

		return is_array( $value ) ? array_values( array_map( 'strval', $value ) ) : [ (string) $value ];
	}
}