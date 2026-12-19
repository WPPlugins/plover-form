<?php

namespace Plover\Form\Flows\Enum;

use Plover\Form\Flows\Entities\FlowRun;

class RunStatus {

	public const PENDING = 'pf-pending';
	public const RUNNING = 'pf-running';
	public const RETRYING = 'pf-retrying';
	public const WAITING = 'pf-waiting';
	public const WAITING_TASKS = 'pf-waiting-tasks';
	public const COMPLETED = 'pf-completed';
	public const FAILED = 'pf-failed';
	public const ABORTED = 'pf-aborted';
	public const CANCELED = 'pf-canceled';

	public static function all(): array {
		return [
			self::PENDING,
			self::RUNNING,
			self::RETRYING,
			self::WAITING,
			self::WAITING_TASKS,
			self::COMPLETED,
			self::FAILED,
			self::ABORTED,
			self::CANCELED
		];
	}

	/**
	 * @param string|FlowRun $status
	 *
	 * @return bool
	 */
	public static function isTerminal( $status ): bool {
		if ( $status instanceof FlowRun ) {
			$status = $status->status;
		}

		return in_array( $status, [
			self::COMPLETED,
			self::FAILED,
			self::ABORTED,
			self::CANCELED,
		], true );
	}
}
