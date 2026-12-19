<?php

namespace Plover\Form\Database;

/**
 * @since 1.0.0
 */
class Paginator implements \JsonSerializable {
	/** @var BaseModel[] */
	protected $items;
	/** @var int */
	protected $total;
	/** @var int */
	protected $perPage;
	/** @var int */
	protected $currentPage;

	public function __construct( array $items, $total, $perPage, $currentPage ) {
		$this->items       = array_values( $items );
		$this->total       = max( 0, (int) $total );
		$this->perPage     = max( 1, (int) $perPage );
		$this->currentPage = max( 1, (int) $currentPage );
	}

	public function items() {
		return $this->items;
	}

	public function total() {
		return $this->total;
	}

	public function perPage() {
		return $this->perPage;
	}

	public function currentPage() {
		return $this->currentPage;
	}

	public function count() {
		return count( $this->items );
	}

	public function isEmpty() {
		return empty( $this->items );
	}

	public function lastPage() {
		return max( 1, (int) ceil( $this->total / $this->perPage ) );
	}

	public function hasPages() {
		return $this->lastPage() > 1;
	}

	public function onFirstPage() {
		return $this->currentPage <= 1;
	}

	public function hasMorePages() {
		return $this->currentPage < $this->lastPage();
	}

	public function firstItem() {
		return $this->total ? ( $this->currentPage - 1 ) * $this->perPage + 1 : null;
	}

	public function lastItem() {
		return $this->total ? min( $this->total, $this->currentPage * $this->perPage ) : null;
	}

	public function meta() {
		return [
			'current_page' => $this->currentPage,
			'per_page'     => $this->perPage,
			'last_page'    => $this->lastPage(),
			'total'        => $this->total,
			'from'         => $this->firstItem(),
			'to'           => $this->lastItem(),
			'has_more'     => $this->hasMorePages(),
		];
	}

	public function jsonSerialize(): array {
		return [
			'data' => $this->items,
			'meta' => $this->meta(),
		];
	}
}