<?php

namespace Plover\Form\Database;

use Plover\Form\Database\Exception\DBException;

/**
 * @method static QueryBuilder select( $columns = [ '*' ] )
 * @method static QueryBuilder where( $column, $operator = null, $value = null, $boolean = 'AND' )
 * @method static QueryBuilder orWhere( $column, $operator = null, $value = null )
 * @method static QueryBuilder whereIn( $column, $values, $boolean = 'AND', $not = false )
 * @method static QueryBuilder whereNotIn( $column, $values, $boolean = 'AND' )
 * @method static QueryBuilder whereNull( $column, $boolean = 'AND', $not = false )
 * @method static QueryBuilder whereNotNull( $column, $boolean = 'AND' )
 * @method static QueryBuilder whereBetween( $column, $range, $boolean = 'AND' )
 * @method static QueryBuilder whereLike( $column, $value, $boolean = 'AND' )
 * @method static QueryBuilder groupBy( $columns )
 * @method static QueryBuilder orderBy( $column, $direction = 'ASC' )
 * @method static QueryBuilder orderByDesc( $column )
 * @method static QueryBuilder limit( $limit )
 * @method static QueryBuilder offset( $offset )
 * @method static BaseModel[] get()
 * @method static array getRaw()
 * @method static BaseModel|null first()
 * @method static Paginator paginate( $page = 1, $perPage = 20, $maxPerPage = 100 )
 * @method static mixed|null value( $column )
 * @method static array pluck( $column )
 * @method static int count()
 * @method static bool exists()
 * @method static void chunk( $size, $callback )
 * @method static int insert( $data )
 * @method static int insertMany( $rows )
 * @method static int update( $data )
 * @method static int delete()
 *
 * @since 1.0.0
 */
abstract class BaseModel implements \JsonSerializable {
	/**
	 * Table name without prefix
	 *
	 * @var string
	 */
	protected static $table = '';
	/**
	 * Definition of cascading relationships
	 *
	 * Two Formats:
	 * 1: RelatedModel::class => 'foreign_key_column'
	 *    -> RelatedModel::whereIn('foreign_key_column', $ids)->delete()
	 * 2) RelatedModel::class => function ( array $ids ) { ... }
	 *
	 * @var array<string, string|callable>
	 */
	protected static $cascades = [];
	/**
	 * @var string
	 */
	protected static $primary_key = 'id';
	/**
	 * Should `created_at` and `updated_at` be automatically maintained
	 *
	 * @var bool
	 */
	protected static $timestamps = true;
	/**
	 * @var string
	 */
	protected static $created_at_column = 'created_at';
	/**
	 * @var string
	 */
	protected static $updated_at_column = 'updated_at';
	/**
	 *   'id'           => 'int',
	 *   'is_active'    => 'bool',
	 *   'context_data' => 'json',
	 */
	protected static $casts = [];
	/**
	 * Allows batch assignment of fields, if left blank, the $guarded rule is used
	 *
	 * @var array
	 */
	protected static $fillable = [];
	/**
	 * @var string[]
	 */
	protected static $guarded = [ 'id' ];
	/**
	 * @var string[]
	 */
	protected static $hidden = [];
	/**
	 * @var array
	 */

	protected $attributes = [];
	/**
	 * @var bool
	 */
	protected bool $exists = false;
	/**
	 * @var array
	 */
	protected $original = [];

	/**
	 * @param array $attributes
	 * @param bool $exists
	 */
	public function __construct( $attributes = [], $exists = false ) {
		$this->attributes = $attributes;
		$this->exists     = $exists;
		$this->original   = $attributes;
	}

	/**
	 * Build a model from raw row data (called by QueryBuilder::get)
	 *
	 * @param array $row
	 * @param bool $exists
	 *
	 * @return self
	 */
	public static function hydrate( $row, $exists = true ) {
		$model             = new static();
		$model->attributes = $row;
		$model->exists     = $exists;
		$model->original   = $model->attributes;

		return $model;
	}

	/**
	 * Get prefixed table name
	 *
	 * @return string
	 */
	public static function getTable() {
		return DB::table( static::$table );
	}

	/**
	 * @return string
	 */
	public static function getPrimaryKey() {
		return static::$primary_key;
	}

	/**
	 * Get the chained query builder
	 *
	 * @return QueryBuilder
	 */
	public static function query() {
		return new QueryBuilder( static::getTable(), static::class, static::$primary_key );
	}

	/**
	 * This method is automatically called before a model is deleted;
	 * its parameter is an array of the primary key values to be deleted.
	 *
	 * @param array $ids
	 *
	 * @return void
	 */
	protected static function beforeDelete( array $ids ) {
		//
	}

	/**
	 * This method is automatically called after a model is deleted;
	 * its parameter is an array of the primary key values to be deleted.
	 *
	 * @param array $ids
	 *
	 * @return void
	 */
	protected static function afterDelete( array $ids ) {
		//
	}

	/**
	 * Is a pre-query required before deletion?
	 *
	 * @return bool
	 * @throws \ReflectionException
	 * @internal Called by QueryBuilder
	 */
	public static function hasDeleteHooks() {
		if ( ! empty( static::$cascades ) ) {
			return true;
		}

		static $cache = [];
		$key = static::class;
		if ( array_key_exists( $key, $cache ) ) {
			return $cache[ $key ];
		}

		$needs = false;
		foreach ( [ 'beforeDelete', 'afterDelete' ] as $method ) {
			$ref = new \ReflectionMethod( static::class, $method );
			if ( $ref->getDeclaringClass()->getName() !== self::class ) {
				$needs = true;
				break;
			}
		}

		return $cache[ $key ] = $needs;
	}

	/**
	 * Execute Cascading Delete
	 *
	 * @param array $ids
	 *
	 * @return void
	 */
	public static function performCascadeDelete( array $ids ) {
		foreach ( static::$cascades as $related => $handler ) {
			if ( is_callable( $handler ) ) {
				$handler( $ids );
			} else {
				$related::query()->whereIn( $handler, $ids )->delete();
			}
		}
	}

	/** @internal */
	public static function triggerBeforeDelete( array $ids ): void {
		static::beforeDelete( $ids );
	}

	/** @internal */
	public static function triggerAfterDelete( array $ids ): void {
		static::afterDelete( $ids );
	}

	/**
	 * Call Model::where(...), Model::find(...) query builder method
	 *
	 * @param $method
	 * @param $args
	 *
	 * @return mixed
	 */
	public static function __callStatic( $method, $args ) {
		return static::query()->{$method}( ...$args );
	}

	/* ====================== Getter and Setter ====================== */

	public function __get( $key ) {
		return $this->getAttribute( $key );
	}

	public function __set( $key, $value ) {
		$this->setAttribute( $key, $value );
	}

	public function __isset( $key ) {
		return isset( $this->attributes[ $key ] );
	}

	public function getAttribute( $key ) {
		$value = $this->attributes[ $key ] ?? null;
		if ( isset( static::$casts[ $key ] ) ) {
			$value = static::castValue( $value, static::$casts[ $key ], 'get' );
		}

		return $value;
	}

	public function setAttribute( $key, $value ) {
		if ( static::$fillable && ! in_array( $key, static::$fillable, true ) ) {
			return $this;
		}
		if ( in_array( $key, static::$guarded, true ) ) {
			return $this;
		}

		if ( isset( static::$casts[ $key ] ) ) {
			$value = static::castValue( $value, static::$casts[ $key ], 'set' );
		}

		$this->attributes[ $key ] = $value;

		return $this;
	}

	/**
	 * Batch assignment based on $fillable / $guarded rules
	 *
	 * @param array $data
	 *
	 * @return $this
	 */
	public function fill( $data ) {
		foreach ( $data as $k => $v ) {
			$this->setAttribute( $k, $v );
		}

		return $this;
	}

	public function toArray() {
		return static::castRow( $this->attributes, 'get' );
	}

	public function exists(): bool {
		return $this->exists;
	}

	public function isDirty(): bool {
		return $this->attributes !== $this->original;
	}

	/* ====================== CRUD ====================== */

	/**
	 * Create new model
	 *
	 * @param $data
	 *
	 * @return static
	 * @throws DBException
	 */
	public static function create( $data ) {
		$model = new static();
		$model->fill( $data );
		$model->save();

		return $model;
	}

	/**
	 * Save current model
	 *
	 * @return bool
	 * @throws Exception\DBException
	 */
	public function save() {

		if ( $this->exists ) {
			$id = $this->attributes[ static::$primary_key ] ?? null;
			if ( $id === null ) {
				throw new \RuntimeException( esc_html__( 'Primary key is missing during update', 'plover-form' ) );
			}

			$dirty = $this->getDirty();
			if ( empty( $dirty ) ) {
				return true; // Don't update database if no changes
			}

			$data = $this->prepareForSave( $dirty );

			static::query()->where( static::$primary_key, '=', $id )->update( $data );
			$this->original = $this->attributes;

			return true;
		}

		$data = $this->prepareForSave( $this->attributes );
		$id   = static::query()->insert( $data );
		if ( $id ) {
			$this->attributes[ static::$primary_key ] = $id;
			$this->exists                             = true;
			$this->original                           = $this->attributes;

			return true;
		}

		return false;
	}

	/**
	 * Get model changes
	 *
	 * @return array
	 */
	public function getDirty() {
		$dirty = [];
		foreach ( $this->attributes as $k => $v ) {
			if ( ! array_key_exists( $k, $this->original ) || $this->original[ $k ] !== $v ) {
				$dirty[ $k ] = $v;
			}
		}

		return $dirty;
	}

	/**
	 * Update model
	 *
	 * @param array $data
	 *
	 * @return bool
	 */
	public function update( $data = [] ) {
		if ( $data ) {
			$this->fill( $data );
		}

		return $this->save();
	}

	/**
	 * Delete model
	 *
	 * @return bool
	 * @throws Exception\DBException
	 */
	public function delete() {
		if ( ! $this->exists ) {
			return false;
		}
		$id = $this->attributes[ static::$primary_key ] ?? null;
		if ( $id === null ) {
			return false;
		}

		$affected = static::query()->where( static::$primary_key, '=', $id )->delete();
		if ( $affected > 0 ) {
			$this->exists = false;
		}

		return $affected > 0;
	}

	/* ====================== Internal methods ====================== */

	protected function prepareForSave( $data ) {

		if ( static::$timestamps ) {
			$now         = plover_form_current_time( true );
			$created_col = static::$created_at_column;
			$updated_col = static::$updated_at_column;

			if ( ! $this->exists && null !== $created_col ) {
				if ( ! array_key_exists( $created_col, $this->attributes ) || $this->attributes[ $created_col ] === null ) {
					$data[ $created_col ]             = $now;
					$this->attributes[ $created_col ] = $now;
				}
			}

			if ( null !== $updated_col ) {
				$data[ $updated_col ]             = $now;
				$this->attributes[ $updated_col ] = $now;
			}
		}

		unset( $data[ static::$primary_key ] );

		return $data;
	}

	protected static function castRow( $row, $direction ) {
		$casts = static::$casts;
		if ( static::$timestamps ) {
			if ( static::$updated_at_column ) {
				$casts[ static::$updated_at_column ] = 'datetime_gmt';
			}

			if ( static::$created_at_column ) {
				$casts[ static::$created_at_column ] = 'datetime_gmt';
			}
		}

		foreach ( $casts as $field => $type ) {
			if ( ! array_key_exists( $field, $row ) ) {
				continue;
			}
			if ( $row[ $field ] === null && $direction === 'get' ) {
				continue;
			}
			$row[ $field ] = static::castValue( $row[ $field ], $type, $direction );
		}

		return $row;
	}

	protected static function castValue( $value, $type, $direction ) {
		if ( $value === null ) {
			return null;
		}
		switch ( $type ) {
			case 'int':
				return $direction === 'set' ? (int) $value : (int) $value;
			case 'float':
				return (float) $value;
			case 'bool':
				return $direction === 'set'
					? ( $value ? 1 : 0 )
					: (bool) $value;
			case 'json':
				if ( $direction === 'get' ) {
					if ( $value === '' ) {
						return null;
					}
					$decoded = json_decode( (string) $value, true );

					return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
				}

				if ( is_string( $value ) ) {
					return $value;
				}

				$encoded = wp_json_encode( $value );
				if ( $encoded === false ) {
					throw new \InvalidArgumentException( esc_html(
						sprintf(
						/* translators: %s is the json last error msg */
							__( 'Failed to JSON-encode field: %s', 'plover-form' ), json_last_error_msg()
						)
					) );
				}

				return $encoded;
			case 'datetime':
				return $value;
			case 'datetime_gmt':
				return $value . 'Z';
		}

		return $value;
	}

	/**
	 * @return array
	 */
	public function jsonSerialize(): array {
		$data = $this->toArray();
		if ( static::$hidden ) {
			$data = array_diff_key( $data, array_flip( static::$hidden ) );
		}

		return $data;
	}
}
