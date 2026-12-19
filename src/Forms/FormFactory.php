<?php

namespace Plover\Form\Forms;

/**
 * Factory to create a Form instance
 *
 * @since 1.0.0
 */
class FormFactory {

	/**
	 * Last form instance
	 *
	 * @var Form|null
	 */
	private $last_form = null;

	/**
	 * Override attributes
	 *
	 * @var array
	 */
	private $override_attributes = array();

	/**
	 * Current plover_form post id
	 *
	 * @var null|int
	 */
	private $ref_id = null;

	/**
	 * FormFactory instance
	 *
	 * @var null|FormFactory
	 */
	private static $instance = null;

	/**
	 * Private construct for singleton mode
	 */
	private function __construct() {
		//
	}

	/**
	 * Create or get FormFactory instance
	 *
	 * @return FormFactory
	 */
	public static function init() {
		if ( self::$instance == null ) {
			self::$instance = new FormFactory();
		}

		return self::$instance;
	}

	/**
	 * Create a form instance based on the parsed_block. post, page will be used to generate form_id
	 *
	 * @param $parsed_block
	 * @param $post
	 * @param $page
	 *
	 * @return Form
	 */
	public static function create( $parsed_block, $post = null, $page = null ) {
		return self::init()->create_form( $parsed_block, $post, $page );
	}

	/**
	 * @param $ref_id
	 * @param $override_attributes
	 *
	 * @return $this
	 */
	public function reset( $ref_id = null, $override_attributes = array() ) {
		// Reset the current plover_form's `ref_id`,
		$this->set_ref_id( $ref_id );

		// When creating a Form instance from a submission,
		// we need to use certain attributes of the submission to create the form,
		// such as the Form ID
		$this->set_override_attributes( $override_attributes );

		// Reset last form reference
		$this->last_form = null;

		return $this;
	}

	/**
	 * Get the current plover_form's `ref_id`.
	 *
	 * @return null|int
	 */
	public function get_ref_id() {
		return $this->ref_id;
	}

	/**
	 * Track the current plover_form's `ref_id`,
	 * which can be used as a reference when creating a form instance.
	 *
	 * @param $ref_id
	 *
	 * @return $this
	 */
	public function set_ref_id( $ref_id ) {
		$this->ref_id = $ref_id;

		return $this;
	}

	/**
	 * Get current override attributes.
	 *
	 * @return array
	 */
	public function get_override_attributes() {
		return $this->override_attributes;
	}

	/**
	 * Set current override attributes.
	 *
	 * These attributes are merged on top of each parsed block's attributes
	 * when a Form instance is created, so that outer reference block attributes
	 * (e.g. instance `id`) can flow into the inner form definition.
	 *
	 * @param array $override_attributes
	 *
	 * @return $this
	 */
	public function set_override_attributes( $override_attributes ) {
		$this->override_attributes = is_array( $override_attributes ) ? $override_attributes : array();

		return $this;
	}

	/**
	 * Last form instance
	 *
	 * @return Form|null
	 */
	public function last() {
		return $this->last_form;
	}

	/**
	 * Explicitly set the last form instance.
	 *
	 * Used by SyncedForm to save/restore factory state around a render,
	 * without wiping `last_form` like `reset()` does.
	 *
	 * @param Form|null $form
	 *
	 * @return $this
	 */
	public function set_last_form( $form ) {
		$this->last_form = $form;

		return $this;
	}

	/**
	 * Create a form instance based on the parsed_block. post, page will be used to generate form_id
	 *
	 * @param $parsed_block
	 * @param $post
	 * @param $page
	 *
	 * @return Form
	 */
	private function create_form( $parsed_block, $post, $page ) {
		$attributes = array_merge(
			$parsed_block['attrs'] ?? array(),
			$this->override_attributes
		);

		// Set ref id
		if ( ! isset( $attributes['ref'] ) || ! $attributes['ref'] ) {
			$attributes['ref'] = $this->ref_id;
		}

		// Generate form id
		$form_id = $attributes['id'] ?? null;
		if ( ! $form_id ) {
			$page_number      = is_numeric( $page ) ? intval( $page ) : 1;
			$form_id          = Payload::compute_form_id( $post, $page_number );
			$attributes['id'] = $form_id;
		}

		// Get form steps
		if ( ! isset( $attributes['steps'] ) ) {
			$attributes['steps'] = $this->get_form_steps( $parsed_block );
		}

		$form = new Form( $attributes );

		$this->last_form = $form;

		return $form;
	}

	/**
	 * Get form steps block
	 *
	 * @param $parsed_block
	 *
	 * @return array
	 */
	private function get_form_steps( $parsed_block ) {
		$inner_blocks = $parsed_block['innerBlocks'] ?? [];
		if ( empty( $inner_blocks ) ) {
			return array();
		}

		$steps_block = $this->find_block_recursively( $inner_blocks, 'plover-form/steps' );
		if ( $steps_block ) {
			return $steps_block['innerBlocks'] ?? array();
		}

		return array();
	}

	/**
	 * @param $blocks
	 * @param $block_name
	 *
	 * @return null
	 */
	private function find_block_recursively( $blocks, $block_name ) {
		foreach ( $blocks as $block ) {
			if ( $block['blockName'] === $block_name ) {
				return $block;
			}

			$found_inner = $this->find_block_recursively( $block['innerBlocks'] ?? [], $block_name );
			if ( $found_inner ) {
				return $found_inner;
			}
		}

		return null;
	}
}