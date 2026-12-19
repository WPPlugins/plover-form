<?php

namespace Plover\Form\Flows\Nodes;

use Plover\Form\Flows\Contracts\EagerNodeInterface;
use Plover\Form\Flows\Contracts\NodeHandlerInterface;
use Plover\Form\Flows\Contracts\NodeSchemaInterface;
use Plover\Form\Flows\Engine\Context;
use Plover\Form\Flows\Engine\Engine;
use Plover\Form\Flows\Engine\ExecutionResult;
use Plover\Form\Flows\Entities\FlowRun;
use Plover\Form\Flows\Enum\ExecutionStatus;
use Plover\Form\Flows\Queue\Queue;
use Plover\Form\Flows\TypeRegistry;
use Plover\Form\Integrations\Mailers\Message;
use Plover\Form\Utils\Token;
/**
 * @since 1.0.0
 */
class Confirmation implements NodeHandlerInterface, EagerNodeInterface, NodeSchemaInterface {
    /**
     * @var Queue
     */
    protected $queue;

    /**
     * @var Engine
     */
    protected $engine;

    /**
     * @var TypeRegistry
     */
    protected $types;

    /**
     * Cooldown time in seconds for resending emails (e.g., 60 seconds)
     */
    private const RESEND_COOLDOWN = 60;

    /**
     * @param Queue $queue
     */
    public function __construct( Queue $queue, Engine $engine, TypeRegistry $types ) {
        $this->queue = $queue;
        $this->engine = $engine;
        $this->types = $types;
    }

    /**
     * @return array[]
     */
    public function schema() : array {
        return [
            'attributes' => [
                'to'          => [
                    'type'    => 'string',
                    'default' => '',
                ],
                'cc'          => [
                    'type'    => 'string',
                    'default' => '',
                ],
                'subject'     => [
                    'type'    => 'string',
                    'default' => '',
                ],
                'body'        => [
                    'type'    => 'rich',
                    'default' => '',
                ],
                'from_name'   => [
                    'type'    => 'string',
                    'default' => '',
                ],
                'reply_to'    => [
                    'type'    => 'string',
                    'default' => '',
                ],
                'success_url' => [
                    'type'    => 'url',
                    'default' => '',
                ],
                'failure_url' => [
                    'type'    => 'url',
                    'default' => '',
                ],
            ],
        ];
    }

    /**
     * @param array $node
     * @param Context $context
     * @param Engine $engine
     * @param FlowRun $run
     *
     * @return ExecutionResult
     */
    public function execute(
        $node,
        $context,
        $engine,
        $run
    ) {
        $node_id = $node['id'] ?? '';
        $run->warning( sprintf( 
            /* translators: %s is the node type name */
            __( 'Skip premium node: [%s], please upgrade your plan.', 'plover-form' ),
            $node['type'] ?? ''
         ), [], $node_id );
        return ExecutionResult::continue();
    }

    /**
     * @param array $data
     * @param string $title
     * @param string $message
     * @param int $status
     *
     * @return void
     */
    private function die(
        array $data,
        string $title,
        string $message,
        int $status
    ) : void {
        $redirect = '';
        if ( 200 === $status && !empty( $data['success_url'] ) ) {
            $redirect = esc_url_raw( (string) $data['success_url'] );
        }
        if ( 200 !== $status && !empty( $data['failure_url'] ) ) {
            $redirect = esc_url_raw( (string) $data['failure_url'] );
        }
        if ( '' !== $redirect ) {
            wp_safe_redirect( add_query_arg( [
                'confirmation-status'  => (int) $status,
                'confirmation-title'   => sanitize_text_field( $title ),
                'confirmation-message' => sanitize_text_field( $message ),
            ], $redirect ) );
            exit;
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        wp_die( esc_html( $message ), esc_html( $title ), [
            'response' => $status,
        ] );
    }

}
