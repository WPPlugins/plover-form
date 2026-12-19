<?php

namespace Plover\Form\Flows\Engine;

use Plover\Form\Flows\TypedValues\Contracts\TypeInterface;

/**
 * Typed context value
 *
 * @since 1.0.0
 */
class ContextItem implements \JsonSerializable {
	/**
	 * Item path
	 *
	 * @var string
	 */
	private string $id;
	/**
	 * Typed value
	 *
	 * @var TypeInterface
	 */
	private TypeInterface $value;
	/**
	 * Human-readable labels
	 *
	 * @var string|null
	 */
	private ?string $label;

	/**
	 * @param string $id
	 * @param $value
	 * @param string|null $label
	 */
	public function __construct( string $id, TypeInterface $value, ?string $label = null ) {
		$this->id    = $id;
		$this->value = $value;
		$this->label = $label;
	}

	/**
	 * @return string
	 */
	public function getID(): string {
		return $this->id;
	}

	/**
	 * @return TypeInterface
	 */
	public function getTypedValue(): TypeInterface {
		return $this->value;
	}

	/**
	 * @return mixed
	 */
	public function getRawValue() {
		return $this->value->getValue();
	}

	/**
	 * @param TypeInterface $value
	 *
	 * @return void
	 */
	public function setTypedValue( TypeInterface $value ): void {
		$this->value = $value;
	}

	/**
	 * @return string|null
	 */
	public function getLabel(): ?string {
		return $this->label;
	}

	public function setLabel( string $label ): void {
		$this->label = $label;
	}

	/**
	 * @return array
	 */
	public function toArray(): array {
		return [
			'id'    => $this->id,
			'value' => $this->value->getValue(),
			'type'  => $this->value->name(),
			'label' => $this->label,
		];
	}

	/**
	 * @return array
	 */
	public function jsonSerialize(): array {
		return $this->toArray();
	}
}