<?php

namespace Plover\Form\Nest\Assets;

use Plover\Form\Nest\Config\Facades\Config;
use Plover\Form\Toolkit\Path;
use Plover\Form\Toolkit\Responsive;
use Plover\Form\Toolkit\Str;
use Plover\Form\Nest\Assets\Traits\HasHooks;
use Plover\Form\Nest\Assets\Traits\HasPrefixedHandle;

/**
 * Enqueue all registered assets in an appropriate way
 *
 * @since 1.0.0
 */
class Enqueue {

	use HasHooks;
	use HasPrefixedHandle;

	/**
	 * Nest instance.
	 *
	 * @var \Plover\Form\Nest\Nest
	 */
	protected $core;

	/**
	 * Global scripts instance.
	 *
	 * @var Scripts
	 */
	protected $scripts;

	/**
	 * Global styles instance.
	 *
	 * @var Styles
	 */
	protected $styles;

	/**
	 * @param \Plover\Form\Nest\Nest $core
	 * @param Scripts $scripts
	 * @param Styles $styles
	 */
	public function __construct( \Plover\Form\Nest\Nest $core, Scripts $scripts, Styles $styles ) {
		$this->core = $core;
		$this->scripts = $scripts;
		$this->styles = $styles;

		add_action( 'init', [ $this, 'enqueue_block_style' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_block_content_assets' ] );
		add_action( 'enqueue_block_assets', [ $this, 'enqueue_block_content_editor_scripts' ] );
		add_filter( 'block_editor_settings_all', [ $this, 'enqueue_block_content_editor_styles' ], 10, 2 );
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor_assets' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_dashboard_assets' ] );
	}

	/**
	 * Enqueue user-generated content (blocks) style for specific block, both frontend and editor.
	 *
	 * @return void
	 */
	public function enqueue_block_style() {
		// wp_enqueue_block_style since WP 5.9
		$block_styles = $this->styles->all_block_styles();
		foreach ( $block_styles as $block_name => $stylesheets ) {
			foreach ( $stylesheets as $stylesheet ) {
				wp_enqueue_block_style( $block_name, $stylesheet );
			}
		}
	}

	/**
	 * Enqueue user-generated content (blocks) assets, frontend only.
	 *
	 * @return void
	 */
	public function enqueue_block_content_assets() {
		if ( is_admin() ) {
			return;
		}

		global $template_html;
		if ( ! $template_html ) { // classic theme compatible
			$template_html = apply_filters( 'the_content', get_the_content() );
			$template_html = str_replace( ']]>', ']]&gt;', $template_html );
		}

		$args = array(
			'load_all' => ! $template_html,
			'template_html' => $template_html
		);

		// Frontend localize data
		$localize_handle = $this->prefixed_handle( Config::get( 'assets.frontend.handle' ) );
		if ( $localize_handle !== null && $this->apply_filters( 'should_localize_frontend_data', true ) ) {
			$frontend_data = $this->apply_filters( 'frontend_data', Config::get( 'assets.frontend.default' ) );
			wp_register_script( $localize_handle, false, array(), false, true );
			wp_localize_script( $localize_handle, Config::get( 'assets.frontend.object_name' ), $frontend_data );
			wp_enqueue_script( $localize_handle );
		}

		// handle inline assets.
		$this->enqueue_styles(
			$this->styles->get_assets(),
			array_merge( $args, array( 'inline_handle' => $this->prefixed_handle( 'block-inline-styles' ) ) )
		);
		$this->enqueue_scripts(
			$this->scripts->get_assets(),
			array_merge( $args, array( 'inline_handle' => $this->prefixed_handle( 'block-inline-scripts' ) ) )
		);
	}

	/**
	 *  Enqueue user-generated content (blocks) scripts for all blocks, editor only.
	 *
	 * @param $editor_settings
	 * @param $editor_context
	 *
	 * @return void
	 * @see https://developer.wordpress.org/block-editor/how-to-guides/enqueueing-assets-in-the-editor/#editor-content-scripts-and-styles
	 */
	public function enqueue_block_content_editor_scripts() {
		if ( ! is_admin() ) {
			return;
		}

		// Enqueue editor scripts.
		$this->enqueue_scripts(
			$this->scripts->get_assets(),
			array(
				'load_all' => true,
				'mode' => 'queue',
				'inline_handle' => $this->prefixed_handle( 'block-editor-inline-scripts' )
			)
		);
	}

	/**
	 *  Enqueue user-generated content (blocks) styles for all blocks, editor only.
	 *
	 * @param $editor_settings
	 * @param $editor_context
	 *
	 * @return array
	 * @see https://developer.wordpress.org/block-editor/how-to-guides/enqueueing-assets-in-the-editor/#editor-content-scripts-and-styles
	 */
	public function enqueue_block_content_editor_styles( $editor_settings, $editor_context ) {
		// handle inline styles.
		list( $inline_style, $inline_deps, $style_files ) = $this->get_assets(
			'',
			$this->styles->get_assets(),
			array( 'load_all' => true, 'mode' => 'inline' )
		);

		foreach ( $inline_deps as $dep ) {
			wp_enqueue_style( $dep );
		}

		$editor_settings["styles"][] = array(
			"css" => $inline_style
		);

		return $editor_settings;
	}

	/**
	 * Enqueue editor itself (not the user-generated content) assets.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets() {
		if ( ! is_admin() ) {
			return;
		}

		// Editor localize data
		$localize_handle = $this->prefixed_handle( Config::get( 'assets.editor.handle' ) );
		if ( $localize_handle !== null ) {
			if ( $this->apply_filters( 'should_localize_editor_data', true ) ) { // Apps can use this hook to enqueue data only on the required editor screen
				$editor_data = $this->apply_filters( 'editor_data', Config::get( 'assets.editor.default' ) );
				wp_register_script( $localize_handle, false, array(), false, true );
				wp_localize_script(
					$localize_handle,
					Config::get( 'assets.editor.object_name' ),
					$editor_data
				);
				wp_enqueue_script( $localize_handle );
			}
		}

		// enqueue editor styles.
		$this->enqueue_styles(
			$this->styles->get_editor_assets(),
			array(
				'load_all' => true,
				'mode' => 'queue',
				'inline_handle' => $this->prefixed_handle( 'editor-styles' )
			)
		);

		// enqueue editor scripts.
		$this->enqueue_scripts(
			$this->scripts->get_editor_assets(),
			array(
				'load_all' => true,
				'mode' => 'queue',
				'inline_handle' => $this->prefixed_handle( 'editor-scripts' )
			)
		);
	}

	/**
	 * Enqueue dashboard/admin assets.
	 *
	 * @return void
	 */
	public function enqueue_dashboard_assets() {
		if ( ! is_admin() ) {
			return;
		}

		// Dashboard localize data
		$localize_handle = $this->prefixed_handle( Config::get( 'assets.dashboard.handle' ) );
		if ( $localize_handle !== null ) {  // Explicitly disabled dashboard data
			if ( $this->apply_filters( 'should_localize_dashboard_data', false ) ) { // Apps can use this hook to enqueue data only on the required dashboard pages
				$dashboard_data = $this->apply_filters( 'dashboard_data', Config::get( 'assets.dashboard.default' ) );
				wp_register_script( $localize_handle, false, array(), false, true );
				wp_localize_script(
					$localize_handle,
					Config::get( 'assets.dashboard.object_name' ),
					$dashboard_data
				);
				wp_enqueue_script( $localize_handle );
			}
		}

		// enqueue dashboard styles.
		$this->enqueue_styles(
			$this->styles->get_dashboard_assets(),
			array(
				'inline_handle' => $this->prefixed_handle( 'dashboard-styles' )
			)
		);

		// enqueue dashboard scripts.
		$this->enqueue_scripts(
			$this->scripts->get_dashboard_assets(),
			array(
				'mode' => 'queue',
				'inline_handle' => $this->prefixed_handle( 'dashboard-scripts' )
			)
		);
	}

	/**
	 * Enqueue stylesheets.
	 *
	 * @param array $assets
	 * @param $template_html
	 * @param $inline_handle
	 * @param array $args
	 *
	 * @return void
	 */
	protected function enqueue_styles( array $assets, array $args ) {
		$args = wp_parse_args( $args, array(
			'template_html' => '',
			'inline_handle' => '',
		) );

		$template_html = $args['template_html'];
		$inline_handle = $args['inline_handle'];

		// handle inline styles.
		list( $inline_style, $inline_deps, $style_files ) = $this->get_assets(
			$template_html,
			$assets,
			$args
		);

		foreach ( $style_files as $handle => $style_args ) {
			$style_args = $this->apply_filters( 'style_args', $style_args, $handle );

			wp_register_style(
				$handle,
				$style_args['src'],
				$style_args['deps'] ?? array(),
				$style_args['ver'] ?? false,
				$style_args['medium'] ?? 'all'
			);

			if ( isset( $style_args['rtl'] ) && $style_args['rtl'] ) {
				wp_style_add_data( $handle, 'rtl', $style_args['rtl'] );
			}

			wp_enqueue_style( $handle );

			$this->do_action( 'after_enqueue_style', $handle, $style_args );
		}

		$inline_style_args = $this->apply_filters(
			'inline_style_args',
			array(
				'style' => $inline_style,
				'deps' => $inline_deps,
			),
			$inline_handle
		);

		if ( ! empty( $inline_style_args['style'] ) ) {
			wp_register_style( $inline_handle, false, $inline_style_args['deps'] );
			wp_enqueue_style( $inline_handle );
			wp_add_inline_style( $inline_handle, $inline_style_args['style'] );

			$this->do_action( 'after_enqueue_inline_style', $inline_handle, $inline_style_args );
		}
	}

	/**
	 * Enqueue scripts.
	 *
	 * @param array $assets
	 * @param $template_html
	 * @param $inline_handle
	 *
	 * @return void
	 */
	protected function enqueue_scripts( array $assets, array $args ) {
		$args = wp_parse_args( $args, array(
			'template_html' => '',
			'inline_handle' => '',
		) );

		$template_html = $args['template_html'];
		$inline_handle = $args['inline_handle'];

		// handle inline scripts.
		list( $inline_script, $inline_deps, $script_files ) = $this->get_assets(
			$template_html,
			$assets,
			$args
		);

		foreach ( $script_files as $handle => $script_args ) {

			$script_args = $this->apply_filters( 'script_args', $script_args, $handle );

			$deps = $script_args['deps'] ?? array();

			wp_register_script(
				$handle,
				$script_args['src'],
				$deps,
				$script_args['ver'] ?? false,
				$script_args['footer'] ?? false
			);

			if ( ! empty( $script_args['translation'] ) ) {
				wp_set_script_translations( $handle, $script_args['translation'] );
			}

			wp_enqueue_script( $handle );

			$this->do_action( 'after_enqueue_script', $handle, $script_args );
		}

		$inline_script_args = $this->apply_filters(
			'inline_script_args',
			array(
				'script' => $inline_script,
				'deps' => $inline_deps,
			),
			$inline_handle
		);

		if ( ! empty( $inline_script_args['script'] ) ) {
			wp_register_script( $inline_handle, false, $inline_script_args['deps'], false, true );
			wp_enqueue_script( $inline_handle );
			wp_add_inline_script( $inline_handle, $inline_script_args['script'] );

			$this->do_action( 'after_enqueue_inline_script', $inline_handle, $inline_script_args );
		}
	}

	/**
	 * @param string $template_html
	 * @param array $assets
	 * @param array $args
	 *
	 * @return array
	 */
	protected function get_assets( $template_html, array $assets, array $args ) {
		$args = wp_parse_args( $args, array(
			'load_all' => false,
			'mode' => 'dynamic',
		) );

		$load_all = $args['load_all'];
		$mode = $args['mode'];

		// Inline raw string, responsive.
		$inline_assets = [ 'all' => '', 'desktop' => '', 'tablet' => '', 'mobile' => '' ];
		// Inline dependencies.
		$inline_deps = array();
		// Shouldn't inline assets.
		$asset_files = [];

		foreach ( $assets as $handle => $args ) {
			// Skip if additional condition is not met.
			$condition = $args['condition'] ?? true;
			if ( is_callable( $condition ) ) { // support callback as condition.
				$condition = call_user_func( $condition, $this->core );
			}
			if ( ! $condition ) {
				continue;
			}

			$keywords = $args['keywords'] ?? [];

			// Skip if no keywords is not met and web don't need to load all assets.
			if ( ! $load_all && ( ! empty( $keywords ) && ! Str::contains_any( $template_html, ...$keywords ) ) ) {
				continue;
			}

			$device = $args['device'];
			$should_inline = ( $mode === 'inline' || $device !== 'all' ); // Inline all responsive assets
			$asset_path = $args['path'] ?? null;
			if ( is_rtl() && $asset_path && ( $args['rtl'] ?? null ) ) {
				$asset_path = Path::rtl_asset_path( $asset_path );
			}

			if ( $mode === 'dynamic' ) {
				// Determine whether we should inline or enqueue the asset file direct.
				if ( $asset_path && is_file( $asset_path ) ) {
					$file_size = filesize( $asset_path );

					$inline_size = $this->apply_filters( 'assets_inline_size', Config::get( 'assets.inline_size' ) );
					if ( $file_size !== false && $file_size <= (int) $inline_size ) {
						$should_inline = true;
					}
				}
			}

			if ( $should_inline ) {
				if ( $asset_path && is_file( $asset_path ) ) {
					$inline_assets[ $device ] .= Str::remove_line_breaks( file_get_contents( $asset_path ) );
					$inline_deps = array_merge( $inline_deps, $args['deps'] ?? array() );
				}
			} elseif ( $args['src'] ) {
				$asset_files[ $handle ] = $args;
			}

			// raw assets
			if ( isset( $args['raw'] ) && $args['raw'] ) {
				$raw_string = $args['raw'];
				if ( is_callable( $args['raw'] ) ) {
					$raw_string = call_user_func( $args['raw'] );
				}

				$raw_string = Str::remove_line_breaks( $raw_string );
				if ( ! empty( $raw_string ) ) {
					$inline_assets[ $device ] .= $raw_string;
					$inline_deps = array_merge( $inline_deps, $args['deps'] ?? array() );
				}
			}
		}

		$inline_str = '';

		if ( isset( $inline_assets['all'] ) && $inline_assets['all'] ) {
			$inline_str .= $inline_assets['all'];
		}
		// the order can't be changed, keep desktop -> tablet -> mobile.
		if ( isset( $inline_assets['desktop'] ) && $inline_assets['desktop'] ) {
			$inline_str .= Responsive::desktop_css( $inline_assets['desktop'] );
		}
		if ( isset( $inline_assets['tablet'] ) && $inline_assets['tablet'] ) {
			$inline_str .= Responsive::tablet_css( $inline_assets['tablet'] );
		}
		if ( isset( $inline_assets['mobile'] ) && $inline_assets['mobile'] ) {
			$inline_str .= Responsive::mobile_css( $inline_assets['mobile'] );
		}

		return [ $inline_str, array_unique( $inline_deps ), $asset_files ];
	}

}
