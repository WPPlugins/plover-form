<?php

namespace Plover\Form\Integrations\Mailers;

/**
 * Mail value object.
 *
 * All address fields are sanitized at write time to prevent header injection.
 *
 * @since 1.0.0
 */
class Message implements \JsonSerializable {

	/** @var array<int, array{email: string, name: string}> */
	protected $to = array();

	/** @var array<int, array{email: string, name: string}> */
	protected $cc = array();

	/** @var array<int, array{email: string, name: string}> */
	protected $bcc = array();

	/** @var array{email: string, name: string} */
	protected $reply_to = array();

	/** @var string|null Null means "not set", allowing the driver to fall back to default config */
	protected $from_email = null;

	/** @var string */
	protected $from_name = '';

	/** @var string */
	protected $subject = '';

	/** @var string */
	protected $body = '';

	/** @var bool */
	protected $is_html = true;

	/** @var string[] */
	protected $attachments = array();

	/** @var array<string, string> */
	protected $headers = array();

	/**
	 * Create a new message instance.
	 *
	 * @return static
	 */
	public static function create() {
		return new static();
	}

	/* ---------- Recipients ---------- */

	/**
	 * Add one or more "To" recipients.
	 *
	 * Accepted forms:
	 *   ->to( 'a@b.com', 'Alice' )
	 *   ->to( array( 'a@b.com', 'c@d.com' ) )
	 *   ->to( array( 'a@b.com' => 'Alice', 'c@d.com' => 'Bob' ) )
	 *
	 * @param string|array $address
	 * @param string $name
	 *
	 * @return $this
	 */
	public function to( $address, $name = '' ) {
		$this->to = array_merge( $this->to, $this->normalizeAddresses( $address, $name ) );

		return $this;
	}

	/**
	 * Add CC recipient(s).
	 *
	 * @param string|array $address
	 * @param string $name
	 *
	 * @return $this
	 */
	public function cc( $address, $name = '' ) {
		$this->cc = array_merge( $this->cc, $this->normalizeAddresses( $address, $name ) );

		return $this;
	}

	/**
	 * Add BCC recipient(s).
	 *
	 * @param string|array $address
	 * @param string $name
	 *
	 * @return $this
	 */
	public function bcc( $address, $name = '' ) {
		$this->bcc = array_merge( $this->bcc, $this->normalizeAddresses( $address, $name ) );

		return $this;
	}

	/**
	 * Add Reply-To address
	 *
	 * @param string|array $address
	 * @param string $name
	 *
	 * @return $this
	 */
	public function replyTo( $address, $name = '' ) {
		if ( is_array( $address ) ) {
			$address = $address[0] ?? '';
		}

		$this->reply_to = array(
			'email' => $this->sanitizeEmail( $address ),
			'name'  => sanitize_text_field( $name ),
		);

		return $this;
	}

	/* ---------- Sender ---------- */

	/**
	 * Set the sender email and name.
	 * If not called, the mail driver will fall back to the global configuration.
	 *
	 * @param string $email Sender email address.
	 * @param string $name Sender display name.
	 *
	 * @return $this
	 */
	public function from( $email, $name = '' ) {
		$email = $this->sanitizeEmail( $email );
		$name  = sanitize_text_field( $name );
		if ( '' !== $email ) {
			$this->from_email = $email;
		}

		if ( '' !== $name ) {
			$this->from_name = $name;
		}

		return $this;
	}


	/**
	 * Set the sender name without change from_email.
	 *
	 * @param string $name Sender display name.
	 *
	 * @return $this
	 */
	public function fromName( $name = '' ) {
		$this->from_name = sanitize_text_field( $name );

		return $this;
	}

	/* ---------- Content ---------- */

	/**
	 * Set the email subject.
	 *
	 * @param string $subject Subject line.
	 *
	 * @return $this
	 */
	public function subject( $subject ) {
		$this->subject = sanitize_text_field( $subject );

		return $this;
	}

	/**
	 * Set the email body content and optionally specify if it is HTML.
	 *
	 * @param string $body HTML or plain text body.
	 * @param bool|null $is_html Whether the body is HTML (optional).
	 *
	 * @return $this
	 */
	public function body( $body, $is_html = null ) {
		$this->body = (string) $body;
		if ( null !== $is_html ) {
			$this->is_html = (bool) $is_html;
		}

		return $this;
	}

	/**
	 * Mark the email body as HTML.
	 *
	 * @param bool $flag
	 *
	 * @return $this
	 */
	public function html( $flag = true ) {
		$this->is_html = (bool) $flag;

		return $this;
	}

	/**
	 * Mark the email body as plain text.
	 *
	 * @return $this
	 */
	public function text() {
		return $this->html( false );
	}

	/* ---------- Attachments / custom headers ---------- */

	/**
	 * Attach one or more files.
	 *
	 * Accepted forms:
	 *   ->attachment( '/path/to/file.pdf' )
	 *   ->attachment( array( '/a.pdf', '/b.pdf' ) )
	 *
	 * @param string|string[] $path
	 *
	 * @return $this
	 */
	public function attachment( $path ) {
		if ( is_array( $path ) ) {
			foreach ( $path as $item ) {
				if ( is_string( $item ) && '' !== trim( $item ) ) {
					$this->attachments[] = trim( $item );
				}
			}

			return $this;
		}
		if ( is_string( $path ) && '' !== $path ) {
			$this->attachments[] = $path;
		}

		return $this;
	}

	/**
	 * Alias for {@see self::attachment()}.
	 *
	 * @param string|string[] $path
	 *
	 * @return $this
	 */
	public function attach( $path ) {
		return $this->attachment( $path );
	}

	/**
	 * Add a custom email header.
	 *
	 *  Accepted forms:
	 *    ->header( 'X-Foo', 'bar' )
	 *    ->header( array( 'X-Foo' => 'bar', 'X-Baz' => 'qux' ) )
	 *
	 * @param string $name Header name.
	 * @param string $value Header value.
	 *
	 * @return $this
	 */
	public function header( $name, $value ) {
		if ( is_array( $name ) ) {
			foreach ( $name as $key => $val ) {
				$this->header( $key, $val );
			}

			return $this;
		}

		$name = sanitize_text_field( $name );
		if ( '' !== $name ) {
			$this->headers[ $name ] = sanitize_text_field( $value );
		}

		return $this;
	}

	/* ---------- Getters ---------- */

	/** @return array<int, array{email:string, name:string}> */
	public function getTo() {
		return $this->to;
	}

	/** @return array<int, array{email:string, name:string}> */
	public function getCc() {
		return $this->cc;
	}

	/** @return array<int, array{email:string, name:string}> */
	public function getBcc() {
		return $this->bcc;
	}

	/** @return array<int, array{email:string, name:string}> */
	public function getReplyTo() {
		return $this->reply_to;
	}

	/** @return string[] */
	public function getToEmails() {
		return wp_list_pluck( $this->to, 'email' );
	}

	/** @return string[] */
	public function getCcEmails() {
		return wp_list_pluck( $this->cc, 'email' );
	}

	/** @return string[] */
	public function getBccEmails() {
		return wp_list_pluck( $this->bcc, 'email' );
	}

	/** @return string */
	public function getReplyToEmail() {
		return $this->reply_to['email'] ?? '';
	}

	/** @return string */
	public function getReplyToName() {
		return $this->reply_to['name'] ?? '';
	}

	/**
	 * All recipient emails (To + Cc + Bcc).
	 *
	 * @return string[]
	 */
	public function getRecipients() {
		return array_merge(
			$this->getToEmails(),
			$this->getCcEmails(),
			$this->getBccEmails()
		);
	}

	/** @return string|null */
	public function getFromEmail() {
		return $this->from_email;
	}

	/** @return string */
	public function getFromName() {
		return $this->from_name;
	}

	/** @return bool */
	public function hasFrom() {
		return null !== $this->from_email;
	}

	/**
	 * Sender as a structured address, or an empty array when not explicitly set.
	 *
	 * @return array{email:string, name:string}|array
	 */
	public function getFrom() {
		if ( ! $this->hasFrom() ) {
			return array();
		}

		return array(
			'email' => $this->from_email,
			'name'  => $this->from_name,
		);
	}

	/** @return string */
	public function getSubject() {
		return $this->subject;
	}

	/** @return string */
	public function getBody( $send = true ) {
		if ( $send && ! plover_form_fs()->can_use_premium_code() ) {
			return $this->getBodyWithPoweredBy();
		}

		return $this->body;
	}

	protected function getBodyWithPoweredBy() {
		$url = 'https://wordpress.org/plugins/plover-form/';

		if ( $this->isHtml() ) {
			$footer = sprintf(
				'<p style="margin-top:24px;padding-top:12px;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280;">%s <a href="%s" target="_blank" rel="noopener noreferrer" style="color:#169763;text-decoration:underline;">%s</a></p>',
				esc_html__( 'Powered by', 'plover-form' ),
				esc_url( $url ),
				esc_html__( 'Plover Form', 'plover-form' )
			);

			return $this->body . $footer;
		}

		$footer = "\n\n--\n" . sprintf(
			/* translators: %s: website URL */
				__( 'Powered by Plover Form (%s)', 'plover-form' ),
				$url
			);

		return $this->body . $footer;
	}

	/** @return bool */
	public function isHtml() {
		return $this->is_html;
	}

	/** @return string[] */
	public function getAttachments() {
		return $this->attachments;
	}

	/** @return array<string, string> */
	public function getHeaders() {
		return $this->headers;
	}

	/** @return bool */
	public function hasTo() {
		return ! empty( $this->to );
	}

	/** @return bool */
	public function hasCc() {
		return ! empty( $this->cc );
	}

	/** @return bool */
	public function hasBcc() {
		return ! empty( $this->bcc );
	}

	/** @return bool */
	public function hasAttachments() {
		return ! empty( $this->attachments );
	}

	/** @return bool */
	public function hasHeaders() {
		return ! empty( $this->headers );
	}

	/**
	 * Whether the message has at least one recipient (To / Cc / Bcc).
	 *
	 * @return bool
	 */
	public function hasRecipients() {
		return $this->hasTo() || $this->hasCc() || $this->hasBcc();
	}

	/**
	 * Check if the message has the minimum required fields to be sent.
	 *
	 * @return bool
	 */
	public function isValid() {
		return $this->hasTo() && '' !== trim( $this->subject );
	}

	/* ---------- Internal helpers ---------- */

	/**
	 * Normalize a single address, a flat list, or an associative "email => name" map.
	 *
	 * @param string|array $address
	 * @param string $name
	 *
	 * @return array<int, array{email:string, name:string}>
	 */
	protected function normalizeAddresses( $address, $name = '' ) {
		$result = array();

		if ( is_string( $address ) ) {
			$email = $this->sanitizeEmail( $address );
			if ( '' !== $email ) {
				$result[] = array( 'email' => $email, 'name' => sanitize_text_field( $name ) );
			}

			return $result;
		}

		if ( is_array( $address ) ) {
			foreach ( $address as $key => $value ) {
				if ( is_int( $key ) ) {
					$email = $this->sanitizeEmail( $value );
					if ( '' !== $email ) {
						$result[] = array( 'email' => $email, 'name' => '' );
					}
				} else {
					$email = $this->sanitizeEmail( $key );
					if ( '' !== $email ) {
						$result[] = array( 'email' => $email, 'name' => sanitize_text_field( $value ) );
					}
				}
			}
		}

		return $result;
	}

	/**
	 * Sanitize and validate an email address.
	 *
	 * @param mixed $email
	 *
	 * @return string
	 */
	protected function sanitizeEmail( $email ) {
		if ( ! is_string( $email ) ) {
			return '';
		}
		$email = str_replace( array( "\r", "\n", "\0", '%0a', '%0d' ), '', $email );
		$email = sanitize_email( $email );

		if ( '' === $email || ! is_email( $email ) ) {
			return '';
		}

		return $email;
	}

	/* ---------- Serialization ---------- */

	/**
	 * Export the message state as a plain, JSON-friendly array.
	 *
	 * Safe to pass as an argument to as_schedule_single_action().
	 *
	 * @return array<string, mixed>
	 */
	public function toArray() {
		return array(
			'to'          => $this->to,
			'cc'          => $this->cc,
			'bcc'         => $this->bcc,
			'reply_to'    => $this->reply_to,
			'from_email'  => $this->from_email,
			'from_name'   => $this->from_name,
			'subject'     => $this->subject,
			'body'        => $this->body,
			'is_html'     => $this->is_html,
			'attachments' => $this->attachments,
			'headers'     => $this->headers,
		);
	}

	/**
	 * Rebuild a message instance from an array produced by {@see self::to_array()}.
	 *
	 * Assumes the input came from trusted storage (Action Scheduler args).
	 *
	 * @param array<string, mixed> $data
	 *
	 * @return static
	 */
	public static function fromArray( array $data ) {
		$message = new static();

		$message->to         = isset( $data['to'] ) && is_array( $data['to'] ) ? $data['to'] : array();
		$message->cc         = isset( $data['cc'] ) && is_array( $data['cc'] ) ? $data['cc'] : array();
		$message->bcc        = isset( $data['bcc'] ) && is_array( $data['bcc'] ) ? $data['bcc'] : array();
		$message->reply_to   = isset( $data['reply_to'] ) && is_array( $data['reply_to'] ) ? $data['reply_to'] : array();
		$message->from_email = $data['from_email'] ?? null;
		$message->from_name  = (string) ( $data['from_name'] ?? '' );
		$message->subject    = (string) ( $data['subject'] ?? '' );
		$message->body       = (string) ( $data['body'] ?? '' );
		$message->is_html    = isset( $data['is_html'] ) ? (bool) $data['is_html'] : true;
		$message->headers    = isset( $data['headers'] ) && is_array( $data['headers'] ) ? $data['headers'] : array();
		$message->attachment(
			isset( $data['attachments'] ) && is_array( $data['attachments'] ) ? $data['attachments'] : array()
		);

		return $message;
	}

	/**
	 * @return array
	 */
	public function jsonSerialize(): array {
		return $this->toArray();
	}
}