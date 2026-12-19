<?php

namespace Plover\Form\Flows\Nodes;

use Plover\Form\Flows\Contracts\NodeHandlerInterface;
use Plover\Form\Flows\Contracts\NodeSchemaInterface;
use Plover\Form\Flows\Engine\Context;
use Plover\Form\Flows\Engine\Engine;
use Plover\Form\Flows\Engine\ExecutionResult;
use Plover\Form\Flows\Entities\FlowRun;

class Condition implements NodeHandlerInterface, NodeSchemaInterface {
	/**
	 * Node schema
	 *
	 * @return array[]
	 */
	public function schema(): array {
		return [
			'attributes' => [
				'match_mode' => [
					'type'    => 'enum',
					'enum'    => [ 'first', 'all' ],
					'default' => 'first'
				],
				'branches'   => [
					'type'    => 'branches',
					'default' => [
						[
							'id'    => 'branch-1',
							'label' => __( 'Branch #1', 'plover-form' ),
							'steps' => [],
						],
						[
							'id'    => 'branch-2',
							'label' => __( 'Branch #2', 'plover-form' ),
							'steps' => [],
						],
					]
				],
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
		$node_id = $node['id'];

		if ( ! $context->has( $node_id ) ) {
			$match_mode = $this->matchMode( $node['data']['match_mode'] ?? '' );
			$branches   = $node['data']['branches'] ?? [];
			$evaluator  = new \Plover\Form\Flows\Conditions\Evaluator( $context );

			$matched = [];

			foreach ( $branches as $branch ) {
				if ( $evaluator->evaluate( $branch['conditions'] ?? [] ) ) {
					$matched[] = $branch['id'];
					if ( $match_mode === 'first' ) {
						break;
					}
				}
			}

			$context->set( $node_id, [
				'mode'    => $match_mode,
				'matched' => $matched,
				'index'   => 0,
				'done'    => []
			] );
		}

		$state = $context->raw( $node_id );
		if ( $state['index'] >= count( $state['matched'] ) ) {
			$context->delete( $node_id );

			return ExecutionResult::continue();
		}

		$branch_id = $state['matched'][ $state['index'] ];
		$steps     = $this->steps( $node, $branch_id );

		return ExecutionResult::branch( $node_id, $branch_id, $steps );
	}

	/**
	 * Get branch steps
	 *
	 * @param $node
	 * @param $branch_id
	 *
	 * @return array|mixed
	 */
	private function steps( $node, $branch_id ) {
		$branches = $node['data']['branches'] ?? [];
		foreach ( $branches as $branch ) {
			if ( $branch['id'] === $branch_id ) {
				return $branch['steps'] ?? [];
			}
		}

		return [];
	}

	/**
	 * Condition match mode
	 *
	 * @param $mode
	 *
	 * @return string
	 */
	private function matchMode( $mode ): string {
		$mode = is_string( $mode ) ? strtolower( $mode ) : 'first';

		return in_array( $mode, [ 'all', 'first' ], true )
			? $mode : 'first';
	}
}