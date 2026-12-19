<?php

namespace Plover\Form\Controllers;

use Plover\Form\Flows\Enum\RunStatus;
use Plover\Form\Nest\Router\Auth;
use Plover\Form\Nest\Router\Router;

/**
 * Flow run rest api controller
 *
 * @since 1.0.0
 */
class FlowRun {
	/**
	 * Register flow run rest api
	 */
	public function __construct() {

		$router = new Router( 'plover-form/v1' );
		$router->read( '/flow-runs', [ $this, 'runs' ], [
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
			'status'   => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'search'   => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'flow_id'  => array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'before'   => array(
				'type'              => 'string',
				'format'            => 'date-time',
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => 'rest_validate_request_arg',
			),
			'after'    => array(
				'type'              => 'string',
				'format'            => 'date-time',
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => 'rest_validate_request_arg',
			),
		] )->use( [ Auth::class, 'can_manage_options' ] );
		$router->read( '/flow-runs/(?P<id>[\d]+)', [ $this, 'run' ] )
		       ->use( [ Auth::class, 'can_manage_options' ] );
		$router->delete( '/flow-runs/(?P<id>[\d]+)', [ $this, 'delete' ] )
		       ->use( [ Auth::class, 'can_manage_options' ] );

		$router->register();
	}

	/**
	 * Query flow runs
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_Error|\WP_HTTP_Response|\WP_REST_Response
	 */
	public function runs( $request ) {
		$per_page = (int) ( $request->get_param( 'per_page' ) ?: 10 );
		$page     = (int) ( $request->get_param( 'page' ) ?: 1 );
		$order    = (string) ( $request->get_param( 'order' ) ?: 'DESC' );
		$orderby  = (string) ( $request->get_param( 'orderby' ) ?: 'updated_at' );
		$status   = (string) $request->get_param( 'status' );
		$flow_id  = $request->get_param( 'flow_id' );
		$before   = $this->parse_date( $request->get_param( 'before' ) );
		$after    = $this->parse_date( $request->get_param( 'after' ) );

		$query = \Plover\Form\Flows\Entities\FlowRun::query();
		$query->orderBy( $orderby, $order );

		if ( $flow_id && (int) $flow_id > 0 ) {
			$query->where( 'flow_id', (int) $flow_id );
		}

		if ( ! empty( $status ) ) {
			$statuses = array_values( array_intersect(
				explode( ',', (string) $status ),
				RunStatus::all()
			) );

			$query->whereIn( 'status', $statuses );
		}

		if ( $before ) {
			$query->where( 'updated_at', '<=', $before );
		}

		if ( $after ) {
			$query->where( 'updated_at', '>=', $after );
		}

		$paginator = $query->paginate( $page, $per_page );

		$response = rest_ensure_response( $paginator->items() );

		// Pagination information
		$response->header( 'X-WP-Total', $paginator->total() );
		$response->header( 'X-WP-TotalPages', $paginator->lastPage() );

		return $response;
	}

	/**
	 * Converting an ISO 8601 (UTC) string to a UTC datetime in the database
	 *
	 * @param $value
	 *
	 * @return false|string|null
	 */
	protected function parse_date( $value ) {
		if ( ! is_string( $value ) || $value === '' ) {
			return null;
		}
		try {
			$dt = new \DateTimeImmutable( $value );
		} catch ( \Exception $e ) {
			return null;
		}

		return $dt->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Query single flow run
	 *
	 * @param $request
	 *
	 * @return \WP_Error|\WP_HTTP_Response|\WP_REST_Response
	 */
	public function run( $request ) {
		$id = absint( $request->get_param( 'id' ) );

		$run = \Plover\Form\Flows\Entities\FlowRun::find( $id );
		if ( ! $run ) {
			return rest_ensure_response( new \WP_Error( 404, __( 'Flow run not found.', 'plover-form' ) ) );
		}

		return rest_ensure_response( $run );
	}

	/**
	 * Delete a flow run
	 *
	 * @param $request
	 *
	 * @return \WP_Error|\WP_HTTP_Response|\WP_REST_Response
	 * @throws \Plover\Form\Database\Exception\DBException
	 */
	public function delete( $request ) {
		$id = absint( $request->get_param( 'id' ) );

		$run = \Plover\Form\Flows\Entities\FlowRun::find( $id );
		if ( ! $run ) {
			return rest_ensure_response( new \WP_Error( 404, __( 'Flow run not found.', 'plover-form' ) ) );
		}

		if ( $run->delete() ) {
			return rest_ensure_response( $run->toArray() );
		}

		return rest_ensure_response( new \WP_Error( 500, __( 'Internal server error.', 'plover-form' ) ) );
	}
}
