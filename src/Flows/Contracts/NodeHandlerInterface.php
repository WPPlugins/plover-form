<?php

namespace Plover\Form\Flows\Contracts;

use Plover\Form\Flows\Engine\Context;
use Plover\Form\Flows\Engine\Engine;
use Plover\Form\Flows\Engine\ExecutionResult;
use Plover\Form\Flows\Entities\FlowRun;

/**
 * All workflow nodes must implement this interface in order to be executed by the engine.
 *
 * @since 1.0.0
 */
interface NodeHandlerInterface {
	/**
	 * @param array $node
	 * @param Context $context
	 * @param Engine $engine
	 * @param FlowRun $run
	 *
	 * @return ExecutionResult
	 */
	public function execute( $node, $context, $engine, $run );
}
