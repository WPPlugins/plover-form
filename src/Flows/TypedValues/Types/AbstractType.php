<?php

namespace Plover\Form\Flows\TypedValues\Types;

use Plover\Form\Flows\TypedValues\Contracts\OperatorInterface;
use Plover\Form\Flows\TypedValues\Contracts\TypeInterface;

/**
 * Abstract typed value
 *
 * @since 1.0.0
 */
abstract class AbstractType implements TypeInterface {

	/**
	 * @var array<string, OperatorInterface>
	 */
	protected array $operators = [];

	/**
	 * @var mixed
	 */
	protected $value;

	/**
	 * @param $value
	 */
	public function __construct( $value = null ) {
		$operators = $this->buildOperators();
		foreach ( $operators as $name => $op ) {
			if ( $op instanceof OperatorInterface ) {
				$this->operators[ is_string( $name ) ? $name : $op->name() ] = $op;
			}
		}

		$this->value = $this->normalize( $value );
	}

	/**
	 * @param $display
	 *
	 * @return mixed
	 */
	public function getValue( $display = false ) {
		return $this->value;
	}

	/**
	 * @param $value
	 *
	 * @return void
	 */
	public function setValue( $value ): void {
		$this->value = $this->normalize( $value );
	}

	/**
	 * @param mixed $value
	 *
	 * @return $this
	 */
	public function withValue( $value ): TypeInterface {
		$clone        = clone $this;
		$clone->value = $clone->normalize( $value );

		return $clone;
	}

	/**
	 * Build typed value operators
	 *
	 * @return array<string, OperatorInterface>
	 */
	abstract protected function buildOperators(): array;

	/**
	 * Get type operators
	 *
	 * @return array<string, OperatorInterface>
	 */
	public function getOperators(): array {
		return $this->operators;
	}

	/**
	 * Get an operator
	 *
	 * @param string $op
	 *
	 * @return OperatorInterface|null
	 */
	public function getOperator( string $op ): ?OperatorInterface {
		return $this->operators[ $op ] ?? null;
	}

	/**
	 * Use the operator to compare the current value with a given value
	 *
	 * @param string $operatorName
	 * @param mixed $expected
	 *
	 * @return bool
	 */
	public function match( string $op, $expected ): bool {
		$operator = $this->getOperator( $op );
		if ( $operator === null ) {
			throw new \InvalidArgumentException(
				esc_html(
					sprintf(
					/* translators: 1: operator name, 2: type name */
						__( 'Operator \'%1$s\' is not supported by type \'%2$s\'', 'plover-form' ), $op, $this->name()
					)
				)
			);
		}

		return $operator->matches( $this->value, $expected );
	}
}