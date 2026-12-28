<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ParamBay_Lead_Scorer {
	/** Neutral attribution points applied to every lead; client channel claims add nothing. */
	public const ATTRIBUTION_BASELINE_POINTS = 6;

	private int $hot_threshold;
	private int $warm_threshold;
	private array $free_domains;

	public function __construct(
		int $hot_threshold = 75,
		int $warm_threshold = 50,
		array $free_domains = array(
			'gmail.com',
			'yahoo.com',
			'hotmail.com',
			'outlook.com',
			'icloud.com',
			'aol.com',
			'proton.me',
			'protonmail.com',
			'me.com',
		)
	) {
		$this->hot_threshold  = $hot_threshold;
		$this->warm_threshold = $warm_threshold;
		$this->free_domains   = $free_domains;
	}

	public function score( array $lead ): array {
		$email        = strtolower( trim( (string) ( $lead['work_email'] ?? '' ) ) );
		$valid_email  = (bool) is_email( $email );
		$parts        = explode( '@', $email );
		$domain       = ( $valid_email && count( $parts ) === 2 && false !== strpos( $parts[1], '.' ) ) ? $parts[1] : '';
		$is_corporate = '' !== $domain && ! in_array( $domain, $this->free_domains, true );

		$budget_mid = (int) ( $lead['budget_mid_usd'] ?? 0 );
		if ( $budget_mid >= 120000 ) {
			$budget_pts = 30;
		} elseif ( $budget_mid >= 75000 ) {
			$budget_pts = 24;
		} elseif ( $budget_mid >= 45000 ) {
			$budget_pts = 18;
		} elseif ( $budget_mid >= 28000 ) {
			$budget_pts = 14;
		} else {
			$budget_pts = 10;
		}

		$timeline_map = array(
			'immediate'   => 25,
			'3-6-months'  => 20,
			'6-12-months' => 12,
			'budgeting'   => 5,
		);
		$timeline     = (string) ( $lead['timeline'] ?? 'budgeting' );
		$timeline_pts = $timeline_map[ $timeline ] ?? 5;

		$domain_pts = '' === $domain ? 0 : ( $is_corporate ? 15 : 5 );
		if ( strlen( trim( (string) ( $lead['company'] ?? '' ) ) ) >= 3 ) {
			$domain_pts += 5;
		}

		// Channel, utm_* and gclid arrive in the request body and cannot be verified
		// server-side, so they are stored as self-reported attribution only and never
		// add points to the server-verified score. Every lead gets the neutral baseline.
		$attrib_pts = self::ATTRIBUTION_BASELINE_POINTS;

		$completeness_pts = 0;
		if ( strlen( trim( (string) ( $lead['phone'] ?? '' ) ) ) >= 7 ) {
			$completeness_pts += 5;
		}
		if ( strlen( trim( (string) ( $lead['notes'] ?? '' ) ) ) >= 20 ) {
			$completeness_pts += 5;
		}

		$total = min( 100, $budget_pts + $timeline_pts + $domain_pts + $attrib_pts + $completeness_pts );
		$tier  = $total >= $this->hot_threshold ? 'Hot' : ( $total >= $this->warm_threshold ? 'Warm' : 'Nurture' );

		return array(
			'total'              => $total,
			'tier'               => $tier,
			'email_domain'       => $domain,
			'is_corporate_email' => $is_corporate,
			'attribution_trust'  => 'self_reported_attribution',
			'breakdown'          => array(
				'budget'       => $budget_pts,
				'timeline'     => $timeline_pts,
				'company'      => $domain_pts,
				'attribution'  => $attrib_pts,
				'completeness' => $completeness_pts,
			),
		);
	}
}
