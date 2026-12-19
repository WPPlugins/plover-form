<?php

namespace Plover\Form\Flows\Exception;

class NodeExecutionException extends FlowException {
	private string $nodeId;
	private string $nodeType;

	public function __construct(
		string $message,
		string $nodeId,
		string $nodeType,
		?\Throwable $previous = null
	) {
		if ( $previous ) {
			$message .= "\n" . $previous->getFile() . ':' . $previous->getLine();
		}

		$this->nodeId   = $nodeId;
		$this->nodeType = $nodeType;
		parent::__construct( "[Node: {$nodeId} ({$nodeType})] \n {$message}", 0, $previous );
	}

	public function getNodeId(): string {
		return $this->nodeId;
	}

	public function getNodeType(): string {
		return $this->nodeType;
	}
}
