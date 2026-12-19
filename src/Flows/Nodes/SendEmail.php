<?php

namespace Plover\Form\Flows\Nodes;

use Plover\Form\Flows\Contracts\NodeHandlerInterface;
use Plover\Form\Flows\Contracts\NodeSchemaInterface;
use Plover\Form\Flows\Engine\Context;
use Plover\Form\Flows\Engine\Engine;
use Plover\Form\Flows\Engine\ExecutionResult;
use Plover\Form\Flows\Entities\FlowRun;
use Plover\Form\Flows\Queue\Queue;
use Plover\Form\Integrations\Mailers\Message;

/**
 * @since 1.0.0
 */
class SendEmail implements NodeHandlerInterface, NodeSchemaInterface {
	/**
	 * @var \Plover\Form\Flows\Queue\Queue
	 */
	protected $queue;

	/**
	 * @param Queue $queue
	 */
	public function __construct( Queue $queue ) {
		$this->queue = $queue;
	}

	/**
	 * Node schema
	 *
	 * @return array[]
	 */
	public function schema(): array {
		return [
			'attributes' => [
				'to'        => [ 'type' => 'string', 'default' => '' ],
				'cc'        => [ 'type' => 'string', 'default' => '' ],
				'subject'   => [ 'type' => 'string', 'default' => '' ],
				'body'      => [ 'type' => 'rich', 'default' => '' ],
				'from_name' => [ 'type' => 'string', 'default' => '' ],
				'reply_to'  => [ 'type' => 'string', 'default' => '' ],
			]
		];
	}

	/**
	 * @param array $node
	 * @param Context $context
	 * @param Engine $engine
	 * @param FlowRun $run
	 *
	 * @return ExecutionResult
	 */
	public function execute( $node, $context, $engine, $run ) {
		$is_email = static fn( string $v ): bool => (bool) filter_var( $v, FILTER_VALIDATE_EMAIL );

		$data      = $node['data'] ?? [];
		$reply_to  = $context->tags( $data['reply_to'] ?? '', $is_email, 'sanitize_email' );
		$to        = $context->tags( $data['to'] ?? '', $is_email, 'sanitize_email' );
		$cc        = $context->tags( $data['cc'] ?? '', $is_email, 'sanitize_email' );
		$subject   = $context->resolve( $data['subject'] ?? '' );
		$body      = $context->resolve( $data['body'] ?? '' );
		$from_name = $context->resolve( $data['from_name'] ?? '' );

		if ( empty( $to ) ) {
			return ExecutionResult::failed( __( 'Send Email: no valid recipient email address.', 'plover-form' ) );
		}

		$message = Message::create()
		                  ->to( $to )
		                  ->fromName( $from_name )
		                  ->cc( $cc )
		                  ->replyTo( $reply_to )
		                  ->subject( $subject )
		                  ->body( $body, true );

		$task_id = $this->queue->enqueue( 'send-email', $message->toArray(), [
			'run_id'  => $run->id,
			'node_id' => $node['id'] ?? null,
		] );
		if ( $task_id === false ) {
			return ExecutionResult::failed( __( 'Failed to send email', 'plover-form' ) );
		}

		return ExecutionResult::continue();
	}
}