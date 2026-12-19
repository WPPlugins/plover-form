<?php

namespace Plover\Form\Database;

use Plover\Form\Database\Exception\DBException;

/**
 * @since 1.0.0
 */
class QueryBuilder {

	/**
	 * @var \wpdb
	 */
	protected $wpdb;
	/**
	 * @var string
	 */
	protected $table;
	/**
	 * @var string
	 */
	protected $model_class;
	/**
	 * @var string
	 */
	protected $primary_key;
	/**
	 * @var array|string[]
	 */
	protected $columns = [ '*' ];
	/**
	 * Structured WHERE clauses
	 *
	 * @var array
	 */
	protected $wheres = [];
	/**
	 * @var array
	 */
	protected $orders = [];
	/**
	 * @var int|null
	 */
	protected $limit = null;
	/**
	 * @var int|null
	 */
	protected $offset = null;
	/**
	 * @var array
	 */
	protected $groups = [];

	/**
	 * @param string $table
	 * @param string $model_class
	 * @param string $primary_key
	 */
	public function __construct( $table, $model_class, $primary_key = 'id' ) {
		if ( ! preg_match( '/^[a-zA-Z0-9_]+$/', $table ) ) {
			throw new \InvalidArgumentException( esc_html( __( 'Invalid table name: ', 'plover-form' ) . $table ) );
		}

		global $wpdb;
		$this->wpdb        = $wpdb;
		$this->table       = $table;
		$this->model_class = $model_class;
		$this->primary_key = $primary_key;
	}

	/**
	 * @param $columns
	 *
	 * @return $this
	 */
	public function select( $columns = [ '*' ] ) {
		$this->columns = is_array( $columns ) ? $columns : func_get_args();
		if ( empty( $this->columns ) ) {
			$this->columns = [ '*' ];

			return $this;
		}

		foreach ( $this->columns as $c ) {
			if ( is_array( $c ) ) {
				$this->assertSelectItem( $c );
				continue;
			}

			if ( $c !== '*' ) {
				$this->assertColumn( $c );
			}
		}

		return $this;
	}

	/**
	 * Support:
	 *  1. ['column_name' => 'alias']
	 *  2. ['raw' => 'COUNT(*) AS total']
	 *
	 * @param array $item
	 *
	 * @return void
	 */
	protected function assertSelectItem( array $item ) {
		if ( isset( $item['raw'] ) ) {
			if ( ! preg_match( '/^[A-Za-z0-9_().*, <>=!+\-]+$/', $item['raw'] ) ) {
				throw new \InvalidArgumentException(
					esc_html( __( 'Invalid raw select expression: ', 'plover-form' ) . $item['raw'] )
				);
			}

			return;
		}

		foreach ( $item as $col => $alias ) {
			$this->assertColumn( $col );
			if ( ! preg_match( '/^[a-zA-Z0-9_]+$/', $alias ) ) {
				throw new \InvalidArgumentException( esc_html( __( 'Invalid alias: ', 'plover-form' ) . $alias ) );
			}
		}
	}

	/**
	 * where('id', 1)  /  where('id', '>=', 1)
	 *
	 * @param $column
	 * @param $operator
	 * @param $value
	 * @param string $boolean
	 *
	 * @return $this
	 */
	public function where( $column, $operator = null, $value = null, $boolean = 'AND' ) {
		$boolean = strtoupper( (string) $boolean ) === 'OR' ? 'OR' : 'AND';

		if ( func_num_args() === 2 ) {
			$value    = $operator;
			$operator = '=';
		}
		$operator = strtoupper( trim( (string) $operator ) );
		$allowed  = [ '=', '!=', '<>', '<', '>', '<=', '>=', 'LIKE', 'NOT LIKE' ];
		if ( ! in_array( $operator, $allowed, true ) ) {
			throw new \InvalidArgumentException( esc_html( __( 'Invalid operator: ', 'plover-form' ) . $operator ) );
		}
		$this->assertColumn( $column );

		if ( $value === null && in_array( $operator, [ '=', '!=', '<>' ], true ) ) {
			return $this->whereNull( $column, $boolean, $operator !== '=' );
		}

		$this->wheres[] = [
			'type'     => 'basic',
			'column'   => $column,
			'operator' => $operator,
			'value'    => $value,
			'boolean'  => $boolean,
		];

		return $this;
	}

	/**
	 * orWhere('id', 1)  /  orWhere('id', '>=', 1)
	 *
	 * @param $column
	 * @param $operator
	 * @param $value
	 *
	 * @return $this
	 */
	public function orWhere( $column, $operator = null, $value = null ) {
		if ( func_num_args() === 2 ) {
			$value    = $operator;
			$operator = '=';
		}

		return $this->where( $column, $operator, $value, 'OR' );
	}

	/**
	 * @param $column
	 * @param array $values
	 * @param string $boolean
	 * @param bool $not
	 *
	 * @return $this
	 */
	public function whereIn( $column, $values, $boolean = 'AND', $not = false ) {
		$boolean = strtoupper( (string) $boolean ) === 'OR' ? 'OR' : 'AND';

		$this->assertColumn( $column );
		$this->wheres[] = [
			'type'    => 'in',
			'column'  => $column,
			'values'  => $values,
			'boolean' => $boolean,
			'not'     => $not,
		];

		return $this;
	}

	/**
	 * @param $column
	 * @param array $values
	 * @param string $boolean
	 *
	 * @return $this
	 */
	public function whereNotIn( $column, $values, $boolean = 'AND' ) {
		return $this->whereIn( $column, $values, $boolean, true );
	}

	/**
	 * @param $column
	 * @param string $boolean
	 * @param bool $not
	 *
	 * @return $this
	 */
	public function whereNull( $column, $boolean = 'AND', $not = false ) {
		$boolean = strtoupper( (string) $boolean ) === 'OR' ? 'OR' : 'AND';
		$this->assertColumn( $column );
		$this->wheres[] = [
			'type'    => 'null',
			'column'  => $column,
			'boolean' => $boolean,
			'not'     => $not,
		];

		return $this;
	}

	/**
	 * @param $column
	 * @param string $boolean
	 *
	 * @return $this
	 */
	public function whereNotNull( $column, $boolean = 'AND' ) {
		return $this->whereNull( $column, $boolean, true );
	}

	/**
	 * @param $column
	 * @param array $range
	 * @param string $boolean
	 *
	 * @return $this
	 */
	public function whereBetween( $column, $range, $boolean = 'AND' ) {
		$boolean = strtoupper( (string) $boolean ) === 'OR' ? 'OR' : 'AND';
		$this->assertColumn( $column );
		if ( count( $range ) !== 2 ) {
			throw new \InvalidArgumentException( esc_html__( 'Invalid where between arguments.', 'plover-form' ) );
		}
		$this->wheres[] = [
			'type'    => 'between',
			'column'  => $column,
			'range'   => array_values( $range ),
			'boolean' => $boolean,
		];

		return $this;
	}

	/**
	 * @param $column
	 * @param string $value
	 * @param string $boolean
	 *
	 * @return $this
	 */
	public function whereLike( $column, $value, $boolean = 'AND' ) {
		return $this->where( $column, 'LIKE', $value, $boolean );
	}

	/**
	 * @param $columns
	 *
	 * @return $this
	 */
	public function groupBy( $columns ) {
		$columns = is_array( $columns ) ? $columns : func_get_args();
		foreach ( $columns as $c ) {
			$this->assertColumn( $c );
			$this->groups[] = $c;
		}

		return $this;
	}

	/**
	 * @param $column
	 *
	 * @return mixed|null
	 * @throws DBException
	 */
	public function min( $column ) {
		return $this->aggregate( 'MIN', $column );
	}

	/**
	 * @param $column
	 *
	 * @return mixed|null
	 * @throws DBException
	 */
	public function max( $column ) {
		return $this->aggregate( 'MAX', $column );
	}

	/**
	 * @param $column
	 *
	 * @return mixed|null
	 * @throws DBException
	 */
	public function sum( $column ) {
		return $this->aggregate( 'SUM', $column );
	}

	/**
	 * @param $column
	 *
	 * @return mixed|null
	 * @throws DBException
	 */
	public function avg( $column ) {
		return $this->aggregate( 'AVG', $column );
	}

	/**
	 * @param $function
	 * @param $column
	 *
	 * @return mixed|null
	 * @throws DBException
	 */
	public function aggregate( $function, $column ) {
		$function = strtoupper( $function );
		if ( ! in_array( $function, [ 'MIN', 'MAX', 'SUM', 'AVG' ], true ) ) {
			throw new \InvalidArgumentException( esc_html( __( 'Invalid aggregate function: ', 'plover-form' ) . $function ) );
		}
		$this->assertColumn( $column );

		$clone = clone $this;
		// Pass an aggregate expression as a raw column to `buildSelectSql`
		$clone->columns = [ [ 'raw' => "{$function}(" . $this->column( $column ) . ") AS aggregate" ] ];
		$clone->orders  = [];
		$clone->limit   = null;
		$clone->offset  = null;

		[ $sql, $bindings ] = $clone->buildSelectSql();
		$sql = $clone->prepareSql( $sql, $bindings );
		$row = $clone->wpdb->get_row( $sql, \ARRAY_A );

		return $row ? ( $row['aggregate'] ?? null ) : null;
	}

	/**
	 * @param string $column
	 * @param string $direction
	 *
	 * @return $this
	 */
	public function orderBy( $column, $direction = 'ASC' ) {
		$this->assertColumn( $column );
		$this->orders[] = [ $column, strtoupper( $direction ) === 'DESC' ? 'DESC' : 'ASC' ];

		return $this;
	}

	/**
	 * @param string $column
	 *
	 * @return $this
	 */
	public function orderByDesc( $column ) {
		return $this->orderBy( $column, 'DESC' );
	}

	/**
	 * @param int $limit
	 *
	 * @return $this
	 */
	public function limit( $limit ) {
		$this->limit = max( 0, (int) $limit );

		return $this;
	}

	/**
	 * @param int $offset
	 *
	 * @return $this
	 */
	public function offset( $offset ) {
		$this->offset = max( 0, (int) $offset );

		return $this;
	}

	/** @return BaseModel[] */
	public function get() {
		$rows = $this->getRaw();
		if ( empty( $rows ) ) {
			return [];
		}

		$class = $this->model_class;

		return array_map( fn( $row ) => $class::hydrate( $row, true ), $rows );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 * @throws DBException
	 */
	public function getRaw() {
		[ $sql, $bindings ] = $this->buildSelectSql();
		$rows = $this->run( $this->prepareSql( $sql, $bindings ), 'get_results', \ARRAY_A );

		return is_array( $rows ) ? $rows : [];
	}

	/** @return BaseModel|null */
	public function first() {
		$rows = ( clone $this )->limit( 1 )->get();

		return $rows[0] ?? null;
	}

	/** @return BaseModel|null */
	public function find( $id ) {
		return $this->where( $this->primary_key, '=', $id )->first();
	}

	/**
	 * @param $page
	 * @param $perPage
	 * @param $maxPerPage
	 *
	 * @return Paginator
	 * @throws DBException
	 */
	public function paginate( $page = 1, $perPage = 20, $maxPerPage = 100 ) {
		$page    = max( 1, (int) $page );
		$perPage = min( max( 1, (int) $maxPerPage ), max( 1, (int) $perPage ) );
		$total   = ( clone $this )->count();

		$items = ( clone $this )
			->limit( $perPage )
			->offset( ( $page - 1 ) * $perPage )
			->get();

		return new Paginator( $items, $total, $perPage, $page );
	}

	/**
	 * @param string $column
	 *
	 * @return mixed|null
	 * @throws DBException
	 */
	public function value( $column ) {
		$this->assertColumn( $column );
		$clone          = clone $this;
		$clone->columns = [ $column ];
		$clone->limit   = 1;
		[ $sql, $bindings ] = $clone->buildSelectSql();
		$sql = $clone->prepareSql( $sql, $bindings );
		$row = $clone->run( $sql, 'get_row', \ARRAY_A );

		return $row[ $this->resultColumn( $column ) ] ?? null;
	}

	/**
	 * @param string $column
	 *
	 * @return array
	 * @throws DBException
	 */
	public function pluck( $column ) {
		$this->assertColumn( $column );
		$clone          = clone $this;
		$clone->columns = [ $column ];
		[ $sql, $bindings ] = $clone->buildSelectSql();
		$sql  = $clone->prepareSql( $sql, $bindings );
		$rows = $clone->run( $sql, 'get_results', \ARRAY_A );

		return array_map( fn( $r ) => $r[ $this->resultColumn( $column ) ], $rows ?: [] );
	}

	/**
	 * @param $column
	 *
	 * @return false|mixed|string
	 */
	protected function resultColumn( $column ) {
		$parts = explode( '.', $column );

		return end( $parts );
	}

	/**
	 * @return int
	 * @throws DBException
	 */
	public function count() {
		$clone         = clone $this;
		$clone->orders = [];
		$clone->groups = [];
		$clone->limit  = null;
		$clone->offset = null;

		[ $whereSql, $bindings ] = $clone->buildWheres();
		$sql = "SELECT COUNT(*) FROM `{$clone->table}`" . ( $whereSql ? " WHERE {$whereSql}" : '' );
		$sql = $clone->prepareSql( $sql, $bindings );

		return (int) $clone->run( $sql, 'get_var' );
	}

	/**
	 * @return bool
	 * @throws DBException
	 */
	public function exists() {
		$clone          = clone $this;
		$clone->columns = [ $this->primary_key ];
		$clone->limit   = 1;
		$clone->orders  = [];
		$clone->groups  = [];
		[ $sql, $bindings ] = $clone->buildSelectSql();

		return $this->run( $clone->prepareSql( $sql, $bindings ), 'get_row' ) !== null;
	}

	/**
	 * Chunked Reading (Automatic Pagination), if the callback returns false, stop
	 *
	 * @param int $size
	 * @param callable $callback
	 *
	 * @return void
	 */
	public function chunk( $size, $callback ) {
		$page = 0;
		while ( true ) {
			$clone = clone $this;
			$rows  = $clone->limit( $size )->offset( $page * $size )->get();
			if ( empty( $rows ) ) {
				break;
			}
			if ( $callback( $rows ) === false ) {
				break;
			}
			if ( count( $rows ) < $size ) {
				break;
			}
			$page ++;
		}
	}


	/**
	 * Insert a single row and return the auto-incrementing ID
	 *
	 * @param array $data
	 *
	 * @return int
	 * @throws DBException
	 */
	public function insert( $data ) {
		if ( empty( $data ) ) {
			throw new \InvalidArgumentException( esc_html__( 'Inserted data cannot be empty.', 'plover-form' ) );
		}

		$cols         = [];
		$placeholders = [];
		$bindings     = [];
		foreach ( $data as $col => $val ) {
			$cols[]         = $this->column( $col );
			$placeholders[] = $this->valueExpr( $val, $bindings );
		}

		$sql = "INSERT INTO `{$this->table}` (" . implode( ',', $cols ) . ") VALUES ("
		       . implode( ',', $placeholders ) . ")";

		$sql = $this->prepareSql( $sql, $bindings );

		$this->run( $sql, 'query' );

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * Bulk Insert (Single SQL Statement), Returns the Number of Affected Rows
	 *
	 * @param array $rows
	 *
	 * @return int
	 * @throws DBException
	 */
	public function insertMany( $rows ) {
		if ( empty( $rows ) ) {
			return 0;
		}

		$rows    = array_values( $rows );
		$rawCols = array_keys( $rows[0] );
		$cols    = array();
		foreach ( $rawCols as $c ) {
			$cols[] = $this->column( $c );
		}

		$placeholders = [];
		$bindings     = [];
		foreach ( $rows as $row ) {
			$ph = [];
			foreach ( $rawCols as $c ) {
				$ph[] = $this->valueExpr( $row[ $c ] ?? null, $bindings );
			}
			$placeholders[] = '(' . implode( ',', $ph ) . ')';
		}

		$sql = "INSERT INTO `{$this->table}` (" . implode( ',', $cols ) . ") VALUES "
		       . implode( ',', $placeholders );

		$sql = $this->prepareSql( $sql, $bindings );

		return (int) $this->run( $sql, 'query' );
	}

	/**
	 * Batch update based on conditions; returns the number of affected rows
	 *
	 * @param array $data
	 *
	 * @return int
	 * @throws DBException
	 */
	public function update( $data ) {
		if ( empty( $data ) ) {
			return 0;
		}

		$sets     = [];
		$bindings = [];
		foreach ( $data as $col => $val ) {
			$sets[] = $this->column( $col ) . ' = ' . $this->valueExpr( $val, $bindings );
		}

		[ $whereSql, $whereBindings ] = $this->buildWheres();

		$sql = "UPDATE `{$this->table}` SET " . implode( ', ', $sets );
		if ( $whereSql ) {
			$sql .= " WHERE {$whereSql}";
		}

		$sql = $this->prepareSql( $sql, array_merge( $bindings, $whereBindings ) );

		return (int) $this->run( $sql, 'query' );
	}

	/**
	 * Delete by Condition (Must Include a WHERE Clause)
	 *
	 * @return int
	 * @throws DBException
	 */
	public function delete() {
		[ $whereSql, $bindings ] = $this->buildWheres();
		if ( ! $whereSql ) {
			throw new \RuntimeException( esc_html__( 'You must use a WHERE clause to specify the range to be deleted.', 'plover-form' ) );
		}

		$modelClass = $this->model_class;
		$needsHooks = $modelClass
		              && is_callable( [ $modelClass, 'hasDeleteHooks' ] )
		              && $modelClass::hasDeleteHooks();

		// Pre-query the primary keys to be deleted
		$ids = null;
		if ( $needsHooks ) {
			$idQuery          = clone $this;
			$idQuery->columns = [ $this->primary_key ];
			$idQuery->orders  = [];
			$idQuery->groups  = [];

			[ $idSql, $idBindings ] = $idQuery->buildSelectSql();
			$rows = $this->run( $idQuery->prepareSql( $idSql, $idBindings ), 'get_results', \ARRAY_A );
			$ids  = array_column( $rows ?: [], $this->primary_key );

			if ( ! empty( $ids ) ) {
				$modelClass::triggerBeforeDelete( $ids );
			}
		}

		$sql = $this->prepareSql( "DELETE FROM `{$this->table}` WHERE {$whereSql}", $bindings );
		if ( $this->limit !== null ) {
			$sql .= ' LIMIT ' . (int) $this->limit;
		}

		$affected = (int) $this->run( $sql, 'query' );

		if ( $needsHooks && ! empty( $ids ) ) {
			$modelClass::performCascadeDelete( $ids );
			$modelClass::triggerAfterDelete( $ids );
		}

		return $affected;
	}

	/**
	 * Wrapped column name
	 *
	 * @param $column
	 *
	 * @return string
	 */
	protected function column( $column ) {
		$this->assertColumn( $column );
		if ( strpos( $column, '.' ) !== false ) {
			[ $table, $col ] = explode( '.', $column, 2 );

			return "`{$table}`.`{$col}`";
		}

		return "`{$column}`";
	}

	/**
	 * @return array
	 */

	protected function buildSelectSql() {
		$cols = [];
		foreach ( $this->columns as $c ) {
			if ( is_array( $c ) ) {
				if ( isset( $c['raw'] ) ) {
					$cols[] = $c['raw'];
				} else {
					foreach ( $c as $col => $alias ) {
						$cols[] = $this->column( $col ) . ' AS `' . $alias . '`';
					}
				}
			} else {
				$cols[] = $c === '*' ? '*' : $this->column( $c );
			}
		}
		$sql = 'SELECT ' . implode( ', ', $cols ) . " FROM `{$this->table}`";

		[ $whereSql, $bindings ] = $this->buildWheres();
		if ( $whereSql ) {
			$sql .= " WHERE {$whereSql}";
		}

		// Handle group by
		if ( $this->groups ) {
			$parts = array_map( fn( $g ) => $this->column( $g ), $this->groups );
			$sql   .= ' GROUP BY ' . implode( ', ', $parts );
		}

		// Handle order by
		if ( $this->orders ) {
			$parts = [];
			foreach ( $this->orders as [$col, $dir] ) {
				$parts[] = $this->column( $col ) . " {$dir}";
			}
			$sql .= ' ORDER BY ' . implode( ', ', $parts );
		}
		if ( $this->limit !== null ) {
			$sql .= ' LIMIT ' . (int) $this->limit;

			// OFFSET must be used in conjunction with LIMIT
			if ( $this->offset !== null ) {
				$sql .= ' OFFSET ' . (int) $this->offset;
			}
		}

		return [ $sql, $bindings ];
	}

	/**
	 * Build WHERE clause
	 *
	 * @return array
	 */
	protected function buildWheres() {
		if ( empty( $this->wheres ) ) {
			return [ '', [] ];
		}

		$sql      = '';
		$bindings = [];

		foreach ( $this->wheres as $i => $w ) {
			$prefix = $i === 0 ? '' : ( ' ' . $w['boolean'] . ' ' );

			switch ( $w['type'] ) {
				case 'basic':
					$expr = $this->valueExpr( $w['value'], $bindings );
					$sql  .= "{$prefix}{$this->column($w['column'])} {$w['operator']} {$expr}";
					break;

				case 'in':
					if ( empty( $w['values'] ) ) {
						$sql .= $prefix . ( $w['not'] ? '1=1' : '0=1' );
						break;
					}
					$ph = [];
					foreach ( $w['values'] as $v ) {
						$ph[] = $this->valueExpr( $v, $bindings );
					}
					$sql .= "{$prefix}{$this->column($w['column'])} " . ( $w['not'] ? 'NOT IN' : 'IN' )
					        . ' (' . implode( ',', $ph ) . ')';
					break;

				case 'null':
					$sql .= "{$prefix}{$this->column($w['column'])} IS " . ( $w['not'] ? 'NOT ' : '' ) . 'NULL';
					break;

				case 'between':
					$a   = $this->valueExpr( $w['range'][0], $bindings );
					$b   = $this->valueExpr( $w['range'][1], $bindings );
					$sql .= "{$prefix}{$this->column($w['column'])} BETWEEN {$a} AND {$b}";
					break;
			}
		}

		return [ $sql, $bindings ];
	}

	/**
	 * @param $value
	 * @param array $bindings
	 *
	 * @return string
	 */
	protected function valueExpr( $value, &$bindings ) {
		if ( $value === null ) {
			return 'NULL';
		}
		if ( is_bool( $value ) ) {
			$bindings[] = $value ? 1 : 0;

			return '%d';
		}
		if ( is_int( $value ) ) {
			$bindings[] = $value;

			return '%d';
		}
		if ( is_float( $value ) ) {
			$bindings[] = $value;

			return '%f';
		}
		if ( is_array( $value ) || is_object( $value ) ) {
			$value = wp_json_encode( $value );
			if ( $value === false ) {
				throw new \InvalidArgumentException( esc_html__( 'Failed to JSON-encode value', 'plover-form' ) );
			}
		}

		$bindings[] = (string) $value;

		return '%s';
	}

	/**
	 * @param string $sql
	 * @param array $bindings
	 *
	 * @return string
	 * @throws DBException
	 */
	protected function prepareSql( $sql, $bindings ) {
		if ( empty( $bindings ) ) {
			return $sql;
		}
		$prepared = call_user_func_array(
			[ $this->wpdb, 'prepare' ],
			array_merge( [ $sql ], $bindings )
		);
		if ( ! $prepared ) {
			throw new DBException( esc_html( __( 'SQL prepare Failed: ', 'plover-form' ) . $sql ) );
		}

		return $prepared;
	}

	/**
	 * @param string $sql
	 * @param string $method
	 * @param ...$args
	 *
	 * @return mixed
	 * @throws DBException
	 */
	protected function run( $sql, $method, ...$args ) {
		$this->wpdb->last_error = '';

		$result = $this->wpdb->{$method}( $sql, ...$args );
		if ( $this->wpdb->last_error ) {
			throw new DBException( esc_html( __( 'SQL execution failed: ', 'plover-form' ) . $this->wpdb->last_error ) );
		}
		if ( $result === false ) {
			throw new DBException( esc_html( __( 'SQL execution returns false: ', 'plover-form' ) . $sql ) );
		}

		return $result;
	}

	/**
	 * @param string $column
	 *
	 * @return void
	 */
	protected function assertColumn( $column ) {
		if ( ! preg_match( '/^[a-zA-Z0-9_]+(\.[a-zA-Z0-9_]+)?$/', $column ) ) {
			throw new \InvalidArgumentException( esc_html( __( 'Invalid column name: ', 'plover-form' ) . $column ) );
		}
	}
}
