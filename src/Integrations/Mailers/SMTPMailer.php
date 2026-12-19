<?php

namespace Plover\Form\Integrations\Mailers;

use Plover\Form\Integrations\Contracts\MailerInterface;

/**
 * @since 1.0.0
 */
class SMTPMailer implements MailerInterface {
	/**
	 * @var array
	 */
	protected $options = array();

	/**
	 * @param array $options
	 */
	public function __construct( array $options = array() ) {
		$this->options = wp_parse_args( $options, array(
			'host'           => '',
			'encryption'     => '',
			'port'           => 25,
			'authentication' => false,
			'username'       => '',
			'password'       => '',
			'from_name'      => '',
			'from_email'     => '',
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

		$this->load_phpmailer();

		$mail          = new \PHPMailer\PHPMailer\PHPMailer( true );
		$mail->CharSet = 'UTF-8';

		try {
			$mail->isSMTP();
			$mail->Host       = $this->options['host'];
			$mail->SMTPAuth   = ! ! $this->options['authentication'];
			$mail->Username   = $this->options['username'];
			$mail->Password   = $this->options['password'];
			$mail->Port       = (int) $this->options['port'];
			$mail->SMTPSecure = $this->options['encryption']; // 'tls' / 'ssl' / ''

			// Set `From` field value base on message object and fallback to SMTP settings
			if ( $message->hasFrom() ) {
				$from_email = $message->getFromEmail();
				$from_name  = $message->getFromName();
			} else {
				$from_email = ! empty( $this->options['from_email'] )
					? $this->options['from_email']
					: get_option( 'admin_email' );
				$from_name  = ! empty( $this->options['from_name'] )
					? $this->options['from_name']
					: get_bloginfo( 'name' );
			}

			$mail->setFrom( $from_email, $from_name );

			// Sender and Reply-To
			foreach ( $message->getTo() as $r ) {
				$mail->addAddress( $r['email'], $r['name'] );
			}
			$reply_to = $message->getReplyToEmail();
			if ( ! empty( $reply_to ) ) {
				$mail->addReplyTo( $reply_to, $message->getReplyToName() );
			}

			foreach ( $message->getCc() as $r ) {
				$mail->addCC( $r['email'], $r['name'] );
			}
			foreach ( $message->getBcc() as $r ) {
				$mail->addBCC( $r['email'], $r['name'] );
			}

			// Message content
			$mail->isHTML( $message->isHtml() );
			$mail->Subject = $message->getSubject();
			$mail->Body    = $message->getBody();

			if ( $message->isHtml() ) {
				$mail->AltBody = wp_strip_all_tags( $message->getBody() );
			}

			foreach ( $message->getAttachments() as $path ) {
				if ( is_readable( $path ) ) {
					$mail->addAttachment( $path );
				}
			}

			foreach ( $message->getHeaders() as $name => $value ) {
				$mail->addCustomHeader( $name, $value );
			}

			return $mail->send();

		} catch ( \Exception $e ) {
			return new \WP_Error( 'mail_send_failed', $e->getMessage(), $e->getTrace() );
		}
	}

	/**
	 * Load PHPMailer classes
	 *
	 * @return void
	 */
	protected function load_phpmailer() {
		if ( ! class_exists( 'PHPMailer\\PHPMailer\\PHPMailer' ) ) {
			require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
			require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
			require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		}
	}
}