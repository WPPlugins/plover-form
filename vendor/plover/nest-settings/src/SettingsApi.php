<?php

namespace Plover\Form\Nest\Settings;

use Plover\Form\Nest\Settings\Settings;
use Plover\Form\Nest\Router\Auth;
use Plover\Form\Nest\Router\Router;

/**
 * @since 1.0.0
 */
class SettingsApi {

	/**
	 * Setting store.
	 *
	 * @var Settings
	 */
	protected $settings;

	/**
	 * Create rest api for settings.
	 *
	 * @param Settings $settings
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;

		// Register rest api for settings.
		add_action( 'rest_api_init', [ $this, 'register_reset_api' ] );
	}

	public function register_reset_api() {
		$router = new Router( \Plover\Form\Nest\Config\Facades\Config::get( 'settings.api.namespace' ) );

		$router->create( '/settings/(?P<group>[0-9|a-z|_-]+)', array( $this, 'update_setting_fields' ) )
			->use( array( Auth::class, 'can_manage_options' ) );
		$router->read( '/settings', array( $this, 'get_settings' ) )
			->use( array( Auth::class, 'can_manage_options' ) );
		$router->create( '/settings', array( $this, 'update_setting_groups' ) )
			->use( array( Auth::class, 'can_manage_options' ) );
		$router->delete( '/settings', array( $this, 'reset_settings' ) )
			->use( array( Auth::class, 'can_manage_options' ) );

		$router->register();
	}

	/**
	 * Get all settings
	 *
	 * @param \WP_REST_Request|null $request
	 *
	 * @return \WP_Error|\WP_HTTP_Response|\WP_REST_Response
	 * 
	 * @param mixed $request
	 * 
	 * @since 1.0.2
	 */
	public function get_settings( ?\WP_REST_Request $request ) {
		$group   = sanitize_text_field( $request->get_param( 'group' ) );
		$context = sanitize_text_field( $request->get_param( 'context' ) ?? 'api' );
		if ( ! empty( $group ) ) {
			return rest_ensure_response(
				$this->transform_group_data( $this->settings->group( $group, $context ) )
			);
		}

		$all_groups = $this->settings->all( $context );
		foreach ( $all_groups as $group => $group_data ) {
			$all_groups[$group] = $this->transform_group_data( $group_data );
		}

		return rest_ensure_response( $all_groups );
	}

	/**
	 * Transform group data for rest response
	 * 
	 * @param mixed $group_data
	 * 
	 * @since 1.0.4
	 */
	protected function transform_group_data( $group_data ) {
		foreach( $group_data['fields'] as $field => &$field_args ) {
			$field_args = array_intersect_key( $field_args, array_flip( [ 'default', 'value' ] ) );
		}

		unset( $field_args );
	
		return $group_data;
	}

	/**
	 * Update setting groups
	 *
	 * @param \WP_REST_Request|null $request
	 *
	 * @return \WP_Error|\WP_HTTP_Response|\WP_REST_Response
	 */
	public function update_setting_groups( ?\WP_REST_Request $request ) {
		$groups = $request->get_params();
		if ( ! is_array( $groups ) ) {
			$groups = array();
		}

		$saved = array();

		foreach ( $groups as $group => $enabled ) {
			if ( $this->settings->update( $group, null, $enabled ) ) {
				$saved[ $group ] = $enabled;
			}
		}

		return rest_ensure_response( $saved );
	}

	/**
	 * Update setting fields.
	 *
	 * @param $request
	 *
	 * @return \WP_Error|\WP_HTTP_Response|\WP_REST_Response
	 */
	public function update_setting_fields( ?\WP_REST_Request $request ) {
		$group = strtolower( sanitize_text_field( $request->get_param( 'group' ) ) );
		$fields = $request->get_params();
		$saved = array();

		foreach ( $fields as $id => $value ) {
			if ( $this->settings->update( $group, $id, $value ) ) {
				$saved[ $id ] = $value;
			}
		}

		return rest_ensure_response( $saved );
	}

	/**
	 * Reset settings.
	 *
	 * @param \WP_REST_Request|null $request
	 *
	 * @return \WP_Error|\WP_HTTP_Response|\WP_REST_Response
	 */
	public function reset_settings( ?\WP_REST_Request $request ) {
		$group = sanitize_text_field( $request->get_param( 'group' ) );
		$this->settings->reset( $group );

		return rest_ensure_response( [
			'status' => 'ok'
		] );
	}
}
