<?php

namespace Plover\Form\Flows\Entities;

use Plover\Form\Database\BaseModel;
use Plover\Form\Database\Exception\DBException;
use Plover\Form\Flows\Enum\TaskStatus;

/**
 * @property int $id
 * @property int $run_id
 * @property string $node_id
 * @property string $queue
 * @property array $payload
 * @property string $status
 * @property int $attempts
 * @property int $priority
 * @property string $last_error
 * @property \DateTime $next_attempt_at
 * @property \DateTime $created_at
 * @property \DateTime $updated_at
 *
 * @method static Task[] get()
 * @method static Task|null first()
 * @method static Task|null find( $id )
 *
 * @since 1.0.0
 */
class Task extends BaseModel {
	/**
	 * Task table name
	 *
	 * @var string
	 */
	protected static $table = 'pf_tasks';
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
		'run_id'          => 'int',
		'attempts'        => 'int',
		'priority'        => 'int',
		'payload'         => 'json',
		'next_attempt_at' => 'datetime',
	];
	/**
	 * @var string[]
	 */
	protected static $fillable = [
		'queue',
		'run_id',
		'node_id',
		'payload',
		'status',
		'attempts',
		'priority',
		'last_error',
		'next_attempt_at',
	];
	/**
	 * @var string[]
	 */
	protected static $hidden = [
		'payload',
	];

	/**
	 * Get the associated FlowRun
	 *
	 * @return FlowRun|null
	 */
	public function run(): ?FlowRun {
		return $this->run_id ? FlowRun::find( $this->run_id ) : null;
	}

	/**
	 * @param string $status
	 *
	 * @return $this
	 * @throws DBException
	 */
	public function setStatus( $status ) {
		return $this->fill( [ 'status' => $status ] );
	}
}