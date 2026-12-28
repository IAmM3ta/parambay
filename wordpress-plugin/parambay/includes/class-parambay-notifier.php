<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin email fallback. Sends a wp_mail() notification for every stored lead when enabled.
 */
class ParamBay_Notifier {
	public const EMAIL_OPTION   = 'parambay_notify_email';
	public const ENABLED_OPTION = 'parambay_notify_enabled';

	public static function is_enabled(): bool {
		return '0' !== (string) get_option( self::ENABLED_OPTION, '1' );
	}

	/**
	 * Resolve recipients: the configured list, falling back to the WordPress admin_email.
	 *
	 * @return string[]
	 */
	public static function recipients(): array {
		$raw   = (string) get_option( self::EMAIL_OPTION, '' );
		$list  = array();
		foreach ( preg_split( '/[,;\s]+/', $raw ) as $candidate ) {
			$candidate = sanitize_email( trim( (string) $candidate ) );
			if ( '' !== $candidate && is_email( $candidate ) ) {
				$list[] = $candidate;
			}
		}
		if ( empty( $list ) ) {
			$admin = sanitize_email( (string) get_option( 'admin_email', '' ) );
			if ( '' !== $admin && is_email( $admin ) ) {
				$list[] = $admin;
			}
		}
		return array_values( array_unique( $list ) );
	}

	public static function build_subject( array $row ): string {
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		return sprintf(
			'[%s] New ParamBay quote %s (%s)',
			$site,
			(string) ( $row['lead_ref'] ?? '' ),
			(string) ( $row['lead_tier'] ?? '' )
		);
	}

	public static function build_body( array $row, string $crm_status ): string {
		$lines = array(
			'A new ParamBay quote request was saved on your site.',
			'',
			'Lead ref: ' . (string) ( $row['lead_ref'] ?? '' ),
			'Name: ' . (string) ( $row['full_name'] ?? '' ),
			'Email: ' . (string) ( $row['email'] ?? '' ),
			'Company: ' . (string) ( $row['company'] ?? '' ),
			'Phone: ' . (string) ( $row['phone'] ?? '' ),
			'Product: ' . (string) ( $row['product_id'] ?? '' ),
			'SKU: ' . (string) ( $row['sku'] ?? '' ),
			'Server-validated estimate (USD): ' . number_format_i18n( (int) ( $row['estimated_price'] ?? 0 ) ),
			'Lead score: ' . (int) ( $row['lead_score'] ?? 0 ) . ' (' . (string) ( $row['lead_tier'] ?? '' ) . ')',
			'CRM sync: ' . $crm_status,
		);

		if ( ! empty( $row['crm_error'] ) ) {
			$lines[] = 'CRM error: ' . (string) $row['crm_error'];
		}
		if ( in_array( $crm_status, array( 'failed', 'disabled' ), true ) ) {
			$lines[] = '';
			$lines[] = 'CRM sync did not deliver this lead. It is stored safely in the WordPress database.';
		}

		$notes = trim( (string) ( $row['project_notes'] ?? '' ) );
		if ( '' !== $notes ) {
			$lines[] = '';
			$lines[] = 'Project notes:';
			$lines[] = $notes;
		}

		$lines[] = '';
		$lines[] = 'View all leads: ' . admin_url( 'admin.php?page=parambay-leads' );

		return implode( "\n", $lines );
	}

	/**
	 * Send the notification. Returns true if wp_mail accepted it.
	 */
	public static function send( array $row, string $crm_status ): bool {
		if ( ! self::is_enabled() ) {
			return false;
		}
		$to = self::recipients();
		if ( empty( $to ) ) {
			return false;
		}
		$reply_to = sanitize_email( (string) ( $row['email'] ?? '' ) );
		$headers  = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( '' !== $reply_to && is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}
		return (bool) wp_mail( $to, self::build_subject( $row ), self::build_body( $row, $crm_status ), $headers );
	}
}
