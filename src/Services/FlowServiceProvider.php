<?php

namespace Plover\Form\Services;

use Plover\Form\Flows\Entities\FlowRun;
use Plover\Form\Flows\Entities\Task;
use Plover\Form\Flows\Enum\RunStatus;
use Plover\Form\Flows\Enum\TaskStatus;
use Plover\Form\Flows\FlowSanitizer;
use Plover\Form\Flows\NodeRegistry;
use Plover\Form\Flows\TriggerManager;
use Plover\Form\Flows\TypeRegistry;
/**
 * Bootstrap form flow
 *
 * @since 1.0.0
 */
class FlowServiceProvider extends ServiceProvider {
    /**
     * @var array
     */
    public $singletons = [
        \Plover\Form\Flows\NodeRegistry::class,
        \Plover\Form\Flows\TriggerManager::class,
        \Plover\Form\Flows\TypeRegistry::class,
        \Plover\Form\Flows\SanitizerRegistry::class,
        \Plover\Form\Flows\Engine\Engine::class,
        \Plover\Form\Flows\Queue\Queue::class
    ];

    public $aliases = [
        'nodes'    => \Plover\Form\Flows\NodeRegistry::class,
        'triggers' => \Plover\Form\Flows\TriggerManager::class,
        'types'    => \Plover\Form\Flows\TypeRegistry::class,
        'engine'   => \Plover\Form\Flows\Engine\Engine::class,
        'queue'    => \Plover\Form\Flows\Queue\Queue::class,
    ];

    /**
     * Run after current service is registered
     *
     * @return void
     */
    public function register() {
        $this->nest->registered( function ( NodeRegistry $nodes, TriggerManager $triggers, TypeRegistry $types ) {
            // Register all triggers
            $triggers->register( 'form_submitted', \Plover\Form\Flows\Triggers\FormSubmittedTrigger::class );
            // Register all nodes
            $nodes->register( 'start', \Plover\Form\Flows\Nodes\Start::class );
            $nodes->register( 'end', \Plover\Form\Flows\Nodes\End::class );
            $nodes->register( 'abort', \Plover\Form\Flows\Nodes\Abort::class );
            $nodes->register( 'condition', \Plover\Form\Flows\Nodes\Condition::class );
            $nodes->register( 'confirmation', \Plover\Form\Flows\Nodes\Confirmation::class );
            $nodes->register( 'send-email', \Plover\Form\Flows\Nodes\SendEmail::class );
            $nodes->register( 'slack', \Plover\Form\Flows\Nodes\Slack::class );
            $nodes->register( 'jump', \Plover\Form\Flows\Nodes\Jump::class );
            $nodes->register( 'delay', \Plover\Form\Flows\Nodes\Delay::class );
            // Register all typed values
            $types->register( new \Plover\Form\Flows\TypedValues\Types\RawType() );
            $types->register( new \Plover\Form\Flows\TypedValues\Types\TextType() );
            $types->register( new \Plover\Form\Flows\TypedValues\Types\TextareaType() );
            $types->register( new \Plover\Form\Flows\TypedValues\Types\UrlType() );
            $types->register( new \Plover\Form\Flows\TypedValues\Types\NameType() );
            $types->register( new \Plover\Form\Flows\TypedValues\Types\EmailType() );
            $types->register( new \Plover\Form\Flows\TypedValues\Types\NumberType() );
            $types->register( new \Plover\Form\Flows\TypedValues\Types\CheckboxType() );
            $types->register( new \Plover\Form\Flows\TypedValues\Types\MultipleChoiceType() );
            $types->register( new \Plover\Form\Flows\TypedValues\Types\SingleChoiceType() );
            $types->register( new \Plover\Form\Flows\TypedValues\Types\SelectType() );
            $types->register( new \Plover\Form\Flows\TypedValues\Types\DatetimeType() );
        }, 5 );
    }

    /**
     * Boot flow service
     */
    public function boot() {
        // Register flow post type
        add_action( 'init', array($this, 'register_post_type') );
        add_action(
            'wp_insert_post_data',
            array($this, 'sanitize_flow_data'),
            10,
            2
        );
        add_action(
            'rest_prepare_' . PLOVER_FORM_FLOW_POST_TYPE,
            array($this, 'transform_flow_data'),
            10,
            3
        );
        // @see https://developer.wordpress.org/reference/functions/register_post_type/#show_in_menu
        add_action( 'admin_menu', array($this, 'admin_menu') );
        // Register flow rest api
        add_action( 'rest_api_init', array($this, 'register_reset_api') );
        // Sync tasks status with flow run status
        add_action(
            'plover-form/queue_task_succeeded',
            array($this, 'handle_task_status_change'),
            10,
            2
        );
        add_action(
            'plover-form/queue_task_failed',
            array($this, 'handle_task_status_change'),
            10,
            2
        );
        add_action(
            'plover-form/queue_task_retry',
            array($this, 'handle_task_status_change'),
            10,
            2
        );
        // Cleanup outdated flow runs
        add_action( 'plover-form/cleanup', array($this, 'handle_cleanup') );
        // Add system variables to flow run context
        add_filter(
            'plover-form/flow_run_context_data',
            array($this, 'add_flow_run_context_vars'),
            10,
            3
        );
        // Enqueue form flows assets
        $this->scripts->enqueue_dashboard_asset( 'plover-form-flows', array(
            'src'         => PLOVER_FORM_PLUGIN_URL . 'assets/js/form-flows/index.min.js',
            'path'        => PLOVER_FORM_PLUGIN_PATH . 'assets/js/form-flows/index.min.js',
            'ver'         => PLOVER_FORM_VERSION,
            'asset'       => PLOVER_FORM_PLUGIN_PATH . 'assets/js/form-flows/index.min.asset.php',
            'translation' => PLOVER_FORM_SLUG,
            'condition'   => [$this, 'is_form_flows_screen'],
        ) );
        $this->styles->enqueue_dashboard_asset( 'plover-form-flows', array(
            'src'       => PLOVER_FORM_PLUGIN_URL . 'assets/js/form-flows/style.min.css',
            'path'      => PLOVER_FORM_PLUGIN_PATH . 'assets/js/form-flows/style.min.css',
            'ver'       => PLOVER_FORM_VERSION,
            'rtl'       => 'replace',
            'condition' => [$this, 'is_form_flows_screen'],
            'deps'      => array('wp-components', 'plover-form-admin'),
        ) );
        // Load block editor scripts in flow page to access form blocks
        add_filter( 'should_load_block_editor_scripts_and_styles', function ( $should_load ) {
            if ( $should_load ) {
                return $should_load;
            }
            if ( $this->is_form_flows_screen() ) {
                $should_load = true;
            }
            return $should_load;
        } );
        add_action( 'admin_enqueue_scripts', function () {
            if ( $this->is_form_flows_screen() ) {
                // Load classic editor and media library scripts
                wp_enqueue_editor();
                wp_enqueue_media();
            }
        } );
    }

    /**
     * Register flow post type
     *
     * @return void
     */
    public function register_post_type() {
        register_post_type( PLOVER_FORM_FLOW_POST_TYPE, array(
            'labels'                => array(
                'name'          => __( 'Flows', 'plover-form' ),
                'singular_name' => __( 'Flow', 'plover-form' ),
                'add_new_item'  => __( 'Add New Flow', 'plover-form' ),
                'edit_item'     => __( 'Edit Flow', 'plover-form' ),
                'new_item'      => __( 'New Flow', 'plover-form' ),
                'view_item'     => __( 'View Flow', 'plover-form' ),
                'search_items'  => __( 'Search Flows', 'plover-form' ),
                'not_found'     => __( 'No flows found.', 'plover-form' ),
                'item_updated'  => __( 'Flow updated.', 'plover-form' ),
            ),
            'public'                => false,
            'show_ui'               => false,
            'show_in_menu'          => false,
            'show_in_rest'          => true,
            'rest_base'             => 'plover-form-flows',
            'rest_controller_class' => \Plover\Form\Controllers\Flow::class,
            'capability_type'       => 'page',
            'capabilities'          => array(
                'read'                   => 'manage_options',
                'read_private_posts'     => 'manage_options',
                'create_posts'           => 'manage_options',
                'publish_posts'          => 'manage_options',
                'edit_posts'             => 'manage_options',
                'edit_others_posts'      => 'manage_options',
                'edit_published_posts'   => 'manage_options',
                'delete_posts'           => 'manage_options',
                'delete_others_posts'    => 'manage_options',
                'delete_published_posts' => 'manage_options',
            ),
            'map_meta_cap'          => true,
            'hierarchical'          => true,
            'supports'              => array(
                'title',
                'editor',
                'author',
                'revisions',
                'custom-fields'
            ),
            'has_archive'           => false,
            'exclude_from_search'   => true,
            'publicly_queryable'    => false,
            'query_var'             => false,
            'rewrite'               => false,
            'can_export'            => true,
            'delete_with_user'      => false,
        ) );
        // Register post meta for tracking flow trigger type.
        register_post_meta( PLOVER_FORM_FLOW_POST_TYPE, '_pf_trigger_type', array(
            'type'              => 'string',
            'single'            => true,
            'default'           => 'form_submitted',
            'show_in_rest'      => array(
                'schema' => [
                    'type'    => 'string',
                    'enum'    => array('form_submitted'),
                    'context' => array('edit', 'view'),
                ],
            ),
            'auth_callback'     => function () {
                return current_user_can( 'edit_pages' );
            },
            'sanitize_callback' => function ( $value ) {
                $allowed = array('form_submitted');
                return ( in_array( $value, $allowed, true ) ? $value : '' );
            },
        ) );
        register_post_meta( PLOVER_FORM_FLOW_POST_TYPE, '_pf_async_mode', array(
            'type'              => 'boolean',
            'single'            => true,
            'default'           => false,
            'show_in_rest'      => array(
                'schema' => [
                    'type'    => 'boolean',
                    'context' => array('edit', 'view'),
                ],
            ),
            'auth_callback'     => function () {
                return current_user_can( 'edit_pages' );
            },
            'sanitize_callback' => 'rest_sanitize_boolean',
        ) );
    }

    /**
     * Sanitize flow data before saving it.
     *
     * @param array $data
     * @param array $postarr
     *
     * @return array mixed
     */
    public function sanitize_flow_data( $data, $postarr ) {
        static $is_sanitizing = false;
        if ( $is_sanitizing ) {
            return $data;
        }
        if ( PLOVER_FORM_FLOW_POST_TYPE !== ($data['post_type'] ?? '') ) {
            return $data;
        }
        // Ignore autosave and trashed flow
        $status = $data['post_status'] ?? '';
        if ( in_array( $status, array('auto-draft', 'trash'), true ) ) {
            return $data;
        }
        $post_id = (int) ($postarr['ID'] ?? 0);
        if ( $post_id > 0 && (wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id )) ) {
            return $data;
        }
        if ( empty( $data['post_content'] ) ) {
            return $data;
        }
        $unslashed = wp_unslash( (string) $data['post_content'] );
        $sanitizer = new FlowSanitizer($this->nest->get( \Plover\Form\Flows\NodeRegistry::class ), $this->nest->get( \Plover\Form\Flows\SanitizerRegistry::class ));
        $is_sanitizing = true;
        try {
            $existing = null;
            if ( $post_id > 0 ) {
                $existing_post = get_post( $post_id );
                if ( $existing_post instanceof \WP_Post ) {
                    $existing = (string) $existing_post->post_content;
                }
            }
            // wp_insert_post_data expects slashed values in $data['post_content'].
            $cleaned = (string) wp_json_encode( $sanitizer->sanitize( $unslashed, $existing ), JSON_UNESCAPED_UNICODE );
            $data['post_content'] = wp_slash( $cleaned );
        } finally {
            $is_sanitizing = false;
        }
        return $data;
    }

    /**
     * @param \WP_REST_Response $response
     * @param \WP_Post $post
     * @param \WP_REST_Request $request
     *
     * @return \WP_REST_Response
     */
    public function transform_flow_data( $response, $post, $request ) {
        if ( is_wp_error( $response ) ) {
            return $response;
        }
        if ( !isset( $response->data['content'] ) ) {
            return $response;
        }
        $stored = $post->post_content;
        if ( empty( $stored ) ) {
            return $response;
        }
        $sanitizer = new FlowSanitizer($this->nest->get( \Plover\Form\Flows\NodeRegistry::class ), $this->nest->get( \Plover\Form\Flows\SanitizerRegistry::class ));
        $response->data['content'] = (string) wp_json_encode( $sanitizer->transform( $stored ), JSON_UNESCAPED_UNICODE );
        return $response;
    }

    /**
     * Add plugin flow menu
     *
     * @return void
     */
    public function admin_menu() {
        add_submenu_page(
            PLOVER_FORM_SLUG,
            __( 'Flows', 'plover-form' ),
            __( 'Flows', 'plover-form' ),
            'manage_options',
            'plover-form-flows',
            array($this, 'render_form_flows')
        );
    }

    /**
     * Register rest api
     *
     * @return void
     */
    public function register_reset_api() {
        new \Plover\Form\Controllers\FlowRun();
        new \Plover\Form\Controllers\FlowLog();
        new \Plover\Form\Controllers\Task();
        register_rest_route( 'plover-form/v1', '/queue/ping', array(
            'methods'             => 'POST',
            'callback'            => array($this, 'rest_handle_queue_ping'),
            'permission_callback' => function () {
                return current_user_can( 'manage_options' );
            },
        ) );
        register_rest_route( 'plover-form/v1', '/queue/pong', array(
            'methods'             => 'GET',
            'callback'            => array($this, 'rest_handle_queue_pong'),
            'permission_callback' => function () {
                return current_user_can( 'manage_options' );
            },
        ) );
    }

    /**
     * @return \WP_Error|\WP_HTTP_Response|\WP_REST_Response
     */
    public function rest_handle_queue_ping() {
        if ( !function_exists( 'as_enqueue_async_action' ) ) {
            return new \WP_Error('as_missing', __( 'Action Scheduler is unavailable.', 'plover-form' ), [
                'status' => 500,
            ]);
        }
        $test_id = uniqid( 'test_' );
        // Ensure that test tasks can be executed immediately
        // clean old test result
        delete_option( 'plover_form_as_test_result' );
        $action_id = as_enqueue_async_action( 'plover-form/queue_healthcheck', array($test_id) );
        if ( !$action_id ) {
            return new \WP_Error('as_failed', __( 'Unable to schedule the test task.', 'plover-form' ), [
                'status' => 500,
            ]);
        }
        // Record it in the database to determine whether the task is stuck in the “pending” state.
        update_option( 'plover_form_as_test_result', [
            'status'    => 'pending',
            'test_id'   => $test_id,
            'action_id' => $action_id,
            'timestamp' => time(),
        ] );
        return rest_ensure_response( [
            'success'   => true,
            'test_id'   => $test_id,
            'action_id' => $action_id,
            'message'   => __( 'The test task has been submitted and is awaiting execution in the background.', 'plover-form' ),
        ] );
    }

    /**
     * @return \WP_Error|\WP_HTTP_Response|\WP_REST_Response
     */
    public function rest_handle_queue_pong() {
        $result = get_option( 'plover_form_as_test_result' );
        if ( !$result ) {
            return rest_ensure_response( [
                'status'  => 'not_started',
                'message' => __( 'Testing has not yet begun.', 'plover-form' ),
            ] );
        }
        return rest_ensure_response( $result );
    }

    /**
     * Sync tasks status with flow run status
     *
     * @param int $task_id
     * @param Task $task
     *
     * @return void
     */
    public function handle_task_status_change( $task_id, $task ) {
        $run = $task->run();
        if ( !$run || RunStatus::WAITING_TASKS !== $run->status ) {
            return;
        }
        // If any tasks fail, mark the current run as failed.
        $failed = $run->tasksQuery( TaskStatus::FAILED )->count();
        if ( $failed > 0 ) {
            $affected = FlowRun::where( 'id', $task->run_id )->where( 'status', RunStatus::WAITING_TASKS )->update( [
                'status' => RunStatus::FAILED,
            ] );
            if ( $affected ) {
                $run->error( sprintf( 
                    /* translators: %d is the failed tasks count */
                    __( 'Flow finished, but %d async task(s) failed.', 'plover-form' ),
                    $failed
                 ) )->savePendingLogs();
            }
            return;
        }
        // If there are any pending tasks, continue waiting.
        $pending = $run->tasksQuery( [TaskStatus::RUNNING, TaskStatus::PENDING, TaskStatus::RETRYING] )->count();
        if ( $pending > 0 ) {
            return;
        }
        // All tasks are complete, mark the current run as complete.
        $affected = FlowRun::where( 'id', $task->run_id )->where( 'status', RunStatus::WAITING_TASKS )->update( [
            'status' => RunStatus::COMPLETED,
        ] );
        if ( $affected ) {
            $run->info( __( 'The flow and all async tasks completed successfully.', 'plover-form' ) )->savePendingLogs();
        }
    }

    /**
     * Cleanup flow runs
     *
     * @return void
     */
    public function handle_cleanup() {
        $completed_cutoff = gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS );
        $failed_cutoff = gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS );
        // Delete completed runs that are more than 60 days old
        FlowRun::where( 'status', RunStatus::COMPLETED )->where( 'created_at', '<', $completed_cutoff )->chunk( 500, function ( $runs ) {
            $ids = array_map( fn( $m ) => $m->id, $runs );
            FlowRun::whereIn( 'id', $ids )->delete();
        } );
        // Delete failed runs that are more than 90 days old
        FlowRun::whereIn( 'status', array(RunStatus::FAILED, RunStatus::ABORTED, RunStatus::CANCELED) )->where( 'created_at', '<', $failed_cutoff )->chunk( 500, function ( $runs ) {
            $ids = array_map( fn( $m ) => $m->id, $runs );
            FlowRun::whereIn( 'id', $ids )->delete();
        } );
    }

    /**
     * @param \Plover\Form\Flows\Engine\Context $context
     * @param \Plover\Form\Flows\Entities\FlowRun $run
     * @param \Plover\Form\Flows\TypeRegistry $types
     *
     * @return \Plover\Form\Flows\Engine\Context
     */
    public function add_flow_run_context_vars( $context, $run, $types ) {
        /**
         * Add form fields value to context data
         */
        $form_id = absint( $run->record_snapshot['form'] ?? 0 );
        $fields = $run->record_snapshot['fields'] ?? [];
        if ( $form_id > 0 && is_array( $fields ) ) {
            $form_data = array();
            foreach ( $fields as $field ) {
                $form_data["form-{$form_id}.{$field['id']}"] = $field;
            }
            $context->merge( $form_data );
        }
        /**
         * Form metas
         */
        $context->set( 'form.title', $types->make( 'text', get_the_title( $form_id ) ), __( 'Form Title', 'plover-form' ) );
        $context->set( 'form.edit-url', $types->make( 'url', admin_url( 'post.php?post=' . $form_id . '&action=edit' ) ), __( 'Edit Form URL', 'plover-form' ) );
        $context->set( 'form.source-title', $types->make( 'text', $run->record_snapshot['source_title'] ?? '' ), __( 'Source Page Title', 'plover-form' ) );
        $context->set( 'form.source-url', $types->make( 'url', $run->record_snapshot['source_permalink'] ?? '' ), __( 'Source Page URL', 'plover-form' ) );
        $context->set( 'form.submission-time', $types->make( 'datetime', $run->record_snapshot['submission_time'] ?? '' ), __( 'Submission Time', 'plover-form' ) );
        /**
         * Flow variables
         */
        $context->set( 'flow.id', $types->make( 'number', $run->flow_id ), __( 'Flow ID', 'plover-form' ) );
        $context->set( 'flow.title', $types->make( 'text', $run->flow()->title() ), __( 'Flow Title', 'plover-form' ) );
        $context->set( 'flow.run-id', $types->make( 'number', $run->id ), __( 'Run ID', 'plover-form' ) );
        $context->set( 'flow.trigger-time', $types->make( 'datetime', $run->created_at ), __( 'Trigger Time', 'plover-form' ) );
        /**
         * Admins
         */
        $admins = get_users( array(
            'role'   => 'administrator',
            'fields' => array('ID', 'display_name', 'user_email'),
        ) );
        foreach ( $admins as $admin ) {
            $email = $types->make( 'email', $admin->user_email );
            if ( $email ) {
                $context->set( "system.users.{$admin->ID}", $email, $admin->display_name );
            }
        }
        /**
         * System and site variables
         */
        $context->set( 'system.site-title', $types->make( 'text', get_bloginfo( 'name' ) ), __( 'Site Title', 'plover-form' ) );
        $context->set( 'system.site-tagline', $types->make( 'text', get_bloginfo( 'description' ) ), __( 'Site Tagline', 'plover-form' ) );
        $context->set( 'system.site-wpurl', $types->make( 'url', site_url() ), __( 'WordPress URL', 'plover-form' ) );
        $context->set( 'system.site-url', $types->make( 'url', home_url() ), __( 'Site URL', 'plover-form' ) );
        $context->set( 'system.current-time', $types->make( 'datetime', 'now' ), __( 'Current Time', 'plover-form' ) );
        return $context;
    }

    /**
     * Render the form fows page
     *
     * @return void
     */
    public function render_form_flows() {
        ?>
        <div id="plover-form-flows" class="plover-form-admin"></div>
		<?php 
    }

    /**
     * Is in plover form flows screen
     *
     * @return bool
     */
    public function is_form_flows_screen() {
        if ( !function_exists( 'get_current_screen' ) ) {
            return false;
        }
        $screen = get_current_screen();
        if ( !$screen || !isset( $screen->id ) ) {
            return false;
        }
        return 'plover-form_page_plover-form-flows' === $screen->id;
    }

}
