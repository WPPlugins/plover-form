<?php

namespace Plover\Form\Controllers;

use \Plover\Form\Flows\Entities\FlowRun;
use Plover\Form\Nest\Cache\Facades\Cache;

/**
 * REST endpoint for the plover_form_flow custom post type.
 */
class Flow extends \WP_REST_Posts_Controller {

	/**
	 * Register custom routes
	 *
	 * @return void
	 */
	public function register_routes() {
		parent::register_routes();

		// Get flow filter options
		register_rest_route(
			$this->namespace,
			$this->rest_base . '/filters',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_filter_options' ),
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
			)
		);

		// Get nodes schema
		register_rest_route(
			$this->namespace,
			$this->rest_base . '/nodes/schemas',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_node_schemas' ),
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
			)
		);
	}

	/**
	 * Retrieves the query params for the flow collection.
	 *
	 * @return array Collection parameters.
	 */
	public function get_collection_params() {
		$query_params = parent::get_collection_params();

		$query_params['form'] = array(
			'description'       => __( 'Limit result set to particular form ID.', 'plover-form' ),
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $query_params;
	}

	/**
	 * Retrieves all distinct forms, in order to be used as filters in the list.
	 *
	 * @return \WP_REST_Response Response object on success.
	 */
	public function get_filter_options() {
		$form_ids = $this->get_all_form_post_ids();

		return rest_ensure_response(
			array(
				'forms' => $this->get_form_posts_array( $form_ids ),
			)
		);
	}

	/**
	 * Get node schemas
	 *
	 * @return \WP_REST_Response
	 */
	public function get_node_schemas() {
		$nodes = plover_form( 'nodes' );

		return rest_ensure_response( $nodes->schemas() );
	}

	/**
	 * Get all form post ids
	 *
	 * @return array|mixed
	 */
	private function get_all_form_post_ids() {
		global $wpdb;

		$statuses     = array( 'draft', 'publish' );
		$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

		$form_ids = $wpdb->get_col(
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT DISTINCT post_parent 
		         FROM {$wpdb->posts} 
		         WHERE post_type = %s 
		         AND post_status IN ({$placeholders}) 
		         AND post_parent > 0",
				array_merge(
					array( PLOVER_FORM_FLOW_POST_TYPE ),
					$statuses
				)
			)
		);

		return array_map( 'intval', $form_ids );
	}


	/**
	 * Get form posts array from post IDs
	 *
	 * @param $form_ids
	 *
	 * @return array|array[]
	 */
	private function get_form_posts_array( $form_ids ) {
		if ( empty( $form_ids ) ) {
			return array();
		}

		$source_query = new \WP_Query(
			array(
				'post__in'       => $form_ids,
				'post_status'    => array( 'publish', 'draft', 'trash' ),
				'post_type'      => PLOVER_FORM_POST_TYPE,
				'orderby'        => 'post_title',
				'order'          => 'ASC',
				'posts_per_page' => count( $form_ids ), // Retrieve all in the post_ids array but no more than that.
			)
		);

		return array_map(
			static function ( $post ) {
				$permalink = get_permalink( $post->ID );
				if ( $permalink === false ) {
					$permalink = '';
				}
				$status = get_post_status( $post );
				$title  = get_the_title( $post->ID );
				if ( 'trash' === $status ) {
					$title = sprintf( /* translators: %s: post title */ __( '(trashed) %s', 'plover-form' ), $title );
				}

				return array(
					'id'    => $post->ID,
					'title' => $title,
					'url'   => $permalink,
				);
			},
			$source_query->posts
		);
	}

	/**
	 * Adds the additional fields to the item's schema.
	 *
	 * @return array
	 */
	public function get_item_schema() {
		$schema = parent::get_item_schema();

		// Remove fields that are not relevant to submission record.
		foreach ( array( 'link', 'password', 'template', 'excerpt' ) as $key ) {
			if ( isset( $schema['properties'][ $key ] ) ) {
				unset( $schema['properties'][ $key ] );
			}
		}

		$schema['properties']['form_title'] = array(
			'description' => __( 'The title of form.', 'plover-form' ),
			'type'        => 'string',
			'context'     => array( 'view', 'edit', 'embed' ),
			'arg_options' => array(
				'sanitize_callback' => 'sanitize_text_field',
			),
			'readonly'    => true,
		);

		$schema['properties']['edit_form_url'] = array(
			'description' => __( 'The URL to edit the form.', 'plover-form' ),
			'type'        => 'string',
			'context'     => array( 'view', 'edit', 'embed' ),
			'arg_options' => array(
				'sanitize_callback' => 'sanitize_text_field',
			),
			'readonly'    => true,
		);

		$schema['properties']['trigger_type'] = array(
			'description' => __( 'The trigger type of flow.', 'plover-form' ),
			'type'        => 'string',
			'context'     => array( 'view', 'edit', 'embed' ),
			'arg_options' => array(
				'sanitize_callback' => 'sanitize_text_field',
			),
			'readonly'    => true,
		);

		return $schema;
	}

	/**
	 * Prepares the item for the REST response.
	 *
	 * @param $item
	 * @param $request
	 *
	 * @return \WP_Error|\WP_HTTP_Response|\WP_REST_Response
	 */
	public function prepare_item_for_response( $item, $request ) {
		$response = parent::prepare_item_for_response( $item, $request );
		$data     = $response->get_data();
		$fields   = $this->get_fields_for_response( $request );

		$flow = get_post( $item->ID );
		if ( ! $flow ) {
			return rest_ensure_response( $response );
		}

		if ( $flow->post_parent > 0 && rest_is_field_included( 'form_title', $fields ) ) {
			$data['form_title'] = \get_the_title( (int) $flow->post_parent );
		}

		if ( $flow->post_parent > 0 && rest_is_field_included( 'edit_form_url', $fields ) ) {
			$data['edit_form_url'] = \get_edit_post_link( (int) $flow->post_parent, 'raw' );
		}

		if ( rest_is_field_included( 'trigger_type', $fields ) ) {
			$data['trigger_type'] = get_post_meta( $item->ID, '_pf_trigger_type', true );
		}

		$response->set_data( $data );

		return rest_ensure_response( $response );
	}

	/**
	 * Filters the query arguments for the flow collection.
	 *
	 * @param array $prepared_args Key value array of query var to query value.
	 * @param \WP_REST_Request $request The request used.
	 *
	 * @return array Modified query arguments.
	 */
	protected function prepare_items_query( $prepared_args = array(), $request = null ) {
		$prepared_args = parent::prepare_items_query( $prepared_args, $request );
		$form          = $request->get_param( 'form' );
		if ( $form > 0 ) {
			$prepared_args['post_parent'] = $form;
		}

		return $prepared_args;
	}

	/**
	 * Return a collection of flows.
	 *
	 * We override this to compute dashboard aggregate fields in a single pass.
	 *
	 * @param $request
	 *
	 * @return \WP_Error|\WP_REST_Response
	 */
	public function get_items( $request ) {
		$response = parent::get_items( $request );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$flows_context = (string) $request->get_param( 'plover_flow_context' );
		if ( 'dashboard' !== $flows_context ) {
			return $response;
		}

		$flows = $response->get_data();
		if ( ! is_array( $flows ) || empty( $flows ) ) {
			return $response;
		}

		$flow_ids = array();
		foreach ( $flows as $flow ) {
			if ( isset( $flow['id'] ) ) {
				$flow_ids[] = (int) $flow['id'];
			}
		}

		$runs_count_by_flow_id = $this->get_runs_count_by_flow_id( $flow_ids );

		foreach ( $flows as &$flow ) {
			$flow_id            = isset( $flow['id'] ) ? (int) $flow['id'] : 0;
			$flow['runs_count'] = (int) ( $runs_count_by_flow_id[ $flow_id ] ?? 0 );
		}

		$response->set_data( $flows );

		return $response;
	}

	/**
	 * Batch compute flow run counts for a list of flow IDs.
	 *
	 * @param array $flow_ids
	 *
	 * @return array
	 */
	private function get_runs_count_by_flow_id( array $flow_ids ): array {
		$flow_ids = array_values( array_unique( array_filter( array_map( 'absint', $flow_ids ) ) ) );
		if ( empty( $flow_ids ) ) {
			return array();
		}

		$cache_key = 'run_counts_' . md5( implode( ',', $flow_ids ) );
		$cached    = wp_cache_get( $cache_key, PLOVER_FORM_CACHE_GROUP );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$rows = FlowRun::query()
		               ->select( [
			               'flow_id',
			               [ 'raw' => 'COUNT(*) AS total' ],
		               ] )
		               ->whereIn( 'flow_id', $flow_ids )
		               ->groupBy( 'flow_id' )
		               ->getRaw();

		$counts_by_flow_id = array();
		foreach ( (array) $rows as $row ) {
			$counts_by_flow_id[ (int) $row['flow_id'] ] = (int) $row['total'];
		}

		if ( $cache_key ) {
			wp_cache_set( $cache_key, $counts_by_flow_id, PLOVER_FORM_CACHE_GROUP, 60 ); // 60 seconds.
		}

		return $counts_by_flow_id;
	}
}
