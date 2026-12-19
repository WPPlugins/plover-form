<?php

namespace Plover\Form\Flows\Nodes;

use Plover\Form\Flows\Contracts\NodeHandlerInterface;
use Plover\Form\Flows\Contracts\NodeSchemaInterface;
use Plover\Form\Flows\Engine\Context;
use Plover\Form\Flows\Engine\Engine;
use Plover\Form\Flows\Engine\ExecutionResult;
use Plover\Form\Flows\Entities\FlowRun;

class Abort implements NodeHandlerInterface, NodeSchemaInterface {

	/**
	 * @return array[]
	 */
	public function schema(): array {
		return [
			'attributes' => [
				'reason'     => [
					'type' => 'string',
				],
				'conditions' => [
					'type' => 'conditions',
				],
				'terminate'  => [
					'type'    => 'bool',
					'default' => false,
				]
			]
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
	public function execute( $node, $context, $engine, $run ) {
		$conditions = $node['data']['conditions'] ?? [];
		$evaluator  = new \Plover\Form\Flows\Conditions\Evaluator( $context );
		if ( $evaluator->evaluate( $conditions ) ) {
			$reason = sanitize_text_field( $node['data']['reason'] ?? '' ) ?? sprintf(
			/* translators: %s is the node id */
				__( 'Flow aborted by Abort node: [%s].', 'plover-form' ),
				$node['id'] ?? 'null'
			);

			return ExecutionResult::abort( $reason, true === ( $node['data']['terminate'] ?? false ) );
		}

		return ExecutionResult::continue();
	}
}