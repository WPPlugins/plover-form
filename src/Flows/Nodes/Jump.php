<?php

namespace Plover\Form\Flows\Nodes;

use Plover\Form\Flows\Contracts\NodeHandlerInterface;
use Plover\Form\Flows\Contracts\NodeSchemaInterface;
use Plover\Form\Flows\Engine\Context;
use Plover\Form\Flows\Engine\Engine;
use Plover\Form\Flows\Engine\ExecutionResult;
use Plover\Form\Flows\Entities\FlowRun;
class Jump implements NodeHandlerInterface, NodeSchemaInterface {
    /**
     * @return array[]
     */
    public function schema() : array {
        return [
            'attributes' => [
                'target_node_id' => [
                    'type'    => 'key',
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
