<?php

namespace Plover\Form\Flows\Entities;

use Plover\Form\Database\BaseModel;
use Plover\Form\Database\Exception\DBException;
use Plover\Form\Flows\Engine\Context;
use Plover\Form\Flows\Enum\LogLevel;

/**
 * @property int $id
 * @property int $flow_id
 * @property int|null $record_id
 * @property string $status
 * @property array $flow_snapshot
 * @property array $record_snapshot
 * @property array $context_data
 * @property string $error_code
 * @property string $error_message
 * @property int $retry_count
 * @property int $max_retries
 * @property \DateTime $retry_at
 * @property \DateTime $created_at
 * @property \DateTime $updated_at
 *
 * @method static FlowRun[] get()
 * @method static FlowRun|null first()
 * @method static FlowRun|null find( $id )
 *
 * @since 1.0.0
 */
class FlowRun extends BaseModel {
	/**
	 * Flow run table name
	 *
	 * @var string
	 */
	protected static $table = 'pf_flow_runs';
	/**
	 *  Definition of cascading relationships
	 *
	 * @var string[]
	 */
	protected static $cascades = [
		FlowLog::class => 'run_id',
		Task::class    => 'run_id',
	];
	/**
	 * Table primary key
	 *
	 * @var string
	 */
	protected static $primary_key = 'id';
	/**
	 * @var string[]
	 */
	protected static $casts = [
		'id'              => 'int',
		'flow_id'         => 'int',
		'record_id'       => 'int',
		'flow_snapshot'   => 'json',
		'record_snapshot' => 'json',
		'context_data'    => 'json',
	];
	/**
	 * @var string[]
	 */
	protected static $fillable = [
		'flow_id',
		'record_id',
		'status',
		'flow_snapshot',
		'record_snapshot',
		'context_data',
		'error_code',
		'error_message',
		'retry_count',
		'max_retries',
		'retry_at'
	];
	/**
	 * @var string[]
	 */
	protected static $hidden = [
		'flow_snapshot',
		'record_snapshot',
		'context_data'
	];
	/**
	 * Unsaved logs
	 *
	 * @var array
	 */
	protected $pending_logs = [];
	/**
	 * @var null|Flow
	 */
	protected $flow = null;

	/**
	 * Make sure flow_snapshot is not null
	 *
	 * @param $data
	 *
	 * @return mixed
	 * @throws DBException
	 */
	protected function prepareForSave( $data ) {
		// Save pending logs and clean caches
		$this->savePendingLogs();

		$data = parent::prepareForSave( $data );
		if ( ! $this->exists ) {
			if ( ! array_key_exists( 'flow_snapshot', $data ) || $data['flow_snapshot'] === null ) {
				$data['flow_snapshot'] = '';
			}
		}

		return $data;
	}

	/**
	 * Save pending logs
	 *
	 * @return void
	 * @throws DBException
	 */
	public function savePendingLogs() {
		// Save pending logs and clean caches
		if ( ! empty( $this->pending_logs ) ) {
			FlowLog::bulkInsert( $this->pending_logs );
			$this->pending_logs = [];
		}
	}

	/**
	 * Get flow instance from snapshot
	 *
	 * @return Flow|\WP_Error
	 */
	public function flow() {
		if ( $this->flow === null ) {
			$this->flow = Flow::from_snapshot( $this->flow_snapshot );
		}

		return $this->flow;
	}

	/**
	 * Get flow run tasks query
	 *
	 * @param $status
	 *
	 * @return \Plover\Form\Database\QueryBuilder
	 */
	public function tasksQuery( $status = [] ) {
		$query = Task::query()
		             ->where( 'run_id', $this->id )
		             ->orderBy( 'created_at', 'ASC' );

		if ( is_array( $status ) && ! empty( $status ) ) {
			$query->whereIn( 'status', $status );
		} elseif ( is_string( $status ) && $status !== '' ) {
			$query->where( 'status', $status );
		}

		return $query;
	}

	/**
	 * Get flow run tasks
	 *
	 * @param $status
	 *
	 * @return BaseModel[]
	 */
	public function tasks( $status = [] ) {
		return $this->tasksQuery( $status )->get();
	}

	/** @return BaseModel[] */
	public function logs() {
		return FlowLog::query()->where( 'run_id', '=', $this->id )->orderBy( 'created_at' )->get();
	}

	/**
	 * @param $message
	 * @param $level
	 * @param $context
	 * @param $node_id
	 *
	 * @return self
	 */
	public function log( $message, $level = LogLevel::INFO, $context = null, $node_id = null ) {
		$this->pending_logs[] = [
			'run_id'     => (int) $this->id,
			'node_id'    => $node_id,
			'level'      => $level,
			'message'    => $message,
			'context'    => $context,
			'created_at' => plover_form_current_time( true ),
		];

		return $this;
	}

	public function debug( $message, $context = array(), $node_id = null ) {
		return $this->log( $message, LogLevel::DEBUG, $context, $node_id );
	}

	public function info( $message, $context = array(), $node_id = null ) {
		return $this->log( $message, LogLevel::INFO, $context, $node_id );
	}

	public function warning( $message, $context = array(), $node_id = null ) {
		return $this->log( $message, LogLevel::WARNING, $context, $node_id );
	}

	public function error( $message, $context = array(), $node_id = null ) {
		return $this->log( $message, LogLevel::ERROR, $context, $node_id );
	}

	/**
	 * @param string $status
	 *
	 * @return $this
	 */
	public function setStatus( $status ) {
		return $this->fill( [ 'status' => $status ] );
	}

	/**
	 * @param array|Context $context
	 *
	 * @return FlowRun
	 */
	public function setContext( $context ) {
		if ( $context instanceof Context ) {
			$context = $context->all();
		}

		if ( ! is_array( $context ) ) {
			$context = array();
		}

		return $this->fill( [ 'context_data' => $context ] );
	}

	/**
	 * @return bool
	 */
	public function shouldRetry() {
		$attempt     = (int) ( $this->retry_count ?? 0 );
		$max_retries = (int) ( $this->max_retries ?? 0 );

		return $attempt < $max_retries;
	}

	/**
	 * Delete flow run
	 *
	 * @return bool
	 * @throws DBException
	 */
	public function delete() {
		// Delete flow run related logs
		FlowLog::where( 'run_id', $this->id )->delete();

		return parent::delete();
	}

	/**
	 * @return array
	 */
	public function jsonSerialize(): array {
		$data               = parent::jsonSerialize();
		$data['flow_title'] = $this->flow_snapshot['title'] ?? __( '(no title)', 'plover-form' );

		return $data;
	}
}