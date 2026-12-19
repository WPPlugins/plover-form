<?php

namespace Plover\Form\Utils;

/**
 * Sanitize utils
 *
 * @since 1.0.0
 */
class Sanitizer {

	/**
	 * Checkbox value sanitization callback.
	 *
	 * Sanitization callback for 'checkbox' type controls. This callback sanitizes `$checked`
	 * as a boolean value, either TRUE or FALSE.
	 *
	 * @param $checked
	 *
	 * @return bool
	 */
	public static function sanitize_checkbox( $checked ) {
		return ! empty( $checked ) && $checked !== false && $checked !== '0' && $checked !== 0 && $checked !== 'false' && $checked !== 'no';
	}

	/**
	 * Create an enum sanitizer.
	 *
	 * @param $enum
	 * @param $default
	 *
	 * @return \Closure
	 */
	public static function create_enum_sanitizer( $enum, $default = null ) {
		return function ( $value ) use ( $enum, $default ) {
			return in_array( $value, $enum, true ) ? $value : $default;
		};
	}

	/**
	 * Encrypt sensitive data for storage
	 *
	 * @param $value
	 * @param null|array $schema
	 * @param $existing
	 *
	 * @return string
	 * @throws \Exception
	 */
	public static function sanitize_secret( $value, $schema = array(), $existing = null ) {
		$existing = is_string( $existing ) ? $existing : '';
		// Unchanged in UI: preserve existing ciphertext without re-encrypting.
		if ( null === $value ) {
			return null !== $existing ? $existing : '';
		}

		// Explicitly cleared via "Remove Button".
		if ( ! is_scalar( $value ) || '' === (string) $value ) {
			return '';
		}

		$plain  = (string) $value;
		$schema = is_array( $schema ) ? $schema : array();

		if ( isset( $schema['sanitize'] ) && is_callable( $schema['sanitize'] ) ) {
			$plain = call_user_func( $schema['sanitize'], $plain );
		}
		if ( '' === $plain ) {
			return '';
		}

		// Encrypt secret
		return Crypto::encrypt( $plain );
	}

	/**
	 * Transform secret field
	 *
	 * @param $value
	 * @param $context
	 *
	 * @return string|null
	 * @throws \Exception
	 */
	public static function secret_transformer( $value, $context = null ) {
		if ( empty( $value ) ) { // no secret
			return '';
		}

		if ( $context === 'raw' ) {
			return Crypto::decrypt( $value );
		}

		return null; // Hide real secret on frontend
	}

	/**
	 * Sanitize rich text result
	 *
	 * @param $value
	 * @param $schema
	 *
	 * @return string
	 */
	public static function sanitize_rich_text( $value, $schema = array() ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$str = (string) $value;
		if ( isset( $schema['allowed_html'] ) && is_array( $schema['allowed_html'] ) ) {
			return wp_kses( $str, $schema['allowed_html'], $schema['allowed_protocols'] ?? [] );
		}

		return wp_kses_post( $str );
	}

	/**
	 * @param $value
	 * @param $schema
	 *
	 * @return int|mixed
	 */
	public static function sanitize_integer( $value, $schema = array() ) {
		$num = intval( $value );
		if ( isset( $schema['min'] ) ) {
			$num = max( intval( $schema['min'] ), $num );
		}
		if ( isset( $schema['max'] ) ) {
			$num = min( intval( $schema['max'] ), $num );
		}

		return $num;
	}

	/**
	 * @param $value
	 * @param $schema
	 *
	 * @return int|mixed
	 */
	public static function sanitize_number( $value, $schema = array() ) {
		$num = floatval( $value );
		if ( isset( $schema['min'] ) ) {
			$num = max( (float) $schema['min'], $num );
		}
		if ( isset( $schema['max'] ) ) {
			$num = min( (float) $schema['max'], $num );
		}

		return $num;
	}

	/**
	 * absint with min / max schema
	 *
	 * @param $value
	 * @param $schema
	 *
	 * @return int|mixed
	 */
	public static function absint( $value, $schema = array() ) {
		$num = absint( $value );
		if ( isset( $schema['min'] ) ) {
			$num = max( absint( $schema['min'] ), $num );
		}
		if ( isset( $schema['max'] ) ) {
			$num = min( absint( $schema['max'] ), $num );
		}

		return $num;
	}
}
