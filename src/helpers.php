<?php
/**
 * Plugin helper functions.
 *
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'plover_form' ) ) {
	/**
	 * @param $id
	 *
	 * @return \Plover\Form\Nest\Nest|mixed
	 */
	function plover_form( $id = null ) {
		if ( $id ) {
			return \Plover\Form\Nest\Nest::get_instance()->get( $id );
		}

		return \Plover\Form\Nest\Nest::get_instance();
	}
}


if ( ! function_exists( 'plover_form_is_debug' ) ) {
	/**
	 * Is debug mode enabled or not
	 *
	 * @return bool
	 *
	 * @since 1.0.0
	 */
	function plover_form_is_debug() {
		if ( defined( 'PLOVER_FORM_DEBUG' ) ) {
			return PLOVER_FORM_DEBUG;
		}

		return defined( 'WP_DEBUG' ) && WP_DEBUG;
	}
}

if ( ! function_exists( 'plover_form_strip_tags' ) ) {
	/**
	 * Strips HTML tags from input.  Output is NOT HTML safe.
	 *
	 * @param mixed $data_with_tags
	 *
	 * @return array|string
	 *
	 * @since 1.0.0
	 */
	function plover_form_strip_tags( $data_with_tags ) {
		$data_without_tags = array();
		if ( is_array( $data_with_tags ) ) {
			foreach ( $data_with_tags as $index => $value ) {
				if ( is_array( $value ) ) {
					$data_without_tags[ $index ] = plover_form_strip_tags( $value );
					continue;
				}

				$index = sanitize_text_field( (string) $index );
				$value = wp_kses_post( (string) $value );
				$value = str_replace( '&amp;', '&', $value ); // undo damage done by wp_kses_normalize_entities()

				$data_without_tags[ $index ] = $value;
			}
		} else {
			$data_without_tags = wp_kses_post( (string) $data_with_tags );
			$data_without_tags = str_replace( '&amp;', '&', $data_without_tags ); // undo damage done by wp_kses_normalize_entities()
		}

		return $data_without_tags;
	}
}

if ( ! function_exists( 'plover_form_asset_url' ) ) {
	/**
	 * Get plugin asset url
	 *
	 * @param $path
	 *
	 * @return string
	 *
	 * @since 1.0.0
	 */
	function plover_form_asset_url( $path = '' ) {
		return PLOVER_FORM_PLUGIN_URL . 'assets/' . $path;
	}
}

if ( ! function_exists( 'plover_form_current_time' ) ) {
	/**
	 * Get current time string UTC or Local
	 *
	 * @param bool $utc
	 * @param string $format
	 *
	 * @return false|string
	 */
	function plover_form_current_time( $utc = false, $format = 'Y-m-d H:i:s' ) {
		if ( $utc ) {
			return wp_date( $format, time(), new \DateTimeZone( 'UTC' ) );
		}

		return wp_date( $format );
	}
}

if ( ! function_exists( 'plover_form_upsell_url' ) ) {
	/**
	 * Manage upsell url in one place
	 *
	 * @param $args
	 *
	 * @return string
	 */
	function plover_form_upsell_url( $args = array() ) {
		$args = wp_parse_args( $args, array(
			'utm_source'   => 'product_upsell',
			'utm_medium'   => 'wp',
			'utm_campaign' => 'product_upsell',
		) );

		$upsell_url = apply_filters( 'plover-form/upsell_url', esc_url( admin_url( 'admin.php?page=plover-form-pricing' ) ) );

		return add_query_arg( $args, $upsell_url );
	}
}
