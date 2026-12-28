<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ParamBay_Salesforce_Adapter implements ParamBay_Crm_Adapter_Interface {
	public function get_id(): string {
		return 'salesforce';
	}

	public function get_label(): string {
		return 'Salesforce REST Lead API';
	}

	public function build_payload( array $lead ): array {
		$name_parts = preg_split( '/\s+/', trim( (string) ( $lead['full_name'] ?? '' ) ) );
		$first_name = $name_parts[0] ?? 'Unknown';
		$last_name  = count( $name_parts ) > 1 ? implode( ' ', array_slice( $name_parts, 1 ) ) : '(Unspecified)';
		$tier       = (string) ( $lead['score']['tier'] ?? 'Nurture' );

		return array(
			'FirstName'                 => $first_name,
			'LastName'                  => $last_name,
			'Company'                   => (string) ( $lead['company'] ?? '' ),
			'Email'                     => strtolower( (string) ( $lead['work_email'] ?? '' ) ),
			'Phone'                     => (string) ( $lead['phone'] ?? '' ),
			'LeadSource'                => (string) ( $lead['channel'] ?? 'Direct' ),
			'Rating'                    => 'Hot' === $tier ? 'Hot' : ( 'Warm' === $tier ? 'Warm' : 'Cold' ),
			'Status'                    => 'Open - Not Contacted',
			'Description'               => (string) ( $lead['notes'] ?? '' ),
			'ParamBay_Spec_Code__c'    => (string) ( $lead['spec_code'] ?? '' ),
			'ParamBay_Structure__c'    => (string) ( $lead['structure'] ?? '' ),
			'ParamBay_Estimate_Mid__c' => (int) ( $lead['budget_mid_usd'] ?? 0 ),
			'ParamBay_Lead_Score__c'   => (int) ( $lead['score']['total'] ?? 0 ),
			'UTM_Source__c'             => (string) ( $lead['utm_source'] ?? 'direct' ),
			'UTM_Medium__c'             => (string) ( $lead['utm_medium'] ?? 'none' ),
			'UTM_Campaign__c'           => (string) ( $lead['utm_campaign'] ?? '(none)' ),
			'GCLID__c'                  => (string) ( $lead['gclid'] ?? '' ),
		);
	}

	public static function can_refresh( array $settings ): bool {
		return ! empty( $settings['sf_client_id'] ) && ! empty( $settings['sf_refresh_token'] );
	}

	/**
	 * Exchange the refresh token for a new access token. Returns the token or ''.
	 */
	public function refresh_access_token( array $settings ): string {
		if ( ! self::can_refresh( $settings ) ) {
			return '';
		}
		$login = ! empty( $settings['sf_login_url'] ) ? esc_url_raw( (string) $settings['sf_login_url'] ) : 'https://login.salesforce.com';
		$login = rtrim( $login, '/' );

		$body = array(
			'grant_type'    => 'refresh_token',
			'client_id'     => (string) $settings['sf_client_id'],
			'refresh_token' => (string) $settings['sf_refresh_token'],
		);
		if ( ! empty( $settings['sf_client_secret'] ) ) {
			$body['client_secret'] = (string) $settings['sf_client_secret'];
		}

		$response = wp_safe_remote_post(
			$login . '/services/oauth2/token',
			array(
				'timeout' => 12,
				'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return '';
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return '';
		}
		$data  = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$token = is_array( $data ) && ! empty( $data['access_token'] ) ? (string) $data['access_token'] : '';
		if ( '' !== $token ) {
			update_option( 'parambay_sf_access_token', ParamBay_Secrets::encrypt( $token ), false );
			if ( ! empty( $data['instance_url'] ) ) {
				update_option( 'parambay_sf_instance_url', esc_url_raw( (string) $data['instance_url'] ), false );
			}
		}
		return $token;
	}

	/**
	 * @return array{response:mixed, status:int, error:string}
	 */
	private function post_lead( string $endpoint, string $token, array $payload ): array {
		$headers = array( 'Content-Type' => 'application/json' );
		if ( '' !== $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}
		$response = wp_safe_remote_post(
			$endpoint,
			array(
				'timeout' => 12,
				'headers' => $headers,
				'body'    => wp_json_encode( $payload ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( 'response' => $response, 'status' => 0, 'error' => $response->get_error_message() );
		}
		return array( 'response' => $response, 'status' => (int) wp_remote_retrieve_response_code( $response ), 'error' => '' );
	}

	public function dispatch( array $lead, array $settings ): array {
		$endpoint = esc_url_raw( (string) ( $settings['webhook_url'] ?? '' ) );
		$payload  = $this->build_payload( $lead );
		$refreshable = self::can_refresh( $settings );

		if ( empty( $endpoint ) && $refreshable ) {
			$instance = (string) get_option( 'parambay_sf_instance_url', '' );
			if ( '' !== $instance ) {
				$endpoint = rtrim( $instance, '/' ) . '/services/data/v59.0/sobjects/Lead/';
			}
		}

		if ( empty( $endpoint ) ) {
			return array(
				'ok'         => true,
				'dispatched' => false,
				'mode'       => 'dry_run',
				'adapter'    => $this->get_id(),
				'payload'    => $payload,
			);
		}

		// Prefer a previously refreshed token over the manually entered one.
		$cached = $refreshable ? ParamBay_Secrets::resolve( 'sf_access_token', (string) get_option( 'parambay_sf_access_token', '' ) ) : '';
		$token  = '' !== $cached ? $cached : (string) ( $settings['api_token'] ?? '' );

		$refreshed = false;
		if ( '' === $token && $refreshable ) {
			$token     = $this->refresh_access_token( $settings );
			$refreshed = '' !== $token;
			if ( '' === $endpoint || false !== strpos( $endpoint, 'login.salesforce.com' ) ) {
				$instance = (string) get_option( 'parambay_sf_instance_url', '' );
				if ( '' !== $instance && empty( $settings['webhook_url'] ) ) {
					$endpoint = rtrim( $instance, '/' ) . '/services/data/v59.0/sobjects/Lead/';
				}
			}
		}

		$res = $this->post_lead( $endpoint, $token, $payload );

		if ( 401 === $res['status'] && $refreshable && ! $refreshed ) {
			$new_token = $this->refresh_access_token( $settings );
			if ( '' !== $new_token ) {
				$refreshed = true;
				$res       = $this->post_lead( $endpoint, $new_token, $payload );
			}
		}

		if ( '' !== $res['error'] ) {
			return array(
				'ok'          => false,
				'dispatched'  => false,
				'status_code' => 0,
				'error'       => $res['error'],
				'adapter'     => $this->get_id(),
				'payload'     => $payload,
			);
		}

		$status_code = $res['status'];
		$is_2xx      = $status_code >= 200 && $status_code < 300;

		return array(
			'ok'              => $is_2xx,
			'dispatched'      => $is_2xx,
			'status_code'     => $status_code,
			'error'           => $is_2xx ? '' : sprintf( 'Salesforce endpoint returned HTTP %d.', $status_code ),
			'adapter'         => $this->get_id(),
			'token_refreshed' => $refreshed,
			'payload'         => $payload,
		);
	}
}
