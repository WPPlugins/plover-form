<?php

namespace Plover\Form\Flows\Nodes;

use Plover\Form\Flows\Contracts\NodeHandlerInterface;
use Plover\Form\Flows\Contracts\NodeSchemaInterface;
use Plover\Form\Flows\Engine\Context;
use Plover\Form\Flows\Engine\Engine;
use Plover\Form\Flows\Engine\ExecutionResult;
use Plover\Form\Flows\Entities\FlowRun;
use Plover\Form\Flows\Queue\Queue;
/**
 * @since 1.0.0
 */
class Slack implements NodeHandlerInterface, NodeSchemaInterface {
    /**
     * @var Queue
     */
    protected $queue;

    /**
     * @param Queue $queue
     */
    public function __construct( Queue $queue ) {
        $this->queue = $queue;
    }

    /**
     * @return array
     */
    public function schema() : array {
        return [
            'attributes' => [
                'method'  => [
                    'type'    => 'enum',
                    'enum'    => ['oauth', 'webhook'],
                    'default' => 'oauth',
                ],
                'channel' => [
                    'type'    => 'string',
                    'default' => '',
                ],
                'webhook' => [
                    'type'     => 'secret',
                    'sanitize' => 'sanitize_url',
                    'default'  => '',
                ],
                'message' => [
                    'type'    => 'rich',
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
        $run->warning( sprintf( 
            /* translators: %s is the node type name */
            __( 'Skip premium node: [%s], please upgrade your plan.', 'plover-form' ),
            $node['type'] ?? ''
         ), [], $node['id'] ?? '' );
        return ExecutionResult::continue();
    }

}
