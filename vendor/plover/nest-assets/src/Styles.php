<?php

namespace Plover\Form\Nest\Assets;

/**
 * Facade for enqueue and dequeue styles.
 *
 * @since 1.0.0
 */
class Styles extends Assets {

	/**
	 * Registered block styles for specific block.
	 *
	 * @var array
	 */
	protected $block_styles = [];

	/**
	 * Enqueues a stylesheet for a specific block.
	 *
	 * @param string $block_name
	 * @param array $args
	 *
	 * @return void
	 */
	public function enqueue_block_style( string $block_name, array $args ) {
		$args = wp_parse_args( $args, array(
			'handle' => str_replace( '/', '-', $block_name ),
			'ver' => false,
		) );

		$args['ver'] = $this->asset_version( $args['ver'] );

		// We allow enqueue multiple stylesheets for a specific block.
		if ( ! isset( $this->block_styles[ $block_name ] ) ) {
			$this->block_styles[ $block_name ] = [];
		}
		$this->block_styles[ $block_name ][] = $args;
	}

	/**
	 * Get all specific block styles.
	 *
	 * @return mixed|null
	 */
	public function all_block_styles() {
		return $this->apply_filters( 'all_block_styles', $this->block_styles );
	}
}
