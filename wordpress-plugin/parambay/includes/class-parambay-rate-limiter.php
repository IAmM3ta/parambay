<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-IP-hash transient rate limiting and honeypot helpers for the public lead endpoint.
 */
class ParamBay_Rate_Limiter {
	public const DEFAULT_LIMIT  = 10;
	public const DEFAULT_WINDOW = 600; // seconds

	private int $limit;
	private int $window;

	public function __construct( int $limit = self::DEFAULT_LIMIT, int $window = self::DEFAULT_WINDOW ) {
		$this->limit  = max( 1, $limit );
		$this->window = max( 1, $window );
	}

	/**
	 * Salted, non-reversible hash of the client IP. Only REMOTE_ADDR is trusted.
	 */
	public static function hash_ip( string $ip ): string {
		$ip   = trim( $ip );
		$salt = function_exists( 'wp_salt' ) ? wp_salt( 'nonce' ) : 'parambay';
		return hash_hmac( 'sha256', '' !== $ip ? $ip : 'unknown', $salt );
	}

	public static function client_ip_hash(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		return self::hash_ip( sanitize_text_field( $ip ) );
	}

	public function key( string $ip_hash ): string {
		return 'parambay_rl_' . substr( $ip_hash, 0, 40 );
	}

	/**
	 * Record a hit. Returns array{allowed: bool, remaining: int, retry_after: int, count: int}.
	 */
	public function hit( string $ip_hash, ?int $now = null ): array {
		$now   = $now ?? time();
		$key   = $this->key( $ip_hash );
		$state = get_transient( $key );

		if ( ! is_array( $state ) || empty( $state['start'] ) || ( $now - (int) $state['start'] ) >= $this->window ) {
			$state = array(
				'start' => $now,
				'count' => 0,
			);
		}

		$elapsed     = $now - (int) $state['start'];
		$retry_after = max( 1, $this->window - $elapsed );

		if ( (int) $state['count'] >= $this->limit ) {
			return array(
				'allowed'     => false,
				'remaining'   => 0,
				'retry_after' => $retry_after,
				'count'       => (int) $state['count'],
			);
		}

		$state['count'] = (int) $state['count'] + 1;
		set_transient( $key, $state, $retry_after );

		return array(
			'allowed'     => true,
			'remaining'   => max( 0, $this->limit - (int) $state['count'] ),
			'retry_after' => $retry_after,
			'count'       => (int) $state['count'],
		);
	}

	/**
	 * True when the honeypot field is present and non-empty.
	 */
	public static function honeypot_tripped( array $body ): bool {
		foreach ( array( 'website_hp', 'websiteHp' ) as $field ) {
			if ( isset( $body[ $field ] ) ) {
				$value = $body[ $field ];
				if ( is_array( $value ) ) {
					if ( ! empty( $value ) ) {
						return true;
					}
				} elseif ( is_bool( $value ) ) {
					if ( $value ) {
						return true;
					}
				} elseif ( '' !== trim( (string) $value ) ) {
					return true;
				}
			}
		}
		return false;
	}
}
