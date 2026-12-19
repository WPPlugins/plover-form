<?php

namespace Plover\Form\Forms;

use Plover\Form\Fields\Contracts\Field;

/**
 * @since 1.0.0
 */
class Form {

	/**
	 * Block attributes
	 *
	 * @var array
	 */
	private $attributes = array();

	/**
	 * All field in current form
	 *
	 * @var array
	 */
	private $fields = array();

	/**
	 * Form data
	 *
	 * @var array
	 */
	private $form_data = array();

	/**
	 * Construct a form instance from attributes and content
	 *
	 * @param array $attributes
	 */
	public function __construct( $attributes ) {
		$this->attributes = $attributes;
	}

	/**
	 * @param $data
	 *
	 * @return void
	 */
	public function set_data( array $data ) {
		$this->form_data = $data;
	}

	/**
	 * @param $key
	 *
	 * @return array|mixed|null
	 */
	public function get_data( $key = null ) {
		if ( null === $key ) {
			return $this->form_data;
		}

		return $this->form_data[ $key ] ?? null;
	}

	/**
	 * @param $key
	 *
	 * @return bool
	 */
	public function has_data( $key ) {
		return isset( $this->form_data[ $key ] );
	}

	/**
	 * Add a new form field
	 *
	 * @param Field $field
	 *
	 * @return void
	 */
	public function add_field( $field ) {
		if ( $field instanceof Field ) {
			$field_id = $field->get_attribute( 'id' );

			$this->fields[ $field_id ] = $field;
		}
	}

	/**
	 * Check if a field is exists in current form
	 *
	 * @param mixed $field_id
	 *
	 * @return bool
	 */
	public function has_field( $field_id ) {
		return isset( $this->fields[ $field_id ] );
	}

	/**
	 * Get a form field instance
	 *
	 * @param string $field_id
	 *
	 * @return Field|null
	 */
	public function get_field( $field_id ) {
		return $this->fields[ $field_id ] ?? null;
	}

	/**
	 * Get all fields
	 *
	 * @return array
	 */
	public function get_fields() {
		return $this->fields;
	}

	/**
	 * @return array[]
	 */
	public function get_field_ids() {
		$field_ids = array(
			'all'   => array(), // array of all field_ids.
			'extra' => array(), // array of all non-allowed field IDs.

			// Allowed "standard" field IDs:
			// 'email'    => field_id,
			// 'name'     => field_id,
			// 'url'      => field_id,
			// 'subject'  => field_id,
			// 'textarea' => field_id,
		);

		/** @var $field Field */
		foreach ( $this->fields as $id => $field ) {
			$type = $field->get_attribute( 'type' );

			if ( ! $field->is_renderable() ) {
				continue;
			}

			$field_ids['all'][] = $id;

			if ( isset( $field_ids[ $type ] ) ) {
				// This type of field is already present in our allowed list of "standard" fields for this form
				// Put it in extra
				$field_ids['extra'][] = $id;
				continue;
			}

			switch ( $type ) {
				case 'email':
				case 'name':
				case 'url':
				case 'subject':
				case 'textarea':
					$field_ids[ $type ] = $id;
					break;
				default:
					// Put everything else in extra
					$field_ids['extra'][] = $id;
			}
		}

		return $field_ids;
	}

	/**
	 * Get form attribute
	 *
	 * @param string $key
	 * @param mixed $default_value
	 */
	public function get_attribute( $key, $default_value = null ) {
		return $this->attributes[ $key ] ?? $default_value;
	}

	/**
	 * Set form attribute
	 *
	 * @param string $key
	 * @param mixed $value
	 */
	public function set_attribute( $key, $value ) {
		return $this->attributes[ $key ] = $value;
	}

	/**
	 * Process form submission.
	 *
	 * Stores submission, trigger form actions.
	 */
	public function process( $honeypot_id = null ) {
		// Save submission to plover_form_record post type
		$record = Record::from_submission( $this->form_data, $this );

		$is_spam = false;
		if ( $honeypot_id && ! empty( $this->form_data[ $honeypot_id ] ) ) {
			$is_spam = true;
		}

		$is_spam = apply_filters( 'plover-form/is_spam', $is_spam, $record );

		if ( $is_spam ) {
			$record->mark_as_spam();
		}

		// Save record in database
		$record_post = $record->save();

		if ( is_wp_error( $record_post ) ) {
			return $record_post;
		}

		$record_id = 0;

		if ( $record_post instanceof \WP_Post ) {
			$record_id = $record_post->ID;
		}

		if ( 'publish' === $record_post->post_status ) {
			Record::recalculate_unread_count();
		}

		/**
		 * Fires after the record post for the form submission has been inserted.
		 *
		 * @since 1.0.0
		 */
		do_action( 'plover-form/after_record_post_inserted', $record );

		return $record_id;
	}
}
