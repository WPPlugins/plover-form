<?php

namespace Plover\Form\Flows\Engine;

/**
 * Tracking the Engine execution stack
 *
 * @since 1.0.0
 */
final class Frame implements \JsonSerializable {
	/**
	 * Frame types
	 */
	const FLOW_TYPE = 'flow';
	const BRANCH_TYPE = 'branch';
	/**
	 * 'flow' | 'branch'
	 *
	 * @var string
	 */
	private string $type;
	/**
	 * Branch frame: ID of the associated condition node; flow frame: null
	 *
	 * @var string|null
	 */
	private ?string $owner;
	/**
	 * Branch id
	 *
	 * @var string|null
	 */
	private ?string $branch;
	/**
	 * Steps to be executed in this frame
	 *
	 * @var array
	 */
	private array $steps = [];
	/**
	 * Index of the currently executing or upcoming node
	 *
	 * @var int
	 */
	private int $index;
	/**
	 * node_id → index map
	 *
	 * @var array
	 */
	private array $map;

	/**
	 * Create new frame from array
	 *
	 * @param array $options
	 *
	 * @return Frame
	 */
	public static function create( array $options ): Frame {
		$options = wp_parse_args( $options, array(
			'type'   => 'flow',
			'index'  => 0,
			'owner'  => null,
			'branch' => null,
			'steps'  => []
		) );

		return ( new self() )
			->setType( $options['type'] )
			->setIndex( (int) $options['index'] )
			->setOwner( $options['owner'] )
			->setBranch( $options['branch'] )
			->setSteps( $options['steps'] );
	}

	/**
	 * @return bool
	 */
	public function hasReachedEnd(): bool {
		return $this->index >= count( $this->steps );
	}

	/**
	 * Get current node id
	 *
	 * @return mixed
	 */
	public function currentNodeID() {
		return $this->steps[ $this->index ];
	}

	/**
	 * @return string
	 */
	public function type(): string {
		return $this->type;
	}

	/**
	 * @param string $type
	 *
	 * @return Frame
	 */
	public function setType( string $type ): self {
		$this->type = strtolower( $type ) === self::BRANCH_TYPE ? self::BRANCH_TYPE : self::FLOW_TYPE;

		return $this;
	}

	/**
	 * @return string|null
	 */
	public function owner(): ?string {
		return $this->owner;
	}

	/**
	 * @param string|null $owner
	 *
	 * @return Frame
	 */
	public function setOwner( ?string $owner ): self {
		$this->owner = $owner;

		return $this;
	}

	/**
	 * @return string|null
	 */
	public function branch(): ?string {
		return $this->branch;
	}

	/**
	 * @param string|null $branch
	 *
	 * @return Frame
	 */
	public function setBranch( ?string $branch ): self {
		$this->branch = $branch;

		return $this;
	}

	/**
	 * @return array
	 */
	public function steps(): array {
		return $this->steps;
	}

	/**
	 * @param array $steps
	 *
	 * @return Frame
	 */
	public function setSteps( array $steps ): self {
		$this->steps = [];
		$this->map   = [];

		foreach ( $steps as $i => $node ) {
			$node_id = $node;
			if ( is_array( $node ) ) {
				$node_id = $node['id'];
			}

			if ( is_string( $node_id ) ) {
				$this->steps[]         = $node_id;
				$this->map[ $node_id ] = $i;
			}
		}

		return $this;
	}

	/**
	 * @return int
	 */
	public function index(): int {
		return $this->index;
	}

	/**
	 * @return int
	 */
	public function next(): int {
		return ++ $this->index;
	}

	/**
	 * @return int
	 */
	public function end(): int {
		$this->index = count( $this->steps );

		return $this->index;
	}

	/**
	 * @param int $index
	 *
	 * @return Frame
	 */
	public function setIndex( int $index ): self {
		$this->index = $index;

		return $this;
	}

	/**
	 * @param $node_id
	 *
	 * @return bool
	 */
	public function has( $node_id ): bool {
		return isset( $this->map[ $node_id ] );
	}

	/**
	 * @param $node_id
	 *
	 * @return int|string|null
	 */
	public function nodeIndex( $node_id ) {
		if ( $this->has( $node_id ) ) {
			return $this->map[ $node_id ];
		}

		return null;
	}

	/**
	 * @return array
	 */
	public function toArray(): array {
		return [
			'type'   => $this->type,
			'index'  => $this->index,
			'owner'  => $this->owner,
			'branch' => $this->branch,
			'steps'  => $this->steps
		];
	}

	/**
	 * @return array
	 */
	public function jsonSerialize(): array {
		return $this->toArray();
	}
}