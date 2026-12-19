<?php

namespace Plover\Form\Flows\Contracts;

/**
 * Nodes can define their attributes by implementing this interface.
 *
 * @since 1.0.0
 */
interface NodeSchemaInterface {
	/**
	 * Node schema
	 *
	 * @return array
	 */
	public function schema(): array;
}