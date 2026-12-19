<?php

namespace Plover\Form\Flows\TypedValues\Types;

/**
 * @since 1.0.0
 */
class UrlType extends TextType {

	private $options;

	public function __construct( $value = null, $options = [] ) {
		parent::__construct( $value );

		$this->options = wp_parse_args( $options, [
			'label'  => null,
			'target' => '_blank',
		] );
	}

	/**
	 * @return string
	 */
	public function name(): string {
		return 'url';
	}

	/**
	 * @param $display
	 *
	 * @return mixed
	 */
	public function getValue( $display = false ) {
		if ( $display ) {
			$url    = esc_url( $this->value );
			$label  = $this->options['label'] ?? $url;
			$target = $this->options['target'] ?? '_self';

			return '<a href="' . $url . '" target="' . esc_attr( $target ) . '">' . esc_html( $label ) . '</a>';
		}

		return $this->value;
	}

	/**
	 * @param $value
	 *
	 * @return string|null
	 */
	public function normalize( $value ) {
		return $value === null ? null : sanitize_url( (string) $value );
	}
}