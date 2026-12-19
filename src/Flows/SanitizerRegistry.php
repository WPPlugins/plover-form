<?php

namespace Plover\Form\Flows;

use Plover\Form\Utils\Sanitizer;

/**
 * Registry for reusable sanitization callbacks.
 *
 * @since 1.0.0
 */
class SanitizerRegistry {
	/**
	 * @var array<string, callable>
	 */
	private array $sanitizers = array();

	/**
	 * @var array<string, callable>
	 */
	private array $transformers = array();

	/**
	 * Register default sanitizers
	 */
	public function __construct() {
		$this->register_defaults();
	}

	/**
	 * Register a sanitizer and transformer
	 *
	 * @param string $name
	 * @param callable $sanitizer fn($value, array $schema, $existing = null)
	 * @param ?callable $transformer fn($value, array $schema, $context = null)
	 *
	 * @return void
	 */
	public function register( string $name, callable $sanitizer, ?callable $transformer = null ): void {
		$this->sanitizers[ $name ] = $sanitizer;
		if ( $transformer ) {
			$this->transformers[ $name ] = $transformer;
		}
	}

	/**
	 * Check if a sanitizer is registered or not
	 *
	 * @param string $name
	 *
	 * @return bool
	 */
	public function has( string $name ): bool {
		return isset( $this->sanitizers[ $name ] );
	}

	/**
	 * Check if a transformer is registered or not
	 *
	 * @param string $name
	 *
	 * @return bool
	 */
	public function has_transformer( string $name ): bool {
		return isset( $this->transformers[ $name ] );
	}

	/**
	 * Sanitize a raw value using a registered sanitizer and field schema.
	 *
	 * @param mixed $value Raw value.
	 * @param array<string, mixed> $schema Field schema definition.
	 * @param mixed $existing_value Existing value.
	 *
	 * @return mixed
	 */
	public function sanitize( $value, array $schema, $existing_value = null ) {
		$sanitizer = $schema['type'] ?? 'string';

		if ( isset( $this->sanitizers[ $sanitizer ] ) ) {
			return call_user_func( $this->sanitizers[ $sanitizer ], $value, $schema, $existing_value );
		}

		return is_string( $value ) ? sanitize_text_field( $value ) : $value;
	}

	/**
	 * Transform a value using a registered transformer and field schema.
	 *
	 * @param mixed $value Raw value.
	 * @param array<string, mixed> $schema Field schema definition.
	 * @param string|null $context Transform context (see CONTEXT_* constants).
	 *
	 * @return mixed
	 */
	public function transform( $value, array $schema, $context = null ) {
		$transformer = $schema['type'] ?? 'string';

		if ( isset( $this->transformers[ $transformer ] ) ) {
			return call_user_func( $this->transformers[ $transformer ], $value, $schema, $context );
		}

		return $value;
	}

	/**
	 * Register default sanitizer
	 *
	 * @return void
	 */
	private function register_defaults() {
		$this->register( 'string', 'sanitize_text_field' );
		$this->register( 'textarea', 'sanitize_textarea_field' );
		$this->register( 'rich', [ Sanitizer::class, 'sanitize_rich_text' ] );
		$this->register(
			'secret',
			[ Sanitizer::class, 'sanitize_secret' ],
			fn( $value, $schema, $context = null ) => Sanitizer::secret_transformer( $value, $context )
		);
		$this->register( 'url', fn( $value, $schema = array() ) => sanitize_url( $value, $schema['protocols'] ?? null ) );
		$this->register( 'email', 'sanitize_email' );
		$this->register( 'key', 'sanitize_key' );
		$this->register( 'slug', fn( $value, $schema = array() ) => sanitize_title( $value, $schema['fallback'] ?? '' ) );
		$this->register( 'boolean', 'rest_sanitize_boolean' );
		$this->register( 'number', [ Sanitizer::class, 'sanitize_number' ] );
		$this->register( 'integer', [ Sanitizer::class, 'sanitize_integer' ] );
		$this->register( 'absint', [ Sanitizer::class, 'absint' ] );
		$this->register( 'enum', static function ( $value, array $schema ) {
			$allowed = is_array( $schema['enum'] ?? null ) ? $schema['enum'] : array();
			if ( in_array( $value, $allowed, true ) ) {
				return $value;
			}

			return $schema['default'] ?? ( $allowed[0] ?? '' );
		} );
	}
}
