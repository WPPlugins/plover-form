<?php

namespace Plover\Form\Flows\Nodes;

use Plover\Form\Flows\Contracts\NodeHandlerInterface;
use Plover\Form\Flows\Engine\ExecutionResult;
use Plover\Form\Flows\Engine\Context;
use Plover\Form\Flows\Engine\Engine;
use Plover\Form\Flows\Entities\FlowRun;

/**
 * Start node
 *
 * @since 1.0.0
 */
class Start implements NodeHandlerInterface {

	/**
	 * @param array $node
	 * @param Context $context
	 * @param Engine $engine
	 * @param FlowRun $run
	 *
	 * @return ExecutionResult
	 */
	public function execute( $node, $context, $engine, $run ) {
		return ExecutionResult::continue();
	}
}