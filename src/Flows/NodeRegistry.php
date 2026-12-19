<?php

namespace Plover\Form\Flows;

use Plover\Form\Flows\Contracts\EagerNodeInterface;
use Plover\Form\Flows\Contracts\NodeHandlerInterface;
use Plover\Form\Flows\Contracts\NodeSchemaInterface;
use Plover\Form\Nest\Nest;

/**
 * Manage all node types
 *
 * @since 1.0.0
 */
class NodeRegistry {

	/** @var array<string, string> */
	private array $handlers = [];

	/**
	 * @var array<string, NodeHandlerInterface>
	 */
	private array $instances = [];

	/**
	 * @var array<string, array>
	 */
	private array $schemas = [];

	/**
	 * Nest core
	 *
	 * @var \Plover\Form\Nest\Nest
	 */
	private Nest $nest;

	public function __construct( Nest $nest ) {
		$this->nest = $nest;
	}

	/**
	 * Register a node type
	 *
	 * @param string $type
	 * @param string $class
	 *
	 * @return bool
	 */
	public function register( string $type, string $class ): bool {
		if ( isset( $this->handlers[ $type ] ) ) {
			return false;
		}

		$this->handlers[ $type ] = $class;

		$is_eager = is_subclass_of( $class, EagerNodeInterface::class );
		if ( $is_eager ) {
			$this->get( $type );
			$this->schema( $type );
		}

		return true;
	}

	/**
	 * Check if a node type is registered or not
	 *
	 * @param string $type
	 *
	 * @return bool
	 */
	public function has( string $type ): bool {
		return isset( $this->handlers[ $type ] );
	}

	/**
	 * Make a node handler instance
	 *
	 * @param string $type
	 *
	 * @return NodeHandlerInterface|null
	 */
	public function make( string $type ): ?NodeHandlerInterface {
		if ( ! isset( $this->handlers[ $type ] ) ) {
			return null;
		}

		if ( ! array_key_exists( $type, $this->instances ) ) {
			$handler                  = $this->nest->make( $this->handlers[ $type ] );
			$this->instances[ $type ] = $handler instanceof NodeHandlerInterface ? $handler : null;
		}

		return $this->instances[ $type ] ?? null;
	}

	/**
	 * Alias for make
	 *
	 * @param string $type
	 *
	 * @return NodeHandlerInterface|null
	 */
	public function get( string $type ): ?NodeHandlerInterface {
		return $this->make( $type );
	}

	/**
	 * Get schema for a registered node type (lazily resolved via handler instance).
	 *
	 * @param string $type
	 *
	 * @return array|null
	 */
	public function schema( string $type ) {
		if ( ! isset( $this->handlers[ $type ] ) ) {
			return null;
		}

		if ( ! array_key_exists( $type, $this->schemas ) ) {
			$handler = $this->make( $type );
			$schema  = $handler instanceof NodeSchemaInterface ? $handler->schema() : array();
			if ( isset( $schema['attributes'] ) && is_array( $schema['attributes'] ) ) {
				$schema['attributes'] += array(
					'title'       => array( 'type' => 'string' ),
					'description' => array( 'type' => 'string' ),
				);
			}
			$this->schemas[ $type ] = $schema;
		}

		return $this->schemas[ $type ];
	}

	/**
	 * Get all node schemas keyed by node type.
	 *
	 * @return array<string, array>
	 */
	public function schemas(): array {
		$result = array();
		foreach ( array_keys( $this->handlers ) as $type ) {
			$schema = $this->schema( $type );
			if ( null !== $schema ) {
				$result[ $type ] = $schema;
			}
		}

		return $result;
	}

	/**
	 * Get all registered node types
	 *
	 * @return array
	 */
	public function nodes(): array {
		return $this->handlers;
	}
}