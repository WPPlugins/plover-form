<?php

namespace Plover\Form\Flows\TypedValues\Types;

/**
 * @since 1.0.0
 */
class TextareaType extends TextType {
	/**
	 * @return string
	 */
	public function name(): string {
		return 'textarea';
	}
}