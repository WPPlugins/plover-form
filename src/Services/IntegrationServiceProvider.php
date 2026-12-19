<?php

namespace Plover\Form\Services;

use Plover\Form\Integrations\IntegrationRegistry;

/**
 * Bootstrap all integrations
 *
 * @since 1.0.0
 */
class IntegrationServiceProvider extends ServiceProvider {

	/**
	 * @var string[]
	 */
	public $singletons = [
		\Plover\Form\Integrations\IntegrationRegistry::class,
	];

	/**
	 * @var string[]
	 */
	public $aliases = [
		'integrations' => \Plover\Form\Integrations\IntegrationRegistry::class,
	];

	/**
	 * Register all integrations
	 *
	 * @return void
	 */
	public function register() {
		$this->nest->registered( function ( IntegrationRegistry $integrations ) {
			$integrations->register( \Plover\Form\Integrations\Captcha::NAME, \Plover\Form\Integrations\Captcha::class );
			$integrations->register( \Plover\Form\Integrations\Mail::NAME, \Plover\Form\Integrations\Mail::class );
			$integrations->register( \Plover\Form\Integrations\Slack::NAME, \Plover\Form\Integrations\Slack::class );
		} );
	}

	/**
	 * Bootstrap all integrations
	 *
	 * @return void
	 */
	public function boot() {
		// @see https://developer.wordpress.org/reference/functions/register_post_type/#show_in_menu
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );

		// Enqueue form integrations assets
		$this->scripts->enqueue_dashboard_asset( 'plover-form-integrations', array(
			'src'         => PLOVER_FORM_PLUGIN_URL . 'assets/js/form-integrations/index.min.js',
			'path'        => PLOVER_FORM_PLUGIN_PATH . 'assets/js/form-integrations/index.min.js',
			'ver'         => PLOVER_FORM_VERSION,
			'asset'       => PLOVER_FORM_PLUGIN_PATH . 'assets/js/form-integrations/index.min.asset.php',
			'translation' => PLOVER_FORM_SLUG,
			'condition'   => [ $this, 'is_form_integrations_screen' ],
		) );

		$this->styles->enqueue_dashboard_asset( 'plover-form-integrations', array(
			'src'       => PLOVER_FORM_PLUGIN_URL . 'assets/js/form-integrations/style.min.css',
			'path'      => PLOVER_FORM_PLUGIN_PATH . 'assets/js/form-integrations/style.min.css',
			'ver'       => PLOVER_FORM_VERSION,
			'rtl'       => 'replace',
			'condition' => [ $this, 'is_form_integrations_screen' ],
			'deps'      => array( 'wp-components', 'plover-form-utils', 'plover-form-admin' )
		) );

		$this->nest->booted( function ( IntegrationRegistry $integrations ) {
			$integrations->boot();
		} );
	}


	/**
	 * Add plugin integrations menu
	 *
	 * @return void
	 */
	public function admin_menu() {
		add_submenu_page(
			PLOVER_FORM_SLUG,
			__( 'Integrations', 'plover-form' ),
			__( 'Integrations', 'plover-form' ),
			'manage_options',
			'plover-form-integrations',
			array( $this, 'render_form_integrations' ),
		);
	}

	/**
	 * Render the form integrations page
	 *
	 * @return void
	 */
	public function render_form_integrations() {
		?>
        <div id="plover-form-integrations" class="plover-form-admin"></div>
		<?php
	}

	/**
	 * Is in plover form integrations screen
	 *
	 * @return bool
	 */
	public function is_form_integrations_screen() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen || ! isset( $screen->id ) ) {
			return false;
		}

		return 'plover-form_page_plover-form-integrations' === $screen->id;
	}
}
