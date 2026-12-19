<?php

namespace Plover\Form\Flows\Nodes;

use Plover\Form\Flows\Contracts\NodeHandlerInterface;
use Plover\Form\Flows\Contracts\NodeSchemaInterface;
use Plover\Form\Flows\Engine\Context;
use Plover\Form\Flows\Engine\Engine;
use Plover\Form\Flows\Engine\ExecutionResult;
use Plover\Form\Flows\Entities\FlowRun;
use Plover\Form\Utils\Async;
/**
 * @since 1.0.0
 */
class Delay implements NodeHandlerInterface, NodeSchemaInterface {
    /**
     * @return array[]
     */
    public function schema() : array {
        return [
            'attributes' => [
                'mode'      => [
                    'type'    => 'enum',
                    'enum'    => ['specified', 'relative'],
                    'default' => 'specified',
                ],
                'specified' => [
                    'type'    => 'string',
                    'default' => '',
                ],
                'days'      => [
                    'type' => 'absint',
                    'min'  => 0,
                    'max'  => 999,
                ],
                'hours'     => [
                    'type' => 'absint',
                    'min'  => 0,
                    'max'  => 23,
                ],
                'minutes'   => [
                    'type' => 'absint',
                    'min'  => 0,
                    'max'  => 59,
                ],
                'seconds'   => [
                    'type' => 'absint',
                    'min'  => 0,
                    'max'  => 59,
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

}
