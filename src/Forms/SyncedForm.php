<?php

namespace Plover\Form\Forms;

/**
 * Render synced form post and get form instance
 *
 * @since 1.0.0
 */
class SyncedForm {

	/**
	 * @var int
	 */
	private $ref_id;

	/**
	 * Override attributes from the outer reference block.
	 *
	 * These attributes (e.g. instance `id`, `ref`) are merged
	 * into every inner Form instance created while rendering this synced form,
	 * so that the inner form definition inherits the reference block's state.
	 *
	 * @var array
	 */
	private $override_attributes = array();

	/**
	 * Seen reference IDs for the contact form.
	 *
	 * @var array
	 */
	private static $seen_ref = array();

	/**
	 * Create a synced form instance.
	 *
	 * @param int $ref_id The plover_form post ID.
	 * @param array $override_attributes Attributes from the outer reference block.
	 */
	public function __construct( $ref_id, $override_attributes = array() ) {
		$this->ref_id              = absint( $ref_id );
		$this->override_attributes = is_array( $override_attributes ) ? $override_attributes : array();
	}

	/**
	 * Get form instance from plover_form post.
	 *
	 * Saves and restores FormFactory state around the render, so nested
	 * synced forms or subsequent renders are not polluted.
	 *
	 * @param array $override_attributes Extra override attributes (take precedence).
	 *
	 * @return Form|null
	 */
	public function get_form( $override_attributes = array() ) {
		$factory = FormFactory::init();

		$prev_ref      = $factory->get_ref_id();
		$prev_override = $factory->get_override_attributes();
		$prev_last     = $factory->last();

		$attrs = array_merge(
			$this->override_attributes,
			is_array( $override_attributes ) ? $override_attributes : array()
		);

		$factory->set_ref_id( $this->ref_id );
		$factory->set_override_attributes( $attrs );

		try {
			$this->render_internal();

			$form = $factory->last();
		} finally {
			$factory->set_ref_id( $prev_ref );
			$factory->set_override_attributes( $prev_override );
			$factory->set_last_form( $prev_last );
		}

		return $form;
	}

	/**
	 * Render plover_form post content.
	 *
	 * Saves and restores FormFactory state around the render, so that inner
	 * form blocks created by `provides_dynamic_context` can inherit the outer
	 * reference block's attributes (including the instance `id`).
	 *
	 * @return string|false Rendered content, or false when this is not a synced form.
	 */
	public function render() {
		$factory = FormFactory::init();

		$prev_ref      = $factory->get_ref_id();
		$prev_override = $factory->get_override_attributes();

		$factory->set_ref_id( $this->ref_id );
		$factory->set_override_attributes( $this->override_attributes );

		try {
			return $this->render_internal();
		} finally {
			$factory->set_ref_id( $prev_ref );
			$factory->set_override_attributes( $prev_override );
		}
	}

	/**
	 * Render the actual form content. Assumes factory state has already been set.
	 *
	 * @return string|false
	 */
	private function render_internal() {
		if ( $this->ref_id <= 0 ) {
			return false;
		}

		// Circular reference prevention.
		if ( $this->has_seen( $this->ref_id ) ) {
			return '';
		}

		// Load the plover_form post.
		$synced_form = get_post( $this->ref_id );

		// Validate post and post type.
		if ( ! $synced_form || PLOVER_FORM_POST_TYPE !== $synced_form->post_type ) {
			return '';
		}

		$status = $synced_form->post_status;

		// Trashed forms are always hidden.
		if ( 'trash' === $status ) {
			return '';
		}

		// Mark as seen for circular reference prevention.
		self::$seen_ref[ $this->ref_id ] = true;

		try {
			// Published forms render normally for everyone.
			if ( 'publish' === $status ) {
				return do_blocks( $synced_form->post_content );
			}

			// For non-published statuses (draft, pending, future, private),
			// only show preview to users who can edit the form.
			if ( ! current_user_can( 'edit_post', $this->ref_id ) ) {
				return '';
			}

			// Render the form with a status notice for editors.
			$notice  = $this->render_frontend_status_notice( $synced_form );
			$content = do_blocks( $synced_form->post_content );

			return $notice . $content;
		} finally {
			unset( self::$seen_ref[ $this->ref_id ] );
		}
	}

	/**
	 * Render a frontend status notice for non-published forms.
	 *
	 * @param $synced_form
	 *
	 * @return string
	 */
	private function render_frontend_status_notice( $synced_form ) {
		$status = $synced_form->post_status;

		if ( 'publish' === $status || 'private' === $status ) {
			return '';
		}

		$status_config = array(
			'draft'   => array(
				'type'    => 'warning',
				'message' => __( 'This form is a draft and is only visible to you. Publish it to make it visible to site visitors.', 'plover-form' ),
			),
			'pending' => array(
				'type'    => 'warning',
				'message' => __( 'This form is pending review and is only visible to you. It will be visible to site visitors once approved and published.', 'plover-form' ),
			),
			'future'  => array(
				'type'    => 'info',
				'message' => sprintf(
				/* translators: %s: scheduled publish date */
					__( 'This form is scheduled for %s and is only visible to you until then.', 'plover-form' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), get_post_time( 'U', true, $synced_form ) )
				),
			),
		);

		if ( ! isset( $status_config[ $status ] ) ) {
			return '';
		}

		$config     = $status_config[ $status ];
		$type_class = 'info' === $config['type'] ? 'plover-form-status-notice--info' : 'plover-form-status-notice--warning';
		$edit_url   = get_edit_post_link( $synced_form->ID, 'raw' );
		$edit_link  = $edit_url ? sprintf(
			' <a href="%s" class="plover-form-status-notice__edit-link">%s</a>',
			esc_url( $edit_url ),
			esc_html__( 'Edit form', 'plover-form' )
		) : '';

		return sprintf(
			'<div class="plover-form-status-notice %s"><p>%s%s</p></div>',
			esc_attr( $type_class ),
			esc_html( $config['message'] ),
			$edit_link
		);
	}

	/**
	 * Check if the reference ID has been seen for the contact form.
	 *
	 * @param int $ref_id The reference ID.
	 *
	 * @return bool True if the reference ID has been seen, false otherwise.
	 */
	private function has_seen( $ref_id ) {
		return isset( self::$seen_ref[ $ref_id ] ) && self::$seen_ref[ $ref_id ];
	}
}