<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Secret handling for CRM credentials.
 *
 * - wp-config.php constants take precedence over database options.
 * - Database values are encrypted at rest with AES-256-GCM (AES-256-CBC fallback)
 *   using a key derived from the WordPress AUTH_KEY and SECURE_AUTH_KEY salts.
 * - Stored values carry the "parambay_enc_v1:" prefix. Legacy plaintext values are
 *   still readable and are re-encrypted the next time settings are saved.
 */
class ParamBay_Secrets {
	public const PREFIX = 'parambay_enc_v1:';

	/** Settings keys that hold secrets. */
	public const SECRET_KEYS = array( 'api_token', 'sf_client_secret', 'sf_refresh_token', 'webhook_secret' );

	/** wp-config.php constants, in precedence order, for each secret key. */
	public const CONSTANTS = array(
		'api_token'        => array( 'PARAMBAY_HUBSPOT_ACCESS_TOKEN', 'PARAMBAY_SALESFORCE_ACCESS_TOKEN', 'PARAMBAY_API_TOKEN' ),
		'sf_client_secret' => array( 'PARAMBAY_SALESFORCE_CLIENT_SECRET' ),
		'sf_refresh_token' => array( 'PARAMBAY_SALESFORCE_REFRESH_TOKEN' ),
		'sf_access_token'  => array( 'PARAMBAY_SALESFORCE_ACCESS_TOKEN' ),
		'webhook_secret'   => array( 'PARAMBAY_WEBHOOK_SECRET' ),
	);

	public static function is_secret_key( string $key ): bool {
		return in_array( $key, self::SECRET_KEYS, true );
	}

	/** Name of the wp-config.php constant currently defining this secret, or ''. */
	public static function constant_name( string $key ): string {
		foreach ( self::CONSTANTS[ $key ] ?? array() as $name ) {
			if ( defined( $name ) && '' !== trim( (string) constant( $name ) ) ) {
				return $name;
			}
		}
		return '';
	}

	public static function constant_value( string $key ): string {
		$name = self::constant_name( $key );
		return '' === $name ? '' : trim( (string) constant( $name ) );
	}

	private static function key(): string {
		$auth   = defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : '';
		$secure = defined( 'SECURE_AUTH_KEY' ) ? (string) SECURE_AUTH_KEY : '';
		if ( '' === $auth && '' === $secure && function_exists( 'wp_salt' ) ) {
			$auth = (string) wp_salt( 'auth' );
			$secure = (string) wp_salt( 'secure_auth' );
		}
		return hash( 'sha256', $auth . $secure, true );
	}

	public static function is_encrypted( $value ): bool {
		return is_string( $value ) && 0 === strpos( $value, self::PREFIX );
	}

	public static function encrypt( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		if ( self::is_encrypted( $plain ) ) {
			return $plain;
		}
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			// Extremely rare: OpenSSL missing. Keep the value rather than lose the credential.
			return $plain;
		}
		$key = self::key();
		if ( in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
			$iv  = random_bytes( 12 );
			$tag = '';
			$ct  = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
			if ( false !== $ct ) {
				return self::PREFIX . 'gcm:' . base64_encode( $iv . $tag . $ct );
			}
		}
		$iv = random_bytes( 16 );
		$ct = openssl_encrypt( $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $ct ) {
			return $plain;
		}
		$mac = hash_hmac( 'sha256', $iv . $ct, $key, true );
		return self::PREFIX . 'cbc:' . base64_encode( $iv . $mac . $ct );
	}

	/** Decrypt a stored value. Legacy plaintext is returned unchanged. */
	public static function decrypt( $stored ): string {
		if ( ! is_string( $stored ) || '' === $stored ) {
			return '';
		}
		if ( ! self::is_encrypted( $stored ) ) {
			return $stored;
		}
		$body = substr( $stored, strlen( self::PREFIX ) );
		$mode = substr( $body, 0, 4 );
		$raw  = base64_decode( substr( $body, 4 ), true );
		if ( false === $raw ) {
			return '';
		}
		$key = self::key();
		if ( 'gcm:' === $mode && strlen( $raw ) > 28 ) {
			$iv  = substr( $raw, 0, 12 );
			$tag = substr( $raw, 12, 16 );
			$ct  = substr( $raw, 28 );
			$pt  = openssl_decrypt( $ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			return false === $pt ? '' : $pt;
		}
		if ( 'cbc:' === $mode && strlen( $raw ) > 48 ) {
			$iv  = substr( $raw, 0, 16 );
			$mac = substr( $raw, 16, 32 );
			$ct  = substr( $raw, 48 );
			if ( ! hash_equals( $mac, hash_hmac( 'sha256', $iv . $ct, $key, true ) ) ) {
				return '';
			}
			$pt = openssl_decrypt( $ct, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
			return false === $pt ? '' : $pt;
		}
		return '';
	}

	/**
	 * Resolve a secret for runtime use: wp-config constant first, then decrypted DB value.
	 */
	public static function resolve( string $key, $stored ): string {
		$constant = self::constant_value( $key );
		if ( '' !== $constant ) {
			return $constant;
		}
		return self::decrypt( $stored );
	}
}
