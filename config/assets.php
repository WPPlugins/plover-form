<?php

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// Add this prefix to all assets releated hooks
	'hook_prefix'   => 'plover_form_',
	// Add this prefix to all assets handle
	'handle_prefix' => 'plover-form-',
	// Localizes a script on frontend, see wp_localize_script 
	'frontend'      => array(
		'handle'      => null, // 'frontend-data',
		'object_name' => 'PloverFormSettings',
	),
	// Localizes a script on dashboard screen, see wp_localize_script
	'dashboard'     => array(
		'handle'      => 'dashboard-data', // 'dashboard-data',
		'object_name' => 'PloverFormDashboard',
		'default'     => array(
			'adminUrl'  => admin_url(),
			'assetUrl'  => plover_form_asset_url(),
			'upsellUrl' => plover_form_upsell_url(),
			'plan'      => plover_form_fs()->can_use_premium_code() ? 'premium' : 'free',
		),
	),
	// Localizes a script on editor screen, see wp_localize_script
	'editor'        => array(
		'handle'      => null, // 'editor-data',
		'object_name' => 'PloverFormEditor',
		'default'     => array(
			'adminUrl'  => admin_url(),
			'assetUrl'  => plover_form_asset_url(),
			'flowsUrl'  => admin_url( 'admin.php?page=plover-form-flows' ),
			'formUrl'   => admin_url( 'admin.php?page=plover-form' ),
			'upsellUrl' => plover_form_upsell_url(),
			'plan'      => plover_form_fs()->can_use_premium_code() ? 'premium' : 'free',
		),
	),
);
