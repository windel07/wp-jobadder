<?php
/**
 * Symmetric encryption for stored secrets.
 *
 * @package WPJobAdder
 */

namespace WPJobAdder\Support;

/**
 * Encrypts values with a key derived from the site's auth salt.
 */
class Crypto {

	private const CIPHER = 'aes-256-cbc';
	private const PREFIX = 'v1:';

	/**
	 * Encrypt a string. Returns an empty string for empty input.
	 *
	 * @param string $value Plain text.
	 */
	public function encrypt( string $value ): string {
		if ( '' === $value ) {
			return '';
		}

		$key    = $this->key();
		$iv     = random_bytes( openssl_cipher_iv_length( self::CIPHER ) );
		$cipher = openssl_encrypt( $value, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv );
		$mac    = hash_hmac( 'sha256', $iv . $cipher, $key, true );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary-safe storage of ciphertext.
		return self::PREFIX . base64_encode( $iv . $mac . $cipher );
	}

	/**
	 * Decrypt a value produced by encrypt(). Returns an empty string when it can't be read.
	 *
	 * @param string $value Encrypted value.
	 */
	public function decrypt( string $value ): string {
		if ( 0 !== strpos( $value, self::PREFIX ) ) {
			return '';
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary-safe storage of ciphertext.
		$raw     = base64_decode( substr( $value, strlen( self::PREFIX ) ), true );
		$iv_size = openssl_cipher_iv_length( self::CIPHER );

		if ( false === $raw || strlen( $raw ) <= $iv_size + 32 ) {
			return '';
		}

		$key    = $this->key();
		$iv     = substr( $raw, 0, $iv_size );
		$mac    = substr( $raw, $iv_size, 32 );
		$cipher = substr( $raw, $iv_size + 32 );

		if ( ! hash_equals( hash_hmac( 'sha256', $iv . $cipher, $key, true ), $mac ) ) {
			return '';
		}

		$plain = openssl_decrypt( $cipher, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv );

		return false === $plain ? '' : $plain;
	}

	/**
	 * Derive the encryption key.
	 */
	private function key(): string {
		return hash( 'sha256', wp_salt( 'auth' ) . 'wp-jobadder', true );
	}
}
