<?php

namespace Plover\Form\Services;

use Plover\Form\Forms\Payload;
use Plover\Form\Forms\Error;
use Plover\Form\Forms\Record;
use Plover\Form\Forms\SyncedForm;
use Plover\Form\Forms\Validator;
use Plover\Form\Utils\Async;

/**
 * Register form post type
 *
 * @since 1.0.0
 */
class FormServiceProvider extends ServiceProvider {

	/**
	 * Boot form service
	 */
	public function boot() {
		// Register custom post type
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'current_screen', array( $this, 'redirect_edit_screen_to_form_dashboard' ) );
		// Customize the form editor
		add_filter( 'allowed_block_types_all', array( $this, 'form_editor_allowed_blocks' ), 10, 2 );
		add_filter( 'block_editor_settings_all', array( $this, 'block_editor_settings_all' ), 10, 2 );
		add_action( 'current_screen', array( $this, 'disable_block_directory' ) );
		// Register [plover-form ref=""] shortcode support
		add_shortcode( 'plover-form', array( $this, 'render_shortcode' ) );
		// Handle form ajax submission
		add_action( 'wp_ajax_plover-form-submit', array( $this, 'process_ajax_submission' ) );
		add_action( 'wp_ajax_nopriv_plover-form-submit', array( $this, 'process_ajax_submission' ) );
		// Invalidate the source post/form IDs cache when a record post / form is permanently deleted.
		add_action( 'deleted_post', array( $this, 'invalidate_filters_cache' ), 10, 2 );
		// Cleanup outdated flow runs
		add_action( 'plover-form/cleanup', array( $this, 'handle_cleanup' ) );
		// Show menu unread records count badges
		\Plover\Form\Nest\MenuBadges\Badges::init()->register( PLOVER_FORM_SLUG, array(
			array(
				'menu_slug' => PLOVER_FORM_SLUG,
				'count'     => \Plover\Form\Forms\Record::get_unread_count()
			)
		) );

		// Handle form POST submission
		if (
			isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) )
			&&
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			isset( $_POST['plover-form-payload'] )
		) {
			add_action( 'template_redirect', array( $this, 'process_form_submission' ) );
		}

		// Form editor scripts
		$this->scripts->enqueue_editor_asset( 'plover-form-block-editor', array(
			'src'         => PLOVER_FORM_PLUGIN_URL . 'assets/js/form-editor/index.min.js',
			'path'        => PLOVER_FORM_PLUGIN_PATH . 'assets/js/form-editor/index.min.js',
			'ver'         => PLOVER_FORM_VERSION,
			'asset'       => PLOVER_FORM_PLUGIN_PATH . 'assets/js/form-editor/index.min.asset.php',
			'translation' => PLOVER_FORM_SLUG,
			'condition'   => [ $this, 'is_block_editor_screen' ],
		) );

		$this->styles->enqueue_editor_asset( 'plover-form-block-editor', array(
			'src'       => PLOVER_FORM_PLUGIN_URL . 'assets/js/form-editor/style.min.css',
			'path'      => PLOVER_FORM_PLUGIN_PATH . 'assets/js/form-editor/style.min.css',
			'ver'       => PLOVER_FORM_VERSION,
			'rtl'       => 'replace',
			'condition' => [ $this, 'is_block_editor_screen' ],
			'deps'      => array()
		) );

		// TODO: add enqueue_editor_content_asset ?
		$this->styles->enqueue_asset( 'plover-form-block-editor-content', array(
			'raw'       => '.post-type-plover_form .editor-post-title {padding-block-end: 48px;}',
			'condition' => [ $this, 'is_block_editor_screen' ],
		) );
	}

	/**
	 * Register custom post type
	 *
	 * @return void
	 */
	public function register_post_type() {
		register_post_type(
			PLOVER_FORM_RECORD_POST_TYPE,
			array(
				'labels'                 => array(
					'name'               => __( 'Form Submissions', 'plover-form' ),
					'singular_name'      => __( 'Form Submissions', 'plover-form' ),
					'search_items'       => __( 'Search Submissions', 'plover-form' ),
					'not_found'          => __( 'No submissions found', 'plover-form' ),
					'not_found_in_trash' => __( 'No submissions found', 'plover-form' ),
				),
				// when the legacy menu item is retired, we don't want to show the default post type listing
				'show_ui'                => false,
				'show_in_menu'           => false,
				'show_in_admin_bar'      => false,
				'public'                 => false,
				'rewrite'                => false,
				'query_var'              => false,
				'show_in_rest'           => true,
				'rest_base'              => 'plover-form-records',
				'rest_controller_class'  => \Plover\Form\Controllers\Record::class,
				'supports'               => array( 'comments' ),
				'default_comment_status' => 'open',
				'capability_type'        => 'page',
				'capabilities'           => array(
					'create_posts'        => 'do_not_allow',
					'publish_posts'       => 'publish_pages',
					'edit_posts'          => 'edit_pages',
					'edit_others_posts'   => 'edit_others_pages',
					'delete_posts'        => 'delete_pages',
					'delete_others_posts' => 'delete_others_pages',
					'read_private_posts'  => 'read_private_pages',
					'edit_post'           => 'edit_page',
					'delete_post'         => 'delete_page',
					'read_post'           => 'read_page',
				),
				'map_meta_cap'           => true,
			),
		);

		register_post_type(
			PLOVER_FORM_POST_TYPE,
			array(
				'labels'                => array(
					'name'                     => __( 'Forms', 'plover-form' ),
					'singular_name'            => __( 'Form', 'plover-form' ),
					'add_new'                  => __( 'Add Form', 'plover-form' ),
					'add_new_item'             => __( 'Add Form', 'plover-form' ),
					'new_item'                 => __( 'New Form', 'plover-form' ),
					'edit_item'                => __( 'Edit Block Form', 'plover-form' ),
					'view_item'                => __( 'View Form', 'plover-form' ),
					'view_items'               => __( 'View Forms', 'plover-form' ),
					'all_items'                => __( 'All Forms', 'plover-form' ),
					'search_items'             => __( 'Search Forms', 'plover-form' ),
					'not_found'                => __( 'No forms found.', 'plover-form' ),
					'not_found_in_trash'       => __( 'No forms found in Trash.', 'plover-form' ),
					'filter_items_list'        => __( 'Filter forms list', 'plover-form' ),
					'items_list_navigation'    => __( 'Forms list navigation', 'plover-form' ),
					'items_list'               => __( 'Forms list', 'plover-form' ),
					'item_published'           => __( 'Form published.', 'plover-form' ),
					'item_published_privately' => __( 'Form published privately.', 'plover-form' ),
					'item_reverted_to_draft'   => __( 'Form reverted to draft.', 'plover-form' ),
					'item_scheduled'           => __( 'Form scheduled.', 'plover-form' ),
					'item_updated'             => __( 'Form updated.', 'plover-form' ),
				),
				'description'           => __( 'Plover Forms', 'plover-form' ),
				'capabilities'          => array(
					// You need to be able to edit posts, in order to read blocks in their raw form.
					'read'                   => 'edit_posts',
					// You need to be able to publish posts, in order to create blocks.
					'create_posts'           => 'publish_posts',
					'edit_posts'             => 'edit_posts',
					'edit_published_posts'   => 'edit_published_posts',
					'delete_published_posts' => 'delete_published_posts',
					// Enables trashing draft posts as well.
					'delete_posts'           => 'delete_posts',
					'edit_others_posts'      => 'edit_others_posts',
					'delete_others_posts'    => 'delete_others_posts',
				),
				'public'                => false,
				'show_ui'               => true,
				'show_in_menu'          => false,
				'rewrite'               => false,
				'query_var'             => false,
				'show_in_rest'          => true,
				'rest_base'             => 'plover-forms',
				'rest_controller_class' => \Plover\Form\Controllers\Form::class,
				'capability_type'       => 'post',
				'map_meta_cap'          => true,
				'hierarchical'          => false,
				'template'              => array( array( 'plover-form/form' ) ),
				'supports'              => array(
					'title',
					'editor',
					'revisions',
					'author',
					'custom-fields',
				),
			)
		);

		// Register post meta for tracking the source post that created this form.
		register_post_meta(
			PLOVER_FORM_POST_TYPE,
			Record::SOURCE_META_KEY,
			array(
				'type'              => 'integer',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);

		// Add "spam" as a post status
		register_post_status(
			'spam',
			array(
				'label'                  => __( 'Spam', 'plover-form' ),
				'public'                 => false,
				'exclude_from_search'    => true,
				'show_in_admin_all_list' => false,
				// translators: The spam count.
				'label_count'            => _n_noop( 'Spam <span class="count">(%s)</span>', 'Spam <span class="count">(%s)</span>', 'plover-form' ),
				'protected'              => true,
				'_builtin'               => false,
			)
		);
	}

	/**
	 * Redirect users from the edit-plover_form and edit-plover_form_records screens to the Form dashboard page.
	 *
	 * @return void
	 */
	public function redirect_edit_screen_to_form_dashboard() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return;
		}

		$screen = get_current_screen();

		if ( ! $screen || ! isset( $screen->id ) ) {
			return;
		}

		$redirect = null;

		if ( 'edit-plover_form' === $screen->id ) {
			$redirect = admin_url( 'admin.php?page=plover-form#/forms' );
		} elseif ( 'edit-plover_form_record' === $screen->id ) {
			$redirect = admin_url( 'admin.php?page=plover-form#/submissions' );
		}

		if ( $redirect ) {
			wp_safe_redirect( $redirect );
			exit;
		}
	}

	/**
	 * Is in plover form editor screen
	 *
	 * @return bool
	 */
	public function is_block_editor_screen() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		// Only load in block editor contexts, not site editor
		return $screen && $screen->id !== 'site-editor' && $screen->is_block_editor;
	}

	/**
	 * Restrict allowed blocks when editing plover_form posts.
	 *
	 * Only allows field blocks and supporting blocks. The form block is excluded
	 * because visual wrapping is handled via DOM manipulation in the editor script.
	 *
	 * @param $allowed_block_types
	 * @param $editor_context
	 *
	 * @return mixed
	 */
	public function form_editor_allowed_blocks( $allowed_block_types, $editor_context ) {
		// Only apply to plover_form post type.
		if ( ! isset( $editor_context->post ) || PLOVER_FORM_POST_TYPE !== $editor_context->post->post_type ) {
			return $allowed_block_types;
		}

		$all_blocks         = \WP_Block_Type_Registry::get_instance()->get_all_registered();
		$plover_form_blocks = [];

		foreach ( $all_blocks as $block_name => $block_type ) {
			if ( strpos( $block_name, 'plover-form/' ) === 0 ) {
				$plover_form_blocks[] = $block_name;
			}
		}

		// Allow only plover-form blocks, button, and core blocks.
		// Visual wrapping is handled by JavaScript DOM manipulation.
		return array_merge( $plover_form_blocks, array(
			// Core blocks for rich content.
			'core/accordion',
			'core/audio',
			'core/button', // Used for the submit button.
			'core/code',
			'core/column',
			'core/columns',
			'core/details',
			'core/group',
			'core/heading',
			'core/icon',
			'core/image',
			'core/list-item',
			'core/list',
			'core/math',
			'core/paragraph',
			'core/row',
			'core/separator',
			'core/spacer',
			'core/stack',
			'core/subhead',
			'core/video',
		) );
	}

	/**
	 * Modify block editor settings for plover-form posts.
	 *
	 * @param $settings
	 * @param $editor_context
	 *
	 * @return mixed
	 */
	public function block_editor_settings_all( $settings, $editor_context ) {
		// Only apply to plover_form post type.
		if ( ! isset( $editor_context->post ) || PLOVER_FORM_POST_TYPE !== $editor_context->post->post_type ) {
			return $settings;
		}

		// Disable block locking capability.
		$settings['canLockBlocks'] = false;

		return $settings;
	}

	/**
	 * Disable the block directory in the form editor.
	 *
	 * Removes the block directory assets (install blocks from the inserter)
	 * since this feature is not needed in the form editor.
	 * Hooked to `current_screen` so it runs before scripts are enqueued.
	 *
	 * @param \WP_Screen $screen The current screen object.
	 *
	 * @return void
	 */
	public function disable_block_directory( $screen ) {
		if ( ! isset( $screen->post_type ) ) {
			return;
		}
		if ( PLOVER_FORM_POST_TYPE === $screen->post_type ) {
			remove_action( 'enqueue_block_editor_assets', 'wp_enqueue_editor_block_directory_assets' );
		}
	}

	/**
	 * Render shortcode
	 *
	 * @param $attributes
	 *
	 * @return string
	 */
	public function render_shortcode( $attributes ) {
		if ( is_feed() ) {
			return ''; // Don't render on feed
		}

		// Pass shortcode attributes as override so that shortcode-level `id`
		// (or other instance attributes) flow into inner form blocks.
		$synced_form    = new SyncedForm( $attributes['ref'] ?? '', $attributes );
		$synced_content = $synced_form->render();

		return $synced_content === false ? '' : $synced_content;
	}

	/**
	 * @param int $post_id The deleted post ID.
	 * @param \WP_Post $post The deleted post object.
	 *
	 * @return void
	 */
	public function invalidate_filters_cache( $post_id, $post ) {
		if ( $post->post_type === PLOVER_FORM_RECORD_POST_TYPE ) {
			wp_cache_delete( Record::SOURCE_IDS_CACHE_KEY, PLOVER_FORM_CACHE_GROUP );
		}
	}

	/**
	 * Cleanup spam and trashed submissions
	 *
	 * @return void
	 */
	public function handle_cleanup() {
		$cutoff = wp_date( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$result = Record::purge( 'spam,trash', $cutoff );
		if ( $result['has_more'] ) {
			Async::single( time() + 60, 'plover-form/cleanup', array(), 'plover-form', true );
		}
	}

	/**
	 * Handle ajax form submission
	 *
	 * @return never
	 */
	public function process_ajax_submission() {
		$accepts_json = isset( $_SERVER['HTTP_ACCEPT'] ) && false !== strpos( strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) ), 'application/json' );
		$result       = $this->process_form_submission();
		$has_error    = is_wp_error( $result );

		if ( ! $result || $has_error ) { // Submission failed
			$general_error       = esc_html__( 'An error occurred. Please try again later.', 'plover-form' );
			$is_validation_error = Error::is_validation_error( $result );
			$accepts_json && wp_send_json_error( // JSON response die here
				$has_error ? $result : array(
					[
						'message' => $general_error,
						'code'    => 'unknown',
					]
				),
				$is_validation_error ? 400 : 500,
				JSON_UNESCAPED_SLASHES
			);

			$error_messages = $has_error ? $result->get_error_messages() : $general_error;

			// Non-JSON request, output the error message directly.
			if ( $is_validation_error ) {
				header( 'HTTP/1.1 400 Bad Request', true, 400 );
			} else {
				header( 'HTTP/1.1 500 Server Error', true, 500 );
			}
			echo '<div class="plover-form-errors-summary"><ul class="form-errors">';
			foreach ( $error_messages as $error_message ) {
				echo '<li class="error-message">' . esc_html( $error_message ) . '</li>';
			}
			echo '</ul></div>';

			die();
		} else { // Submission success
			$data   = array();
			$record = Record::from_post( $result['plover-form-record'] );
			if ( ! is_wp_error( $record ) ) {
				$data = $record->get_compiled_fields( 'ajax' );
			}

			$accepts_json && wp_send_json( // JSON response die here
				array(
					'success'     => true,
					'data'        => $data,
					'refreshArgs' => $result,
				),
				null,
				JSON_UNESCAPED_SLASHES
			);

			// Non-JSON request, Output success messages directly.
			echo '<h4>' . esc_html__( 'Your message has been sent', 'plover-form' );
			die();
		}
	}

	/**
	 * Handle POST form submission
	 */
	public function process_form_submission() {
		// TODO: handle preview mode
		$form_payload = isset( $_POST['plover-form-payload'] ) ? sanitize_text_field( wp_unslash( $_POST['plover-form-payload'] ) ) : null;
		// Form payload check
		$form_payload = Payload::decrypt( $form_payload );
		if ( false === $form_payload ) {
			return Error::system_error( 'invalid_form', __( 'Invalid form.', 'plover-form' ) );
		}

		$id          = sanitize_text_field( wp_unslash( $form_payload['data']['id'] ?? '' ) );
		$ref_id      = sanitize_text_field( wp_unslash( $form_payload['data']['ref'] ?? '' ) );
		$honeypot_id = sanitize_text_field( wp_unslash( $form_payload['data']['hp'] ?? '' ) );

		if ( ! is_string( $id ) || ! is_string( $ref_id ) || ! is_string( $honeypot_id ) || empty( $id ) || empty( $ref_id ) || empty( $honeypot_id ) ) {
			return Error::system_error( 'invalid_form', __( 'Invalid form.', 'plover-form' ) );
		}

		// Nonce checks no security benefit for logged out users.
		if ( is_user_logged_in() ) {
			check_admin_referer( "plover-form_{$id}" );
		}

		$form = ( new SyncedForm( $ref_id ) )->get_form( array(
			'id' => $id,
		) );

		if ( ! $form ) {
			return Error::system_error( 'invalid_form', __( 'Invalid form.', 'plover-form' ) );
		}

		// Set form data from $_POST
		$form->set_data( $_POST );

		$result = Validator::validate( $form );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Form validation was successful. Processing has begun.
		$record_id = $form->process( $honeypot_id );

		// Unable to save the submission
		if ( is_wp_error( $record_id ) ) {
			return $record_id;
		}

		$refresh_args = array(
			'plover-form-id'      => $id,
			'plover-form-record'  => $record_id,
			'plover-form-wpnonce' => wp_create_nonce( "plover-form-record-{$record_id}" ),
		);

		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return $refresh_args;
		}

		$thanks_type     = $form->get_attribute( 'thanksType', 'text' );
		$redirect        = '';
		$custom_redirect = false;

		if ( $thanks_type === 'redirect' ) {
			$custom_redirect = true;
			$redirect        = esc_url_raw( $form->get_attribute( 'thanksRedirect', '' ) );
		}

		if ( ! $redirect ) {
			$custom_redirect = false;
			$redirect        = wp_get_referer();
		}
		if ( ! $redirect ) {
			$custom_redirect = false;
			$redirect        = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		}

		if ( ! $custom_redirect ) {
			$redirect = add_query_arg(
				urlencode_deep( $refresh_args ),
				$redirect
			);
		}

		/**
		 * Filter the URL where the reader is redirected after submitting a form.
		 *
		 * @param string $redirect Post submission URL.
		 * @param \Plover\Form\Forms\Form $form .
		 *
		 * @since 1.0.0
		 *
		 */
		$redirect = apply_filters( 'plover-form/redirect_url', $redirect, $form );

		// TODO: Only allow local redirect now. Add custom domain settings support in feature releases.
		wp_safe_redirect( $redirect );
		exit( 0 );
	}
}
