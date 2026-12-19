<?php

namespace Plover\Form\Flows;

use Plover\Form\Flows\TypedValues\Contracts\TypeInterface;

/**
 * Manage all types
 *
 * @since 1.0.0
 */
class TypeRegistry {
	/**
	 * @var array<string, TypeInterface>
	 */
	private array $types = [];

	/**
	 * @param TypeInterface $type
	 * @param array $aliases
	 *
	 * @return $this
	 */
	public function register( TypeInterface $type, array $aliases = [] ): self {
		$this->types[ $type->name() ] = $type;
		foreach ( $aliases as $alias ) {
			$this->types[ $alias ] = $type;
		}

		return $this;
	}

	/**
	 * @param string $name
	 *
	 * @return bool
	 */
	public function has( string $type ): bool {
		return isset( $this->types[ $type ] );
	}

	/**
	 * @param string $type
	 *
	 * @return TypeInterface|null
	 */
	public function prototype( string $type ): ?TypeInterface {
		if ( ! $this->has( $type ) ) {
			return null;
		}

		return $this->types[ $type ];
	}

	/**
	 * @param string $type
	 * @param mixed $value
	 *
	 * @return TypeInterface|null
	 */
	public function make( string $type, $value = null ): ?TypeInterface {
		$typed = $this->prototype( $type );
		if ( ! $typed ) {
			return null;
		}

		return $typed->withValue( $value );
	}
}