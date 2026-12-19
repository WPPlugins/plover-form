<?php

namespace Plover\Form\Controllers;

use Plover\Form\Flows\Enum\LogLevel;
use Plover\Form\Nest\Router\Auth;
use Plover\Form\Nest\Router\Router;

/**
 * Flow log rest api controller
 *
 * @since 1.0.0
 */
class FlowLog {
	/**
	 * Register flow log rest api
	 */
	public function __construct() {
		$router = new Router( 'plover-form/v1' );
		$router->read( '/flow-logs', [ $this, 'logs' ], [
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
			'status'   => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'order'    => array(
				'type'    => 'string',
				'enum'    => array( 'asc', 'desc' ),
				'default' => 'desc',
			),
			'orderby'  => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => 'rest_validate_request_arg',
			),
		] )->use( [ Auth::class, 'can_manage_options' ] );
		$router->read( '/flow-logs/(?P<id>[\d]+)', [ $this, 'log' ], [
			'id' => array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'validate_callback' => 'rest_validate_request_arg',
			),
		] )->use( [ Auth::class, 'can_manage_options' ] );

		$router->register();
	}

	/**
	 * Query flow logs
	 *
	 * @param $request
	 *
	 * @return \WP_Error|\WP_HTTP_Response|\WP_REST_Response
	 */
	public function logs( $request ) {
		$per_page = (int) ( $request->get_param( 'per_page' ) ?: 20 );
		$page     = (int) ( $request->get_param( 'page' ) ?: 1 );
		$level    = $request->get_param( 'level' );
		$run_id   = (int) $request->get_param( 'run' );
		$orderby  = (string) ( $request->get_param( 'orderby' ) ?: 'created_at' );
		$order    = (string) ( $request->get_param( 'order' ) ?: 'DESC' );

		$query = \Plover\Form\Flows\Entities\FlowLog::query();
		$query->orderBy( $orderby, $order );
		$query->orderBy( 'id', $order );

		if ( ! empty( $level ) ) {
			$levels = array_values( array_intersect(
				explode( ',', strtoupper( (string) $level ) ),
				LogLevel::all()
			) );

			$query->whereIn( 'level', $levels );
		}

		if ( $run_id ) {
			$query->where( 'run_id', $run_id );
		}

		$paginator = $query->paginate( $page, $per_page );

		$response = rest_ensure_response( $paginator->items() );

		// Pagination information
		$response->header( 'X-WP-Total', $paginator->total() );
		$response->header( 'X-WP-TotalPages', $paginator->lastPage() );

		return $response;
	}

	/**
	 * Query single flow log
	 *
	 * @param $request
	 *
	 * @return \WP_Error|\WP_HTTP_Response|\WP_REST_Response
	 */
	public function log( $request ) {
		$id = absint( $request->get_param( 'id' ) );

		$log = \Plover\Form\Flows\Entities\FlowLog::find( $id );
		if ( ! $log ) {
			return rest_ensure_response( new \WP_Error( 404, __( 'Flow log not found.', 'plover-form' ) ) );
		}

		return rest_ensure_response( $log );
	}
}
