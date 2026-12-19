<?php

namespace Plover\Form\Integrations\Mailers;

use Plover\Form\Integrations\Contracts\MailerInterface;

/**
 * @since 1.0.0
 */
class WPMailMailer implements MailerInterface {

	/**
	 * @param Message $message
	 *
	 * @return bool|\WP_Error
	 */
	public function send( Message $message ) {
		if ( ! $message->isValid() ) {
			return new \WP_Error( 'invalid_message', __( 'Invalid message', 'plover-form' ) );
		}

		$headers = array();

		$headers[] = $message->isHtml()
			? 'Content-Type: text/html; charset=UTF-8'
			: 'Content-Type: text/plain; charset=UTF-8';

		if ( $message->hasFrom() ) {
			$headers[] = sprintf(
				'From: %s <%s>',
				$this->encodeFromName( $message->getFromName() ),
				$message->getFromEmail()
			);
		}

		// Handle Cc / Bcc / Reply-To
		$reply_to = $message->getReplyToEmail();
		if ( ! empty( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}
		foreach ( $message->getCcEmails() as $email ) {
			$headers[] = 'Cc: ' . $email;
		}
		foreach ( $message->getBccEmails() as $email ) {
			$headers[] = 'Bcc: ' . $email;
		}

		// Custom header
		foreach ( $message->getHeaders() as $name => $value ) {
			$headers[] = $name . ': ' . $value;
		}

		return wp_mail(
			$message->getToEmails(),
			$message->getSubject(),
			$message->getBody(),
			$headers,
			$message->getAttachments()
		);
	}

	/**
	 * If the “From” field contains <>, “,;”, or non-ASCII characters,
	 * MIME-encode it to prevent misalignment when wp_mail parses the “From” header.
	 *
	 * @param $name
	 *
	 * @return string
	 */
	protected function encodeFromName( $name ) {
		if ( '' === $name ) {
			return '';
		}
		if ( preg_match( '/[^\x20-\x7E]|[<>",;]/', $name ) ) {
			return '=?UTF-8?B?' . base64_encode( $name ) . '?=';
		}

		return $name;
	}
}