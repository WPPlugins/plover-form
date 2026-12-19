<?php

/**
 * Default config for settings service.
 */
return array(
	// Global option prefix to avoid conflicts
	'prefix' => '',

	/**
	 * REST API configs
	 */
	'api' => array(
		// Enable the REST API for managing settings
		'enabled' 	=> false,
		// API namespace
		'namespace' => '',
	),
);
