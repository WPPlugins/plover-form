<?php

namespace Plover\Form\Fields\Contracts;

/**
 * Field interface
 *
 * @since 1.0.0
 */
interface Field {
	/**
	 * Get form attribute
	 *
	 * @param string $key
	 * @param mixed $default
	 */
	public function get_attribute( $key, $default = null );

	/**
	 * Set form attribute
	 *
	 * @param string $key
	 * @param mixed $value
	 */
	public function set_attribute( $key, $value );

	/**
	 * Validate a form field and return errors
	 *
	 * @return \WP_Error|null
	 */
	public function validate();

	/**
	 * Check if the field has a value.
	 *
	 * This is used to determine if the field has been filled out by the user.
	 *
	 * @return bool True if the field has a value, false otherwise.
	 */
	public function has_value();

	/**
	 * Determines if a form field is valid.
	 *
	 * Add checks here to confirm if current form field
	 * is configured correctly and thus should be rendered
	 * on the frontend.
	 *
	 * @return bool
	 */
	public function is_renderable();
}
