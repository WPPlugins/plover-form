<?php

namespace Plover\Form\Flows\TypedValues\Types;

class EmailType extends TextType {
	/**
	 * @return string
	 */
	public function name(): string {
		return 'email';
	}
}