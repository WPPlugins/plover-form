<?php

namespace Plover\Form\Utils;

/**
 * Helper class for encryption.
 *
 * @since 1.0.0
 */
class Crypto {
	/**
	 * Fixed prefix prepended to encrypted payloads.
	 *
	 * @var string
	 */
	const PREFIX = 'pf_enc:';

	/**
	 * Check whether a value has the encryption prefix.
	 *
	 * @param mixed $value Value to check.
	 *
	 * @return bool
	 */
	public static function is_encrypted( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return false;
		}

		$prefix = self::get_prefix();

		if ( '' === $prefix ) {
			return false;
		}

		// Ensure there is a non-empty payload after the prefix.
		return 0 === strpos( $value, $prefix ) && strlen( $value ) > strlen( $prefix );
	}

	/**
	 * Get the encryption prefix.
	 *
	 * @return string
	 */
	protected static function get_prefix() {
		$prefix = apply_filters( 'plover-form/crypto_prefix', self::PREFIX );

		return is_string( $prefix ) ? $prefix : self::PREFIX;
	}

	/**
	 * Get a secret key for encrypt/decrypt.
	 *
	 * @return string|bool
	 * @since 1.0.0
	 */
	public static function get_secret_key() {

		// Constant has highest priority.
		if ( defined( 'PLOVER_FORM_CRYPTO_KEY' ) ) {
			return PLOVER_FORM_CRYPTO_KEY;
		}

		// Allow custom key via filter. The filter must return a binary string
		// of exactly SODIUM_CRYPTO_SECRETBOX_KEYBYTES (32 bytes).
		$secret_key = apply_filters( 'plover-form/crypto_secret_key', false );

		if ( false !== $secret_key && is_string( $secret_key ) && strlen( $secret_key ) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES ) {
			return $secret_key;
		}

		// Derive a deterministic key from WordPress salts.
		$salt = \wp_salt( 'auth' );

		if ( empty( $salt ) ) {
			return false;
		}

		// Generate a 32-byte binary key using SHA-256.
		return hash( 'sha256', $salt, true );
	}

	/**
	 * Encrypt a message.
	 *
	 * @param string $message Message to encrypt.
	 * @param string $key Encryption key.
	 *
	 * @return string
	 * @throws \Exception The exception object.
	 * @since 1.0.0
	 */
	public static function encrypt( $message, $key = '' ) {

		if ( apply_filters( 'plover-form/disable_crypto', false ) ) {
			return $message;
		}

		if ( ! is_string( $message ) || '' === $message ) {
			return $message;
		}

		// Avoid double-encrypting values that already carry the prefix.
		if ( self::is_encrypted( $message ) ) {
			return $message;
		}

		if ( empty( $key ) ) {
			$key = self::get_secret_key();
		}

		if ( empty( $key ) ) {
			return $message;
		}

		// Create a nonce for this operation. It will be stored and recovered in the message itself.
		// phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.random_bytesFound, PHPCompatibility.Constants.NewConstants.sodium_crypto_secretbox_noncebytesFound
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		// Encrypt message, combine with nonce, encode in base64, and prepend prefix.
		$cipher = self::get_prefix() . base64_encode( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				$nonce .
				sodium_crypto_secretbox( // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.sodium_crypto_secretboxFound
					$message,
					$nonce,
					$key
				)
			);

		try {
			sodium_memzero( $message ); // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.sodium_memzeroFound
			if ( ! defined( 'PLOVER_FORM_CRYPTO_KEY' ) || $key !== PLOVER_FORM_CRYPTO_KEY ) {
				sodium_memzero( $key ); // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.sodium_memzeroFound
			}
		} catch ( \Throwable $e ) {
			return $cipher;
		}

		return $cipher;
	}

	/**
	 * Decrypt a message.
	 * Returns original value on failure or when not encrypted, and the decrypted message on success.
	 *
	 * @param string $encrypted Encrypted message.
	 * @param string $key Encryption key.
	 *
	 * @return string
	 * @throws \Exception The exception object.
	 * @since 1.0.0
	 */
	public static function decrypt( $encrypted, $key = '' ) { // phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh

		if ( apply_filters( 'plover-form/disable_crypto', false ) ) {
			return $encrypted;
		}

		if ( ! self::is_encrypted( $encrypted ) ) {
			return $encrypted;
		}

		$prefix  = self::get_prefix();
		$payload = substr( $encrypted, strlen( $prefix ) );

		// Unpack base64 message in strict mode.
		$decoded = base64_decode( $payload, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

		if ( false === $decoded ) {
			return $encrypted;
		}

		// phpcs:ignore PHPCompatibility.Constants.NewConstants.sodium_crypto_secretbox_noncebytesFound, PHPCompatibility.Constants.NewConstants.sodium_crypto_secretbox_macbytesFound
		if ( strlen( $decoded ) < ( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) ) {
			return $encrypted;
		}

		// Pull nonce and ciphertext out of unpacked message.
		$nonce      = substr( $decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$ciphertext = substr( $decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		$key = empty( $key ) ? self::get_secret_key() : $key;

		if ( empty( $key ) ) {
			return $encrypted;
		}

		// Decrypt it.
		$message = sodium_crypto_secretbox_open( // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.sodium_crypto_secretbox_openFound
			$ciphertext,
			$nonce,
			$key
		);

		// Check for decryption failures.
		if ( false === $message ) {
			return $encrypted;
		}

		try {
			sodium_memzero( $ciphertext ); // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.sodium_memzeroFound
			if ( ! defined( 'PLOVER_FORM_CRYPTO_KEY' ) || $key !== PLOVER_FORM_CRYPTO_KEY ) {
				sodium_memzero( $key ); // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.sodium_memzeroFound
			}
		} catch ( \Throwable $e ) {
			return $message;
		}

		return $message;
	}
}
