<?php

namespace Plover\Form\Blocks;

use Plover\Form\Blocks\Contracts\FieldBlock;

/**
 * @since 1.0.0
 */
class FieldTextarea extends FieldBlock {

	/**
	 * @return string
	 */
	public function block_type() {
		return PLOVER_FORM_PLUGIN_PATH . 'assets/js/blocks/field-textarea';
	}
}