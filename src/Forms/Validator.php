<?php

namespace Plover\Form\Forms;

/**
 * Perform form-level validation and cache result
 *
 * @since 1.0.0
 */
class Validator {

	/**
	 * Save form validation result
	 *
	 * @var array
	 */
	private static $validated_forms = array();

	/**
	 * @var Form
	 */
	private $form;

	/**
	 * Stores form errors
	 *
	 * @var null|\WP_Error
	 */
	private $errors = null;

	/**
	 * Don't allow to create validate instance externally
	 */
	private function __construct( $form ) {
		$this->form = $form;
	}

	/**
	 * Perform form validation
	 *
	 * @param Form $form
	 * @param array $data
	 *
	 * @return \WP_Error|null
	 */
	public static function validate( $form ) {
		$form_id = $form->get_attribute( 'id' );

		if ( ! is_string( $form_id ) || empty( $form_id ) ) {
			return Error::system_error( 'invalid_form', __( 'Invalid form.', 'plover-form' ) );
		}

		if ( ! isset( self::$validated_forms[ $form_id ] ) ) {
			self::$validated_forms[ $form_id ] = ( new self( $form ) )->do_validate();
		}

		return self::$validated_forms[ $form_id ];
	}

	/**
	 * Get form validate result
	 *
	 * @param $form
	 *
	 * @return mixed|null
	 */
	public static function result( $form ) {
		$form_id = $form->get_attribute( 'id' );

		return self::$validated_forms[ $form_id ] ?? null;
	}

	/**
	 * Perform form fields validate
	 *
	 * @return \WP_Error|null
	 */
	private function do_validate() {

		$empty_form = true;

		/** @var $field \Plover\Form\Fields\Contracts\Field */
		foreach ( $this->form->get_fields() as $field ) {
			if ( $empty_form && $field->has_value() ) {
				$empty_form = false;
			}

			$error = $field->validate();
			if ( is_wp_error( $error ) ) {
				$this->add_error( $error );
			}
		}

		if ( $empty_form && ! $this->has_errors() ) {
			$this->add_error( 'empty', __( 'Please fill out at least one field.', 'plover-form' ) );
		}

		$ref_id = $this->form->get_attribute( 'ref' );
		if ( ! empty( $ref_id ) ) {
			$this->validate_ref( $ref_id );
		}

		return $this->errors;
	}

	/**
	 * Validate the form reference.
	 *
	 * @param int $ref The form reference ID.
	 */
	private function validate_ref( $ref ) {
		$form_post = get_post( $ref );
		if ( ! $form_post || PLOVER_FORM_POST_TYPE !== $form_post->post_type ) {
			$this->add_error( 'invalid_ref', __( 'Invalid form reference.', 'plover-form' ) );

			return;
		}

		if ( $form_post->post_status !== 'publish' ) {
			$this->add_error( 'unpublished_form', __( 'Invalid form reference.', 'plover-form' ) );

			return;
		}
	}

	/**
	 * Add an error to the validator.
	 *
	 * @param string|\WP_Error $error_code The error code.
	 * @param string $error_message The error message.
	 */
	private function add_error( $error_code, $error_message = '' ) {
		if ( ! $this->errors ) {
			if ( is_wp_error( $error_code ) ) {
				$this->errors = $error_code;
			} else {
				$this->errors = Error::validation_error( $error_code, $error_message );
			}

			return;
		}

		if ( is_wp_error( $error_code ) ) {
			$this->errors->merge_from( $error_code );
		} else {
			$this->errors->add( $error_code, $error_message );
		}
	}

	/**
	 * Check if current form has errors.
	 *
	 * @return bool True if the form has errors, false otherwise.
	 */
	private function has_errors() {
		if ( $this->errors === null ) {
			return false;
		}

		return is_wp_error( $this->errors ) && ! empty( $this->errors->get_error_codes() );
	}
}
