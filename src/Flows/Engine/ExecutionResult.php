<?php

namespace Plover\Form\Flows\Engine;

use Plover\Form\Flows\Enum\ExecutionStatus;

/**
 * @property string $status
 * @property string|null $node_id
 * @property string|null $branch_id
 * @property array $steps
 * @property string|null $target_node_id
 * @property string|null $reason
 * @property bool|null $terminate
 */
class ExecutionResult {
	/**
	 * @var string
	 */
	private $status;

	private $options;

	public function __construct( string $status, $options = array() ) {
		$this->status  = $status;
		$this->options = $options;
	}

	public static function continue(): self {
		return new self( ExecutionStatus::CONTINUE );
	}

	public static function branch( $node_id, $branch_id, $steps = [] ): self {
		return new self( ExecutionStatus::BRANCH, compact( 'node_id', 'branch_id', 'steps' ) );
	}

	public static function jump( $target_node_id ): ExecutionResult {
		return new self( ExecutionStatus::JUMP, compact( 'target_node_id' ) );
	}

	public static function pause(): ExecutionResult {
		return new self( ExecutionStatus::PAUSE );
	}

	public static function abort( $reason = '', $terminate = false ): ExecutionResult {
		return new self( ExecutionStatus::ABORT, compact( 'reason', 'terminate' ) );
	}

	public static function failed( $reason = '' ): ExecutionResult {
		return new self( ExecutionStatus::FAILED, compact( 'reason' ) );
	}

	public static function end(): ExecutionResult {
		return new self( ExecutionStatus::END );
	}

	/**
	 * @param $name
	 *
	 * @return mixed|null
	 */
	public function __get( $name ) {
		if ( $name === 'status' ) {
			return $this->status;
		}

		if ( array_key_exists( $name, $this->options ) ) {
			return $this->options[ $name ];
		}

		return null;
	}
}
