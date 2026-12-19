<?php

/*
 * Plugin Name:         Plover Form
 * Plugin URI:          https://wpplover.com/plugins/plover-form
 * Description:         Build forms entirely out of WordPress blocks. No shortcodes, no heavy page builders – just pure block‑editor power.
 * Author:              WP Plover
 * Author URI:          https://www.wpplover.com
 * Version:             1.0.0
 * Requires at least:   7.0
 * Requires PHP:        7.4
 * License:             GPLv2
 * License URI:         https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:         plover-form
 */
// Exit if accessed directly.
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Defining plugin constants.
defined( 'PLOVER_FORM_SLUG' ) || define( 'PLOVER_FORM_SLUG', 'plover-form' );
defined( 'PLOVER_FORM_VERSION' ) || define( 'PLOVER_FORM_VERSION', '1.0.0' );
defined( 'PLOVER_FORM_DB_VERSION' ) || define( 'PLOVER_FORM_DB_VERSION', '1.0.0' );
defined( 'PLOVER_FORM_POST_TYPE' ) || define( 'PLOVER_FORM_POST_TYPE', 'plover_form' );
defined( 'PLOVER_FORM_RECORD_POST_TYPE' ) || define( 'PLOVER_FORM_RECORD_POST_TYPE', 'plover_form_record' );
defined( 'PLOVER_FORM_FLOW_POST_TYPE' ) || define( 'PLOVER_FORM_FLOW_POST_TYPE', 'plover_form_flow' );
defined( 'PLOVER_FORM_CACHE_GROUP' ) || define( 'PLOVER_FORM_CACHE_GROUP', 'plover_form' );
defined( 'PLOVER_FORM_PLUGIN_PATH' ) || define( 'PLOVER_FORM_PLUGIN_PATH', trailingslashit( plugin_dir_path( __FILE__ ) ) );
defined( 'PLOVER_FORM_PLUGIN_URL' ) || define( 'PLOVER_FORM_PLUGIN_URL', trailingslashit( plugin_dir_url( __FILE__ ) ) );
defined( 'PLOVER_FORM_LANG_DIR' ) || define( 'PLOVER_FORM_LANG_DIR', PLOVER_FORM_PLUGIN_PATH . 'languages' );
// Require autoload file.
require_once PLOVER_FORM_PLUGIN_PATH . 'vendor/autoload.php';
if ( function_exists( 'plover_form_fs' ) ) {
    plover_form_fs()->set_basename( false, __FILE__ );
} else {
    if ( !function_exists( 'plover_form_fs' ) ) {
        // Create a helper function for easy SDK access.
        function plover_form_fs() {
            global $plover_form_fs;
            if ( !isset( $plover_form_fs ) ) {
                // SDK is auto-loaded through Composer
                $plover_form_fs = fs_dynamic_init( array(
                    'id'               => '48852',
                    'slug'             => 'plover-form',
                    'type'             => 'plugin',
                    'public_key'       => 'pk_921cca37f18a766191ac5e7b20e4c',
                    'is_premium'       => false,
                    'premium_suffix'   => 'Premium',
                    'has_addons'       => false,
                    'has_paid_plans'   => true,
                    'is_org_compliant' => true,
                    'has_affiliation'  => 'selected',
                    'menu'             => array(
                        'slug' => 'plover-form',
                    ),
                    'is_live'          => true,
                ) );
            }
            return $plover_form_fs;
        }

        // Init Freemius.
        plover_form_fs();
        // Signal that SDK was initiated.
        do_action( 'plover_form_fs_loaded' );
    }
    // Set Freemius plugin icon
    plover_form_fs()->add_filter( 'plugin_icon', function () {
        return PLOVER_FORM_PLUGIN_PATH . 'assets/images/plover-form.png';
    } );
    // Require action scheduler
    $plover_form_as_file = PLOVER_FORM_PLUGIN_PATH . 'inc/action-scheduler/action-scheduler.php';
    if ( file_exists( $plover_form_as_file ) ) {
        require_once $plover_form_as_file;
    }
    // Plugin activation actions
    register_activation_hook( __FILE__, function () {
        // create or update database
        \Plover\Form\Database\Schema::install();
    } );
    // Check database update
    add_action( 'plugins_loaded', array(\Plover\Form\Database\Schema::class, 'update'), 20 );
    // Boot our plugin
    $plover_form_bootstrap = new \Plover\Form\Nest\Bootstrap();
    $plover_form_bootstrap->withProviders( [
        \Plover\Form\Nest\Cache\CacheServiceProvider::class,
        \Plover\Form\Nest\Config\ConfigServiceProvider::class,
        \Plover\Form\Nest\Settings\SettingsServiceProvider::class,
        \Plover\Form\Nest\Assets\AssetsServiceProvider::class,
        \Plover\Form\Services\PluginServiceProvider::class,
        \Plover\Form\Services\IntegrationServiceProvider::class,
        \Plover\Form\Services\FormServiceProvider::class,
        \Plover\Form\Services\BlockServiceProvider::class,
        \Plover\Form\Services\FlowServiceProvider::class
    ] );
    $plover_form_bootstrap->boot();
}