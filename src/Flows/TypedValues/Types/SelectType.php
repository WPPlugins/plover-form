<?php

namespace Plover\Form\Flows\TypedValues\Types;

/**
 * @since 1.0.0
 */
class SelectType extends SingleChoiceType {
	/**
	 * @return string
	 */
	public function name(): string {
		return 'select';
	}
}