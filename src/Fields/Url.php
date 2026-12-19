<?php

namespace Plover\Form\Fields;

/**
 * @since 1.0.0
 */
class Url extends GeneralField {

	/**
	 * Do field validate
	 *
	 * @param mixed $field_value
	 *
	 * @return \WP_Error|null
	 */
	protected function do_validate( $field_value ) {
		$field_label = $this->get_attribute( 'label' );
		$candidate   = $field_value;
		if ( function_exists( 'idn_to_ascii' ) ) {
			$idn = idn_to_ascii( $field_value, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 );
			if ( $idn !== false ) {
				$candidate = $idn;
			}
		}

		$filtered = filter_var( $candidate, FILTER_VALIDATE_URL );
		if ( $filtered === false ) {
			return $this->validate_error(
			/* translators: %s is the name of a form field */
				sprintf( __( '%s: Please enter a valid URL.', 'plover-form' ), $field_label )
			);
		}

		$scheme = wp_parse_url( $filtered, PHP_URL_SCHEME );
		if ( ! in_array( strtolower( $scheme ), [ 'http', 'https', 'ftp', 'ftps', 'ssh' ], true ) ) {
			return $this->validate_error(
			/* translators: %s is the name of a form field */
				sprintf( __( '%s: Unsupported scheme.', 'plover-form' ), $field_label )
			);
		}

		return null;
	}
}
