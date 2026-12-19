<?php

namespace Plover\Form\Flows\Engine;

use Plover\Form\Flows\TypedValues\Contracts\TypeInterface;
use Plover\Form\Flows\TypeRegistry;

/**
 * Flow context object
 *
 * @since 1.0.0
 */
final class Context implements \JsonSerializable {

	/**
	 * Variable pattern
	 */
	private const VAR_PATTERN = '[a-zA-Z0-9_\-]+(?:\.[a-zA-Z0-9_\-]+)*';

	/**
	 * Context data
	 *
	 * @var array<string, ContextItem>
	 */
	private array $items = [];

	/**
	 * @var TypeRegistry
	 */
	private TypeRegistry $types;

	/**
	 * Create context instance from initial data
	 *
	 * @param $initial
	 */
	public function __construct( TypeRegistry $types, $initial = [] ) {
		$this->types = $types;
		$this->merge( $initial );
	}

	/**
	 * @param array $items
	 *
	 * @return $this
	 */
	public function merge( array $items ): Context {
		foreach ( $items as $id => $item ) {
			if ( $item instanceof ContextItem ) {
				$this->items[ $item->getID() ] = $item;
				continue;
			}

			if ( is_array( $item ) ) {
				$typed = empty( $item['type'] )
					? $this->types->make( 'raw', $item )
					: $this->types->make( (string) $item['type'], $item['value'] ?? null );

				if ( $typed ) {
					$this->items[ $id ] = new ContextItem(
						(string) $id,
						$typed,
						isset( $item['label'] ) ? (string) $item['label'] : null
					);
				}
			}
		}

		return $this;
	}

	/**
	 * @param string $path
	 * @param TypeInterface|mixed $value
	 * @param string|null $label
	 *
	 * @return $this
	 */
	public function set( string $id, $value, ?string $label = null ) {
		if ( ! $value instanceof TypeInterface ) {
			$value = $this->types->make( 'raw', $value );
		}

		$existing = $this->items[ $id ] ?? null;
		if ( $existing ) {
			$existing->setTypedValue( $value );
			if ( $label !== null ) {
				$existing->setLabel( $label );
			}
		} else {
			$this->items[ $id ] = new ContextItem( $id, $value, $label );
		}

		return $this;
	}

	/**
	 * @param string $id
	 *
	 * @return bool
	 */
	public function has( string $id ): bool {
		return isset( $this->items[ $id ] );
	}

	/**
	 * @param string $id
	 *
	 * @return ContextItem|null
	 */
	public function item( string $id ): ?ContextItem {
		return $this->items[ $id ] ?? null;
	}

	/**
	 * @param string $id
	 *
	 * @return TypeInterface|null
	 */
	public function get( string $id ): ?TypeInterface {
		$item = $this->item( $id );
		if ( $item ) {
			return $item->getTypedValue();
		}

		return null;
	}

	/**
	 * Delete context item
	 *
	 * @param string $id
	 *
	 * @return void
	 */
	public function delete( string $id ) {
		unset( $this->items[ $id ] );
	}

	/**
	 * @param string $id
	 * @param $display
	 *
	 * @return mixed|null
	 */
	public function raw( string $id, $display = false ) {
		$typed = $this->get( $id );
		if ( ! $typed ) {
			return null;
		}

		return $typed->getValue( $display );
	}

	/**
	 * @return ContextItem[]
	 */
	public function all(): array {
		return $this->items;
	}

	/**
	 * Parsing variable reference expressions
	 *
	 * @param string $expression
	 *
	 * @return mixed
	 */
	public function resolve( string $expression ) {
		$expression = trim( $expression );
		if ( ! $expression ) {
			return '';
		}

		// Pure variable references, such as “#{form.field-01}” -> directly return the value of the original type
		if ( preg_match( '/^#\{(' . self::VAR_PATTERN . ')\}$/', $expression, $matches ) ) {
			$path = $matches[1];

			return $this->raw( $path );
		}

		// Composite text interpolation, such as “Notification sent to #{form.email}, submitted at #{system.trigger-time}”
		return preg_replace_callback( '/#\{(' . self::VAR_PATTERN . ')\}/', function ( $matches ) {
			$path  = $matches[1];
			$value = $this->raw( $path, true );
			if ( $value === null ) {
				return $matches[0];
			}

			if ( is_array( $value ) || is_object( $value ) ) {
				$json = json_encode( $value, JSON_UNESCAPED_UNICODE );

				return $json === false ? '' : $json;
			}

			return (string) ( $value ?? '' );
		}, $expression );
	}

	/**
	 * Parsing tags mode variable reference expressions
	 *
	 * @param string $expression
	 * @param callable|null $validator
	 * @param callable|null $sanitizer
	 *
	 * @return array
	 */
	public function tags( string $expression, ?callable $validator = null, ?callable $sanitizer = null ): array {
		$expression = trim( $expression );
		if ( $expression === '' ) {
			return [];
		}

		$tag_pattern = '/#\{(' . self::VAR_PATTERN . ')\}|\{tag:([^{}]+)\}/u';

		if ( ! preg_match_all( $tag_pattern, $expression, $matches, PREG_SET_ORDER ) ) {
			return [];
		}

		$validator = $validator ?? static fn( string $v ): bool => true;
		$result    = [];

		foreach ( $matches as $m ) {
			// {tag:value}
			if ( isset( $m[2] ) && $m[2] !== '' ) {
				$candidate = $sanitizer ? $sanitizer( $m[2] ) : $m[2];
				if ( $validator( $candidate ) ) {
					$result[] = $candidate;
				}
				continue;
			}

			// #{token-id}
			$raw = $this->raw( $m[1] );
			if ( $raw === null ) {
				continue; // Silently skipped undefined variable
			}

			if ( $validator( $raw ) ) {
				$result[] = $raw;
			}
		}

		return $result;
	}

	/**
	 * @param TypeRegistry $types
	 * @param string $json
	 *
	 * @return self
	 * @throws \JsonException
	 */
	public static function fromJson( TypeRegistry $types, string $json ): self {
		$data = json_decode( $json, true );

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			$data = [];
		}

		return new self( $types, $data );
	}

	/**
	 * @return array
	 */
	public function toArray(): array {
		return array_map( function ( $item ) {
			return $item->toArray();
		}, $this->items );
	}

	/**
	 * @return array
	 */
	public function jsonSerialize(): array {
		return $this->toArray();
	}
}
