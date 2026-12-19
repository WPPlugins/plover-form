<?php

/**
 * Default config for assets service.
 */
return array(
	// Script files smaller than this size will be inline
	'inline_size' => 500,
	// Add this prefix to all assets releated hooks
	'hook_prefix' => 'plover_nest_assets_',
	// Add this prefix to all assets handle
	'handle_prefix' => 'plover-nest-assets-',
	// Localizes a script on frontend, see wp_localize_script 
	'frontend' => [
		'handle' => 'frontend-data', // Set to null to explicitly disable frontend data
		'object_name' => 'PloverNestAssetsSettings',
		'default' => [],
	],
	// Localizes a script on dashboard screen, see wp_localize_script
	'dashboard' => [
		'handle' => 'dashboard-data', // Set to null to explicitly disable dashboard data
		'object_name' => 'PloverNestAssetsDashboard',
		'default' => [],
	],
	// Localizes a script on editor screen, see wp_localize_script
	'editor' => [
		'handle' => 'editor-data', // Set to null to explicitly disable editor data
		'object_name' => 'PloverNestAssetsEditor',
		'default' => [],
	],
);