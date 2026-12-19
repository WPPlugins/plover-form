<?php

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Default config for settings service.
 */
return array(
	// Global option prefix to avoid conflicts
	'prefix' => 'plover_form_',

	/**
	 * REST API configs
	 */
	'api' => array(
		// Enable the REST API for managing settings
		'enabled' 	=> true,
		// API namespace
		'namespace' => 'plover-form/v1',
	),
);
