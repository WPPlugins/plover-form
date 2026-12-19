<?php

namespace Plover\Form\Controllers;

/**
 * REST endpoint for the plover_form_record custom post type.
 */
class Record extends \WP_REST_Posts_Controller {
	/**
	 * Number of records loaded into memory at once while exporting.
	 */
	const BULK_EXPORT_BATCH_SIZE = 100;

	/**
	 * Temporary storage for the source filter ID used in query modifications.
	 *
	 * @var int|null
	 */
	private $temp_source_filter_id;

	/**
	 * Cached SQL fragments for source filtering, to avoid recomputing per filter hook.
	 *
	 * @var array{join: string, where: string}|null
	 */
	private $temp_source_filter_sql;

	/**
	 * Register custom routes
	 *
	 * @return void
	 */
	public function register_routes() {
		parent::register_routes();

		// Mark record as read/unread endpoint.
		register_rest_route(
			$this->namespace,
			$this->rest_base . '/(?P<id>\d+)/read',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'update_read_status' ),
				'permission_callback' => array( $this, 'update_item_permissions_check' ),
				'args'                => array(
					'id'        => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'is_unread' => array(
						'type'              => 'boolean',
						'required'          => true,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			$this->rest_base . '/filters',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_filter_options' ),
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
			)
		);

		// Empty trash or delete spam
		register_rest_route( $this->namespace, $this->rest_base . '/trash', [
			'methods'             => \WP_REST_Server::DELETABLE, // DELETE
			'callback'            => array( $this, 'delete_posts_by_status' ),
			'permission_callback' => array( $this, 'delete_items_permissions_check' ),
			'args'                => $this->get_bulk_scope_args( [ 'trash', 'spam' ], 'trash' ),
		] );

		// Get optimized status counts.
		register_rest_route(
			$this->namespace,
			$this->rest_base . '/counts',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => array( $this, 'get_items_permissions_check' ),
				'callback'            => array( $this, 'get_status_counts' ),
				'args'                => array(
					'search'    => array(
						'description'       => __( 'Limit results to those matching a string.', 'plover-form' ),
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => 'rest_validate_request_arg',
					),
					'parent'    => array(
						'description'       => __( 'Limit results to those of a specific parent ID.', 'plover-form' ),
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
						'validate_callback' => 'rest_validate_request_arg',
					),
					'before'    => array(
						'description'       => __( 'Limit results to record published before a given ISO8601 compliant date.', 'plover-form' ),
						'type'              => 'string',
						'format'            => 'date-time',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => 'rest_validate_request_arg',
					),
					'after'     => array(
						'description'       => __( 'Limit results to record published after a given ISO8601 compliant date.', 'plover-form' ),
						'type'              => 'string',
						'format'            => 'date-time',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => 'rest_validate_request_arg',
					),
					'is_unread' => array(
						'description'       => __( 'Limit results to read or unread records.', 'plover-form' ),
						'type'              => 'boolean',
						'sanitize_callback' => 'rest_sanitize_boolean',
						'validate_callback' => 'rest_validate_request_arg',
					),
					'source'    => array(
						'description'       => __( 'Limit results to record submitted from a specific source post ID.', 'plover-form' ),
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
						'validate_callback' => 'rest_validate_request_arg',
					),
				),
			)
		);

		// Export records
		register_rest_route(
			$this->namespace,
			$this->rest_base . '/export',
			array(
				'methods'             => \WP_REST_Server::EDITABLE,
				'permission_callback' => array( $this, 'export_items_permissions_check' ),
				'callback'            => array( $this, 'export_posts' ),
				'args'                => $this->get_bulk_scope_args( [
					'trash',
					'spam',
					'draft',
					'publish',
					'draft,publish',
					'publish,draft',
				], 'publish' ),
			)
		);
	}

	/**
	 * Retrieves the query params for the record collection.
	 *
	 * @return array Collection parameters.
	 */
	public function get_collection_params() {
		$query_params = parent::get_collection_params();

		// Add parent related query parameters since the `record` post type is not hierarchical, but
		// it uses the `parent` field to store the ID of the post/page where the record was created.
		$query_params['parent']    = array(
			'description' => __( 'Limit result set to items with particular parent IDs.', 'plover-form' ),
			'type'        => 'array',
			'items'       => array(
				'type' => 'integer',
			),
			'default'     => array(),
		);
		$query_params['source']    = array(
			'description'       => __( 'Limit result set to record submitted from a particular source post ID.', 'plover-form' ),
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'validate_callback' => 'rest_validate_request_arg',
		);
		$query_params['is_unread'] = array(
			'description'       => __( 'Limit result set to read or unread record items.', 'plover-form' ),
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'validate_callback' => 'rest_validate_request_arg',
		);
		$query_params['is_test']   = array(
			'description'       => __( 'Limit result set to test responses (from form preview) or exclude them.', 'plover-form' ),
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'validate_callback' => 'rest_validate_request_arg',
		);

		return $query_params;
	}

	/**
	 * Updates the read/unread status of a record item.
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_Error|\WP_HTTP_Response|\WP_REST_Response
	 */
	public function update_read_status( $request ) {
		$post_id   = $request->get_param( 'id' );
		$is_unread = $request->get_param( 'is_unread' );

		$record = \Plover\Form\Forms\Record::from_post( $post_id );
		if ( is_wp_error( $record ) ) {
			return $record;
		}

		$success = $is_unread ? $record->mark_as_unread() : $record->mark_as_read();

		\Plover\Form\Forms\Record::recalculate_unread_count();
		if ( ! $success ) {
			return new \WP_Error(
				'rest_cannot_update',
				__( 'Failed to update record read status.', 'plover-form' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response(
			array(
				'id'        => $post_id,
				'is_unread' => $record->is_unread(),
				'count'     => \Plover\Form\Forms\Record::get_unread_count(),
			)
		);
	}

	/**
	 * Retrieves status counts for inbox, spam, and trash.
	 *
	 * @param \WP_REST_Request $request Full data about the request.
	 *
	 * @return \WP_REST_Response Response object on success.
	 */
	public function get_status_counts( $request ) {
		global $wpdb;

		$search    = $request->get_param( 'search' );
		$parent    = $request->get_param( 'parent' );
		$source    = $request->get_param( 'source' );
		$before    = $request->get_param( 'before' );
		$after     = $request->get_param( 'after' );
		$is_unread = $request->get_param( 'is_unread' );

		$join_clause      = '';
		$where_conditions = array( $wpdb->prepare( "{$wpdb->posts}.post_type = %s", $this->post_type ) );

		if ( ! empty( $search ) ) {
			$search_like        = '%' . $wpdb->esc_like( $search ) . '%';
			$where_conditions[] = $wpdb->prepare( "({$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_content LIKE %s)", $search_like, $search_like );
		}

		if ( ! empty( $parent ) ) {
			$where_conditions[] = $wpdb->prepare( "{$wpdb->posts}.post_parent = %d", $parent );
		}

		if ( ! empty( $source ) ) {
			$source_sql         = \Plover\Form\Forms\Record::get_source_filter_sql( absint( $source ) );
			$join_clause        .= $source_sql['join'];
			$where_conditions[] = $source_sql['where'];
		}

		if ( ! empty( $before ) ) {
			$where_conditions[] = $wpdb->prepare( "{$wpdb->posts}.post_date <= %s", $before );
		}

		if ( ! empty( $after ) ) {
			$where_conditions[] = $wpdb->prepare( "{$wpdb->posts}.post_date >= %s", $after );
		}

		if ( null !== $is_unread ) {
			$comment_status     = $is_unread ? \Plover\Form\Forms\Record::STATUS_UNREAD : \Plover\Form\Forms\Record::STATUS_READ;
			$where_conditions[] = $wpdb->prepare( "{$wpdb->posts}.comment_status = %s", $comment_status );
		}

		$where_clause = implode( ' AND ', $where_conditions );

		// Execute single query with CASE statements for all status counts.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts = $wpdb->get_row(
			"SELECT
			SUM(CASE WHEN {$wpdb->posts}.post_status IN ('publish', 'draft') THEN 1 ELSE 0 END) as inbox,
			SUM(CASE WHEN {$wpdb->posts}.post_status = 'spam' THEN 1 ELSE 0 END) as spam,
			SUM(CASE WHEN {$wpdb->posts}.post_status = 'trash' THEN 1 ELSE 0 END) as trash
			FROM {$wpdb->posts}
			{$join_clause}
			WHERE {$where_clause}",
			ARRAY_A
		);
		// phpcs:enable

		$result = array(
			'inbox' => (int) ( $counts['inbox'] ?? 0 ),
			'spam'  => (int) ( $counts['spam'] ?? 0 ),
			'trash' => (int) ( $counts['trash'] ?? 0 ),
		);

		return rest_ensure_response( $result );
	}

	/**
	 * Export records as CSV file.
	 *
	 * @param \WP_REST_Request $request Full data about the request.
	 *
	 * @return \WP_REST_Response|void Response object on success.
	 */
	public function export_posts( $request ) {
		$status = sanitize_key( $request->get_param( 'status' ) );

		// A `post_ids` that sanitizes to nothing must not fall through to "export all".
		if ( $request->has_param( 'post_ids' ) && empty( (array) $request->get_param( 'post_ids' ) ) ) {
			return new \WP_REST_Response( array( 'error' => __( 'No valid records to export.', 'plover-form' ) ), 400 );
		}

		$limit      = $request->get_param( 'limit' );
		$limit      = is_numeric( $limit ) ? (int) $limit : 0;
		$batch_size = self::BULK_EXPORT_BATCH_SIZE;

		$record_ids = \Plover\Form\Forms\Record::query_ids( array(
			'status'    => $status,
			'post_ids'  => (array) $request->get_param( 'post_ids' ),
			'search'    => $request->get_param( 'search' ),
			'parent'    => $request->get_param( 'parent' ),
			'before'    => $request->get_param( 'before' ),
			'after'     => $request->get_param( 'after' ),
			'source'    => $request->get_param( 'source' ),
			'is_unread' => $request->get_param( 'is_unread' ),
			'limit'     => $limit > 0 ? $limit : - 1,
		) );

		//Generate export rows
		$rows = $this->generate_export_rows( $record_ids, $batch_size, $limit );
		if ( ! $rows->valid() ) {
			return new \WP_REST_Response( array( 'error' => __( 'Could not export your records. Please try again.', 'plover-form' ) ), 500 );
		}

		$filename = sprintf(
			'%s - %s.csv',
			sprintf(
			/* translators: 1: Site title; Used to craft the export filename, eg "MySite - Plover Form Records" */
				__( '%1$s - Plover Form Records', 'plover-form' ),
				sanitize_file_name( get_bloginfo( 'name' ) ),
			),
			plover_form_current_time()
		);

		// Forces the download of the CSV instead of echoing
		header( 'Content-Disposition: attachment; filename=' . $filename );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );
		header( 'Content-Type: text/csv; charset=utf-8' );
		// Lets the dashboard show a percentage, since a streamed file has no Content-Length.
		header( 'X-Plover-Form-Export-Count: ' . count( $record_ids ) );

		$output = fopen( 'php://output', 'w' );

		foreach ( $rows as $row ) {
			$row = array_map( array( $this, 'esc_csv' ), $row );
			fputcsv( $output, $row, ',', '"', '' );
		}

		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit( 0 );
	}

	/**
	 * Escape a string to be used in a CSV context
	 *
	 * Malicious input can inject formulas into CSV files, opening up the possibility for phishing attacks and
	 * disclosure of sensitive information.
	 *
	 * Additionally, Excel exposes the ability to launch arbitrary commands through the DDE protocol.
	 *
	 * @see https://www.contextis.com/en/blog/comma-separated-vulnerabilities
	 *
	 * @param string $value - the CSV field.
	 *
	 * @return string
	 */
	public function esc_csv( $value ) {
		$active_content_triggers = array( '=', '+', '-', '@' );

		if ( $value && in_array( mb_substr( $value, 0, 1 ), $active_content_triggers, true ) ) {
			$value = "'" . $value;
		}

		return $value;
	}

	/**
	 * Yields the header row, then one row per response.
	 *
	 * @param $ids
	 * @param $batch_size
	 * @param $limit
	 *
	 * @return \Generator<array> Yields nothing when no response qualifies.
	 */
	private function generate_export_rows( $ids, $batch_size, $limit ) {
		$is_first_row = true;
		foreach ( $this->generate_export_batches( $ids, $batch_size, $limit ) as $record_id => $record ) {
			$row = $this->get_export_row( $record_id, $record );
			if ( $is_first_row ) {
				$is_first_row = false;
				yield array_keys( $row );
			}
			yield array_values( $row );
		}
	}

	/**
	 * Yields Record objects keyed by ID, dropping each batch from memory before loading the next.
	 *
	 * @param $ids
	 * @param $batch_size
	 * @param $limit
	 *
	 * @return \Generator
	 */
	private function generate_export_batches( $ids, $batch_size, $limit ) {
		if ( $batch_size < 1 ) {
			$batch_size = self::BULK_EXPORT_BATCH_SIZE;
		}

		$total   = count( $ids );
		$yielded = 0;

		for ( $offset = 0; $offset < $total; $offset += $batch_size ) {
			$batch = array_slice( $ids, $offset, $batch_size );

			// Store all of these post objects and their meta data into the object cache at once
			_prime_post_caches( $batch, false, true );

			try {
				foreach ( $batch as $record_id ) {
					$record = \Plover\Form\Forms\Record::from_post( $record_id );
					if ( ! $record instanceof \Plover\Form\Forms\Record ) {
						continue;
					}

					yield $record_id => $record;

					if ( $limit > 0 && ++ $yielded >= $limit ) {
						return;
					}
				}
			} finally {
				if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) ) {
					wp_cache_flush_runtime();
				}
			}
		};
	}

	/**
	 * Returns one record's export row, keyed by column name.
	 *
	 * @param $record_id
	 * @param $record \Plover\Form\Forms\Record
	 *
	 * @return array
	 */
	private function get_export_row( $record_id, $record ) {
		$compiled_fields    = $record->get_compiled_fields( 'csv', 'label-value' );
		$prefix_meta_fields = ' '; // Prefix all meta fields with a space to ensure that they don't clash with form field names.

		$row = array(
			$prefix_meta_fields . __( 'ID', 'plover-form' )         => $record_id,
			$prefix_meta_fields . __( 'Date', 'plover-form' )       => $record->get_time(),
			$prefix_meta_fields . __( 'Source', 'plover-form' )     => $record->get_source_title(),
			$prefix_meta_fields . __( 'Source URL', 'plover-form' ) => $record->get_source_short_permalink(),
		);

		foreach ( $compiled_fields as $field_name => $field_value ) {
			$row[ $field_name ] = $field_value;
		}

		// Convert null values to empty strings for proper CSV/export formatting.
		$row[ $prefix_meta_fields . __( 'IP Address', 'plover-form' ) ]   = $record->get_ip_address() ?? '';
		$row[ $prefix_meta_fields . __( 'Country code', 'plover-form' ) ] = $record->get_country_code() ?? '';
		$row[ $prefix_meta_fields . __( 'Browser', 'plover-form' ) ]      = $record->get_browser( false ) ?? '';

		return $row;
	}

	/**
	 * Empty records by status (trash/spam)
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_REST_Response Response object on success.
	 */
	public function delete_posts_by_status( $request ) {
		$status = sanitize_key( $request->get_param( 'status' ) );

		if ( ! in_array( $status, array( 'spam', 'trash' ), true ) ) {
			return new \WP_REST_Response( array( 'error' => __( 'Bad request', 'plover-form' ) ), 400 );
		}

		// A `post_ids` that sanitizes to nothing must not fall through to "delete everything".
		if ( $request->has_param( 'post_ids' ) && empty( (array) $request->get_param( 'post_ids' ) ) ) {
			return new \WP_REST_Response( array( 'error' => __( 'No valid records to delete.', 'plover-form' ) ), 400 );
		}

		$limit = $request->get_param( 'limit' );
		$limit = is_numeric( $limit ) ? (int) $limit : 0;

		$result = \Plover\Form\Forms\Record::delete_by_scope( array(
			'status'         => $status,
			'post_ids'       => (array) $request->get_param( 'post_ids' ),
			'search'         => $request->get_param( 'search' ),
			'parent'         => $request->get_param( 'parent' ),
			'before'         => $request->get_param( 'before' ),
			'after'          => $request->get_param( 'after' ),
			'source'         => $request->get_param( 'source' ),
			'is_unread'      => $request->get_param( 'is_unread' ),
			'limit'          => $limit,
			'time_budget'    => $limit > 0 ? \Plover\Form\Forms\Record::BULK_ACTION_TIME_BUDGET : 0,
			'abort_on_error' => true
		) );

		if ( ! empty( $result['failed'] ) ) {
			$error = $status === 'spam'
				? __( 'Failed to empty spam.', 'plover-form' )
				: __( 'Failed to empty trash.', 'plover-form' );

			return new \WP_REST_Response(
				array(
					'error'   => $error,
					'deleted' => $result['deleted'],
				),
				400
			);
		}

		return new \WP_REST_Response(
			array(
				'deleted'  => $result['deleted'],
				'has_more' => $result['has_more'],
			),
			200
		);
	}

	/**
	 * @param $allowed_statuses
	 * @param $default_status
	 *
	 * @return array[]
	 */
	private function get_bulk_scope_args( $allowed_statuses, $default_status ) {
		return array(
			'status'   => [
				'type'     => 'string',
				'enum'     => $allowed_statuses,
				'required' => true,
				'default'  => $default_status,
			],
			'post_ids' => array(
				'type'              => 'array',
				'items'             => array( 'type' => 'integer' ),
				'required'          => false,
				'sanitize_callback' => function ( $param ) {
					$ids = array_map( 'intval', (array) $param );

					return array_values(
						array_filter(
							$ids,
							function ( $id ) {
								return $id > 0;
							}
						)
					);
				},
			),
			'search'   => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'parent'   => array(
				'type'              => 'integer',
				'required'          => false,
				'sanitize_callback' => 'absint',
			),
			'before'   => array(
				'type'              => 'string',
				'format'            => 'date-time',
				'required'          => false,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'after'    => array(
				'type'              => 'string',
				'format'            => 'date-time',
				'required'          => false,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'limit'    => array(
				'description' => __( 'Delete at most this many responses, then report whether more remain.', 'plover-form' ),
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => 5000,
				'required'    => false,
			),
			'source'   => array(
				'description'       => __( 'Limit results to record submitted from a specific source post ID.', 'plover-form' ),
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'validate_callback' => 'rest_validate_request_arg',
			),
		);
	}

	/**
	 * Retrieves all distinct sources (posts)/forms, in order to be used as filters in the list.
	 *
	 * @return \WP_REST_Response Response object on success.
	 */
	public function get_filter_options() {
		$source_ids = $this->get_all_source_post_ids();

		return rest_ensure_response(
			array(
				'source' => $this->get_source_posts_array( $source_ids ),
			)
		);
	}

	/**
	 * Get all source post ids
	 *
	 * @return array|mixed
	 */
	private function get_all_source_post_ids() {
		$source_ids = wp_cache_get(
			\Plover\Form\Forms\Record::SOURCE_IDS_CACHE_KEY,
			PLOVER_FORM_CACHE_GROUP
		);

		if ( false !== $source_ids ) {
			return $source_ids;
		}

		global $wpdb;
		$meta_key     = \Plover\Form\Forms\Record::SOURCE_META_KEY;
		$statuses     = array( 'draft', 'publish', 'spam', 'trash' );
		$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

		$post_type  = PLOVER_FORM_RECORD_POST_TYPE;
		$source_ids = $wpdb->get_col(
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT DISTINCT source_id FROM (
					SELECT CAST(pm.meta_value AS UNSIGNED) AS source_id
					FROM {$wpdb->postmeta} pm
					INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
					WHERE pm.meta_key = %s
					AND p.post_type = %s
					AND p.post_status IN ({$placeholders})
					AND pm.meta_value != '0' AND pm.meta_value != ''
				UNION
					SELECT p.post_parent AS source_id
					FROM {$wpdb->posts} p
					LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
					LEFT JOIN {$wpdb->posts} parent_post ON parent_post.ID = p.post_parent
					WHERE p.post_type = %s
					AND p.post_status IN ({$placeholders})
					AND p.post_parent > 0
					AND pm.meta_id IS NULL
					AND (parent_post.post_type IS NULL OR parent_post.post_type != %s)
				) AS combined_sources",
				array_merge(
					array( $meta_key, $post_type ),
					$statuses,
					array( $meta_key, $post_type ),
					$statuses,
					array( PLOVER_FORM_POST_TYPE )
				)
			)
		);

		$source_ids = array_map( 'intval', $source_ids );
		wp_cache_set(
			\Plover\Form\Forms\Record::SOURCE_IDS_CACHE_KEY,
			$source_ids,
			PLOVER_FORM_CACHE_GROUP,
			HOUR_IN_SECONDS
		);

		return $source_ids;
	}

	/**
	 * Get source posts array from post IDs
	 *
	 * @param $source_ids
	 *
	 * @return array|array[]
	 */
	private function get_source_posts_array( $source_ids ) {
		if ( empty( $source_ids ) ) {
			return array();
		}

		$source_query = new \WP_Query(
			array(
				'post__in'       => $source_ids,
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private', 'inherit', 'trash' ),
				'post_type'      => 'any',
				'orderby'        => 'post_title',
				'order'          => 'ASC',
				'posts_per_page' => count( $source_ids ), // Retrieve all in the post_ids array but no more than that.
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
		foreach ( array( 'link', 'password', 'template', 'title', 'content', 'excerpt' ) as $key ) {
			if ( isset( $schema['properties'][ $key ] ) ) {
				unset( $schema['properties'][ $key ] );
			}
		}

		$schema['properties']['parent'] = array(
			'description' => __( 'The ID for the parent of the post. This refers to the form the submission was come from.', 'plover-form' ),
			'type'        => 'integer',
			'context'     => array( 'view', 'edit', 'embed' ),
			'readonly'    => true,
		);

		$schema['properties']['author_name'] = array(
			'description' => __( 'The name of the person who submitted the form.', 'plover-form' ),
			'type'        => 'string',
			'context'     => array( 'view', 'edit', 'embed' ),
			'arg_options' => array(
				'sanitize_callback' => 'sanitize_text_field',
			),
			'readonly'    => true,
		);

		$schema['properties']['author_display_name'] = array(
			'description' => __( 'The display name of the person who submitted the form. Either the name or the email if the name is not set.', 'plover-form' ),
			'type'        => 'string',
			'context'     => array( 'view', 'edit', 'embed' ),
			'arg_options' => array(
				'sanitize_callback' => 'sanitize_text_field',
			),
			'readonly'    => true,
		);

		$schema['properties']['author_email'] = array(
			'description' => __( 'The email address of the person who submitted the form.', 'plover-form' ),
			'type'        => 'string',
			'context'     => array( 'view', 'edit', 'embed' ),
			'arg_options' => array(
				'sanitize_callback' => 'sanitize_text_field',
			),
			'readonly'    => true,
		);

		$schema['properties']['author_url'] = array(
			'description' => __( 'The website URL of the person who submitted the form.', 'plover-form' ),
			'type'        => 'string',
			'context'     => array( 'view', 'edit', 'embed' ),
			'arg_options' => array(
				'sanitize_callback' => 'sanitize_text_field',
			),
			'readonly'    => true,
		);

		$schema['properties']['author_avatar'] = array(
			'description' => __( 'The URL of the avatar image for the person who submitted the form.', 'plover-form' ),
			'type'        => 'string',
			'context'     => array( 'view', 'edit', 'embed' ),
			'arg_options' => array(
				'sanitize_callback' => 'sanitize_text_field',
			),
			'readonly'    => true,
		);

		$schema['properties']['ip'] = array(
			'description' => __( 'The IP address from which the form was submitted.', 'plover-form' ),
			'type'        => 'string',
			'context'     => array( 'view', 'edit', 'embed' ),
			'arg_options' => array(
				'sanitize_callback' => 'sanitize_text_field',
			),
			'readonly'    => true,
		);

		$schema['properties']['country_code'] = array(
			'description' => __( 'The country code derived from the IP address.', 'plover-form' ),
			'type'        => 'string',
			'context'     => array( 'view', 'edit', 'embed' ),
			'arg_options' => array(
				'sanitize_callback' => 'sanitize_text_field',
			),
			'readonly'    => true,
		);

		$schema['properties']['browser'] = array(
			'description' => __( 'The browser and platform used to submit the form.', 'plover-form' ),
			'type'        => 'string',
			'context'     => array( 'view', 'edit', 'embed' ),
			'arg_options' => array(
				'sanitize_callback' => 'sanitize_text_field',
			),
			'readonly'    => true,
		);

		$schema['properties']['source_title'] = array(
			'description' => __( 'The title of the page or post where the form was submitted.', 'plover-form' ),
			'type'        => 'string',
			'context'     => array( 'view', 'edit', 'embed' ),
			'arg_options' => array(
				'sanitize_callback' => 'sanitize_text_field',
			),
			'readonly'    => true,
		);

		$schema['properties']['source_permalink'] = array(
			'description' => __( 'The URL of the page or post where the form was submitted.', 'plover-form' ),
			'type'        => 'string',
			'context'     => array( 'view', 'edit', 'embed' ),
			'arg_options' => array(
				'sanitize_callback' => 'sanitize_text_field',
			),
			'readonly'    => true,
		);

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

		$schema['properties']['is_unread'] = array(
			'description' => __( 'Whether the form submission is unread.', 'plover-form' ),
			'type'        => 'boolean',
			'context'     => array( 'view', 'edit', 'embed' ),
			'arg_options' => array(
				'sanitize_callback' => 'rest_sanitize_boolean',
			),
			'readonly'    => true,
		);

		$schema['properties']['fields'] = array(
			'description' => __( 'The custom form fields and their submitted values.', 'plover-form' ),
			'type'        => 'array',
			'context'     => array( 'view', 'edit', 'embed' ),
			'items'       => array(
				'type'       => 'object',
				'properties' => array(
					'label' => array( 'type' => 'string' ),
					'value' => array(
						'type' => array(
							'string',
							'number',
							'integer',
							'boolean',
							'object',
							'array',
							'null'
						)
					),
					'type'  => array( 'type' => 'string' ),
					'id'    => array( 'type' => 'string' ),
					'key'   => array( 'type' => 'string' ),
				),
			),
			'readonly'    => true,
		);

		$this->schema = $schema;

		return $this->add_additional_fields_schema( $this->schema );
	}

	/**
	 * Prepares the item for the REST response.
	 *
	 * @param \WP_Post $item
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_REST_Response
	 */
	public function prepare_item_for_response( $item, $request ) {
		$response = parent::prepare_item_for_response( $item, $request );
		$data     = $response->get_data();
		$fields   = $this->get_fields_for_response( $request );

		$record = \Plover\Form\Forms\Record::from_post( $item->ID );
		if ( is_wp_error( $record ) ) {
			return rest_ensure_response( $response );
		}

		$data['date'] = get_the_date( 'c', $data['id'] );

		if ( rest_is_field_included( 'author_name', $fields ) ) {
			$data['author_name'] = $record->get_author_name();
		}

		if ( rest_is_field_included( 'author_display_name', $fields ) ) {
			$data['author_display_name'] = $record->get_author();
		}

		if ( rest_is_field_included( 'author_email', $fields ) ) {
			$data['author_email'] = $record->get_author_email();
		}

		if ( rest_is_field_included( 'author_url', $fields ) ) {
			$data['author_url'] = $record->get_author_url();
		}

		if ( rest_is_field_included( 'author_avatar', $fields ) ) {
			$data['author_avatar'] = $record->get_author_avatar();
		}

		if ( rest_is_field_included( 'ip', $fields ) ) {
			$data['ip'] = $record->get_ip_address();
		}

		if ( rest_is_field_included( 'country_code', $fields ) ) {
			$data['country_code'] = $record->get_country_code();
		}

		if ( rest_is_field_included( 'browser', $fields ) ) {
			$data['browser'] = $record->get_browser();
		}

		if ( rest_is_field_included( 'source_title', $fields ) ) {
			$data['source_title'] = $record->get_source_title();
		}

		if ( rest_is_field_included( 'source_permalink', $fields ) ) {
			$data['source_permalink'] = $record->get_source_permalink();
		}

		if ( rest_is_field_included( 'form_title', $fields ) ) {
			$data['form_title'] = $record->get_form_title();
		}

		if ( rest_is_field_included( 'edit_form_url', $fields ) ) {
			$data['edit_form_url'] = $record->get_edit_form_url();
		}

		if ( rest_is_field_included( 'fields', $fields ) ) {
			$data['fields'] = $record->get_compiled_fields( 'api' );
		}

		if ( rest_is_field_included( 'is_unread', $fields ) ) {
			$data['is_unread'] = $record->is_unread();
		}

		$response->set_data( $data );

		return rest_ensure_response( $response );
	}

	/**
	 * Filters the query arguments for the submission collection.
	 *
	 * @param array $prepared_args Key value array of query var to query value.
	 * @param \WP_REST_Request $request The request used.
	 *
	 * @return array Modified query arguments.
	 */
	protected function prepare_items_query( $prepared_args = array(), $request = null ) {
		$prepared_args = parent::prepare_items_query( $prepared_args, $request );

		if ( isset( $request['is_unread'] ) ) {
			$prepared_args['comment_status'] = $request['is_unread']
				? \Plover\Form\Forms\Record::STATUS_UNREAD
				: \Plover\Form\Forms\Record::STATUS_READ;
		}

		// Filter by source post ID using meta.
		$source = $request->get_param( 'source' );
		if ( ! empty( $source ) ) {
			$this->temp_source_filter_id  = absint( $source );
			$this->temp_source_filter_sql = \Plover\Form\Forms\Record::get_source_filter_sql( $this->temp_source_filter_id );
			add_filter( 'posts_join', array( $this, 'join_source_meta' ), 10, 2 );
			add_filter( 'posts_where', array( $this, 'filter_by_source_id' ), 10, 2 );
		}

		return $prepared_args;
	}

	/**
	 * Retrieves a collection of record items.
	 * Overrides parent to support invalid_ids with OR logic.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_REST_Response|\WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function get_items( $request ) {
		$invalid_ids = $request->get_param( 'invalid_ids' );

		// If we have invalid_ids, we need to modify the query with a WHERE clause
		if ( ! empty( $invalid_ids ) ) {
			add_filter( 'posts_where', array( $this, 'modify_query_for_invalid_ids' ), 10, 2 );
			// Store invalid_ids temporarily so the filter can access them
			$this->temp_invalid_ids = $invalid_ids;
		}

		$response = parent::get_items( $request );

		// Clean up
		if ( ! empty( $invalid_ids ) ) {
			remove_filter( 'posts_where', array( $this, 'modify_query_for_invalid_ids' ), 10 );
			unset( $this->temp_invalid_ids );
		}
		if ( ! empty( $this->temp_source_filter_id ) ) {
			remove_filter( 'posts_join', array( $this, 'join_source_meta' ), 10 );
			remove_filter( 'posts_where', array( $this, 'filter_by_source_id' ), 10 );
			$this->temp_source_filter_id  = null;
			$this->temp_source_filter_sql = null;
		}

		return $response;
	}

	/**
	 * Modify the WHERE clause to include invalid_ids with OR logic.
	 *
	 * @param string $where The WHERE clause.
	 * @param \WP_Query $query The WP_Query instance.
	 *
	 * @return string Modified WHERE clause.
	 */
	public function modify_query_for_invalid_ids( $where, $query ) {
		global $wpdb;

		// Only modify our record queries
		if ( ! isset( $this->temp_invalid_ids ) || empty( $this->temp_invalid_ids ) ) {
			return $where;
		}

		// Only modify if this is a record query
		$post_type = $query->get( 'post_type' );
		if ( $post_type !== PLOVER_FORM_RECORD_POST_TYPE ) {
			return $where;
		}

		$invalid_ids_sql = implode( ',', array_map( 'absint', $this->temp_invalid_ids ) );

		// Add OR condition for invalid_ids at the end of the WHERE clause
		// Keep the AND at the beginning since WordPress WHERE clauses start with "AND"
		$where .= " OR {$wpdb->posts}.ID IN ({$invalid_ids_sql})";

		return $where;
	}

	/**
	 * Joins the postmeta table for source filtering.
	 *
	 * @param $join
	 * @param $query
	 *
	 * @return string
	 */
	public function join_source_meta( $join, $query ) {

		if ( empty( $this->temp_source_filter_sql ) || PLOVER_FORM_RECORD_POST_TYPE !== $query->get( 'post_type' ) ) {
			return $join;
		}

		return $join . $this->temp_source_filter_sql['join'];
	}

	/**
	 * Filters record by source post ID.
	 *
	 * @param $where
	 * @param $query
	 *
	 * @return string
	 */
	public function filter_by_source_id( $where, $query ) {
		if ( empty( $this->temp_source_filter_sql ) || PLOVER_FORM_RECORD_POST_TYPE !== $query->get( 'post_type' ) ) {
			return $where;
		}

		return $where . ' AND ' . $this->temp_source_filter_sql['where'];
	}

	/**
	 * Check whether a given request has proper authorization to export record items.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_Error|boolean
	 */
	public function export_items_permissions_check( $request ) {
		if ( ! current_user_can( 'export' ) ) {
			return new \WP_Error(
				'rest_cannot_export',
				__( 'Sorry, you are not allowed to export form records.', 'plover-form' ),
				array( 'status' => rest_authorization_required_code() ) // 401/403
			);
		}

		// Also check read permission
		$items_check = $this->get_items_permissions_check( $request );
		if ( is_wp_error( $items_check ) ) {
			return $items_check;
		}

		return true;
	}

	/**
	 * Check whether a given request has proper authorization to view and edit record items.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_Error|boolean
	 */
	public function get_items_permissions_check( $request ) { //phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		if ( is_super_admin() ) {
			return true;
		}

		if ( ! current_user_can( 'edit_pages' ) ) {
			return false;
		}

		if ( ! is_user_member_of_blog( get_current_user_id(), get_current_blog_id() ) ) {
			return new \WP_Error(
				'rest_cannot_view',
				esc_html__( 'Sorry, you cannot view this resource.', 'plover-form' ),
				array( 'status' => 401 )
			);
		}

		return true;
	}

	/**
	 * Check whether a given request has proper authorization to view record item.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_Error|boolean
	 */
	public function get_item_permissions_check( $request ) { //phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		if ( ! current_user_can( 'edit_pages' ) ) {
			return false;
		}
		if ( ! is_user_member_of_blog( get_current_user_id(), get_current_blog_id() ) ) {
			return new \WP_Error(
				'rest_cannot_view',
				esc_html__( 'Sorry, you cannot view this resource.', 'plover-form' ),
				array( 'status' => 401 )
			);
		}

		return true;
	}

	/**
	 * Check whether a given request has proper authorization to delete record items.
	 *
	 * @param \WP_REST_Request $request Full details about the request.
	 *
	 * @return \WP_Error|boolean
	 */
	public function delete_items_permissions_check( $request ) { //phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		if ( is_super_admin() ) {
			return true;
		}

		if ( ! current_user_can( 'delete_others_pages' ) ) {
			return false;
		}

		if ( ! is_user_member_of_blog( get_current_user_id(), get_current_blog_id() ) ) {
			return new \WP_Error(
				'rest_user_cannot_delete_post',
				esc_html__( 'Sorry, you cannot delete this resource.', 'plover-form' ),
				array( 'status' => 401 )
			);
		}

		return true;
	}
}
