<?php

namespace Plover\Form\Nest\Assets;

use Plover\Form\Nest\Assets\Traits\HasHooks;
use Plover\Form\Nest\Assets\Traits\HasPrefixedHandle;
use Plover\Form\Nest\Config\Facades\Config;

/**
 * @since 1.0.0
 */
abstract class Assets {

	use HasHooks;
	use HasPrefixedHandle;

	/**
	 * Assets files.
	 *
	 * @var array
	 */
	protected $assets = [];

	/**
	 * Editor assets files.
	 *
	 * @var array
	 */
	protected $editor_assets = [];

	/**
	 * Dashboard assets files.
	 *
	 * @var array
	 */
	protected $dashboard_assets = [];

	/**
	 * Asset type.
	 *
	 * @var string
	 */
	protected $asset_type;

	/**
	 * Create scripts instance.
	 */
	public function __construct() {
		$this->asset_type = str_contains( static::class, 'Style' ) ? 'style' : 'script';
	}

	/**
	 * Enqueue the asset file in fronted and editor.
	 *
	 * @param string $handle
	 * @param array $args
	 *
	 * @return void
	 */
	public function enqueue_asset( string $handle, array $args ) {
		$extra_deps = [];

		if ( ! is_admin() && $this->asset_type === 'script' ) {
			$localize_handle = $this->prefixed_handle( Config::get( 'assets.frontend.handle' ) );
			if ( $localize_handle !== null && $this->apply_filters( 'should_localize_frontend_data', true ) ) {
				$extra_deps['script'] = [ $localize_handle ];
			}
		}

		$this->assets[ $handle ] = $this->parse_asset_args( $args, $extra_deps );
	}

	/**
	 * Dequeue the asset file in fronted and editor.
	 *
	 * @param string $handle
	 *
	 * @return void
	 */
	public function dequeue_asset( string $handle ) {
		unset( $this->assets[ $handle ] );
	}

	/**
	 * Parse asset args.
	 *
	 * @param $args
	 * @param $extra_deps
	 *
	 * @return array
	 */
	protected function parse_asset_args( $args, $extra_deps = array() ) {
		$args = wp_parse_args( $args, array(
			'raw' => '',      // inline code
			'device' => 'all',   // responsive option, css only
			'src' => '',
			'path' => '',
			'deps' => array(),
			'ver' => false,
			'keywords' => [],
			'condition' => true,
			'translation' => null,
		) );

		if ( isset( $args['asset'] ) && is_file( $args['asset'] ) ) {
			$asset = require $args['asset'];
			$args['deps'] = array_merge(
				$args['deps'] ?? array(),
				$asset['dependencies'] ?? array()
			);

			$args['ver'] = $asset['version'] ?? $this->asset_version( $args['ver'] );
		}

		$args['deps'] = array_merge( $args['deps'], ( $extra_deps[ $this->asset_type ] ?? array() ) );
		$args['ver'] = $this->asset_version( $args['ver'] );

		return $args;
	}

	/**
	 * App asset version.
	 *
	 * @return int|mixed|object|null
	 */
	protected function asset_version( $ver ) {
		return $this->apply_filters( 'asset_version', $ver );
	}

	/**
	 * Enqueue the asset file in editor only.
	 *
	 * @param string $handle
	 * @param array $args
	 *
	 * @return void
	 */
	public function enqueue_editor_asset( string $handle, array $args ) {
		if ( ! is_admin() ) {
			return;
		}

		$extra_deps = [];
		if ( $this->asset_type === 'script' ) {
			$localize_handle = $this->prefixed_handle( Config::get( 'assets.editor.handle' ) );
			if ( $localize_handle !== null && $this->apply_filters( 'should_localize_editor_data', true ) ) {
				$extra_deps['script'] = [ $localize_handle ];
			}
		}

		$this->editor_assets[ $handle ] = $this->parse_asset_args( $args, $extra_deps );
	}

	/**
	 * Dequeue the asset file in editor only.
	 *
	 * @param string $handle
	 * @param array $args
	 *
	 * @return void
	 */
	public function dequeue_editor_asset( string $handle ) {
		if ( ! is_admin() ) {
			return;
		}

		unset( $this->editor_assets[ $handle ] );
	}

	/**
	 * Enqueue the asset file in admin dashboard.
	 *
	 * @param string $handle
	 * @param array $args
	 *
	 * @return void
	 */
	public function enqueue_dashboard_asset( string $handle, array $args ) {
		if ( ! is_admin() ) {
			return;
		}

		$extra_deps = [];
		if ( $this->asset_type === 'script' ) {
			$localize_handle = $this->prefixed_handle( Config::get( 'assets.dashboard.handle' ) );
			if ( $localize_handle !== null && $this->apply_filters( 'should_localize_dashboard_data', false ) ) {
				$extra_deps['script'] = [ $localize_handle ];
			}
		}

		$this->dashboard_assets[ $handle ] = $this->parse_asset_args( $args, $extra_deps );
	}

	/**
	 * Dequeue the asset file in admin dashboard.
	 *
	 * @param string $handle
	 * @param array $args
	 *
	 * @return void
	 */
	public function dequeue_dashboard_asset( string $handle ) {
		if ( ! is_admin() ) {
			return;
		}

		unset( $this->dashboard_assets[ $handle ] );
	}

	/**
	 * Get all asset files.
	 *
	 * @return array
	 */
	public function get_assets() {
		return $this->apply_filters( $this->asset_type . '_assets', $this->assets );
	}

	/**
	 * Get all editor asset files.
	 *
	 * @return array
	 */
	public function get_editor_assets() {
		return $this->apply_filters( $this->asset_type . '_editor_assets', $this->editor_assets );
	}

	/**
	 * Get all dashboard asset files.
	 *
	 * @return array
	 */
	public function get_dashboard_assets() {
		return $this->apply_filters( $this->asset_type . '_dashboard_assets', $this->dashboard_assets );
	}
}