<?php

namespace Plover\Form\Flows\TypedValues\Types;

class NameType extends TextType {
	/**
	 * @return string
	 */
	public function name(): string {
		return 'name';
	}
}