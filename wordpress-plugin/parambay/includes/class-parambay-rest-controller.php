<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ParamBay_Rest_Controller {
	private ParamBay_Lead_Scorer $scorer;
	private ParamBay_Admin_Settings $settings;
	private ParamBay_Pricing_Validator $validator;
	private ParamBay_Rate_Limiter $limiter;
	/** @var array<string, ParamBay_Crm_Adapter_Interface> */
	private array $adapters = array();

	public function __construct(
		ParamBay_Lead_Scorer $scorer,
		ParamBay_Admin_Settings $settings,
		array $adapters,
		?ParamBay_Pricing_Validator $validator = null,
		?ParamBay_Rate_Limiter $limiter = null
	) {
		$this->scorer    = $scorer;
		$this->settings  = $settings;
		$this->validator = $validator ?? new ParamBay_Pricing_Validator();
		$this->limiter   = $limiter ?? new ParamBay_Rate_Limiter();
		foreach ( $adapters as $adapter ) {
			if ( $adapter instanceof ParamBay_Crm_Adapter_Interface ) {
				$this->adapters[ $adapter->get_id() ] = $adapter;
			}
		}
	}

	public function register_routes(): void {
		register_rest_route(
			'parambay/v1',
			'/leads',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_submit_lead' ),
				'permission_callback' => array( $this, 'verify_nonce' ),
			)
		);
	}

	public function verify_nonce( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'parambay_invalid_nonce', 'Invalid or missing REST nonce.', array( 'status' => 403 ) );
		}
		return true;
	}

	private static function lead_ref( $raw ): string {
		$ref = is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
		$ref = preg_replace( '/[^A-Za-z0-9_\-]/', '', $ref );
		if ( '' === $ref ) {
			$ref = 'PB-' . gmdate( 'Y' ) . '-' . strtoupper( substr( md5( uniqid( '', true ) ), 0, 8 ) );
		}
		return substr( $ref, 0, 64 );
	}

	public function handle_submit_lead( WP_REST_Request $request ): WP_REST_Response {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || empty( $body ) ) {
			$body = $request->get_params();
		}
		$body = is_array( $body ) ? $body : array();

		// 1. Honeypot: silently accept-looking response, store nothing, forward nothing.
		if ( ParamBay_Rate_Limiter::honeypot_tripped( $body ) ) {
			return new WP_REST_Response(
				array(
					'ok'      => true,
					'ignored' => true,
				),
				200
			);
		}

		// 2. Per-IP-hash rate limit.
		$ip_hash = ParamBay_Rate_Limiter::client_ip_hash();
		$rate    = $this->limiter->hit( $ip_hash );
		if ( empty( $rate['allowed'] ) ) {
			$response = new WP_REST_Response(
				array(
					'ok'          => false,
					'error'       => 'Too many quote submissions. Please try again later.',
					'retry_after' => (int) $rate['retry_after'],
				),
				429
			);
			$response->header( 'Retry-After', (string) (int) $rate['retry_after'] );
			return $response;
		}

		$lead = array(
			'full_name'    => sanitize_text_field( (string) ( $body['fullName'] ?? '' ) ),
			'work_email'   => sanitize_email( (string) ( $body['workEmail'] ?? '' ) ),
			'company'      => sanitize_text_field( (string) ( $body['company'] ?? '' ) ),
			'phone'        => sanitize_text_field( (string) ( $body['phone'] ?? '' ) ),
			'timeline'     => sanitize_key( (string) ( $body['timeline'] ?? 'budgeting' ) ),
			'notes'        => sanitize_textarea_field( (string) ( $body['notes'] ?? '' ) ),
			'structure'    => sanitize_key( (string) ( $body['structure'] ?? 'canopy' ) ),
			'spec_code'    => sanitize_text_field( (string) ( $body['specCode'] ?? '' ) ),
			'channel'      => sanitize_text_field( (string) ( $body['channel'] ?? 'Direct' ) ),
			'utm_source'   => sanitize_text_field( (string) ( $body['utmSource'] ?? 'direct' ) ),
			'utm_medium'   => sanitize_text_field( (string) ( $body['utmMedium'] ?? 'none' ) ),
			'utm_campaign' => sanitize_text_field( (string) ( $body['utmCampaign'] ?? '(none)' ) ),
			'utm_term'     => sanitize_text_field( (string) ( $body['utmTerm'] ?? '' ) ),
			'utm_content'  => sanitize_text_field( (string) ( $body['utmContent'] ?? '' ) ),
			'gclid'        => sanitize_text_field( (string) ( $body['gclid'] ?? '' ) ),
			'referrer'     => esc_url_raw( (string) ( $body['referrer'] ?? '' ) ),
		);

		if ( empty( $lead['full_name'] ) || ! is_email( $lead['work_email'] ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => 'Valid fullName and workEmail are required.',
				),
				400
			);
		}

		// 3. Server-side pricing validation. Client budget is never trusted.
		$validation = $this->validator->validate( $body );
		if ( ! empty( $validation['rejected'] ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'code'  => 'parambay_unknown_product',
					'error' => 'Unknown product. Custom products require a registered server-side pricing callback (parambay_validate_estimate).',
				),
				400
			);
		}
		$lead['budget_mid_usd']        = (int) $validation['server_estimate'];
		$lead['client_budget_mid_usd'] = (int) $validation['client_estimate'];
		$lead['spec_code']             = '' !== (string) $validation['sku'] ? sanitize_text_field( (string) $validation['sku'] ) : $lead['spec_code'];
		$lead['structure']             = '' !== (string) $validation['product_id'] ? sanitize_key( (string) $validation['product_id'] ) : $lead['structure'];

		// 4. Server-side score with floor/ceiling clamp.
		$lead['score'] = ParamBay_Pricing_Validator::clamp_score( $this->scorer->score( $lead ) );

		$lead_ref = self::lead_ref( $body['leadId'] ?? '' );
		$opts     = $this->settings->get_settings();

		// Always use the admin-configured CRM adapter; ignore client-supplied adapter selection.
		$adapter_id  = sanitize_key( (string) ( $opts['crm_adapter'] ?? 'hubspot' ) );
		$crm_enabled = 'none' !== $adapter_id && ! empty( $this->adapters );
		$adapter     = $crm_enabled ? ( $this->adapters[ $adapter_id ] ?? reset( $this->adapters ) ) : null;

		// 5. Persist locally BEFORE any external dispatch so no lead is lost.
		$row_id = ParamBay_Lead_Store::insert(
			array(
				'created_at'             => current_time( 'mysql', true ),
				'lead_ref'               => $lead_ref,
				'product_id'             => $lead['structure'],
				'sku'                    => $lead['spec_code'],
				'full_name'              => $lead['full_name'],
				'email'                  => $lead['work_email'],
				'company'                => $lead['company'],
				'phone'                  => $lead['phone'],
				'project_notes'          => $lead['notes'],
				'config_json'            => wp_json_encode(
					array(
						'structure'  => $lead['structure'],
						'config'     => $validation['config'],
						'timeline'   => $lead['timeline'],
						'clientSku'  => $validation['client_sku'],
						'validation' => $validation['notes'],
					)
				),
				'estimated_price'        => (int) $validation['server_estimate'],
				'client_estimated_price' => (int) $validation['client_estimate'],
				'lead_score'             => (int) $lead['score']['total'],
				'client_lead_score'      => null === $validation['client_score'] ? -1 : (int) $validation['client_score'],
				'lead_tier'              => (string) $lead['score']['tier'],
				'utm_json'               => wp_json_encode(
					array(
						'channel'  => $lead['channel'],
						'source'   => $lead['utm_source'],
						'medium'   => $lead['utm_medium'],
						'campaign' => $lead['utm_campaign'],
						'term'     => $lead['utm_term'],
						'content'  => $lead['utm_content'],
						'gclid'    => $lead['gclid'],
						'attribution_trust' => 'self_reported_attribution',
					)
				),
				'referrer'               => $lead['referrer'],
				'crm_provider'           => $adapter ? $adapter->get_id() : '',
				'crm_status'             => 'pending',
				'ip_hash'                => $ip_hash,
			)
		);

		// 6. CRM dispatch.
		$dispatch   = array();
		$crm_status = 'disabled';
		$crm_code   = 0;
		$crm_error  = '';

		if ( $adapter ) {
			try {
				$dispatch = (array) $adapter->dispatch( $lead, $opts );
			} catch ( \Throwable $e ) {
				$dispatch = array(
					'ok'    => false,
					'error' => 'CRM adapter error: ' . $e->getMessage(),
				);
			}
			$crm_code = (int) ( $dispatch['status_code'] ?? 0 );
			if ( isset( $dispatch['mode'] ) && 'dry_run' === $dispatch['mode'] ) {
				$crm_status = 'disabled';
			} elseif ( ! empty( $dispatch['ok'] ) ) {
				$crm_status = 'synced';
			} else {
				$crm_status = 'failed';
				$crm_error  = substr( (string) ( $dispatch['error'] ?? 'Upstream CRM rejected the lead payload.' ), 0, 1000 );
			}
		}

		if ( $row_id > 0 ) {
			ParamBay_Lead_Store::update_crm( $row_id, $crm_status, $crm_code, $crm_error, $adapter ? $adapter->get_id() : '' );
		}

		// 7. Admin email notification (fallback when CRM is disabled or fails).
		$emailed = ParamBay_Notifier::send(
			array(
				'lead_ref'        => $lead_ref,
				'full_name'       => $lead['full_name'],
				'email'           => $lead['work_email'],
				'company'         => $lead['company'],
				'phone'           => $lead['phone'],
				'product_id'      => $lead['structure'],
				'sku'             => $lead['spec_code'],
				'estimated_price' => (int) $validation['server_estimate'],
				'lead_score'      => (int) $lead['score']['total'],
				'lead_tier'       => (string) $lead['score']['tier'],
				'project_notes'   => $lead['notes'],
				'crm_error'       => $crm_error,
			),
			$crm_status
		);

		// If the lead could not be stored and CRM failed and no email went out, report failure.
		if ( 0 === $row_id && 'synced' !== $crm_status && ! $emailed ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => 'The quote could not be saved. Please try again or contact the site administrator.',
				),
				500
			);
		}

		// The lead is stored locally, so a CRM failure is reported as status, not as a lost submission.
		return new WP_REST_Response(
			array(
				'ok'        => true,
				'leadRef'   => $lead_ref,
				'stored'    => $row_id > 0,
				'score'     => $lead['score'],
				'estimate'  => array(
					'serverMidUsd' => (int) $validation['server_estimate'],
					'clientMidUsd' => (int) $validation['client_estimate'],
					'overridden'   => ! empty( $validation['estimate_overridden'] ),
					'sku'          => $lead['spec_code'],
				),
				'crm'       => array(
					'status'   => $crm_status,
					'provider' => $adapter ? $adapter->get_id() : '',
					'code'     => $crm_code,
				),
				'emailed'   => $emailed,
				'crm_synced' => 'synced' === $crm_status,
			),
			201
		);
	}
}
