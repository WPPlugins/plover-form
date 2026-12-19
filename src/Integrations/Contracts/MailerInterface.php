<?php

namespace Plover\Form\Integrations\Contracts;

use Plover\Form\Integrations\Mailers\Message;

interface MailerInterface {
	/**
	 * @param Message $message
	 *
	 * @return bool|\WP_Error
	 */
	public function send( Message $message );
}