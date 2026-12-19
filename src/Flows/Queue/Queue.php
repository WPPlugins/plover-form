<?php

namespace Plover\Form\Flows\Queue;

use Plover\Form\Flows\Entities\Task;
use Plover\Form\Flows\Enum\TaskStatus;
use Plover\Form\Utils\Async;

/**
 * @since 1.0.0
 */
class Queue {
	/**
	 * Queue dispatch hook name
	 */
	const HOOK_DISPATCH = 'plover-form/queue_dispatch';
	/**
	 * Queue worker hook name
	 */
	const HOOK_WORKER = 'plover-form/queue_worker';
	/**
	 * Registered task handlers
	 *
	 * @var array<string,callable> key = "{queue}"
	 */
	private array $handlers = [];

	public function __construct() {
		add_action( self::HOOK_DISPATCH, [ $this, 'handle_dispatch' ], 10, 1 );
		add_action( self::HOOK_WORKER, [ $this, 'handle_worker' ], 10, 1 );
	}

	/**
	 * @param string $queue Queue name, such as “send-email”
	 * @param callable $handler Queue handler callbacks
	 *
	 * @return $this
	 */
	public function register( string $queue, callable $handler ): self {
		$this->handlers[ $queue ] = $handler;

		return $this;
	}

	/**
	 * Get queue stats
	 *
	 * @param string|null $queue
	 *
	 * @return array
	 */
	public static function stats( ?string $queue = null ) {
		$q = Task::select( [ 'queue', 'status', [ 'raw' => 'COUNT(*) AS total' ] ] )
		         ->groupBy( 'queue', 'status' )
		         ->orderBy( 'queue' )
		         ->orderBy( 'status' );

		if ( $queue ) {
			$q->where( 'queue', $queue );
		}

		return $q->getRaw();
	}


	/**
	 * Cancel all tasks in queue
	 *
	 * @param string $queue
	 *
	 * @return int
	 * @throws \Plover\Form\Database\Exception\DBException
	 */
	public static function cancel( string $queue ) {
		Async::unscheduleAll( self::HOOK_DISPATCH, [ $queue ], PLOVER_FORM_SLUG );

		return Task::where( [ 'queue' => $queue ] )
		           ->whereIn( 'status', [ TaskStatus::PENDING, TaskStatus::RUNNING ] )
		           ->update( [
			           'status'     => TaskStatus::CANCELED,
			           'updated_at' => plover_form_current_time( true ),
		           ] );
	}

	/**
	 * @param int $days
	 * @param int $limit
	 *
	 * @return int
	 * @throws \Plover\Form\Database\Exception\DBException
	 */
	public static function prune( int $days = 30, int $limit = 5000 ): int {
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * 86400 );

		return Task::whereIn( 'status', [ TaskStatus::COMPLETED, TaskStatus::FAILED, TaskStatus::CANCELED ] )
		           ->where( 'updated_at', '<', $cutoff )
		           ->limit( $limit )
		           ->delete();
	}

	/**
	 * Enqueue a new task to the queue
	 *
	 * @param string $queue
	 * @param array $payload
	 * @param array $options
	 *
	 * @return false|int
	 */
	public function enqueue( string $queue, array $payload, array $options = [] ) {
		$options = wp_parse_args( $options, [
			'priority' => 0,
			'delay'    => 0,
			'run_id'   => null,
			'node_id'  => null,
		] );

		try {
			$task = Task::create( [
				'queue'           => $queue,
				'run_id'          => $options['run_id'] ? (int) $options['run_id'] : null,
				'node_id'         => $options['node_id'] ?: null,
				'payload'         => $payload,
				'status'          => TaskStatus::PENDING,
				'priority'        => (int) $options['priority'],
				'next_attempt_at' => $options['delay'] > 0
					? gmdate( 'Y-m-d H:i:s', time() + (int) $options['delay'] )
					: gmdate( 'Y-m-d H:i:s', time() ),
			] );

			$this->dispatch( $task->queue );

			return $task->id;
		} catch ( \Exception $e ) {
			return false;
		}
	}

	/**
	 * Dispatch the queue
	 *
	 * @param string $queue
	 *
	 * @return void
	 */
	private function dispatch( string $queue ): void {
		if ( Async::has( self::HOOK_DISPATCH, array( $queue ), PLOVER_FORM_SLUG ) ) {
			return;
		}

		Async::single( time(), self::HOOK_DISPATCH, [ $queue ], PLOVER_FORM_SLUG );
	}

	/**
	 * @param string $queue
	 *
	 * @return void
	 * @throws \Plover\Form\Database\Exception\DBException
	 */
	public function handle_dispatch( string $queue ) {
		$now = plover_form_current_time( true );

		/** @var $task Task|null */
		$task = Task::where( 'queue', $queue )
		            ->where( 'status', TaskStatus::PENDING )
		            ->where( 'next_attempt_at', '<=', $now )
		            ->first();

		if ( $task ) {
			$affected = Task::where( 'id', $task->id )
			                ->where( 'status', TaskStatus::PENDING )
			                ->where( 'next_attempt_at', '<=', $now )
			                ->update( [
				                'status'     => TaskStatus::RUNNING,
				                'updated_at' => plover_form_current_time( true ),
			                ] );

			if ( $affected ) {
				Async::single( time(), self::HOOK_WORKER, [ $task->id ], PLOVER_FORM_SLUG );
			}

			// Reorder to the next task
			$interval = $this->rate( $queue );
			Async::single( time() + $interval, self::HOOK_DISPATCH, [ $queue ], PLOVER_FORM_SLUG );

			return;
		}

		// Check the next retry task
		$next = Task::where( 'queue', $queue )
		            ->where( 'status', TaskStatus::PENDING )
		            ->min( 'next_attempt_at' );

		if ( $next ) {
			$ts = strtotime( $next . ' UTC' );
			Async::single( max( time() + 1, $ts ), self::HOOK_DISPATCH, [ $queue ], PLOVER_FORM_SLUG );

			return;
		}

		// Queue is empty
		do_action( 'plover-form/queue_idle', $queue );
	}

	public function handle_worker( int $id ) {
		$task = Task::find( $id );
		if ( ! $task ) {
			return;
		}

		$this->execute( $task );
	}

	/**
	 * Execute a task
	 *
	 * @param Task $task
	 *
	 * @return void
	 */
	public function execute( Task $task ): void {
		$default_key = 'plover-form/queue_lock_' . md5( $task->queue );
		$lock_key    = (string) apply_filters(
			'plover-form/queue_worker_lock_key',
			$default_key,
			$task->queue,
		);

		$ttl = apply_filters( 'plover-form/queue_lock_ttl', 120, $task->queue );

		if ( ! Lock::acquire( $lock_key, $ttl ) ) {
			$interval = max( 1, $this->rate( $task->queue ) );
			$backoff  = max( $interval, 5 );
			$jitter   = wp_rand( 0, (int) max( 1, ceil( $backoff * 0.3 ) ) );
			$retry_at = gmdate( 'Y-m-d H:i:s', time() + $backoff + $jitter );

			$affected = Task::where( 'id', $task->id )
			                ->where( 'status', TaskStatus::RUNNING )
			                ->update( [
				                'status'          => TaskStatus::PENDING,
				                'next_attempt_at' => $retry_at,
			                ] );

			if ( $affected > 0 ) {
				$this->dispatch( $task->queue );
			}

			return;
		}

		$handler = $this->handlers[ $task->queue ] ?? null;
		if ( ! $handler ) {
			Lock::release( $lock_key );
			$this->markFailed( $task, 'No handler registered for this queue: ' . $task->queue );
			$this->dispatch( $task->queue );

			return;
		}

		$payload = is_array( $task->payload ) ? $task->payload : array();
		try {
			$result = $handler( $payload, $task );
		} catch ( \Throwable $e ) {
			$result = new \WP_Error( 'queue_handler_exception', $e->getMessage() );
		} finally {
			Lock::release( $lock_key );
		}

		// Task handled successfully
		if ( $result === true || ( is_array( $result ) && ! empty( $result['success'] ) ) ) {
			$task->update( [
				'status'          => TaskStatus::COMPLETED,
				'next_attempt_at' => null,
				'last_error'      => null,
			] );

			do_action( 'plover-form/queue_task_succeeded', (int) $task->id, $task );
			$this->dispatch( $task->queue );

			return;
		}

		// Task failed
		$permanent = false;
		if ( is_wp_error( $result ) ) {
			$error_msg = $result->get_error_message();
			$data      = $result->get_error_data();
			$permanent = is_array( $data ) && ! empty( $data['permanent'] );
		} elseif ( is_string( $result ) && $result !== '' ) {
			$error_msg = $result;
		} elseif ( is_array( $result ) ) {
			$error_msg = (string) ( $result['error'] ?? $result['message'] ?? __( 'Unknown error', 'plover-form' ) );
			$permanent = ! empty( $result['permanent'] );
		} else {
			$error_msg = __( 'Unknown error', 'plover-form' );
		}

		$attempts = (int) $task->attempts + 1;
		$max      = apply_filters( 'plover-form/queue_max_attempts', 3, $task->queue );

		// Permanent failed
		if ( $permanent || $attempts >= $max ) {
			$this->markFailed( $task, $error_msg, $attempts );
			do_action( 'plover-form/queue_task_failed', (int) $task->id, $task, $error_msg, $permanent );
			$this->dispatch( $task->queue );

			return;
		}

		// Retry with delay
		$delay = (int) apply_filters(
			'plover-form/queue_retry_delay',
			min( 60 * ( 2 ** ( $attempts - 1 ) ), 3600 ),
			$attempts,
			$task->queue
		);

		$delay += wp_rand( 0, (int) ceil( $delay * 0.25 ) );

		$task->update( [
			'status'          => TaskStatus::PENDING,
			'attempts'        => $attempts,
			'last_error'      => mb_substr( $error_msg, 0, 1000 ),
			'next_attempt_at' => gmdate( 'Y-m-d H:i:s', time() + $delay ),
		] );

		do_action( 'plover-form/queue_task_retry', (int) $task->id, $task, $attempts, $delay, $error_msg );
		$this->dispatch( $task->queue );
	}

	/**
	 * @param Task $task
	 * @param string $reason
	 * @param int|null $attempts
	 *
	 * @return void
	 */
	private function markFailed( Task $task, string $reason, ?int $attempts = null ) {
		$attempts = $attempts ?? ( (int) $task->attempts + 1 );

		$task->update( [
			'status'          => TaskStatus::FAILED,
			'attempts'        => $attempts,
			'next_attempt_at' => null,
			'last_error'      => mb_substr( $reason, 0, 1000 ),
		] );
	}

	/**
	 * Limit the maximum number of tasks the queue can execute per minute
	 *
	 * @param string $queue
	 *
	 * @return int
	 */
	private function rate( string $queue ): int {
		$per_minute = (int) apply_filters(
			'plover-form/queue_rate',
			(int) apply_filters( 'plover-form/queue_default_rate', 30 ),
			$queue
		);

		if ( $per_minute <= 0 ) {
			return 1;
		}

		return max( 1, (int) ceil( 60 / $per_minute ) );
	}
}