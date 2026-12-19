<?php

namespace Plover\Form\Flows;

/**
 * Sanitizes and normalizes a workflow definition tree.
 *
 * @since 1.0.0
 */
final class FlowSanitizer {

	/** @var NodeRegistry */
	private $nodes;

	/** @var SanitizerRegistry */
	private $sanitizers;

	/** @var array[] Default empty flow */
	const EMPTY_FLOW_TEMPLATE = [
		[ 'id' => 'start', 'type' => 'start', 'data' => [] ],
		[ 'id' => 'end', 'type' => 'end', 'data' => [] ],
	];

	/** @var string Current flow version */
	const FLOW_VERSION = '1.0.0';

	/** @var string Run mode */
	private const MODE_SANITIZE = 'sanitize';
	private const MODE_TRANSFORM = 'transform';

	/**
	 * Create flow sanitizer
	 *
	 * @param NodeRegistry $nodes
	 * @param SanitizerRegistry $sanitizers
	 */
	public function __construct( NodeRegistry $nodes, SanitizerRegistry $sanitizers ) {
		$this->nodes      = $nodes;
		$this->sanitizers = $sanitizers;

		$this->sanitizers->register(
			'branches',
			fn( $value, $schema, $existing ) => $this->process_branches(
				$value, $schema, $existing, self::MODE_SANITIZE
			),
			fn( $value, $schema, $context = null ) => $this->process_branches(
				$value, $schema, null, self::MODE_TRANSFORM, $context
			)
		);

		$this->sanitizers->register(
			'conditions', fn( $value, $schema, $existing ) => $this->sanitize_conditions( $value, $schema )
		);
	}

	/**
	 * Transform flow steps before output.
	 *
	 * @param string|array $payload Raw flow payload.
	 * @param string|null $context Transform context (`edit` by default,
	 *                               use CONTEXT_EXECUTION when running a flow).
	 *
	 * @return array
	 */
	public function transform( $payload, $context = null ) {
		return $this->process_payload( $payload, self::MODE_TRANSFORM, null, $context );
	}

	/**
	 * Sanitize top-level flow payload.
	 *
	 * @param string|array $payload Raw decoded JSON or JSON string payload
	 * @param null|string|array $existing Existing flow decoded JSON or JSON string payload
	 *
	 * @return array
	 */
	public function sanitize( $payload, $existing = null ) {
		return $this->process_payload( $payload, self::MODE_SANITIZE, $existing );
	}

	/**
	 * Flatten a flow into `[ node_id => node ]` (recursively into branches).
	 *
	 * Accepts a full payload (`['flow' => [...]]`) or a bare steps array.
	 *
	 * @param string|array $flow
	 * @param mixed $context
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function flatten( $flow, $context = false ): array {
		$flow = $this->decode_payload( $flow );
		if ( empty( $flow ) ) {
			return array();
		}

		$steps = isset( $flow['flow'] ) && is_array( $flow['flow'] ) ? $flow['flow'] : $flow;
		if ( false !== $context ) {
			$steps = $this->process_steps( $steps, self::MODE_TRANSFORM, array(), $context );
		}

		$index = array();
		$this->flatten_steps( $steps, $index );

		return $index;
	}

	/**
	 * Recursive worker for flatten().
	 *
	 * @param array<int, mixed> $steps
	 * @param array<string, array<string, mixed>> $index
	 *
	 * @return void
	 */
	private function flatten_steps( array $steps, array &$index ): void {
		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) ) {
				continue;
			}

			$id = (string) ( $step['id'] ?? '' );
			if ( '' === $id ) {
				continue;
			}

			$type = sanitize_key( (string) ( $step['type'] ?? '' ) );
			if ( '' === $type || ! $this->nodes->has( $type ) ) {
				continue;
			}

			$index[ $id ] = $step;

			$schema = $this->nodes->schema( $type );
			if ( ! is_array( $schema ) ) {
				continue;
			}

			$data = is_array( $step['data'] ?? null ) ? $step['data'] : array();
			foreach ( ( $schema['attributes'] ?? array() ) as $attr_name => $attr_schema ) {
				if ( ( $attr_schema['type'] ?? '' ) !== 'branches' ) {
					continue;
				}

				$branches = $data[ $attr_name ] ?? null;
				if ( ! is_array( $branches ) ) {
					continue;
				}

				foreach ( $branches as $branch ) {
					if ( ! is_array( $branch ) || ! is_array( $branch['steps'] ?? null ) ) {
						continue;
					}
					$this->flatten_steps( $branch['steps'], $index );
				}
			}
		}
	}

	/**
	 * Shared pipeline for both sanitize and transform modes.
	 *
	 * @param string|array $payload
	 * @param string $mode
	 * @param null|string|array $existing
	 * @param string|null $context
	 *
	 * @return array
	 */
	private function process_payload( $payload, string $mode, $existing = null, $context = null ): array {
		$payload = $this->decode_payload( $payload );

		$existing_index = array();
		if ( self::MODE_SANITIZE === $mode ) {
			$existing = $this->decode_payload( $existing );
			if ( isset( $existing['flow'] ) && is_array( $existing['flow'] ) ) {
				$existing_index = $this->steps_by_id( $existing['flow'] );
			}
		}

		$version = isset( $payload['version'] ) ? sanitize_text_field( (string) $payload['version'] ) : self::FLOW_VERSION;
		$steps   = is_array( $payload['flow'] ?? null ) ? $payload['flow'] : array();
		$result  = $this->process_steps( $steps, $mode, $existing_index, $context );

		return array(
			'version' => $version,
			'flow'    => $this->is_valid_flow( $result ) ? $result : self::EMPTY_FLOW_TEMPLATE,
		);
	}

	/**
	 * Process flow steps in either sanitize or transform mode.
	 *
	 * @param array<int, mixed> $steps
	 * @param string $mode
	 * @param array<string, array<string, mixed>> $existing_index
	 * @param string|null $context
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function process_steps( array $steps, string $mode, array $existing_index = array(), $context = null ): array {
		$is_sanitize = self::MODE_SANITIZE === $mode;
		$result      = array();

		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) ) {
				continue;
			}

			$type = sanitize_key( (string) ( $step['type'] ?? '' ) );
			if ( '' === $type || ! $this->nodes->has( $type ) ) {
				continue;
			}

			$raw_id = sanitize_text_field( (string) ( $step['id'] ?? '' ) );
			if ( '' === $raw_id ) {
				if ( ! $is_sanitize ) {
					continue;
				}
				// Only generate node id when saving
				$raw_id = 'node-' . $type . '-' . wp_generate_uuid4();
			}

			$raw_data      = is_array( $step['data'] ?? null ) ? $step['data'] : array();
			$existing_data = $existing_index[ $raw_id ] ?? array();
			$data          = $this->process_node_data(
				$raw_data,
				$existing_data,
				$this->nodes->schema( $type ),
				$mode,
				$context
			);

			$result[] = array(
				'id'   => $raw_id,
				'type' => $type,
				'data' => $data,
			);
		}

		return $result;
	}

	/**
	 * Process node `data` attributes against schema in sanitize or transform mode.
	 *
	 * @param array<string, mixed> $raw_data
	 * @param array<string, mixed> $existing_data
	 * @param mixed $schema
	 * @param string $mode
	 * @param string|null $context
	 *
	 * @return array<string, mixed>
	 */
	private function process_node_data( array $raw_data, array $existing_data, $schema, string $mode, $context = null ): array {
		if ( ! is_array( $schema ) ) {
			return array();
		}

		$is_sanitize = self::MODE_SANITIZE === $mode;
		$clean_data  = array();

		foreach ( ( $schema['attributes'] ?? [] ) as $attr_name => $attr_schema ) {
			$attr_schema = is_array( $attr_schema ) ? $attr_schema : array();
			$has_value   = array_key_exists( $attr_name, $raw_data );
			$value       = $has_value ? $raw_data[ $attr_name ] : ( $attr_schema['default'] ?? null );

			if ( $is_sanitize ) {
				$existing_value           = $existing_data[ $attr_name ] ?? null;
				$clean_data[ $attr_name ] = $this->sanitizers->sanitize( $value, $attr_schema, $existing_value );
			} else {
				$clean_data[ $attr_name ] = $this->sanitizers->transform( $value, $attr_schema, $context );
			}
		}

		return $clean_data;
	}

	/**
	 * Decode flow payload
	 *
	 * @param $payload
	 *
	 * @return array
	 */
	private function decode_payload( $payload ) {
		if ( is_string( $payload ) ) {
			$payload = json_decode( $payload, true );
		}

		return is_array( $payload ) ? $payload : array();
	}

	/**
	 * Recursively index existing node `data` by node `id`.
	 *
	 * @param array<int, mixed> $steps
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function steps_by_id( array $steps ): array {
		$index = array();
		foreach ( $this->flatten( $steps ) as $id => $node ) {
			$index[ $id ] = is_array( $node['data'] ?? null ) ? $node['data'] : array();
		}

		return $index;
	}

	/**
	 * Check if flow data is valid
	 *
	 * @param array $flow
	 *
	 * @return bool
	 */
	private function is_valid_flow( array $flow ): bool {
		return ! empty( $flow )
		       && ( $flow[ array_key_first( $flow ) ]['type'] ?? null ) === 'start'
		       && ( $flow[ array_key_last( $flow ) ]['type'] ?? null ) === 'end';
	}

	/**
	 * Process condition branches in either sanitize or transform mode.
	 *
	 * @param mixed $value
	 * @param mixed $schema
	 * @param mixed $existing
	 * @param string $mode
	 * @param string|null $context
	 *
	 * @return array
	 */
	private function process_branches( $value, $schema, $existing, string $mode, $context = null ): array {
		$is_sanitize = self::MODE_SANITIZE === $mode;

		if ( ! is_array( $value ) ) {
			return is_array( $schema ) ? ( $schema['default'] ?? array() ) : array();
		}

		$existing_index = array();
		if ( $is_sanitize && is_array( $existing ) ) {
			foreach ( $existing as $branch ) {
				if ( is_array( $branch ) && is_array( $branch['steps'] ?? null ) ) {
					$existing_index += $this->steps_by_id( $branch['steps'] );
				}
			}
		}

		$clean_branches = array();
		foreach ( $value as $branch ) {
			if ( ! is_array( $branch ) ) {
				continue;
			}

			$id = sanitize_key( (string) ( $branch['id'] ?? '' ) );
			if ( '' === $id ) {
				if ( ! $is_sanitize ) {
					continue;
				}
				// Only generate branch id when saving
				$id = 'branch-' . wp_generate_uuid4();
			}

			$clean_branch = array(
				'id'    => $id,
				'label' => sanitize_text_field( (string) ( $branch['label'] ?? '' ) ),
				'steps' => $this->process_steps(
					is_array( $branch['steps'] ?? null ) ? $branch['steps'] : array(),
					$mode,
					$existing_index,
					$context
				),
			);

			if ( isset( $branch['conditions'] ) && is_array( $branch['conditions'] ) ) {
				$clean_branch['conditions'] = $this->sanitize_conditions( $branch['conditions'] );
			}

			$clean_branches[] = $clean_branch;
		}

		return $clean_branches;
	}

	/**
	 * Recursively sanitize react-querybuilder style condition groups/rules.
	 *
	 * @param array $group condition group
	 * @param array $schema
	 *
	 * @return array
	 */
	private function sanitize_conditions( $group, $schema = array() ): array {
		if ( ! is_array( $group ) ) {
			return $schema['default'] ?? array();
		}

		$combinator = in_array( $group['combinator'] ?? 'and', array( 'and', 'or' ), true )
			? $group['combinator']
			: 'and';

		$rules = array();
		if ( is_array( $group['rules'] ?? null ) ) {
			foreach ( $group['rules'] as $rule ) {
				if ( ! is_array( $rule ) ) {
					continue;
				}
				if ( isset( $rule['rules'] ) && is_array( $rule['rules'] ) ) {
					$rules[] = $this->sanitize_conditions( $rule );
				} else {
					$rules[] = array(
						'id'          => sanitize_text_field( (string) ( $rule['id'] ?? '' ) ),
						'field'       => sanitize_text_field( (string) ( $rule['field'] ?? '' ) ),
						'operator'    => sanitize_key( (string) ( $rule['operator'] ?? '' ) ),
						'valueSource' => sanitize_key( (string) ( $rule['valueSource'] ?? 'value' ) ),
						'value'       => is_scalar( $rule['value'] ?? '' )
							? sanitize_text_field( (string) ( $rule['value'] ?? '' ) )
							: '',
					);
				}
			}
		}

		return array(
			'id'         => sanitize_text_field( (string) ( $group['id'] ?? '' ) ),
			'combinator' => $combinator,
			'rules'      => $rules,
		);
	}
}