<?php

namespace Plover\Form\Flows\Engine;

use Plover\Form\Database\Exception\DBException;
use Plover\Form\Flows\Contracts\NodeHandlerInterface;
use Plover\Form\Flows\Entities\Flow;
use Plover\Form\Flows\Entities\FlowRun;
use Plover\Form\Flows\Enum\ExecutionStatus;
use Plover\Form\Flows\Enum\RunStatus;
use Plover\Form\Flows\Enum\TaskStatus;
use Plover\Form\Flows\Exception\MaxDepthException;
use Plover\Form\Flows\Exception\NodeExecutionException;
use Plover\Form\Flows\NodeRegistry;
use Plover\Form\Flows\TypeRegistry;
use Plover\Form\Forms\Record;
use Plover\Form\Utils\Async;

/**
 * @since 1.0.0
 */
class Engine {
	/**
	 * Node registry instance
	 *
	 * @var NodeRegistry
	 */
	private $nodes;

	/**
	 * Types registry instance
	 *
	 * @var TypeRegistry
	 */
	private $types;

	/**
	 * Current execution depth
	 *
	 * @var int
	 */
	private $execution_steps = 0;

	/**
	 * Flow max execution depth
	 *
	 * @var int
	 */
	private $max_execution_steps;

	private $stack = [];

	/**
	 * Construct engine instance
	 *
	 * @param NodeRegistry $nodes
	 */
	public function __construct( NodeRegistry $nodes, TypeRegistry $types ) {
		$this->nodes = $nodes;
		$this->types = $types;

		$this->max_execution_steps = apply_filters( 'plover-form/flow_max_execution_steps', 100 );

		add_action( 'plover-form/execute_flow_run', function ( $run_id, $payload = array() ) {
			$run = FlowRun::find( $run_id );
			if ( ! $run ) {
				return;
			}

			$this->executeSync( $run, $payload );
		}, 10, 3 );
	}

	/**
	 * @param int $flow_id
	 * @param int|null $record_id
	 * @param array $payload
	 *
	 * @return FlowRun|\WP_Error
	 */
	public function dispatch( $flow_id, $record_id = null, $payload = array() ) {
		$flow = Flow::from_post( $flow_id );
		if ( is_wp_error( $flow ) ) {
			return $flow;
		}

		$record = Record::from_post( $record_id );
		if ( is_wp_error( $record ) ) {
			$record    = null;
			$record_id = null;
		} else {
			$record = $record->snapshot();
		}

		$run = FlowRun::create( array(
			'flow_id'         => $flow_id,
			'record_id'       => $record_id,
			'status'          => RunStatus::PENDING,
			'flow_snapshot'   => $flow->snapshot(),
			'record_snapshot' => $record,
		) );

		$run->info( sprintf(
		/* translators: 1: flow ID 2: record ID, 3: flow run id */
			__( 'Flow [#%1$d] with Record [#%2$d] has been added to the queue, Run ID [#%3$d].', 'plover-form' ), $flow_id, $record_id, $run->id
		) );
		$run->save();

		if ( $flow->is_async() ) {
			Async::dispatch(
				'plover-form/execute_flow_run',
				array( $run->id, $payload ),
				'plover-form'
			);
		} else {
			$this->executeSync( $run, $payload );
		}

		return $run;
	}

	/**
	 * @param int $run_id
	 * @param array $additional
	 *
	 * @return FlowRun|\WP_Error
	 */
	public function resume( $run_id, $additional = [] ) {
		$run = FlowRun::find( $run_id );
		if ( ! $run ) {
			return new \WP_Error( 'flow_run_not_found', __( 'Flow run not found.', 'plover-form' ) );
		}

		if ( $run->status !== RunStatus::WAITING ) {
			$msg = sprintf(
			/* translators: %s is the flow run ID */
				__( 'Unable to resume execution of flow run #%s.', 'plover-form' ), $run_id
			);
			$run->error( $msg )->save();

			return $run;
		}

		$run->info( __( 'Resume the execution of flow.', 'plover-form' ) );

		$run->save();

		Async::dispatch(
			'plover-form/execute_flow_run',
			array( $run->id, $additional ),
			'plover-form'
		);

		return $run;
	}

	/**
	 * @param FlowRun $run
	 * @param array $payload
	 *
	 * @return void
	 */
	private function executeSync( FlowRun $run, array $payload ) {
		try {
			$this->execute( $run, $payload );
		} catch ( \Exception $e ) {
			$run->error( $e->getMessage(), $e->getTrace() );
		} finally {
			// Always save changes and logs
			$run->save();
		}
	}

	/**
	 * Do execute the flow
	 *
	 * @param FlowRun $run
	 * @param string|null $resume_node_id
	 * @param array $payload
	 *
	 * @return void
	 * @throws DBException
	 */
	private function execute( $run, $payload = array() ) {
		$flow = $run->flow();
		if ( is_wp_error( $flow ) ) {
			$run->error( $flow->get_error_message(), $flow->get_error_messages() )
			    ->setStatus( RunStatus::FAILED );

			return;
		}

		$result = $flow->validate();
		if ( is_wp_error( $result ) ) {
			$run->error( $result->get_error_message(), $result->get_error_messages() )
			    ->setStatus( RunStatus::FAILED );

			return;
		}

		$run->info( sprintf(
		/* translators: 1: flow ID, 2: flow run ID */
			__( 'Flow [#%1$d] is running, Run ID [#%2$d].', 'plover-form' ), $flow->id(), $run->id
		) );

		$steps = $flow->steps();

		if ( empty( $steps ) ) {
			$run->error( __( 'Invalid flow data.', 'plover-form' ) )
			    ->setStatus( RunStatus::FAILED );

			return;
		}

		$this->execution_steps = 0;

		$context = new Context( $this->types, $run->context_data ?? [] );
		// Add additional context data before a Flow Run executes
		$context = apply_filters( 'plover-form/flow_run_context_data', $context, $run, $this->types );

		// Merge additional payload after all default items
		$context->merge( $payload );

		// TODO: When resuming from a suspended state or retrying,
		// if the stack is empty, this indicates that the state is corrupted;
		// the process should terminate immediately rather than restart from the beginning.
		$stack = $context->raw( 'flow.stack' );
		if ( is_array( $stack ) && ! empty( $stack ) ) {
			// Resume from saved state
			$this->stack = array_map( static fn( array $f ) => Frame::create( $f ), $stack );
		} else {
			// Push flow steps into frames stack when first execute
			$this->stack[] = Frame::create( [
				'type'  => Frame::FLOW_TYPE,
				'steps' => $steps
			] );
		}

		try {
			$run->setStatus( RunStatus::RUNNING );

			$this->run( $run, $context );
		} finally {
			// Save flow stack
			$context->set( 'flow.stack', $this->stack );

			$run->setContext( $context );
		}
	}

	/**
	 * @param FlowRun $run
	 * @param Context $context
	 *
	 * @return void
	 */
	private function run( $run, $context ) {
		$flow = $run->flow();

		while ( ! empty( $this->stack ) ) {
			/** @var $frame Frame */
			$frame = end( $this->stack );
			if ( $frame->hasReachedEnd() ) {
				// Pop the completed frame from the end of the stack
				array_pop( $this->stack );
				// Tell condition node current branch is completed
				$state = $context->raw( $frame->owner() );
				if ( $state ) {
					$state['done'][] = $frame->branch();
					$state['index'] ++;
					$context->set( $frame->owner(), $state );
				}

				continue;
			}

			$node_id = $frame->currentNodeID();
			$node    = $flow->get_node( $node_id );
			if ( ! $node ) {
				$run->warning( sprintf(
				/* translators: %s is the node id */
					__( 'Skip undefined node: [%s].', 'plover-form' ), $node_id
				), [], $node_id );
				$frame->next();
				continue;
			}

			try {
				$result = $this->executeSingleNode( $run, $node, $context );

				switch ( $result->status ) {
					case ExecutionStatus::BRANCH:
						$this->stack[] = Frame::create( [
							'type'   => Frame::BRANCH_TYPE,
							'owner'  => $node_id,
							'branch' => $result->branch_id,
							'steps'  => $result->steps
						] );
						break;
					case ExecutionStatus::JUMP:
						$target_index = $frame->nodeIndex( $result->target_node_id );
						if ( null === $target_index ) {
							throw new NodeExecutionException(
								sprintf(
								/* translators: %s is the target node id */
									__( 'Jump target node [%s] not found in current branch.', 'plover-form'
									), $result->target_node_id ),
								$node_id,
								$node['type'] ?? ''
							);
						}

						$run->info(
							sprintf(
							/* translators: 1: source node ID, 2: target node ID */
								__( 'Node [%1$s] issue a jump command -> target node id [%2$s]', 'plover-form' ),
								$node_id,
								$result->target_node_id
							), [], $node_id
						);

						$frame->setIndex( $target_index );

						break;
					case ExecutionStatus::PAUSE:
						$this->handlePause( $run );

						return;
					case ExecutionStatus::ABORT:
						// Terminate the entire flow
						if ( $result->terminate || count( $this->stack ) === 1 ) {
							$this->handleAbort( $run, $result );

							return;
						}

						// Abort current branch / main flow
						$frame->end();
						break;
					case ExecutionStatus::FAILED:
						$this->handleFailed(
							$run,
							$result->reason,
							[],
							$node_id,
							true
						);

						return;
					case ExecutionStatus::END:
						// All nodes have been successfully executed
						$this->handleCompleted( $run );

						return;
					default:
						$frame->next();
						break;
				}

			} catch ( MaxDepthException $e ) {
				$this->handleFailed(
					$run,
					__( 'The flow was terminated because it exceeded the maximum depth: ', 'plover-form' ) . $e->getMessage(),
					[
						'exception' => get_class( $e ),
						'file'      => $e->getFile() . ':' . $e->getLine(),
						'trace'     => $e->getTraceAsString(),
					],
					null,
					false
				);

				return;
			} catch ( \Throwable $e ) {
				$this->handleFailed(
					$run,
					__( 'An uncaught serious exception occurred while the flow was running: ', 'plover-form' ) . $e->getMessage(),
					[
						'exception' => get_class( $e ),
						'file'      => $e->getFile() . ':' . $e->getLine(),
						'trace'     => $e->getTraceAsString(),
					],
					$node_id,
					true
				);

				return;
			}
		}

		// All nodes have been successfully executed
		$this->handleCompleted( $run );
	}

	/**
	 * @param FlowRun $run
	 * @param null $node_id
	 *
	 * @return void
	 * @throws DBException
	 */
	private function scheduleRetry( $run, $node_id = null ) {
		$attempt  = $run->retry_count;
		$delay    = 10; // TODO: We need a more flexible and reliable latency strategy.
		$retry_at = time() + $delay;

		$run
			->fill( [
				'retry_count' => $attempt + 1,
				'retry_at'    => $retry_at,
				'status'      => RunStatus::RETRYING,
			] )
			->info(
				sprintf(
				/* translators: 1: attempts count, 2: retry time string, 2: seconds before the retry */
					__( 'Flow failed; retry #%1$d scheduled at %2$s (in %3$d seconds).', 'plover-form' ),
					$attempt + 1,
					wp_date( 'Y-m-d H:i:s', $retry_at ),
					$delay
				)
			)->save();

		// Retry args
		$args = apply_filters(
			'plover-form/flow_retry_args',
			array( $run->id, array() ),
			$run
		);

		Async::single( $retry_at, 'plover-form/execute_flow_run', $args, 'plover-form' );
	}

	/**
	 * Execute single node
	 *
	 * @param FlowRun $run
	 * @param array $node
	 * @param Context $context
	 *
	 * @return ExecutionResult
	 * @throws MaxDepthException
	 * @throws NodeExecutionException
	 */
	private function executeSingleNode( $run, $node, $context ) {
		$this->execution_steps ++;
		if ( $this->execution_steps > $this->max_execution_steps ) {
			throw new MaxDepthException( esc_html(
				sprintf(
				/* translators: %d is the max execution steps */
					__( 'The execution reached the maximum depth of %d steps for a single run and has been terminated.', 'plover-form' ),
					$this->max_execution_steps
				)
			) );
		}

		$node_id   = $node['id'] ?? __( 'unknown', 'plover-form' );
		$node_type = $node['type'] ?? __( 'unknown', 'plover-form' );

		/** @var NodeHandlerInterface $handler */
		$handler = $this->nodes->get( $node_type );
		if ( ! $handler ) {
			$run->warning( sprintf(
			/* translators: %s is the node type name */
				__( 'Skip unknown node type: [%s].', 'plover-form' ), $node_type
			), [], $node_id );

			return ExecutionResult::continue();
		}

		$run->debug( sprintf(
		/* translators: 1: node ID, 2: node type */
			__( 'Start execution node [%1$s] (%2$s)', 'plover-form' ), $node_id, $node_type
		), [], $node_id );

		try {
			$result = $handler->execute( $node, $context, $this, $run );
		} catch ( \Throwable $e ) {
			throw new NodeExecutionException( $e->getMessage(), $node_id, $node_type, $e );
		}

		return $result;
	}

	/**
	 * @param FlowRun $run
	 *
	 * @return void
	 */
	private function handlePause( $run ): void {
		$run
			->setStatus( RunStatus::WAITING )
			->info( __( 'Flow suspended, waiting for wake up.', 'plover-form' ) );
	}

	/**
	 * @param FlowRun $run
	 * @param ExecutionResult $result
	 *
	 * @return void
	 */
	private function handleAbort( $run, $result ): void {
		$run->setStatus( RunStatus::ABORTED )
		    ->warning(
			    __( 'Flow terminated. Reason: ', 'plover-form' ) . ( $result->reason ?: __( 'Unknown', 'plover-form' ) )
		    );
	}

	/**
	 * @param FlowRun $run
	 * @param string $reason
	 * @param array $context
	 * @param null $node_id
	 * @param bool $retryable
	 *
	 * @return void
	 * @throws DBException
	 */
	private function handleFailed( $run, $reason, $context = [], $node_id = null, $retryable = true ): void {
		$run->setStatus( RunStatus::FAILED )
		    ->error( $reason, $context, $node_id );

		if ( ! $retryable ) {
			return;
		}

		if ( ! $run->shouldRetry() ) {
			return;
		}

		$this->scheduleRetry( $run, $node_id );
	}

	/**
	 * @param FlowRun $run
	 *
	 * @return void
	 * @throws DBException
	 */
	private function handleCompleted( $run ): void {
		$failed = $run->tasksQuery( TaskStatus::FAILED )->count();
		if ( $failed > 0 ) {
			$run->setStatus( RunStatus::FAILED )
			    ->error( sprintf(
			    /* translators: %d is the falied tasks count */
				    __( 'Flow steps completed, but %d async task(s) failed.', 'plover-form' ),
				    $failed
			    ) );

			return;
		}

		$pending = $run->tasksQuery( [ TaskStatus::RUNNING, TaskStatus::PENDING, TaskStatus::RETRYING ] )->count();

		if ( $pending > 0 ) {
			$run->setStatus( RunStatus::WAITING_TASKS )
			    ->info( sprintf(
			    /* translators: %d is the running tasks count */
				    __( 'Flow steps completed, waiting for %d async task(s).', 'plover-form' ),
				    $pending
			    ) );

			return;
		}

		$run->setStatus( RunStatus::COMPLETED )
		    ->info( __( 'The flow was completed successfully.', 'plover-form' ) );
	}
}
