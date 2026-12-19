<?php

namespace Plover\Form\Flows\Enum;

use Plover\Form\Flows\Entities\Task;

class TaskStatus {

	public const PENDING = 'pf-pending';
	public const RUNNING = 'pf-running';
	public const RETRYING = 'pf-retrying';
	public const COMPLETED = 'pf-completed';
	public const FAILED = 'pf-failed';
	public const CANCELED = 'pf-canceled';

	public static function all(): array {
		return [
			self::PENDING,
			self::RUNNING,
			self::RETRYING,
			self::COMPLETED,
			self::FAILED,
			self::CANCELED
		];
	}

	/**
	 * @param $status
	 *
	 * @return bool
	 */
	public static function isTerminal( $status ): bool {
		if ( $status instanceof Task ) {
			$status = $status->status;
		}

		return in_array( $status, [
			self::COMPLETED,
			self::FAILED,
			self::CANCELED,
		], true );
	}
}
