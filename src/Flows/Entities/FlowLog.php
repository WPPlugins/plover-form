<?php

namespace Plover\Form\Flows\Entities;

use Plover\Form\Database\BaseModel;
use Plover\Form\Flows\Enum\LogLevel;

/**
 * @since 1.0.0
 */
class FlowLog extends BaseModel {
	/**
	 * Flow log table name
	 *
	 * @var string
	 */
	protected static $table = 'pf_flow_logs';
	/**
	 * Table primary key
	 *
	 * @var string
	 */
	protected static $primary_key = 'id';
	/**
	 * Disable updated_at column
	 *
	 * @var null|string
	 */
	protected static $updated_at_column = null;
	/**
	 * @var string[]
	 */
	protected static $casts = [
		'id'      => 'int',
		'run_id'  => 'int',
		'context' => 'json',
	];
	/**
	 * @var string[]
	 */
	protected static $fillable = [
		'run_id',
		'node_id',
		'level',
		'message',
		'context'
	];

	public function run() {
		return FlowRun::find( $this->run_id );
	}

	/**
	 * Batch insert logging
	 *
	 * @param $rows
	 *
	 * @return int
	 * @throws \Plover\Form\Database\Exception\DBException
	 */
	public static function bulkInsert( $rows ) {
		if ( empty( $rows ) ) {
			return 0;
		}

		$now = plover_form_current_time( true );
		foreach ( $rows as &$r ) {
			$r['level']      = $r['level'] ?? LogLevel::INFO;
			$r['context']    = isset( $r['context'] ) && ! is_string( $r['context'] )
				? wp_json_encode( $r['context'] )
				: ( $r['context'] ?? null );
			$r['created_at'] = $r['created_at'] ?? $now;
		}

		unset( $r );

		return static::query()->insertMany( $rows );
	}
}