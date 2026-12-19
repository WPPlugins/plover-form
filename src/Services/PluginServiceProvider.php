<?php

namespace Plover\Form\Services;

use Plover\Form\Nest\Cache\Facades\Cache;
use Plover\Form\Nest\Config\Facades\Config;
use Plover\Form\Utils\Async;
use Plover\Form\Utils\Sanitizer;

/**
 * Plugin bootstrap
 *
 * TODO: add a quick link to admin bar in frontend form page
 */
class PluginServiceProvider extends ServiceProvider {

	/**
	 * Plugin packages
	 */
	private const PACKAGES = [
		'editor',
		'utils',
		'admin'
	];

	/**
	 * @return void
	 */
	public function register() {
		$this->nest->registered( function () {
			if ( ! plover_form_is_debug() ) {
				Cache::setDefaultDriver( 'wp-transient' );
			}

			Config::addPath( PLOVER_FORM_PLUGIN_PATH . 'config' );

			if ( ! plover_form_is_debug() ) { // Disable cache in debug mode
				Config::enableCache( PLOVER_FORM_SLUG, PLOVER_FORM_VERSION );
			}

			// Register global settings
			$this->settings->add_group( 'form', array(
				'fields' => array(
					'use_ajax'             => array(
						'default'  => 'yes',
						'sanitize' => array( Sanitizer::class, 'sanitize_checkbox' ),
					),
					'collect_ip_address'   => array(
						'default'  => 'yes',
						'sanitize' => array( Sanitizer::class, 'sanitize_checkbox' ),
					),
					'anonymize_ip_address' => array(
						'default'  => 'yes',
						'sanitize' => array( Sanitizer::class, 'sanitize_checkbox' ),
					),
					'collect_browser'      => array(
						'default'  => 'yes',
						'sanitize' => array( Sanitizer::class, 'sanitize_checkbox' ),
					)
				),
			) );
		} );
	}

	/**
	 * Boot plugin service
	 */
	public function boot() {
		// @see https://developer.wordpress.org/reference/functions/register_post_type/#show_in_menu
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		// The version of scripts and styles
		add_filter( 'plover_form_asset_version', array( $this, 'asset_version' ) );
		// Register plugin package assets
		add_action( 'init', array( $this, 'register_packages' ) );
		// Localize dashboard data
		add_filter( 'plover_form_should_localize_dashboard_data', array( $this, 'should_localize_dashboard_data' ) );
		add_filter( 'plover_form_dashboard_data', array( $this, 'localize_dashboard_data' ) );
		// Schedule as health check task
		add_action( 'action_scheduler_init', array( $this, 'schedule_as_healthcheck' ) );
		add_action( 'action_scheduler_init', array( $this, 'schedule_cleanup' ) );
		add_action( 'plover-form/queue_healthcheck', array( $this, 'handle_queue_healthcheck' ) );

		// Enqueue form dashboard assets
		$this->scripts->enqueue_dashboard_asset( 'plover-form-dashboard', array(
			'src'         => PLOVER_FORM_PLUGIN_URL . 'assets/js/form-dashboard/index.min.js',
			'path'        => PLOVER_FORM_PLUGIN_PATH . 'assets/js/form-dashboard/index.min.js',
			'ver'         => PLOVER_FORM_VERSION,
			'asset'       => PLOVER_FORM_PLUGIN_PATH . 'assets/js/form-dashboard/index.min.asset.php',
			'translation' => PLOVER_FORM_SLUG,
			'condition'   => [ $this, 'is_form_dashboard_screen' ],
		) );

		$this->styles->enqueue_dashboard_asset( 'plover-form-dashboard', array(
			'src'       => PLOVER_FORM_PLUGIN_URL . 'assets/js/form-dashboard/style.min.css',
			'path'      => PLOVER_FORM_PLUGIN_PATH . 'assets/js/form-dashboard/style.min.css',
			'ver'       => PLOVER_FORM_VERSION,
			'rtl'       => 'replace',
			'condition' => [ $this, 'is_form_dashboard_screen' ],
			'deps'      => array( 'wp-components', 'plover-form-admin' )
		) );

		// Enqueue form settings assets
		$this->scripts->enqueue_dashboard_asset( 'plover-form-settings', array(
			'src'         => PLOVER_FORM_PLUGIN_URL . 'assets/js/form-settings/index.min.js',
			'path'        => PLOVER_FORM_PLUGIN_PATH . 'assets/js/form-settings/index.min.js',
			'ver'         => PLOVER_FORM_VERSION,
			'asset'       => PLOVER_FORM_PLUGIN_PATH . 'assets/js/form-settings/index.min.asset.php',
			'translation' => PLOVER_FORM_SLUG,
			'condition'   => [ $this, 'is_form_settings_screen' ],
		) );

		$this->styles->enqueue_dashboard_asset( 'plover-form-settings', array(
			'src'       => PLOVER_FORM_PLUGIN_URL . 'assets/js/form-settings/style.min.css',
			'path'      => PLOVER_FORM_PLUGIN_PATH . 'assets/js/form-settings/style.min.css',
			'ver'       => PLOVER_FORM_VERSION,
			'rtl'       => 'replace',
			'condition' => [ $this, 'is_form_settings_screen' ],
			'deps'      => array( 'wp-components', 'plover-form-admin' )
		) );
	}

	/**
	 * Schedule Action Scheduler health check action
	 *
	 * @return void
	 */
	public function schedule_as_healthcheck() {
		if ( get_transient( 'plover_form_queue_healthcheck_scheduled' ) !== false ) {
			return;
		}

		if ( Async::has( 'plover-form/queue_healthcheck', array(), 'plover-form' ) ) {
			return;
		}

		$action_id = Async::recurring(
			time(),
			HOUR_IN_SECONDS,            // Run once per hour
			'plover-form/queue_healthcheck',
			array(),
			'plover-form'
		);

		if ( $action_id ) {
			set_transient( 'plover_form_queue_healthcheck_scheduled', true, DAY_IN_SECONDS );
		}
	}

	/**
	 * Clean Up outdated data
	 *
	 * @return void
	 */
	public function schedule_cleanup() {
		if ( get_transient( 'plover_form_cleanup_scheduled' ) !== false ) {
			return;
		}

		if ( Async::has( 'plover-form/cleanup', array(), 'plover-form' ) ) {
			return;
		}

		$action_id = Async::recurring(
			time(),
			DAY_IN_SECONDS,            // Run once per day
			'plover-form/cleanup',
			array(),
			'plover-form'
		);

		if ( $action_id ) {
			set_transient( 'plover_form_cleanup_scheduled', true, 7 * DAY_IN_SECONDS );
		}
	}

	/**
	 * @return void
	 */
	public function handle_queue_healthcheck( $id = null ) {
		// Every time a task is successfully executed in the background, update the timestamp
		// (set `autoload = false` to optimize performance).
		update_option( 'plover_form_as_test_result', array(
			'status'    => 'completed',
			'test_id'   => $id,
			'timestamp' => time(),
		), false );
	}

	/**
	 * @param $ver
	 *
	 * @return mixed
	 */
	public function asset_version( $ver ) {
		return plover_form_is_debug() ? time() : $ver;
	}

	/**
	 * Add plugin dashboard menu
	 *
	 * @return void
	 */
	public function admin_menu() {
		add_menu_page(
			__( 'Plover Form', 'plover-form' ),
			__( 'Plover Form', 'plover-form' ),
			'manage_options',
			PLOVER_FORM_SLUG,
			null,
			'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMDI0IDEwMjQiIHdpZHRoPSIyNCIgaGVpZ2h0PSIyNCI+CiAgICA8cGF0aCBmaWxsPSJub25lIiBzdHJva2U9IiNmZmZmZmYiIGQ9Ik01ODIuNzggODcuOTNMNTEzLjkzIDg3LjkzQzM5OS43IDg4LjIxIDI4NS40NSA4OC4zOCAxNzEuMjIgODcuOThDMTQyLjM1IDg3Ljg4IDExMy45NyA5Mi4xNSAxMDIuMTMgMTIzLjY2Qzk1LjcxIDE0MC43NSA5OC4zMiAxNjIuMyA5OC4zMSAxODAuMzdDOTguMjcgMjc2LjUzIDk5LjM2IDM3Mi43MyA5OC4yOSA0NjguODhDOTcuODYgNTA3LjQyIDEwOC4zNyA1MjEuNDcgMTQ5LjAxIDUyMUMxNzkuMzggNTIwLjY0IDIwOS45NCA1MjMuMzIgMjQwLjE5IDUxOS41OEMzMTguNjIgNTA5LjkxIDM4My4zIDQ1Mi4xOCA0MjUuMzYgMzg4LjY4QzQ1OC4xNSAzMzkuMTcgNDgyLjUgMjg3LjY3IDU0Mi4yIDI2NC40MlM2NzIuNTMgMjY0Ljg0IDcwMS42NSAzMjEuNzZDNzE2Ljg0IDM1MS40NCA3MTguNSAzNDkuMzkgNzQ4LjU5IDM2My4xN0M3NTYuMTMgMzY2LjYzIDc4OC4zOCAzNzguOTYgNzg4LjY4IDM4Ni42NEM3ODkuMDggMzk2LjggNzY2LjUxIDM5My41MiA3NjAuOTIgMzkzLjI5QzcyOC4yMSAzOTEuOTkgNjk4LjcgMzk1LjQ0IDY3Ni4wOCA0MjIuODhDNjU0LjM5IDQ0OS4xNyA2NTQuMjIgNDgyLjkxIDY1MS4zNyA1MTQuOThDNjQ2LjkzIDU2NS4wNSA2MzMuODggNjMyLjEzIDYwOS4xMiA2NzcuMDFDNjA2LjU2IDY4MS42NiA1OTQuMTcgNjk3LjA1IDYwMy4wMyA3MDAuNTlDNjEwLjQ2IDcwMy41NiA2MjMgNzAwLjE2IDYzMS4yNCA3MDAuNDFDNjY4LjI3IDcwMS41MiA3MDkuMzkgNjkwLjM0IDc0My4xMiA2NzUuNTlDOTA0LjY0IDYwNC45NSA5NTkuOTggMzk1LjI2IDg4Mi4wOCAyNDIuNTVDODM1LjQ5IDE1MS4yMiA3MzguMTggOTMuNTUgNjM2LjkxIDg4LjA3QzYxOC45NiA4Ny4xIDYwMC43NSA4Ny44NSA1ODIuNzggODcuOTNaTTM0Mi45NyA3NDcuNDdMMjgxLjY4IDc0Ny40N0MyMzkuNjcgNzQ3LjUgMTk3LjY1IDc0Ni45MyAxNTUuNjUgNzQ3LjQ2Uzk4LjY3IDc1MC42MSA5OC4zNiA3OTQuNDlMOTguMzYgODQ5Ljg4Qzk4LjM4IDkwMS41MiA4OS44NiA5MzAuNjYgMTUzLjk4IDkzMC40OUMxODUuMSA5MzAuNDEgMjE3LjIxIDkzMy4wNSAyNDcuODkgOTI3LjIxQzMyMy4zNCA5MTIuODcgMzg1Ljg4IDg1MC43MiAzOTkuMTEgNzc0Ljg3QzQwMC4yNCA3NjguMzggNDA0LjA4IDc1NC44NCAzOTguOTIgNzQ5LjU2QzM5NC40MSA3NDQuOTUgMzUyLjQxIDc0Ny41IDM0Mi45NyA3NDcuNDdaTTQxNC4zIDU2Ny4zNkwzNDYuODYgNTY3LjM2QzI5Mi40NCA1NjcuNDkgMjM4LjAyIDU2Ni44MyAxODMuNjEgNTY3LjE5QzE2Ni45NiA1NjcuMzEgMTI5LjUgNTY0LjIxIDExNi4yIDU3Mi4wNEM5NS4yNyA1ODQuMzUgOTguMzMgNjA1LjcyIDk4LjQyIDYyNi40OEM5OC40NyA2MzcuOTcgOTguMTMgNjQ5LjM2IDk4LjU2IDY2MC44NkM5OC44OSA2NjkuNyA5NS43IDY4MC4xOCA5OC40NCA2ODguN0MxMDEuNjcgNjk4Ljc3IDEzNC4xIDY5NC44NyAxNDMuNDQgNjk0LjkzQzIwNy41OCA2OTUuMzUgMjcxLjc2IDY5NS4yMyAzMzUuOTEgNjk0LjYzQzM2OS4xOCA2OTQuMzIgMzk4LjQ0IDY5Ny43NCA0MjguMTUgNjc5LjEyQzQ1NS4zNiA2NjIuMDcgNDcyLjc4IDYzMi4xNiA0NzguMDcgNjAwLjk0QzQ3OS40MiA1OTIuOTIgNDg0LjAyIDU3Ni42OCA0NzcuOTUgNTcwLjA2QzQ3Mi43NSA1NjQuMzkgNDI1LjE5IDU2Ny40IDQxNC4zIDU2Ny4zNlpNNjQwLjggMzQ3LjE2QzY0MC44IDMzMi4zMiA2MjguNzcgMzIwLjI5IDYxMy45MyAzMjAuMjlDNTk5LjA5IDMyMC4yOSA1ODcuMDYgMzMyLjMyIDU4Ny4wNiAzNDcuMTZDNTg3LjA2IDM2MiA1OTkuMDkgMzc0LjA0IDYxMy45MyAzNzQuMDRDNjI4Ljc3IDM3NC4wNCA2NDAuOCAzNjIgNjQwLjggMzQ3LjE2WiIvPgogICAgPHBhdGggZmlsbD0iI2ZmZmZmZiIgZD0iTTU4Mi43OCA4Ny45M0w1MTMuOTMgODcuOTNDMzk5LjcgODguMjEgMjg1LjQ1IDg4LjM4IDE3MS4yMiA4Ny45OEMxNDIuMzUgODcuODggMTEzLjk3IDkyLjE1IDEwMi4xMyAxMjMuNjZDOTUuNzEgMTQwLjc1IDk4LjMyIDE2Mi4zIDk4LjMxIDE4MC4zN0M5OC4yNyAyNzYuNTMgOTkuMzYgMzcyLjczIDk4LjI5IDQ2OC44OEM5Ny44NiA1MDcuNDIgMTA4LjM3IDUyMS40NyAxNDkuMDEgNTIxQzE3OS4zOCA1MjAuNjQgMjA5Ljk0IDUyMy4zMiAyNDAuMTkgNTE5LjU4QzMxOC42MiA1MDkuOTEgMzgzLjMgNDUyLjE4IDQyNS4zNiAzODguNjhDNDU4LjE1IDMzOS4xNyA0ODIuNSAyODcuNjcgNTQyLjIgMjY0LjQyUzY3Mi41MyAyNjQuODQgNzAxLjY1IDMyMS43NkM3MTYuODQgMzUxLjQ0IDcxOC41IDM0OS4zOSA3NDguNTkgMzYzLjE3Qzc1Ni4xMyAzNjYuNjMgNzg4LjM4IDM3OC45NiA3ODguNjggMzg2LjY0Qzc4OS4wOCAzOTYuOCA3NjYuNTEgMzkzLjUyIDc2MC45MiAzOTMuMjlDNzI4LjIxIDM5MS45OSA2OTguNyAzOTUuNDQgNjc2LjA4IDQyMi44OEM2NTQuMzkgNDQ5LjE3IDY1NC4yMiA0ODIuOTEgNjUxLjM3IDUxNC45OEM2NDYuOTMgNTY1LjA1IDYzMy44OCA2MzIuMTMgNjA5LjEyIDY3Ny4wMUM2MDYuNTYgNjgxLjY2IDU5NC4xNyA2OTcuMDUgNjAzLjAzIDcwMC41OUM2MTAuNDYgNzAzLjU2IDYyMyA3MDAuMTYgNjMxLjI0IDcwMC40MUM2NjguMjcgNzAxLjUyIDcwOS4zOSA2OTAuMzQgNzQzLjEyIDY3NS41OUM5MDQuNjQgNjA0Ljk1IDk1OS45OCAzOTUuMjYgODgyLjA4IDI0Mi41NUM4MzUuNDkgMTUxLjIyIDczOC4xOCA5My41NSA2MzYuOTEgODguMDdDNjE4Ljk2IDg3LjEgNjAwLjc1IDg3Ljg1IDU4Mi43OCA4Ny45M1pNMzQyLjk3IDc0Ny40N0wyODEuNjggNzQ3LjQ3QzIzOS42NyA3NDcuNSAxOTcuNjUgNzQ2LjkzIDE1NS42NSA3NDcuNDZTOTguNjcgNzUwLjYxIDk4LjM2IDc5NC40OUw5OC4zNiA4NDkuODhDOTguMzggOTAxLjUyIDg5Ljg2IDkzMC42NiAxNTMuOTggOTMwLjQ5QzE4NS4xIDkzMC40MSAyMTcuMjEgOTMzLjA1IDI0Ny44OSA5MjcuMjFDMzIzLjM0IDkxMi44NyAzODUuODggODUwLjcyIDM5OS4xMSA3NzQuODdDNDAwLjI0IDc2OC4zOCA0MDQuMDggNzU0Ljg0IDM5OC45MiA3NDkuNTZDMzk0LjQxIDc0NC45NSAzNTIuNDEgNzQ3LjUgMzQyLjk3IDc0Ny40N1pNNDE0LjMgNTY3LjM2TDM0Ni44NiA1NjcuMzZDMjkyLjQ0IDU2Ny40OSAyMzguMDIgNTY2LjgzIDE4My42MSA1NjcuMTlDMTY2Ljk2IDU2Ny4zMSAxMjkuNSA1NjQuMjEgMTE2LjIgNTcyLjA0Qzk1LjI3IDU4NC4zNSA5OC4zMyA2MDUuNzIgOTguNDIgNjI2LjQ4Qzk4LjQ3IDYzNy45NyA5OC4xMyA2NDkuMzYgOTguNTYgNjYwLjg2Qzk4Ljg5IDY2OS43IDk1LjcgNjgwLjE4IDk4LjQ0IDY4OC43QzEwMS42NyA2OTguNzcgMTM0LjEgNjk0Ljg3IDE0My40NCA2OTQuOTNDMjA3LjU4IDY5NS4zNSAyNzEuNzYgNjk1LjIzIDMzNS45MSA2OTQuNjNDMzY5LjE4IDY5NC4zMiAzOTguNDQgNjk3Ljc0IDQyOC4xNSA2NzkuMTJDNDU1LjM2IDY2Mi4wNyA0NzIuNzggNjMyLjE2IDQ3OC4wNyA2MDAuOTRDNDc5LjQyIDU5Mi45MiA0ODQuMDIgNTc2LjY4IDQ3Ny45NSA1NzAuMDZDNDcyLjc1IDU2NC4zOSA0MjUuMTkgNTY3LjQgNDE0LjMgNTY3LjM2Wk02NDAuOCAzNDcuMTZDNjQwLjggMzMyLjMyIDYyOC43NyAzMjAuMjkgNjEzLjkzIDMyMC4yOUM1OTkuMDkgMzIwLjI5IDU4Ny4wNiAzMzIuMzIgNTg3LjA2IDM0Ny4xNkM1ODcuMDYgMzYyIDU5OS4wOSAzNzQuMDQgNjEzLjkzIDM3NC4wNEM2MjguNzcgMzc0LjA0IDY0MC44IDM2MiA2NDAuOCAzNDcuMTZaIi8+Cjwvc3ZnPg==',
			30
		);

		add_submenu_page(
			PLOVER_FORM_SLUG,
			__( 'Forms', 'plover-form' ),
			__( 'Forms', 'plover-form' ),
			'edit_pages',
			PLOVER_FORM_SLUG,
			array( $this, 'render_form_dashboard' ),
		);

		add_submenu_page(
			PLOVER_FORM_SLUG,
			__( 'Settings', 'plover-form' ),
			__( 'Settings', 'plover-form' ),
			'manage_options',
			'plover-form-settings',
			array( $this, 'render_form_settings' ),
		);
	}

	/**
	 * Render the form dashboard
	 *
	 * @return void
	 */
	public function render_form_dashboard() {
		?>
        <div id="plover-form-dashboard" class="plover-form-admin"></div>
		<?php
	}

	/**
	 * Render the form settings page
	 *
	 * @return void
	 */
	public function render_form_settings() {
		?>
        <div id="plover-form-settings" class="plover-form-admin"></div>
		<?php
	}

	/**
	 * Only localize dashboard data under plover form pages
	 *
	 * @return bool
	 */
	public function should_localize_dashboard_data() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen || ! isset( $screen->id ) ) {
			return false;
		}

		return 'toplevel_page_plover-form' === $screen->id || str_starts_with( $screen->id, 'plover-form_page_' );
	}

	/**
	 * Localize extral dashboard data
	 *
	 * @param mixed $data
	 */
	public function localize_dashboard_data( $data ) {
		if ( $this->is_form_settings_screen() ) {
			$data['settings'] = $this->settings->all();
		}

		return $data;
	}

	/**
	 * Is in plover form dashboard screen
	 *
	 * @return bool
	 */
	public function is_form_dashboard_screen() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen || ! isset( $screen->id ) ) {
			return false;
		}

		return 'toplevel_page_plover-form' === $screen->id;
	}

	/**
	 * Is in plover form settings screen
	 *
	 * @return bool
	 */
	public function is_form_settings_screen() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen || ! isset( $screen->id ) ) {
			return false;
		}

		return 'plover-form_page_plover-form-settings' === $screen->id;
	}

	/**
	 * Register plugin packages
	 *
	 * @return void
	 */
	public function register_packages() {

		foreach ( self::PACKAGES as $package ) {
			$path   = PLOVER_FORM_PLUGIN_PATH . 'assets/js/packages/' . $package;
			$url    = PLOVER_FORM_PLUGIN_URL . 'assets/js/packages/' . $package;
			$handle = "plover-form-{$package}";
			$asset  = array();

			if ( is_file( $path . '/index.min.asset.php' ) ) {
				$asset = require $path . '/index.min.asset.php';
			}

			$ver = $asset['version'] ?? ( plover_form_is_debug() ? time() : PLOVER_FORM_VERSION );

			$style_file = $path . '/style.min.css';
			if ( is_file( $style_file ) ) {
				wp_register_style( $handle, $url . '/style.min.css', [], $ver );
				wp_style_add_data( $handle, 'rtl', 'replace' );
			}

			wp_register_script(
				$handle,
				$url . '/index.min.js',
				$asset['dependencies'] ?? array(),
				$ver,
				false
			);

			wp_set_script_translations( $handle, PLOVER_FORM_SLUG );
		}
	}

}
