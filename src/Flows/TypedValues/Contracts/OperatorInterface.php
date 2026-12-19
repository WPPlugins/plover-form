<?php

namespace Plover\Form\Flows\TypedValues\Contracts;

/**
 * Typed value operator interface
 *
 * @since 1.0.0
 */
interface OperatorInterface {
	/**
	 * Operator name
	 *
	 * @return string
	 */
	public function name(): string;

	/**
	 * Perform the operation
	 *
	 * @param mixed $actual
	 * @param mixed $expected
	 *
	 * @return bool
	 */

	public function matches( $actual, $expected ): bool;
}