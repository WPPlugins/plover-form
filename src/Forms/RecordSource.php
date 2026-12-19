<?php

namespace Plover\Form\Forms;

/**
 * @since 1.0.0
 */
class RecordSource {

	/**
	 * The ID of the post or page that the record was created on.
	 *
	 * @var string
	 */
	private $id = '';

	/**
	 * The title of the  post or page that the record was created on.
	 *
	 * @var string
	 */
	private $title = '';

	/**
	 * The permalink of the record entry.
	 *
	 * @var string
	 */
	private $permalink = '';

	/**
	 * The page number of the record post or page that the record was created on.
	 * This is used to determine the page number in a paginated view of page or post.
	 *
	 * @var int
	 */
	private $page_number = 1;

	/**
	 * The source type of the record entry.
	 * Possible values: single, widget, block_template, block_template_part
	 *
	 * @var string
	 */
	private $source_type = 'single';

	/**
	 * The request URL of the record entry.
	 *
	 * @var string
	 */
	private $request_url = '';

	/**
	 * @param array $context
	 * @param string $title
	 * @param int $page_number
	 * @param string $request_url
	 */
	public function __construct( $context, $title = '', $page_number = 1, $request_url = '' ) {
		$source_type = $context['type'];
		$id          = $context['id'];

		if ( is_numeric( $id ) ) {
			$this->id = max( $id, 0 );
		} else {
			$this->id = $id;
		}

		if ( is_numeric( $page_number ) ) {
			$this->page_number = $page_number > 0 ? $page_number : 1;
		} else {
			$this->page_number = 1;
		}

		$this->title       = html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$this->permalink   = empty( $request_url ) ? home_url() : $request_url;
		$this->source_type = $source_type; // possible source types: single, widget, block_template, block_template_part
		$this->request_url = $request_url;

		if ( is_numeric( $id ) && ! empty( $id ) ) {
			$entry_post = get_post( (int) $id );
			if ( $entry_post && $entry_post->post_status === 'publish' ) {
				$this->permalink = get_permalink( $entry_post );
				$this->title     = html_entity_decode( get_the_title( $entry_post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			} elseif ( $entry_post ) {
				$this->permalink = '';

				if ( $entry_post->post_status === 'trash' ) {
					/* translators: %s is the post title */
					$this->title = sprintf( __( '(trashed) %s', 'plover-form' ), $this->title );
				}
			}
			if ( empty( $entry_post ) ) {
				/* translators: %s is the post title */
				$this->title     = sprintf( __( '(deleted) %s', 'plover-form' ), $this->title );
				$this->permalink = '';
			}
		}
	}

	public static function init( $data ) {
		global $wp, $page;
		$current_url = home_url( add_query_arg( array(), $wp->request ) );

		$context        = false;
		$source_payload = isset( $data['plover-form-payload'] ) ? sanitize_text_field( wp_unslash( $data['plover-form-payload'] ) ) : null;
		if ( ! empty( $source_payload ) ) {
			$source_payload = Payload::decrypt( $source_payload );
			$context        = is_array( $source_payload ) ? $source_payload['context'] : false;
		}

		if ( $context === false ) {
			$context = Payload::context();
		}

		if ( $context['type'] === 'widget' ) {
			return new self( $context, self::get_source_title(), 1, $current_url );
		}

		return new self( $context, self::get_source_title(), $page, $current_url );
	}

	/**
	 * Get the title of the current page. That we can then use to display in the records entry.
	 *
	 * @return string
	 */
	private static function get_source_title() {
		if ( is_front_page() ) {
			return get_bloginfo( 'name' );
		}
		if ( is_home() ) {
			return get_the_title( get_option( 'page_for_posts', true ) );
		}
		if ( is_singular() ) {
			return get_the_title();
		}
		if ( is_archive() ) {
			return get_the_archive_title();
		}
		if ( is_search() ) {
			/* translators: %s is the search term */
			return sprintf( __( 'Search results for: %s', 'plover-form' ), get_search_query() );
		}
		if ( is_404() ) {
			return __( '404 Not Found', 'plover-form' );
		}

		return get_bloginfo( 'name' );
	}

	/**
	 * Get the permalink of the record entry.
	 *
	 * @return string The permalink of the record entry.
	 */
	public function get_permalink() {
		if ( $this->page_number > 1 && ! empty( $this->permalink ) ) {
			return add_query_arg( 'page', $this->page_number, $this->permalink );
		}

		return wp_validate_redirect( $this->permalink, home_url() );
	}

	/**
	 * Get the relative permalink of the record entry.
	 *
	 * @return string The relative permalink of the record entry.
	 */
	public function get_relative_permalink() {
		if ( ! empty( $this->permalink ) ) {
			return wp_make_link_relative( $this->get_permalink() );
		}

		return '';
	}

	public function get_title() {
		return $this->title;
	}

	public function get_id() {
		return $this->id;
	}

	/**
	 * Serialize the record source
	 *
	 * @return array
	 */
	public function serialize() {
		return array(
			'source_title' => $this->title,
			'source_page'  => $this->page_number,
			'source_id'    => $this->id,
			'source_type'  => $this->source_type,
			'request_url'  => $this->request_url,
		);
	}
}
