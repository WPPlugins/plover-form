<?php

namespace Plover\Form\Integrations;

use Plover\Form\Flows\Queue\Queue;
use Plover\Form\Integrations\Contracts\MailerInterface;
use Plover\Form\Integrations\Mailers\LogMailer;
use Plover\Form\Integrations\Mailers\Message;
use Plover\Form\Integrations\Mailers\SMTPMailer;
use Plover\Form\Integrations\Mailers\WPMailMailer;
use Plover\Form\Utils\Sanitizer;

/**
 * Mail integration
 *
 * @since 1.0.0
 */
class Mail extends AbstractIntegration {

	const NAME = 'mail';

	/**
	 * Register integration settings
	 *
	 * @param Queue $queue
	 *
	 * @return void
	 */
	public function register( Queue $queue ) {
		$this->settings->add_group( self::NAME . '_integration', array(
			'fields' => array(
				'mailer'              => array(
					'default'  => '',
					'sanitize' => Sanitizer::create_enum_sanitizer( array( '', 'smtp' ), '' ),
				),
				// SMTP mailer settings
				'smtp_host'           => array(
					'default'  => '',
					'sanitize' => 'sanitize_text_field',
				),
				'smtp_encryption'     => array(
					'default'  => '',
					'sanitize' => Sanitizer::create_enum_sanitizer( array( '', 'ssl', 'tls' ), '' ),
				),
				'smtp_port'           => array(
					'default'  => 25,
					'sanitize' => 'absint',
				),
				'smtp_authentication' => array(
					'default'  => 'no',
					'sanitize' => array( Sanitizer::class, 'sanitize_checkbox' ),
				),
				'smtp_username'       => array(
					'default'  => '',
					'sanitize' => 'sanitize_text_field',
				),
				'smtp_password'       => array(
					'default'   => '',
					'sanitize'  => array( Sanitizer::class, 'sanitize_secret' ),
					'transform' => array( Sanitizer::class, 'secret_transformer' ),
				),
				'smtp_from_name'      => array(
					'default'  => '',
					'sanitize' => 'sanitize_text_field',
				),
				'smtp_from_email'     => array(
					'default'  => '',
					'sanitize' => 'sanitize_email',
				),
			)
		) );

		$queue->register( 'send-email', [ $this, 'send' ] );
	}

	/**
	 * Send email
	 *
	 * @param $message
	 *
	 * @return bool|\WP_Error
	 */
	public function send( $message ) {
		if ( is_array( $message ) ) {
			$message = Message::fromArray( $message );
		}

		if ( ! $message instanceof Message ) {
			return new \WP_Error( 'invalid_message', __( 'Invalid message', 'plover-form' ) );
		}

		return $this->mailer()->send( $message );
	}

	/**
	 * @param $driver
	 *
	 * @return MailerInterface
	 */
	protected function mailer() {
		if ( defined( 'PLOVER_FORM_TEST_EMAIL_DRIVER' ) && PLOVER_FORM_TEST_EMAIL_DRIVER ) {
			return new LogMailer();
		}

		$driver = $this->settings->get( self::NAME . '_integration', 'mailer' );

		if ( 'smtp' === $driver ) {
			$host           = $this->settings->get( self::NAME . '_integration', 'smtp_host' );
			$encryption     = $this->settings->get( self::NAME . '_integration', 'smtp_encryption' );
			$port           = $this->settings->get( self::NAME . '_integration', 'smtp_port' );
			$authentication = $this->settings->get( self::NAME . '_integration', 'smtp_authentication' );
			$username       = $this->settings->get( self::NAME . '_integration', 'smtp_username' );
			$password       = $this->settings->get( self::NAME . '_integration', 'smtp_password' );

			return new SMTPMailer( array(
				'host'           => $host,
				'encryption'     => $encryption,
				'port'           => $port,
				'authentication' => $authentication,
				'username'       => $username,
				'password'       => $password,
			) );
		}

		return new WPMailMailer();
	}
}
