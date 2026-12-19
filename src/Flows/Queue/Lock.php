<?php

namespace Plover\Form\Flows\Queue;

/**
 * A cross-process mutex based on the UNIQUE(option_name) entry in the options table.
 *
 * @since 1.0.0
 */
class Lock {

	/**
	 * A successful lock return is `true`. It is automatically considered expired after $ttl seconds.
	 *
	 * @param string $key
	 * @param int $ttl
	 *
	 * @return bool
	 */
	public static function acquire( string $key, int $ttl = 300 ): bool {
		global $wpdb;
		$now = time();

		$prev = $wpdb->suppress_errors( true );

		try {
			// Attempt to preempt (UNIQUE conflicts will fail silently)
			$inserted = $wpdb->query( $wpdb->prepare(
				"INSERT IGNORE INTO `{$wpdb->options}` (option_name, option_value, autoload)
             VALUES (%s, %s, 'no')",
				$key, (string) $now
			) );
			if ( $inserted === 1 ) {
				$wpdb->suppress_errors( $prev );

				return true;
			}

			// Lock Already Exists → Check if it has expired
			$cur = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT option_value FROM `{$wpdb->options}` WHERE option_name = %s",
				$key
			) );

			$stolen = false;
			if ( $cur > 0 && ( $now - $cur ) > $ttl ) {
				// Delete after finding an exact match with the old value, then try again.
				$wpdb->query( $wpdb->prepare(
					"DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND option_value = %s",
					$key, (string) $cur
				) );
				$inserted = $wpdb->query( $wpdb->prepare(
					"INSERT IGNORE INTO `{$wpdb->options}` (option_name, option_value, autoload)
                 VALUES (%s, %s, 'no')",
					$key, (string) $now
				) );
				$stolen   = ( $inserted === 1 );
			}

			$wpdb->suppress_errors( $prev );

			return $stolen;
		} finally {
			$wpdb->suppress_errors( $prev );
		}
	}

	/**
	 * @param string $key
	 *
	 * @return void
	 */
	public static function release( string $key ): void {
		global $wpdb;
		$wpdb->delete( $wpdb->options, [ 'option_name' => $key ] );
		wp_cache_delete( $key, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}
}
