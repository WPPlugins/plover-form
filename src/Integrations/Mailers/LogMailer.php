<?php

namespace Plover\Form\Integrations\Mailers;

use Plover\Form\Integrations\Contracts\MailerInterface;

/**
 * @since 1.0.0
 */
class LogMailer implements MailerInterface {

	protected $options = array();

	protected $last_send = 0;

	public function __construct( $options = array() ) {
		$this->options = wp_parse_args( $options, array(
			'interval' => 5,
		) );
	}

	/**
	 * @param Message $message
	 *
	 * @return bool|\WP_Error
	 */
	public function send( Message $message ) {
		if ( ! $message->isValid() ) {
			return new \WP_Error( 'invalid_message', __( 'Invalid message', 'plover-form' ) );
		}

		$now_ts = time();
		if ( ( $now_ts - $this->last_send ) < $this->options['interval'] ) {
			return new \WP_Error( 'too_many_attempts', __( 'Too many attempts.', 'plover-form' ) );
		}

		$this->last_send = $now_ts;

		$now = wp_date( 'Y-m-d H:i:s' );

		$mail = '------------------- MAIL AT: ' . $now . ' -----------------------' . PHP_EOL;
		$mail .= 'FROM: ' . $message->getFromEmail() . PHP_EOL;
		$mail .= 'TO: ' . join( ', ', $message->getToEmails() ) . PHP_EOL;
		$mail .= 'Cc: ' . join( ', ', $message->getCcEmails() ) . PHP_EOL;
		$mail .= 'Bcc: ' . join( ', ', $message->getBccEmails() ) . PHP_EOL;
		$mail .= 'Subject: ' . $message->getSubject() . PHP_EOL;
		$mail .= 'Body: ' . $message->getBody() . PHP_EOL;
		$mail .= '------------------- MAIL END -----------------------' . PHP_EOL;

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( $mail );

		return true;
	}
}