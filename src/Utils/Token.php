<?php

namespace Plover\Form\Utils;

/**
 * @since 1.0.0
 */
class Token {

	private const PREFIX = 'plover_form_token_';
	private const TOKEN_BYTES = 32;
	private const MIN_TTL = 60;
	private const MAX_TTL = 7 * DAY_IN_SECONDS;

	/**
	 * Generate a token with data
	 *
	 * @param array $data
	 * @param int $ttl
	 *
	 * @return string
	 */
	public static function generate( array $data, int $ttl ): string {
		$ttl   = max( self::MIN_TTL, min( $ttl, self::MAX_TTL ) );
		$token = bin2hex( random_bytes( self::TOKEN_BYTES ) );

		$payload = array(
			'_meta' => array(
				'created_at' => time(),
				'expires_at' => time() + $ttl,
			),
			'data'  => $data,
		);

		// The transient ttl must be longer than that of the token
		// to get the “Token expired” status
		set_transient( self::PREFIX . self::hash( $token ), $payload, $ttl + 2 * DAY_IN_SECONDS );

		return $token;
	}

	/**
	 * Get data from token
	 *
	 * @param string $token
	 *
	 * @return array|\WP_Error
	 */
	public static function get( string $token ) {
		$payload = self::fetch( $token );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		if ( $payload['_meta']['expires_at'] <= time() ) {
			self::delete( $token );

			return new \WP_Error( 'token_expired', __( 'Token expired.', 'plover-form' ), $payload['data'] );
		}

		return $payload['data'];
	}

	/**
	 * Get data and delete the token
	 *
	 * @param string $token
	 *
	 * @return array|\WP_Error
	 */
	public static function consume( string $token ) {
		$payload = self::get( $token );
		if ( ! is_wp_error( $payload ) ) {
			self::delete( $token );
		}

		return $payload;
	}

	/**
	 * Delete token
	 *
	 * @param string $token
	 *
	 * @return void
	 */
	public static function delete( string $token ): void {
		delete_transient( self::PREFIX . self::hash( $token ) );
	}

	/**
	 * @param string $token
	 *
	 * @return array|\WP_Error
	 */
	private static function fetch( string $token ) {
		if ( ! preg_match( '/^[a-f0-9]{' . ( self::TOKEN_BYTES * 2 ) . '}$/', $token ) ) {
			return new \WP_Error( 'invalid_token', __( 'Invalid token.', 'plover-form' ) );
		}
		$payload = get_transient( self::PREFIX . self::hash( $token ) );
		if ( ! is_array( $payload ) || ! isset( $payload['_meta']['expires_at'] ) ) {
			return new \WP_Error( 'invalid_token', __( 'Invalid token.', 'plover-form' ) );
		}

		return $payload;
	}

	/**
	 * @param string $token
	 *
	 * @return string
	 */
	private static function hash( string $token ): string {
		return hash( 'sha256', $token );
	}
}