<?php

namespace Plover\Form\Flows\Enum;

class LogLevel {
	public const DEBUG = 'DEBUG';
	public const INFO = 'INFO';
	public const WARNING = 'WARNING';
	public const ERROR = 'ERROR';

	public static function all(): array {
		return [
			self::DEBUG,
			self::INFO,
			self::WARNING,
		];
	}
}
