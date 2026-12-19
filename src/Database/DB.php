<?php

namespace Plover\Form\Database;

/**
 * Databse utils
 *
 * @since 1.0.0
 */
class DB {

	/**
	 * Execute a callback within a transaction
	 *
	 * @param $callback
	 *
	 * @return mixed
	 * @throws \Throwable
	 */
	public static function transaction( $callback ) {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		try {
			$result = $callback();
			$wpdb->query( 'COMMIT' );

			return $result;
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			throw $e;
		}
	}

	/**
	 * Generate table names with prefixes
	 *
	 * @param string $name
	 * @param null|int $blog_id
	 *
	 * @return string
	 */
	public static function table( $name, $blog_id = null ) {
		global $wpdb;

		if ( is_null( $blog_id ) ) {
			return $wpdb->prefix . $name;
		}

		return $wpdb->get_blog_prefix( $blog_id ) . $name;
	}
}