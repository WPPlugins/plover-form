<?php

namespace Plover\Form\Forms;

use Plover\Form\Utils\Visitor;

/**
 * @since 1.0.0
 */
class Record {
	/**
	 * Seconds a chunked bulk operation may run before it stops and reports `has_more`.
	 *
	 * Kept well under the 120s gateway timeout measured on Atomic.
	 *
	 * @var int
	 */
	const BULK_ACTION_TIME_BUDGET = 20;

	/**
	 * Maximum number of queries per batch
	 */
	const BULK_DELETE_BATCH_SIZE = 500;

	/**
	 * Meta key for the source post ID.
	 *
	 * @var string
	 */
	public const SOURCE_META_KEY = '_plover_form_source_post_id';

	/**
	 * Cache key for the source post IDs list.
	 *
	 * @var string
	 */
	public const SOURCE_IDS_CACHE_KEY = 'plover_form_source_post_ids';

	/**
	 * Comment status for unread record.
	 *
	 * @var string
	 */
	public const STATUS_UNREAD = 'open';

	/**
	 * Comment status for read record.
	 *
	 * @var string
	 */
	public const STATUS_READ = 'closed';

	/**
	 * The form field values.
	 *
	 * @var array
	 */
	protected $fields = array();

	/**
	 * The status of the record entry.
	 *
	 * @var string
	 */
	protected $status = 'publish'; // Default status is 'publish' or other statuses as needed.

	/**
	 * The IP address of the user who submitted the record.
	 *
	 * This is only available on form submissions, and might not be available when retrieving existing record posts in case the site admin decides to not store the IP address.
	 *
	 * @var string|null
	 */
	protected $ip_address = null;

	/**
	 * The user agent of the user who submitted the record.
	 *
	 * This is only available on form submissions, and might not be available when retrieving existing record posts.
	 *
	 * @var string|null
	 */
	protected $user_agent = null;

	/**
	 * The country code derived from the IP address.
	 *
	 * This is derived from the IP address and stored for easier display.
	 *
	 * @var string|null
	 */
	protected $country_code = null;

	/**
	 * Whether the record entry is unread.
	 *
	 * @var bool
	 */
	protected $is_unread = true;

	/**
	 * The post ID of the record entry.
	 *
	 * @var int|null
	 */
	protected $post_id = null;

	/**
	 * The submission time of the record.
	 *
	 * @var string
	 */
	protected $submission_time = '';

	/**
	 * Author information
	 *
	 * @var Author
	 */
	protected $author;

	/**
	 * The entry object of the post that the record was submitted from.
	 *
	 * This is used to store the entry object of the post that the record was submitted from.
	 *
	 * @var RecordSource
	 */
	protected $source;

	/**
	 * The plover_form post ID associated with this record.
	 *
	 * @var int|null
	 */
	protected $form_id = null;

	private function __construct() {
		//
	}

	/**
	 * Load from Form Submission.
	 *
	 * @param array $data
	 * @param Form $form
	 */
	private function load_from_submission( $data, $form ) {
		$this->source = RecordSource::init( $data );

		// Use the form's ref attribute as the authoritative form ID.
		// The ref is set server-side (from block or shortcode attributes) and cannot be tampered with.
		$form_id_attribute = $form->get_attribute( 'ref' );
		$form_id_attribute = is_numeric( $form_id_attribute ) ? absint( $form_id_attribute ) : 0;
		$this->form_id     = $form_id_attribute > 0 ? $form_id_attribute : null;

		$this->submission_time = plover_form_current_time( false );

		// Get author information
		$this->author = Author::from_submission( $data, $form );

		// If post_data is provided, use it to populate fields.
		$this->fields = $this->get_record_fields( $form );

		$settings = plover_form( 'settings' );

		if ( $settings->checked( 'form', 'collect_ip_address' ) ) {
			$this->ip_address   = \Plover\Form\Utils\Visitor::ip(
				$settings->checked( 'form', 'anonymize_ip_address' )
			);
			$this->country_code = \Plover\Form\Utils\Visitor::country_code();
		}
		if ( $settings->checked( 'form', 'collect_browser' ) ) {
			$this->user_agent = \Plover\Form\Utils\Visitor::user_agent();
		}
	}

	/**
	 * Create record instance from submission
	 *
	 * @param array $data
	 * @param Form $form
	 *
	 * @return Record
	 */
	public static function from_submission( $data, $form ) {
		$instance = new self();
		$instance->load_from_submission( $data, $form );

		return $instance;
	}

	/**
	 * Load from plover_form_record post
	 *
	 * @param \WP_Post $post
	 */
	private function load_from_post( $post ) {
		$parsed_content = $this->parse_content( $post->post_content );

		$this->post_id         = $post->ID;
		$this->status          = $post->post_status;
		$this->submission_time = $post->post_date;
		$this->is_unread       = $post->comment_status === self::STATUS_UNREAD;

		$this->fields = $parsed_content['fields'] ?? array();

		// Check if post_parent is a plover_form post
		$potential_form_id = $post->post_parent;
		if ( $potential_form_id > 0 ) {
			$parent_post = get_post( $potential_form_id );
			if ( $parent_post && $parent_post->post_type === PLOVER_FORM_POST_TYPE ) {
				// New data: post_parent is form ID
				$this->form_id = $potential_form_id;
			}
		}

		// Get author information
		$this->author = new Author(
			$this->get_first_field_of_type( 'name', 'pre_comment_author_name' ),
			$this->get_first_field_of_type( 'email', 'pre_comment_author_email' ),
			$this->get_first_field_of_type( 'url', 'pre_comment_author_url' ),
			$this->get_field_value_by_form_field_id( 'first-name' ),
			$this->get_field_value_by_form_field_id( 'last-name' )
		);

		// Get current submission record's source ID
		$source_id = 0;
		if ( isset( $parsed_content['source_id'] ) ) {
			$source_id = (int) $parsed_content['source_id'];
		}

		$this->source = new RecordSource(
			array(
				'type' => $parsed_content['source_type'] ?? 'single',
				'id'   => $source_id,
			),
			$parsed_content['source_title'] ?? '',
			$parsed_content['source_page'] ?? 1,
			$parsed_content['request_url'] ?? ''
		);

		$this->ip_address   = $parsed_content['ip'] ?? null;
		$this->country_code = $parsed_content['country_code'] ?? null;
		$this->user_agent   = $parsed_content['user_agent'] ?? null;
	}

	/**
	 * Create record instance from plover_form_record post
	 *
	 * @param int $post_id
	 *
	 * @return Record|\WP_Error
	 */
	public static function from_post( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || PLOVER_FORM_RECORD_POST_TYPE !== $post->post_type ) {
			return new \WP_Error( 'invalid_record', __( 'Invalid record.', 'plover-form' ), array( 'status' => 404 ) );
		}

		$instance = new self();
		$instance->load_from_post( $post );

		return $instance;
	}

	/**
	 * Fetches a batch of records IDs within the requested status, honoring the
	 * bulk-scope params (explicit IDs or filter query). Source filtering is
	 * applied via the existing `posts_join` / `posts_where` hooks.
	 *
	 * @param $scope array
	 *
	 * @return int[] Record post IDs.
	 */
	public static function query_ids( $scope ) {
		$scope = wp_parse_args( $scope, array(
			'post_ids' => array(),
			'limit'    => - 1,
			'status'   => '',
		) );

		$post_ids     = array_map( 'intval', (array) ( $scope['post_ids'] ?? array() ) );
		$has_explicit = ! empty( $post_ids );

		$query_args = array(
			'post_type'      => PLOVER_FORM_RECORD_POST_TYPE,
			'posts_per_page' => $scope['limit'],
			'fields'         => 'ids',
			'no_found_rows'  => true,
		);

		if ( ! empty( $scope['status'] ) ) {
			$query_args['post_status'] = $scope['status'];
		}

		if ( ! empty( $scope['exclude'] ) ) {
			$query_args['post__not_in'] = array_map( 'intval', (array) $scope['exclude'] );
		}

		if ( $has_explicit ) {
			$query_args['post__in'] = $post_ids;
			$query_args['orderby']  = 'post__in';
		} else {
			$search = $scope['search'] ?? null;
			if ( is_string( $search ) && $search !== '' ) {
				$query_args['s'] = $search;
			}

			$parent = $scope['parent'] ?? '';
			if ( is_numeric( $parent ) && (int) $parent > 0 ) {
				$query_args['post_parent'] = (int) $parent;
			}

			$before = $scope['before'] ?? '';
			$after  = $scope['after'] ?? '';
			if ( ! empty( $before ) || ! empty( $after ) ) {
				$query_args['date_query'] = array_filter(
					array(
						'before' => $before,
						'after'  => $after,
					)
				);
			}

			if ( isset( $scope['is_unread'] ) && $scope['is_unread'] !== null ) {
				$query_args['comment_status'] = $scope['is_unread']
					? self::STATUS_UNREAD
					: self::STATUS_READ;
			}
		}

		// Attaches source-filter hooks if the scope includes a `source` param and no explicit `post_ids`.
		$source  = isset( $scope['source'] ) ? absint( $scope['source'] ) : 0;
		$join_cb = $where_cb = null;
		if ( $source > 0 && ! $has_explicit ) {
			$sql      = self::get_source_filter_sql( $source );
			$join_cb  = static function ( $join, $query ) use ( $sql ) {
				return PLOVER_FORM_RECORD_POST_TYPE === $query->get( 'post_type' ) ? $join . $sql['join'] : $join;
			};
			$where_cb = static function ( $where, $query ) use ( $sql ) {
				return PLOVER_FORM_RECORD_POST_TYPE === $query->get( 'post_type' ) ? $where . ' AND ' . $sql['where'] : $where;
			};
			add_filter( 'posts_join', $join_cb, 10, 2 );
			add_filter( 'posts_where', $where_cb, 10, 2 );
		}

		try {
			$query = new \WP_Query( $query_args );

			return array_map( 'intval', $query->get_posts() );
		} finally {
			// Removes source-filter hooks.
			if ( $join_cb ) {
				remove_filter( 'posts_join', $join_cb, 10 );
			}
			if ( $where_cb ) {
				remove_filter( 'posts_where', $where_cb, 10 );
			}
		}
	}

	/**
	 * @param array $scope
	 *
	 * @return array
	 */
	public static function delete_by_scope( array $scope ): array {
		$limit          = (int) ( $scope['limit'] ?? 0 );
		$time_budget    = (int) ( $scope['time_budget'] ?? self::BULK_ACTION_TIME_BUDGET );
		$deadline       = $time_budget > 0 ? microtime( true ) + $time_budget : 0;
		$abort_on_error = ! empty( $scope['abort_on_error'] );

		$failed   = array();
		$deleted  = 0;
		$has_more = false;

		while ( true ) {
			$want = $limit > 0
				? min( self::BULK_DELETE_BATCH_SIZE, $limit - $deleted )
				: self::BULK_DELETE_BATCH_SIZE;
			if ( $want <= 0 ) {
				$has_more = true;
				break;
			}

			$ids = self::query_ids( array_merge( $scope, array(
				'limit'   => $want,
				'exclude' => $failed,
			) ) );

			if ( empty( $ids ) ) {
				break;
			}

			foreach ( $ids as $id ) {
				if ( ! wp_delete_post( $id, true ) ) {
					$failed[] = $id;
					if ( $abort_on_error ) {
						return array(
							'deleted'  => $deleted,
							'has_more' => true,
							'failed'   => $failed,
							'aborted'  => true,
						);
					}

					continue;
				}
				++ $deleted;

				if ( $deadline && microtime( true ) >= $deadline ) {
					$has_more = true;
					break 2;
				}
				if ( $limit > 0 && $deleted >= $limit ) {
					$has_more = true;
					break 2;
				}
			}
		}

		return array(
			'failed'   => $failed,
			'deleted'  => $deleted,
			'has_more' => $has_more,
			'aborted'  => false
		);
	}

	/**
	 * Delete records that are earlier than the cutoffs based on their status
	 *
	 * @param string|array $status
	 * @param string $before
	 * @param int $limit
	 * @param int $time_budget
	 *
	 * @return array
	 */
	public static function purge( $status, string $before, int $limit = 0, int $time_budget = self::BULK_ACTION_TIME_BUDGET ): array {
		return self::delete_by_scope( compact( 'status', 'before', 'limit', 'time_budget' ) );
	}

	/**
	 * Returns the JOIN and WHERE SQL fragments for filtering record posts by source post ID.
	 *
	 * Matches record with the _record_source_post_id meta set
	 *
	 * @param int $source_id The source post ID to filter by.
	 *
	 * @return array{join: string, where: string} SQL fragments.
	 *
	 */
	public static function get_source_filter_sql( $source_id ) {
		global $wpdb;
		$meta_key  = esc_sql( self::SOURCE_META_KEY );
		$source_id = (int) $source_id;

		return array(
			'join'  => " LEFT JOIN {$wpdb->postmeta} AS source_meta ON ({$wpdb->posts}.ID = source_meta.post_id AND source_meta.meta_key = '{$meta_key}')",
			'where' => $wpdb->prepare(
				"(source_meta.meta_value = %s)",
				(string) $source_id,
			),
		);
	}

	/**
	 * Get the count of unread records.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public static function get_unread_count() {
		return (int) get_option( 'plover_form_unread_count', 0 );
	}

	/**
	 * Recalculate the count of unread records.
	 *
	 * @return int The count of unread records.
	 * @since 1.0.0
	 */
	public static function recalculate_unread_count() {
		$query = new \WP_Query(
			array(
				'post_type'      => PLOVER_FORM_RECORD_POST_TYPE,
				'post_status'    => 'publish,draft',
				'comment_status' => self::STATUS_UNREAD,
				'posts_per_page' => - 1,
				'fields'         => 'ids',
			)
		);

		$count = (int) $query->found_posts;

		update_option( 'plover_form_unread_count', $count );

		return $count;
	}

	/**
	 * Save the submission as form record to the database
	 *
	 * @return array|int|\WP_Error|\WP_Post
	 */
	public function save() {
		if ( ! $this->form_id ) {
			return Error::system_error( 'invalid_submission', __( 'Invalid submission.', 'plover-form' ) );
		}

		$post_id = wp_insert_post(
			array(
				'post_type'      => PLOVER_FORM_RECORD_POST_TYPE,
				'post_status'    => $this->status,
				// 'post_title'     => $this->legacy_record_title,
				// Make sure that the post author is always zero for contact
				// form submissions.  This prevents export/import from trying to create
				// new users based on form submissions from people who were logged in
				// at the time.
				'post_author'    => 0,
				'post_date'      => $this->submission_time,
				'post_content'   => $this->serialize(),
				'post_mime_type' => 'v1', // a way to help us identify what version of the data this is.
				'post_parent'    => $this->form_id,
				'comment_status' => self::STATUS_UNREAD, // New record is unread by default.
			)
		);

		// Store source post ID as meta for queryable source filtering.
		$source_id = $this->source->get_id();
		if ( is_numeric( $post_id ) && (int) $post_id > 0 && is_numeric( $source_id ) && (int) $source_id > 0 ) {
			add_post_meta( $post_id, self::SOURCE_META_KEY, (int) $source_id, true );
			wp_cache_delete( self::SOURCE_IDS_CACHE_KEY, PLOVER_FORM_CACHE_GROUP );
		}

		// Update post_id attribute
		$this->post_id = $post_id;

		$record_post = get_post( $post_id );

		return $record_post ?? 0;
	}

	/**
	 * Mark current record as unread
	 *
	 * @return bool
	 */
	public function mark_as_unread() {
		if ( ! $this->post_id ) {
			return false;
		}

		$updated = wp_update_post(
			array(
				'ID'             => $this->post_id,
				'comment_status' => self::STATUS_UNREAD,
			)
		);

		if ( ! is_wp_error( $updated ) && $updated ) {
			$this->is_unread = true;

			return true;
		}

		return false;
	}

	/**
	 * Mark current record as read
	 *
	 * @return bool
	 */
	public function mark_as_read() {
		if ( ! $this->post_id ) {
			return false;
		}

		$updated = wp_update_post(
			array(
				'ID'             => $this->post_id,
				'comment_status' => self::STATUS_READ,
			)
		);

		if ( ! is_wp_error( $updated ) && $updated ) {
			$this->is_unread = false;

			return true;
		}

		return false;
	}

	/**
	 * @return bool
	 */
	public function mark_as_spam() {
		if ( ! $this->post_id ) {
			$this->status = 'spam';

			return true;
		}

		$updated = wp_update_post(
			array(
				'ID'          => $this->post_id,
				'post_status' => $this->status,
			)
		);

		if ( ! is_wp_error( $updated ) && $updated ) {
			$this->status = 'spam';

			return true;
		}

		return false;
	}

	public function is_spam() {
		return $this->status === 'spam';
	}

	public function get_post_id() {
		return $this->post_id;
	}

	public function get_status() {
		return $this->status;
	}

	public function get_author_name() {
		return $this->author->get_name();
	}

	public function get_author() {
		return $this->author->get_display_name();
	}

	public function get_author_email() {
		return $this->author->get_email();
	}

	public function get_author_url() {
		return $this->author->get_url();
	}

	public function get_author_avatar() {
		return $this->author->get_avatar_url();
	}

	public function get_time() {
		return $this->submission_time;
	}

	public function get_ip_address() {
		return $this->ip_address;
	}

	public function get_country_code() {
		return $this->country_code;
	}

	public function get_browser( $original = true ) {
		if ( $original ) {
			return $this->user_agent;
		}

		if ( empty( $this->user_agent ) ) {
			return null;
		}

		return Visitor::parse_user_agent( $this->user_agent, true );
	}

	public function get_source_id() {
		return $this->source->get_id();
	}

	public function get_source_title() {
		return $this->source->get_title();
	}

	public function get_source_permalink() {
		return $this->source->get_permalink();
	}

	public function get_source_short_permalink() {
		return $this->source->get_relative_permalink();
	}

	public function get_form_id() {
		return $this->form_id;
	}

	public function get_form_title() {
		if ( ! empty( $this->form_id ) ) {
			return \get_the_title( $this->form_id );
		}

		return '';
	}

	public function get_edit_form_url() {
		if ( ! empty( $this->form_id ) ) {
			return \get_edit_post_link( (int) $this->form_id, 'raw' );
		}

		return '';
	}

	public function is_unread() {
		return $this->is_unread;
	}

	public function get_compiled_fields( $context = 'default', $array_shape = 'collection' ) {
		$compiled_fields = array();

		$count_field_labels = array();
		foreach ( $this->fields as $field ) {
			if ( $field->compile_field() ) {
				continue; // Skip fields that are not meant to be rendered.
			}

			// Don't show the hidden fields in the user context.
			if ( in_array( $context, array( 'web', 'ajax' ), true ) ) {
				if ( $field->is_of_type( 'hidden' ) ) {
					continue;
				}
			}

			$label = $field->get_label( $context );

			if ( ! isset( $count_field_labels[ $label ] ) ) {
				$count_field_labels[ $label ] = 1;
			} else {
				++ $count_field_labels[ $label ];
			}

			// Compile the field based on the requested shape.
			switch ( $array_shape ) {
				case 'default':
				case 'all':
					$compiled_fields[ $field->get_key() ] = array(
						'label' => $label,
						'value' => $field->get_render_value( $context ),
					);
					break;
				case 'label|value':
					$compiled_fields[] = array(
						'label' => $label,
						'value' => $field->get_render_value( $context ),
					);
					break;
				case 'value':
					$compiled_fields[] = $field->get_render_value( $context );
					break;
				case 'label':
					$compiled_fields[] = $label;
					break;
				case 'key-value':
					$compiled_fields[ $field->get_key() ] = $field->get_render_value( $context );
					break;
				case 'label-value':
					$compiled_fields[ $field->get_label( $context, $count_field_labels[ $label ] ) ] = $field->get_render_value( $context );
					break;
				case 'id-value':
					$compiled_fields[ $field->get_form_field_id() ] = $field->get_render_value( $context );
					break;
				case 'collection':
					$compiled_fields[] = array(
						'label' => $label,
						'value' => $field->get_render_value( $context ),
						'type'  => $field->get_type(),
						'id'    => $field->get_form_field_id(),
						'key'   => $field->get_key(),
					);
					break;
			}
		}

		return $compiled_fields;
	}

	/**
	 * Get record snapshot to persist
	 *
	 * @return array
	 */
	public function snapshot() {
		return array(
			'form'             => $this->get_form_id(),
			'source_title'     => $this->get_source_title(),
			'source_permalink' => $this->get_source_permalink(),
			'submission_time'  => $this->submission_time,
			'fields'           => $this->get_compiled_fields(),
		);
	}

	/**
	 *
	 * Serialize current submission record to JSON format
	 *
	 * @return string
	 */
	public function serialize() {
		$fields_to_serialize = array_merge(
			array(
				// 'subject'      => $this->subject,
				'ip'           => $this->ip_address,
				'country_code' => $this->country_code,
				'user_agent'   => $this->user_agent,
			),
			$this->source->serialize()
		);

		$fields_to_serialize['fields'] = array();

		foreach ( $this->fields as $field ) {
			$fields_to_serialize['fields'][] = $field->serialize();
		}

		return addslashes( wp_json_encode( $fields_to_serialize, JSON_UNESCAPED_SLASHES ) );
	}

	private function parse_content( $post_content = '' ) {
		$decoded_content = json_decode( $post_content, true );
		if ( $decoded_content === null ) {
			// If JSON decoding fails, try to decode the second try with stripslashes and trim.
			// This is a workaround for some cases where the JSON data is not properly formatted.
			$decoded_content = json_decode( stripslashes( trim( $post_content ) ), true );
		}
		if ( $decoded_content === null ) {
			return array();
		}

		$fields = array();
		foreach ( $decoded_content['fields'] as $field ) {
			$record_field = RecordField::from_serialized( $field );
			if ( $record_field instanceof RecordField ) {
				$fields[ $record_field->get_key() ] = $record_field;
				// if ( ! $this->has_file && $record_field->has_file() ) {
				// 	$this->has_file = true;
				// }
			}
		}
		$decoded_content['fields'] = $fields;

		return $decoded_content;
	}

	/**
	 * Get all the fields of the response, computed from the post data.
	 *
	 * @param array $data The post data from the form submission.
	 * @param Form $form The form object.
	 *
	 * @return array An array of RecordField objects.
	 */
	private function get_record_fields( $form ) {
		$fields = array();

		$field_ids = $form->get_field_ids();

		$i = 1;
		foreach ( $field_ids['all'] as $field_id ) {
			$field = $form->get_field( $field_id );
			$type  = $field->get_attribute( 'type' );

			if ( ! $field->is_renderable() ) {
				continue;
			}

			$value = $field->get_attribute( 'value' );
			$label = wp_strip_all_tags( $field->get_attribute( 'label' ) );
			$key   = $i . '_' . $label;

			$fields[ $key ] = new RecordField( $key, $label, $value, $type, array(), $field_id );

			++ $i; // Increment prefix counter for the next field.
		}

		return $fields;
	}

	/**
	 * Get the value of the field based on the first type found.
	 *
	 * @param string $type The type of the field to look for.
	 * @param string|null $filter Optional filter to apply to the value.
	 * @param string $context The context in which the value is being rendered (default is 'default').
	 *
	 * @return string The value of the first field of the specified type, or an empty string if not found.
	 */
	private function get_first_field_of_type( $type, $filter = null, $context = 'default' ) {
		// This method is used to get the first field of a specific type.
		foreach ( $this->fields as $field ) {
			if ( $field->get_type() === $type ) {
				if ( $filter ) {
					return plover_form_strip_tags(
						stripslashes(
							apply_filters( $filter, addslashes( $field->get_render_value( $context ) ) )
						)
					);
				}

				return $field->get_render_value( $context );
			}
		}

		return '';
	}

	/**
	 * Get a field by its original form ID.
	 *
	 * @param string $id Original form field ID.
	 *
	 * @return RecordField|null
	 */
	public function get_field_by_form_field_id( $id ) {
		if ( ! is_string( $id ) || $id === '' ) {
			return null;
		}
		foreach ( $this->fields as $field ) {
			if ( $field->get_form_field_id() === $id ) {
				return $field;
			}
		}

		return null;
	}

	/**
	 * Get a field render value by its original form ID.
	 *
	 * @param string $id Original form field ID.
	 * @param string $context Render context.
	 *
	 * @return string
	 */
	private function get_field_value_by_form_field_id( $id, $context = 'default' ) {
		$field = $this->get_field_by_form_field_id( $id );
		if ( ! $field ) {
			return '';
		}

		return (string) $field->get_render_value( $context );
	}
}
