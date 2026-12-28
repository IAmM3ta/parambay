<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ParamBay_HubSpot_Adapter implements ParamBay_Crm_Adapter_Interface {
	public function get_id(): string {
		return 'hubspot';
	}

	public function get_label(): string {
		return 'HubSpot v3 Contacts API';
	}

	public function build_payload( array $lead ): array {
		$name_parts = preg_split( '/\s+/', trim( (string) ( $lead['full_name'] ?? '' ) ) );
		$first_name = $name_parts[0] ?? 'Unknown';
		$last_name  = count( $name_parts ) > 1 ? implode( ' ', array_slice( $name_parts, 1 ) ) : '(Unspecified)';
		$tier       = (string) ( $lead['score']['tier'] ?? 'Nurture' );

		return array(
			'properties' => array(
				'email'                      => strtolower( (string) ( $lead['work_email'] ?? '' ) ),
				'firstname'                  => $first_name,
				'lastname'                   => $last_name,
				'company'                    => (string) ( $lead['company'] ?? '' ),
				'phone'                      => (string) ( $lead['phone'] ?? '' ),
				'lifecyclestage'             => 'Hot' === $tier ? 'salesqualifiedlead' : 'marketingqualifiedlead',
				'hs_lead_status'             => 'Hot' === $tier ? 'IN_PROGRESS' : 'NEW',
				'parambay_spec_code'        => (string) ( $lead['spec_code'] ?? '' ),
				'parambay_structure'        => (string) ( $lead['structure'] ?? '' ),
				'parambay_estimate_mid_usd' => (int) ( $lead['budget_mid_usd'] ?? 0 ),
				'parambay_lead_score'       => (int) ( $lead['score']['total'] ?? 0 ),
				'parambay_lead_tier'        => $tier,
				'utm_source'                 => (string) ( $lead['utm_source'] ?? 'direct' ),
				'utm_medium'                 => (string) ( $lead['utm_medium'] ?? 'none' ),
				'utm_campaign'               => (string) ( $lead['utm_campaign'] ?? '(none)' ),
				'gclid'                      => (string) ( $lead['gclid'] ?? '' ),
				'project_notes'              => (string) ( $lead['notes'] ?? '' ),
			),
		);
	}

	/**
	 * Extract an existing contact id from a HubSpot 409 conflict body.
	 * Typical message: "Contact already exists. Existing ID: 12345".
	 */
	public static function extract_existing_id( string $body ): string {
		$decoded = json_decode( $body, true );
		$message = is_array( $decoded ) && isset( $decoded['message'] ) ? (string) $decoded['message'] : $body;
		if ( preg_match( '/Existing ID:\s*(\d+)/i', $message, $m ) ) {
			return $m[1];
		}
		if ( is_array( $decoded ) && ! empty( $decoded['id'] ) && is_scalar( $decoded['id'] ) ) {
			return (string) $decoded['id'];
		}
		return '';
	}

	private function result( bool $ok, int $status, string $error, array $payload, array $extra = array() ): array {
		return array_merge(
			array(
				'ok'          => $ok,
				'dispatched'  => $ok,
				'status_code' => $status,
				'error'       => $ok ? '' : $error,
				'adapter'     => $this->get_id(),
				'payload'     => $payload,
			),
			$extra
		);
	}

	private function search_by_email( string $endpoint, array $headers, string $email ): string {
		$search_url = preg_replace( '#/crm/v3/objects/contacts/?$#', '/crm/v3/objects/contacts/search', rtrim( $endpoint, '/' ) );
		if ( $search_url === rtrim( $endpoint, '/' ) ) {
			$search_url = rtrim( $endpoint, '/' ) . '/search';
		}
		$response = wp_safe_remote_post(
			$search_url,
			array(
				'timeout' => 12,
				'headers' => $headers,
				'body'    => wp_json_encode(
					array(
						'filterGroups' => array(
							array(
								'filters' => array(
									array(
										'propertyName' => 'email',
										'operator'     => 'EQ',
										'value'        => $email,
									),
								),
							),
						),
						'properties'   => array( 'email' ),
						'limit'        => 1,
					)
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return '';
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return '';
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( is_array( $data ) && ! empty( $data['results'][0]['id'] ) ) {
			return (string) $data['results'][0]['id'];
		}
		return '';
	}

	private function upsert_existing( string $endpoint, array $headers, array $payload, string $body ): array {
		$id = self::extract_existing_id( $body );
		if ( '' === $id ) {
			$id = $this->search_by_email( $endpoint, $headers, (string) ( $payload['properties']['email'] ?? '' ) );
		}
		if ( '' === $id ) {
			return $this->result( false, 409, 'HubSpot reported an existing contact but its ID could not be resolved.', $payload );
		}

		$patch_url = rtrim( $endpoint, '/' ) . '/' . rawurlencode( $id );
		// Do not downgrade lifecycle stage on an existing contact.
		$patch_payload = $payload;
		unset( $patch_payload['properties']['lifecyclestage'] );

		$response = wp_safe_remote_request(
			$patch_url,
			array(
				'method'  => 'PATCH',
				'timeout' => 12,
				'headers' => $headers,
				'body'    => wp_json_encode( $patch_payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $this->result( false, 0, $response->get_error_message(), $payload, array( 'upsert' => true ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$ok     = $status >= 200 && $status < 300;
		return $this->result(
			$ok,
			$status,
			sprintf( 'HubSpot contact update returned HTTP %d.', $status ),
			$payload,
			array(
				'upsert'     => true,
				'contact_id' => $id,
			)
		);
	}

	public function dispatch( array $lead, array $settings ): array {
		$endpoint = ! empty( $settings['webhook_url'] )
			? esc_url_raw( $settings['webhook_url'] )
			: 'https://api.hubapi.com/crm/v3/objects/contacts';
		$token    = (string) ( $settings['api_token'] ?? '' );
		$payload  = $this->build_payload( $lead );

		if ( empty( $token ) && empty( $settings['webhook_url'] ) ) {
			return array(
				'ok'         => true,
				'dispatched' => false,
				'mode'       => 'dry_run',
				'adapter'    => $this->get_id(),
				'payload'    => $payload,
			);
		}

		$headers = array( 'Content-Type' => 'application/json' );
		if ( ! empty( $token ) ) {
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
			return $this->result( false, 0, $response->get_error_message(), $payload );
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );

		if ( 409 === $status_code ) {
			return $this->upsert_existing( $endpoint, $headers, $payload, (string) wp_remote_retrieve_body( $response ) );
		}

		$is_2xx = $status_code >= 200 && $status_code < 300;

		return $this->result( $is_2xx, $status_code, sprintf( 'HubSpot endpoint returned HTTP %d.', $status_code ), $payload );
	}
}
