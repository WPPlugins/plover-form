<?php

namespace Plover\Form\Flows\Entities;

use Plover\Form\Flows\FlowSanitizer;

/**
 * Parse flow
 *
 * @since 1.0.0
 */
class Flow {

	/**
	 * Current flow version
	 */
	const VERSION = '1.0.0';

	/**
	 * Flow nodes node_id => node_data
	 *
	 * @var array
	 */
	private $node_map;

	/**
	 * Raw flow steps
	 *
	 * @var array
	 */
	private $flow_steps;

	/**
	 * Validate errors
	 *
	 * @var \WP_Error|null|bool
	 */
	private $errors = null;

	/**
	 * Flow attributes
	 *
	 * @var array
	 */
	private $attributes;

	/**
	 * Construct flow instance
	 *
	 * @param array $flow
	 * @param array $metas
	 */
	protected function __construct( $flow, $attributes = array() ) {
		$this->attributes = wp_parse_args( $attributes, array(
			'id'      => null,
			'version' => self::VERSION,
			'title'   => null,
			'async'   => false,
		) );

		$this->flow_steps = $flow;

		// TODO: Handling this dependency injection
		$sanitizer = new FlowSanitizer(
			plover_form( \Plover\Form\Flows\NodeRegistry::class ),
			plover_form( \Plover\Form\Flows\SanitizerRegistry::class ),
		);

		$this->node_map = $sanitizer->flatten( $flow );
	}

	/**
	 * Parse plover_form_flow post and return flow instance
	 *
	 * @param $flow_id
	 *
	 * @return \WP_Error|self
	 */
	public static function from_post( $flow_id ) {
		$post = get_post( $flow_id );
		if ( ! $post || $post->post_type !== PLOVER_FORM_FLOW_POST_TYPE ) {
			return new \WP_Error( 'flow_not_found', __( 'Flow not found.', 'plover-form' ) );
		}

		return self::from_raw( $post->post_content, array(
			'id'    => $post->ID,
			'title' => $post->post_title,
			'async' => get_post_meta( $post->ID, '_pf_async_mode', true ),
		) );
	}

	/**
	 * Construct flow instance from raw content
	 *
	 * @param string|array $raw_content
	 * @param array $attributes
	 *
	 * @return \WP_Error|self
	 */
	public static function from_raw( $raw_content, $attributes = array() ) {
		$raw = $raw_content;

		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );

			if ( JSON_ERROR_NONE !== json_last_error() || empty( $raw ) ) {
				return new \WP_Error( 'invalid_flow_json', __( 'Invalid flow JSON: ', 'plover-form' ) . json_last_error_msg() );
			}
		}

		if ( ! is_array( $raw ) || empty( $raw['flow'] ) || ! is_array( $raw['flow'] ) ) {
			return new \WP_Error( 'invalid_flow_data', __( 'Invalid flow data.', 'plover-form' ) );
		}

		return new self( $raw['flow'], array_merge( array(
			'id'      => $raw['id'] ?? null,
			'title'   => $raw['title'] ?? null,
			'version' => ( $raw['version'] ?? self::VERSION ),
		), $attributes ) );
	}

	/**
	 *  Parse flow snapshot and return flow instance
	 *
	 * @param $snapshot
	 *
	 * @return \WP_Error|self
	 */
	public static function from_snapshot( $snapshot ) {
		return self::from_raw( $snapshot );
	}

	/**
	 * Get flow snapshot to persist
	 *
	 * @return array
	 */
	public function snapshot() {
		return array(
			'version' => self::VERSION,
			'id'      => $this->id(),
			'title'   => $this->title(),
			'flow'    => $this->flow_steps,
			'async'   => $this->is_async(),
		);
	}

	/**
	 * Validate flow and return errors
	 *
	 * @return \WP_Error|bool
	 */
	public function validate() {
		// Already validated
		if ( $this->errors !== null ) {
			return $this->errors;
		}

		$this->errors = true;

		if ( empty( $this->flow_steps ) ) {
			$this->add_error( 'invalid_flow', __( 'Flow is empty or invalid.', 'plover-form' ) );

			return $this->errors;
		}

		// 1. Checking for the start node,
		// we require that there be exactly one start node and don't have any incoming nodes.
		if ( 'start' !== ( $this->flow_steps[ array_key_first( $this->flow_steps ) ]['type'] ?? '' ) ) {
			$this->add_error( 'missing_start', __( 'Flow must include a “start” node as starting.', 'plover-form' ) );
		}
		$starts = $this->get_nodes_by_type( 'start' );
		if ( count( $starts ) > 1 ) {
			$this->add_error( 'multiple_start', __( 'Flow can\'t have multiple “start” nodes.', 'plover-form' ) );
		}

		// 2. Checking for the end node,
		// we require that there be exactly one end node and don't have any outgoing nodes.
		if ( 'end' !== ( $this->flow_steps[ array_key_last( $this->flow_steps ) ]['type'] ?? '' ) ) {
			$this->add_error( 'missing_end', __( 'Flow must include a “end” node as ending.', 'plover-form' ) );
		}
		$ends = $this->get_nodes_by_type( 'end' );
		if ( count( $ends ) > 1 ) {
			$this->add_error( 'multiple_end', __( 'Flow can\'t have multiple “end” nodes.', 'plover-form' ) );
		}

		return $this->errors;
	}

	/**
	 * Get flow version
	 *
	 * @return string
	 */
	public function version() {
		return $this->attributes['version'] ?? self::VERSION;
	}

	/**
	 * Get flow ID
	 *
	 * @return mixed|null
	 */
	public function id() {
		return $this->attributes['id'] ?? null;
	}

	/**
	 * Get flow title
	 *
	 * @return mixed|null
	 */
	public function title() {
		return $this->attributes['title'] ?? null;
	}

	/**
	 * @return bool
	 */
	public function is_async() {
		return (bool) ( $this->attributes['async'] ?? false );
	}

	/**
	 * Get flow steps
	 *
	 * @return array
	 */
	public function steps() {
		return $this->flow_steps;
	}

	/**
	 * @param string $type
	 *
	 * @return array
	 */
	public function get_nodes_by_type( $type ) {
		return array_values( array_filter(
			$this->node_map,
			fn( $n ) => $n['type'] === $type
		) );
	}

	/**
	 * Get a flow node
	 *
	 * @param $node_id
	 *
	 * @return array|null
	 */
	public function get_node( $node_id ) {
		return $this->node_map[ $node_id ] ?? null;
	}

	/**
	 * Add errors
	 *
	 * @param $code
	 * @param $message
	 *
	 * @return void
	 */
	private function add_error( $code, $message, $data = '' ) {
		if ( is_wp_error( $this->errors ) ) {
			$this->errors->add( $code, $message, $data );
		} else {
			$this->errors = new \WP_Error( $code, $message, $data );
		}
	}
}