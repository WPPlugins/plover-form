<?php

namespace Plover\Form\Flows\TypedValues\Contracts;

/**
 * Typed value interface
 *
 * @since 1.0.0
 */
interface TypeInterface {

	/**
	 * Type name
	 *
	 * @return string
	 */
	public function name(): string;

	/**
	 * Get current value
	 *
	 * @param $display
	 *
	 * @return mixed
	 */
	public function getValue( $display = false );

	/**
	 * Set typed value
	 *
	 * @param mixed $value
	 *
	 * @return void
	 */
	public function setValue( $value ): void;

	/**
	 * Create instance with new value
	 *
	 * @param $value
	 *
	 * @return TypeInterface
	 */
	public function withValue( $value ): TypeInterface;

	/**
	 * Normalize typed value
	 *
	 * @param mixed $value
	 *
	 * @return mixed
	 */
	public function normalize( $value );

	/**
	 * Get type operators
	 *
	 * @return array<string, OperatorInterface>
	 */
	public function getOperators(): array;

	/**
	 * Get an operator
	 *
	 * @param string $op
	 *
	 * @return OperatorInterface|null
	 */
	public function getOperator( string $op ): ?OperatorInterface;

	/**
	 * Perform match action
	 *
	 * @param string $op
	 * @param mixed $expected
	 *
	 * @return bool
	 */
	public function match( string $op, $expected ): bool;
}