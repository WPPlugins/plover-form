<?php

namespace Plover\Form\Controllers;

/**
 * REST endpoint for the plover_form custom post type.
 */
class Form extends \WP_REST_Posts_Controller {

	/**
	 * Whether the current request filters by has_submissions.
	 *
	 * @var bool
	 */
	private $has_submissions_filter = true;

	/**
	 * Registers the routes for the objects of the controller.
	 */
	public function register_routes() {
		parent::register_routes();

		// Get form status counts.
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/status-counts',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
				'callback'            => array( $this, 'get_status_counts' ),
			)
		);
	}

	/**
	 * Retrieves per-status counts for the plover_form post type.
	 *
	 * Users who can edit others' forms (e.g. admins and editors) receive
	 * site-wide counts via wp_count_posts(). Users who cannot (e.g. authors)
	 * receive counts scoped to the forms they authored, so aggregate counts of
	 * other users' forms are not leaked.
	 *
	 * @return \WP_REST_Response Response object with status counts.
	 */
	public function get_status_counts() {
		$post_type_object = get_post_type_object( $this->post_type );

		if ( $post_type_object && current_user_can( $post_type_object->cap->edit_others_posts ) ) {
			$counts = (array) wp_count_posts( $this->post_type );
		} else {
			$counts = $this->get_status_counts_for_author( get_current_user_id() );
		}

		$publish = (int) ( $counts['publish'] ?? 0 );
		$draft   = (int) ( $counts['draft'] ?? 0 );
		$pending = (int) ( $counts['pending'] ?? 0 );
		$future  = (int) ( $counts['future'] ?? 0 );
		$private = (int) ( $counts['private'] ?? 0 );
		$trash   = (int) ( $counts['trash'] ?? 0 );

		return rest_ensure_response(
			array(
				'all'     => $publish + $draft + $pending + $future + $private,
				'publish' => $publish,
				'draft'   => $draft,
				'pending' => $pending,
				'future'  => $future,
				'private' => $private,
				'trash'   => $trash,
			)
		);
	}

	/**
	 * Count forms authored by a specific user, grouped by post status.
	 *
	 * The wp_count_posts() function cannot be scoped by author (its second argument is a
	 * permission level, not query args), so a direct query is used to mirror its
	 * shape while restricting results to a single author. The result is
	 * user-scoped and computed by a single grouped aggregate run once per request
	 * (the dashboard preloads this endpoint), so it is intentionally not cached --
	 * unlike get_entries_count_by_form_id(), whose lookup is shared across forms
	 * and benefits from a short-lived cache.
	 *
	 * @param int $author_id User ID to scope the counts to.
	 *
	 * @return array<string,int> Map of post_status => count.
	 */
	private function get_status_counts_for_author( int $author_id ): array {
		global $wpdb;

		// Intentionally uncached: the result is user-scoped and computed once per request.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_status, COUNT(1) AS num_posts
				FROM {$wpdb->posts}
				WHERE post_type = %s
				  AND post_author = %d
				GROUP BY post_status",
				$this->post_type,
				$author_id
			)
		);

		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ $row->post_status ] = (int) $row->num_posts;
		}

		return $counts;
	}

	/**
	 * Add opt-in dashboard fields.
	 *
	 * @return array
	 */
	public function get_collection_params() {
		$params = parent::get_collection_params();

		$params['plover_form_context'] = array(
			'description'       => __( 'Request context for plover Forms. Use "dashboard" to include dashboard-only fields.', 'plover-form' ),
			'type'              => 'string',
			'default'           => '',
			'enum'              => array( '', 'dashboard' ),
			'sanitize_callback' => 'sanitize_key',
		);

		$params['has_submission'] = array(
			'description'       => __( 'Filter forms by whether they have submission. "true" returns only forms with submission, "false" returns only forms without.', 'plover-form' ),
			'type'              => 'string',
			'enum'              => array( '', 'true', 'false' ),
			'default'           => '',
			'sanitize_callback' => 'sanitize_key',
		);

		return $params;
	}

	/**
	 * Return a collection of forms.
	 *
	 * We override this to compute dashboard aggregate fields in a single pass.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_items( $request ) {
		$has_submissions = (string) $request->get_param( 'has_submissions' );
		if ( '' !== $has_submissions ) {
			$this->has_submissions_filter = ( 'true' === $has_submissions );
			add_filter( 'posts_clauses', array( $this, 'filter_by_submissions' ), 10, 2 );
		}

		$response = parent::get_items( $request );

		if ( '' !== $has_submissions ) {
			remove_filter( 'posts_clauses', array( $this, 'filter_by_submissions' ), 10 );
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$forms_context = (string) $request->get_param( 'plover_form_context' );
		if ( 'dashboard' !== $forms_context ) {
			return $response;
		}

		$forms = $response->get_data();
		if ( ! is_array( $forms ) || empty( $forms ) ) {
			return $response;
		}

		$form_ids = array();
		foreach ( $forms as $form ) {
			if ( isset( $form['id'] ) ) {
				$form_ids[] = (int) $form['id'];
			}
		}

		$submissions_count_by_form_id = $this->get_submissions_count_by_form_id( $form_ids );

		foreach ( $forms as &$form ) {
			$form_id                   = isset( $form['id'] ) ? (int) $form['id'] : 0;
			$form['submissions_count'] = (int) ( $submissions_count_by_form_id[ $form_id ] ?? 0 );
			if ( $form_id ) {
				$form['edit_url'] = get_edit_post_link( $form_id, 'raw' );
			}
		}

		$response->set_data( $forms );

		return $response;
	}

	/**
	 * Prepares a single post output for response.
	 *
	 * @param \WP_Post $item Post object.
	 * @param \WP_REST_Request $request Request object.
	 *
	 * @return \WP_REST_Response Response object.
	 */
	public function prepare_item_for_response( $item, $request ) {
		$response      = parent::prepare_item_for_response( $item, $request );
		$forms_context = (string) $request->get_param( 'plover_form_context' );
		if ( 'dashboard' !== $forms_context ) {
			return $response;
		}

		$data    = $response->get_data();
		$form_id = isset( $data['id'] ) ? (int) $data['id'] : 0;
		if ( $form_id ) {
			$data['edit_url'] = get_edit_post_link( $form_id, 'raw' );
		}

		$response->set_data( $data );

		return $response;
	}

	/**
	 * Filter posts_clauses to include/exclude forms that have submission records.
	 *
	 * @param $clauses
	 * @param $query
	 *
	 * @return mixed
	 */
	public function filter_by_submissions( $clauses, $query ) {
		global $wpdb;

		// Only modify the query for plover_form post type.
		if ( $query->get( 'post_type' ) !== $this->post_type ) {
			return $clauses;
		}

		$record_type = PLOVER_FORM_RECORD_POST_TYPE;
		$operator    = $this->has_submissions_filter ? 'EXISTS' : 'NOT EXISTS';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$subquery = $wpdb->prepare(
			"SELECT 1 FROM {$wpdb->posts} AS record
			WHERE record.post_parent = {$wpdb->posts}.ID
			AND record.post_type = %s
			AND record.post_status IN (%s, %s)",
			$record_type,
			'publish',
			'draft'
		);

		$clauses['where'] .= " AND $operator ($subquery)";

		return $clauses;
	}

	/**
	 * Batch compute submission counts for a list of form IDs.
	 *
	 * @param int[] $form_ids Form IDs to count submissions for.
	 *
	 * @return array<int,int> Map of form_id => count
	 */
	private function get_submissions_count_by_form_id( array $form_ids ): array {
		global $wpdb;

		$form_ids = array_values( array_unique( array_filter( array_map( 'absint', $form_ids ) ) ) );
		if ( empty( $form_ids ) ) {
			return array();
		}

		// Count only "inbox-visible" submission statuses.
		// Note: This is about submission (records) statuses, not form post statuses (publish/draft/pending/future/private).
		$statuses = array( 'publish', 'draft' );

		// Cache the grouped counts briefly to avoid repeated DB hits (e.g. on reload / concurrent requests).
		sort( $form_ids );
		$cache_key = 'submission_counts_' . md5( implode( ',', $form_ids ) . '|' . implode( ',', $statuses ) );
		$cached    = wp_cache_get( $cache_key, PLOVER_FORM_CACHE_GROUP );
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$args = array_merge( array( PLOVER_FORM_RECORD_POST_TYPE ), $form_ids, $statuses );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows              = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_parent, COUNT(1) AS entry_count
				FROM {$wpdb->posts}
				WHERE post_type = %s
				  AND post_parent IN (" . implode( ',', array_fill( 0, count( $form_ids ), '%d' ) ) . ')
				  AND post_status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')
				GROUP BY post_parent',
				$args
			)
		);
		$counts_by_form_id = array();
		foreach ( (array) $rows as $row ) {
			$counts_by_form_id[ (int) $row->post_parent ] = (int) $row->entry_count;
		}

		if ( $cache_key ) {
			wp_cache_set( $cache_key, $counts_by_form_id, PLOVER_FORM_CACHE_GROUP, 60 ); // 60 seconds.
		}

		return $counts_by_form_id;
	}
}
