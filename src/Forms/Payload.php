<?php

namespace Plover\Form\Forms;

/**
 * Block/Shortcode context detector and payload creator
 *
 * @since 1.0.0
 */
class Payload {

	/**
	 * Unknown context
	 *
	 * @var string
	 */
	const UNKNOWN = array(
		'type' => 'unknown',
		'id'   => 0,
	);

	/**
	 * Context instance
	 *
	 * @var Payload
	 */
	private static $_instance = null;

	/**
	 * The Widget ID of the widget currently being processed.  Used to build the unique plover-form ID for forms embedded in widgets.
	 *
	 * @var string
	 */
	private $current_widget_id;

	/**
	 * The Sidebar ID of the sidebar currently being processed.  Used to build the unique plover-form ID for forms embedded in sidebars.
	 *
	 * @var string
	 */
	private $current_sidebar_id;

	/**
	 * Track current template part/reusable blocks in FSE theme
	 *
	 * @var string
	 */
	private $block_stack = array();

	/**
	 * The context count for the forms, indexed by context.
	 * This is used to keep track of how many forms are in a specific context.
	 *
	 * @var array
	 */
	private $forms_context = array();

	/**
	 * Singleton classes, used to detect the context of the current block/shortcode execution.
	 * Use Context::init() to get the context instance,
	 * Use $instance->detect() to get current context.
	 * Priority: Widget -> Template Part -> Post/Page -> Template
	 */
	private function __construct() {
		// add_filter( 'template_include', array( $this, '_track_block_template' ) );
		add_action( 'render_block_data', array( $this, '_track_block_template_part' ), 1, 2 );
		add_action( 'render_block', array( $this, '_pop_block_template_part' ), PHP_INT_MAX, 2 );
		// While generating the output of a text widget with a plover-form shortcode, we need to know its widget ID.
		add_action( 'dynamic_sidebar', array( $this, '_track_current_widget' ) );
		add_action( 'dynamic_sidebar_before', array( $this, '_track_current_widget_before' ) );
		add_action( 'dynamic_sidebar_after', array( $this, '_track_current_widget_after' ) );
	}

	/**
	 * Get context class instance
	 *
	 * @return Payload
	 */
	public static function init() {
		if ( self::$_instance === null ) {
			self::$_instance = new self();
		}

		return self::$_instance;
	}

	/**
	 * Encrypted context information for hash signature verification
	 *
	 * @return false|string
	 */
	public static function encrypt( $data = array(), $salt = null ) {
		$context = self::context();

		$source_payload = wp_json_encode( array( 'context' => $context, 'data' => $data ) );
		if ( $salt === null ) {
			$salt = wp_salt( 'nonce' );
		}

		$signature = hash_hmac( 'sha256', $source_payload, $salt );

		return base64_encode( wp_json_encode( array(
			'data'      => $data,
			'context'   => $context,
			'signature' => $signature,
		) ) );
	}

	/**
	 * Verify and decrypt encrypted context information
	 *
	 * @param $payload
	 * @param $salt
	 *
	 * @return false|mixed
	 */
	public static function decrypt( $payload, $salt = null ) {
		$raw   = base64_decode( $payload );
		$input = json_decode( $raw, true );

		if ( ! $input || empty( $input['context'] ) || empty( $input['signature'] ) ) {
			return false; // Invalid format
		}

		$data      = $input['data'];
		$context   = $input['context'];
		$signature = $input['signature'];

		// Generate signature in the same way
		if ( $salt === null ) {
			$salt = wp_salt( 'nonce' );
		}
		$payload       = wp_json_encode( array( 'context' => $context, 'data' => $data ) );
		$expected_sign = hash_hmac( 'sha256', $payload, $salt );

		if ( ! hash_equals( $expected_sign, $signature ) ) {
			return false; // Invalid hash
		}

		return array( 'context' => $context, 'data' => $data ); // Return reliable context information
	}

	/**
	 * Get current context data
	 *
	 * Available context type: template-part, block, widget, term, user, block-template, post_type
	 *
	 * @return string|array unknown-context | {'type': 'context-type', 'id': 'context-id'}
	 */
	public static function context() {
		return self::init()->detect();
	}

	/**
	 * Generate unique form id
	 *
	 * @param $post
	 * @param $page_number
	 *
	 * @return string
	 */
	public static function compute_form_id( $post = null, $page_number = 1 ) {
		$instance      = self::init();
		$context_id    = $instance->get_context_id( $post );
		$id_part       = array( $context_id );
		$context_count = $instance->get_increment_context_count( $context_id );

		if ( $context_count > 0 ) {
			$id_part[] = $context_count;
		}

		$page_num = max( 1, intval( $page_number ) );
		if ( $page_num > 1 ) {
			$id_part[] = $page_num;
		}

		return implode( '-', $id_part );
	}

	/**
	 * Detect current context data
	 *
	 * Available context type: template-part, block, widget, term, user, block-template, post_type
	 *
	 * @return string|array unknown-context | {'type': 'context-type', 'id': 'context-id'}
	 */
	private function detect() {
		// Template part/reusable block context
		if ( ! empty( $this->block_stack ) ) {
			return end( $this->block_stack );
		}

		// We are inside a widget
		if ( ! empty( $this->current_widget_id ) && ! empty( $this->current_sidebar_id ) ) {
			return array(
				'type' => 'widget',
				'id'   => $this->current_widget_id . '-' . $this->current_sidebar_id,
			);
		}

		// Fallback to queried object
		return $this->get_queried_context();
	}

	/**
	 * Get current context id
	 *
	 * @param null|\WP_Post $post
	 * @param string $fallback
	 */
	private function get_context_id( $post = null, $fallback = 'plover-form' ) {
		$context = $this->detect();

		if ( $context['type'] !== 'unknown' ) {
			return $context['type'] . '-' . $context['id'];
		}

		if ( $post instanceof \WP_Post ) {
			return (string) $post->ID;
		}

		return $fallback;
	}

	/**
	 * Get the count of form context and increment current count.
	 *
	 * @param string $context The context id for which to get the count of forms.
	 *
	 * @return int The count of context.
	 */
	private function get_increment_context_count( $context ) {
		if ( ! isset( $this->forms_context[ $context ] ) ) {
			$this->forms_context[ $context ] = 1;

			return 0;
		}

		return $this->forms_context[ $context ] ++;
	}

	/**
	 * Fallback context detect
	 *
	 * @return array|string
	 */
	private function get_queried_context() {
		$obj = get_queried_object();

		if ( $obj instanceof \WP_Post ) {
			return [
				'type' => $obj->post_type,
				'id'   => $obj->ID,
			];
		} elseif ( $obj instanceof \WP_Term ) {
			return [
				'type' => 'term',
				'id'   => $obj->term_id,
			];
		} elseif ( $obj instanceof \WP_User ) {
			return [
				'type' => 'user',
				'id'   => $obj->ID,
			];
		}

		/** $_wp_current_template_id is a WordPress core global variable used to cache the current template ID. */
		global $_wp_current_template_id;
		if ( ! empty( $_wp_current_template_id ) && is_string( $_wp_current_template_id ) ) {
			$parts = explode( '//', $_wp_current_template_id, 2 );

			if ( count( $parts ) === 2 ) {
				$template = get_block_template( $_wp_current_template_id, 'wp_template' );
				if ( $template && ! empty( $template->wp_id ) ) {
					return [
						'type' => 'block-template',
						'id'   => $template->wp_id,
						'data' => [ 'slug' => $template->slug ],
					];
				}
			}
		}

		// Unknown context
		return self::UNKNOWN;
	}

	public function _track_block_template_part( $parsed_block ) {

		if ( ! isset( $parsed_block['blockName'] ) || empty( $parsed_block['blockName'] ) ) {
			return $parsed_block;
		}

		$context = null;

		switch ( $parsed_block['blockName'] ) {
			// Template part
			case 'core/template-part':
			{
				$context = $this->get_template_part_context( $parsed_block['attrs'] ?? [] );
				break;
			}
			// Reusable block
			case 'core/block':
			{
				$context = $this->get_reusable_block_context( $parsed_block['attrs'] ?? [] );
				break;
			}
		}

		if ( $context !== null ) {
			$this->block_stack[] = $context;
		}


		return $parsed_block;
	}

	/**
	 * Pop the context after the block has finished rendering.
	 *
	 * @param string $block_content
	 * @param array $block
	 */
	public function _pop_block_template_part( $block_content, $block ) {

		if ( ! isset( $block['blockName'] ) || empty( $block['blockName'] ) ) {
			return $block_content;
		}

		$allowed = [ 'core/template-part', 'core/block' ];
		if ( in_array( $block['blockName'], $allowed, true ) && ! empty( $this->block_stack ) ) {
			$top           = end( $this->block_stack );
			$expected_type = str_replace( 'core/', '', $block['blockName'] );

			// Pop only if the type at the top of the stack matches the current block (to prevent exceptions).
			if ( isset( $top['type'] ) && $top['type'] === $expected_type ) {
				array_pop( $this->block_stack );
			}
		}

		return $block_content;
	}

	/**
	 * Get template part context information from block attributes
	 *
	 * @param array $attrs
	 *
	 * @return array
	 */
	private function get_template_part_context( $attrs ) {
		$slug  = $attrs['slug'] ?? '';
		$theme = $attrs['theme'] ?? get_stylesheet();

		$id = 0;
		if ( $slug ) {
			// Try to get template-part id
			$template = get_block_template( $theme . '//' . $slug, 'wp_template_part' );
			if ( $template && ! empty( $template->wp_id ) ) {
				$id = $template->wp_id;
			}
		}

		return array(
			'type' => 'template-part',
			'id'   => $id,
		);
	}

	/**
	 * Get reusable block context information form block attributes
	 *
	 * @param mixed $attrs
	 *
	 * @return array|string
	 */
	private function get_reusable_block_context( $attrs ) {
		$ref = $attrs['ref'] ?? 0;

		if ( ! $ref ) {
			// Something wrong.
			return self::UNKNOWN;
		}

		return array(
			'type' => 'block',
			'id'   => $ref,
		);
	}

	public function _track_current_widget( $widget ) {
		$this->current_widget_id = $widget['id'] ?? '';
	}

	public function _track_current_widget_before( $index ) {
		$this->current_sidebar_id = $index;
	}

	public function _track_current_widget_after() {
		$this->current_sidebar_id = '';
		$this->current_widget_id  = '';
	}
}
