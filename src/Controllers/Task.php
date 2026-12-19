<?php

namespace Plover\Form\Controllers;

use Plover\Form\Nest\Router\Auth;
use Plover\Form\Nest\Router\Router;

/**
 * Task rest api controller
 *
 * @since 1.0.0
 */
class Task {
	/**
	 * Register tasks rest api
	 */
	public function __construct() {
		$router = new Router( 'plover-form/v1' );
		$router->read( '/tasks', [ $this, 'tasks' ], [
			'per_page' => array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'page'     => array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'run'      => array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'node'     => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => 'rest_validate_request_arg',
			),
		] )->use( [ Auth::class, 'can_manage_options' ] );
		$router->register();
	}

	/**
	 * Query flow tasks
	 *
	 * @param $request
	 *
	 * @return \WP_Error|\WP_HTTP_Response|\WP_REST_Response
	 */
	public function tasks( $request ) {
		$per_page = (int) ( $request->get_param( 'per_page' ) ?: 20 );
		$page     = (int) ( $request->get_param( 'page' ) ?: 1 );
		$run_id   = (int) $request->get_param( 'run' );
		$node_id  = (string) $request->get_param( 'node' );

		$query = \Plover\Form\Flows\Entities\Task::query();
		$query->orderBy( 'created_at', 'ASC' );

		if ( $run_id ) {
			$query->where( 'run_id', $run_id );
		}

		if ( ! empty( $node_id ) ) {
			$query->where( 'node_id', $node_id );
		}

		$paginator = $query->paginate( $page, $per_page );


		$response = rest_ensure_response( $paginator->items() );

		// Pagination information
		$response->header( 'X-WP-Total', $paginator->total() );
		$response->header( 'X-WP-TotalPages', $paginator->lastPage() );

		return $response;
	}
}