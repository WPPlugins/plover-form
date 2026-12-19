<?php

namespace Plover\Form\Flows\Nodes;

use Plover\Form\Flows\Contracts\NodeHandlerInterface;
use Plover\Form\Flows\Engine\ExecutionResult;
use Plover\Form\Flows\Engine\Context;
use Plover\Form\Flows\Engine\Engine;
use Plover\Form\Flows\Entities\FlowRun;

class End implements NodeHandlerInterface {
	/**
	 * @param array $node
	 * @param Context $context
	 * @param Engine $engine
	 * @param FlowRun $run
	 *
	 * @return ExecutionResult
	 */
	public function execute( $node, $context, $engine, $run ) {
		$node_id = $node['id'] ?? __( 'unknown', 'plover-form' );
		$run->info( sprintf(
		/* translators: %s is the node id */
			__( 'Reached the end node of the process [%s]', 'plover-form' ), $node_id
		), [], $node_id );

		return ExecutionResult::end();
	}
}
