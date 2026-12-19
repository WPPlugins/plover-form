<?php

namespace Plover\Form\Blocks\Contracts;

interface Block {
	/**
	 * @return string
	 */
	public function block_type();

	/**
	 * Block args
	 * 
	 * @return array
	 */
	public function block_args();
}