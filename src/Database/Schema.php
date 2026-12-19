<?php

namespace Plover\Form\Database;

/**
 * Create database tables and run migrations
 *
 * @since 1.0.0
 */
class Schema {

	/**
	 * Option name for database version
	 */
	private const DB_VERSION_OPTION = 'plover_form_db_version';

	/**
	 * Create or update the plugin database table
	 *
	 * @return void
	 */
	public static function install() {

		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();

		$table_runs  = DB::table( 'pf_flow_runs' );
		$table_logs  = DB::table( 'pf_flow_logs' );
		$table_tasks = DB::table( 'pf_tasks' );

		$sql_runs = "CREATE TABLE $table_runs (
	        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	        flow_id bigint(20) unsigned NOT NULL,
	        record_id bigint(20) unsigned NULL,
	        status varchar(30) NOT NULL DEFAULT 'pending',
	        flow_snapshot longtext NOT NULL,
	        record_snapshot longtext DEFAULT NULL,
	        context_data longtext DEFAULT NULL,
	        error_code varchar(100) NULL,
	        error_message text NULL,
	        retry_count int unsigned NOT NULL DEFAULT 0,
	        max_retries int unsigned NOT NULL DEFAULT 0,
	        retry_at datetime DEFAULT NULL,
	        created_at datetime DEFAULT CURRENT_TIMESTAMP,
    		updated_at datetime DEFAULT CURRENT_TIMESTAMP,
	        PRIMARY KEY  (id),
	        KEY idx_flow_status (flow_id, status),
		    KEY idx_record_id (record_id),
	        KEY idx_status_created (status, created_at)
	    ) $charset_collate;";

		$sql_logs = "CREATE TABLE $table_logs (
	        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	        run_id bigint(20) unsigned NOT NULL,
	        node_id varchar(191) NULL,
	        level varchar(20) NOT NULL DEFAULT 'info',
	        message text NOT NULL,
	        context longtext NULL,
	        created_at datetime DEFAULT CURRENT_TIMESTAMP,
	        PRIMARY KEY  (id),
	        KEY idx_run_id (run_id),
	        KEY idx_level (level),
	        KEY idx_created_at (created_at)
	    ) $charset_collate;";

		$sql_tasks = "CREATE TABLE $table_tasks (
    		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    		queue varchar(64) NOT NULL,
    		run_id bigint(20) unsigned DEFAULT NULL,
    		node_id varchar(191) DEFAULT NULL,
    		payload longtext NOT NULL,
    		status varchar(16) NOT NULL,
    		attempts int(11) unsigned NOT NULL DEFAULT 0,
    		priority tinyint(3) unsigned NOT NULL DEFAULT 10,
         	last_error text DEFAULT NULL,
         	next_attempt_at datetime DEFAULT CURRENT_TIMESTAMP,
	        created_at datetime DEFAULT CURRENT_TIMESTAMP,
    		updated_at datetime DEFAULT CURRENT_TIMESTAMP,
    		PRIMARY KEY  (id),
            KEY idx_pick (queue, status, next_attempt_at, priority),
            KEY idx_stuck (status, updated_at),
            KEY idx_run_status (run_id, status, next_attempt_at),
   			KEY idx_node (node_id)
	    ) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( $sql_runs );
		dbDelta( $sql_logs );
		dbDelta( $sql_tasks );

		// Save or update the database version
		update_option( self::DB_VERSION_OPTION, PLOVER_FORM_DB_VERSION );

	}

	/**
	 * Run database migration
	 *
	 * @param string $from_version
	 *
	 * @return void
	 */
	private static function migrate( $from_version ) {
		$migrations = array(
			// version => migration_file_name
			// '1.0.0' => 'pf_migration_1_0_0',
		);

		foreach ( $migrations as $version => $callback ) {
			if ( version_compare( $from_version, $version, '<' ) ) {
				require_once PLOVER_FORM_PLUGIN_PATH . 'migrations/' . $callback . '.php';

				call_user_func( $callback );
				update_option( 'plover_form_db_version', $version );
			}
		}
	}

	/**
	 * Check the database version and automatically run migration scripts
	 *
	 * @return void
	 */
	public static function update() {
		$installed_version = get_option( self::DB_VERSION_OPTION, '0.0.0' );

		// If the installed version is older than the latest version
		if ( version_compare( $installed_version, PLOVER_FORM_DB_VERSION, '<' ) ) {

			// Run the migration scrip
			self::migrate( $installed_version );

			// Recall dbDelta to ensure that the table structure matches the current code exactly.
			self::install();
		}
	}
}