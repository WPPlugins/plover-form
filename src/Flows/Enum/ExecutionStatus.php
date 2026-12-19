<?php

namespace Plover\Form\Flows\Enum;

class ExecutionStatus {
	public const CONTINUE = 'CONTINUE';
	public const JUMP = 'JUMP';
	public const PAUSE = 'PAUSE';
	public const ABORT = 'ABORT';
	public const END = 'END';
	public const FAILED = 'FAILED';
	public const BRANCH = 'BRANCH';
}
