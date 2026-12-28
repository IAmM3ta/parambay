<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'is_wp_error_result' ) ) {
	function is_wp_error_result( $v ): bool {
		return function_exists( 'is_wp_error' ) && is_wp_error( $v );
	}
}

/**
 * Server-side pricing and score validation.
 *
 * Recomputes the ROM estimate for the three reference modules (canopy, curtain-wall, pavilion)
 * from the submitted configuration, mirroring the TypeScript estimator, and clamps the lead score.
 * Custom third-party modules can supply their own server-side totals through the
 * 'parambay_validate_estimate' filter.
 */
class ParamBay_Pricing_Validator {
	public const BOUNDS = array(
		'widthFt'  => array( 'min' => 12, 'max' => 48 ),
		'depthFt'  => array( 'min' => 8, 'max' => 24 ),
		'heightFt' => array( 'min' => 9, 'max' => 20 ),
	);

	public const DEFAULTS = array(
		'widthFt'  => 24,
		'depthFt'  => 12,
		'heightFt' => 12,
	);

	private const MODULES = array(
		'canopy'       => array( 'rate' => 158, 'prefix' => 'CNPY' ),
		'curtain-wall' => array( 'rate' => 184, 'prefix' => 'CWAL' ),
		'pavilion'     => array( 'rate' => 210, 'prefix' => 'PAVL' ),
	);

	private const FINISH = array(
		'ruthenium' => 1.0,
		'stainless' => 1.14,
		'corten'    => 1.08,
		'slate'     => 1.03,
	);

	private const GLAZING = array(
		'low-iron'     => 0,
		'solar-bronze' => 16,
		'acoustic'     => 24,
		'frosted'      => 18,
	);

	private const LOAD_ZONE = array(
		'standard'    => 1.0,
		'coastal-130' => 1.16,
		'heavy-snow'  => 1.2,
	);

	private const MOBILIZATION_FEE = 6800;

	public function known_products(): array {
		$known = array_keys( self::MODULES );
		if ( function_exists( 'apply_filters' ) ) {
			$known = (array) apply_filters( 'parambay_known_products', $known );
		}
		return $known;
	}

	/**
	 * Coerce a dimension to a number. Returns null when missing or non-numeric.
	 */
	public static function to_number( $value ): ?float {
		if ( is_int( $value ) || is_float( $value ) ) {
			return is_finite( (float) $value ) ? (float) $value : null;
		}
		if ( is_string( $value ) && is_numeric( trim( $value ) ) ) {
			return (float) trim( $value );
		}
		return null;
	}

	/**
	 * Validate and clamp one dimension. Mirrors JS: clamp(round(v)).
	 *
	 * @return array{value:int, adjusted:bool}
	 */
	public function clamp_dimension( string $key, $raw ): array {
		$num = self::to_number( $raw );
		if ( null === $num ) {
			return array(
				'value'    => self::DEFAULTS[ $key ],
				'adjusted' => null !== $raw && '' !== $raw,
			);
		}
		$rounded = (int) round( $num, 0, PHP_ROUND_HALF_UP );
		$clamped = max( self::BOUNDS[ $key ]['min'], min( self::BOUNDS[ $key ]['max'], $rounded ) );
		return array(
			'value'    => $clamped,
			'adjusted' => $clamped !== $rounded || (float) $rounded !== $num,
		);
	}

	private function pick( array $allowed, $raw ): array {
		$key = is_string( $raw ) ? strtolower( trim( $raw ) ) : '';
		if ( array_key_exists( $key, $allowed ) ) {
			return array( 'value' => $key, 'adjusted' => false );
		}
		$first = array_key_first( $allowed );
		return array( 'value' => $first, 'adjusted' => '' !== $key );
	}

	/**
	 * Compute the server-side estimate for a known module from validated config.
	 */
	public function compute_known( string $product, array $config ): array {
		$w = (int) $config['widthFt'];
		$d = (int) $config['depthFt'];
		$h = (int) $config['heightFt'];

		if ( 'curtain-wall' === $product ) {
			$coverage = (int) round( $w * $h );
		} else {
			$coverage = (int) round( $w * $d );
		}

		$finish_mult  = self::FINISH[ $config['finish'] ] ?? 1.0;
		$glazing_add  = self::GLAZING[ $config['glazing'] ] ?? 0;
		$zone_mult    = self::LOAD_ZONE[ $config['loadZone'] ] ?? 1.0;
		$base_rate    = self::MODULES[ $product ]['rate'];

		$unit_rate = ( $base_rate + $glazing_add ) * $finish_mult * $zone_mult * ( 1 + max( 0, $h - 12 ) * 0.015 );
		$raw_mid   = self::MOBILIZATION_FEE + $coverage * $unit_rate;
		$mid       = (int) ( round( $raw_mid / 500, 0, PHP_ROUND_HALF_UP ) * 500 );
		$low       = (int) ( round( ( $mid * 0.91 ) / 500, 0, PHP_ROUND_HALF_UP ) * 500 );
		$high      = (int) ( round( ( $mid * 1.11 ) / 500, 0, PHP_ROUND_HALF_UP ) * 500 );

		$finish_code = strtoupper( substr( $config['finish'], 0, 3 ) );
		$zone_code   = 'standard' === $config['loadZone'] ? 'STD' : ( 'coastal-130' === $config['loadZone'] ? 'C130' : 'SNW' );
		$spec        = sprintf( 'PB-%s-%dx%dx%d-%s-%s', self::MODULES[ $product ]['prefix'], $w, $d, $h, $finish_code, $zone_code );

		return array(
			'coverageSqFt'  => $coverage,
			'budgetLowUsd'  => $low,
			'budgetMidUsd'  => $mid,
			'budgetHighUsd' => $high,
			'specCode'      => $spec,
		);
	}

	/**
	 * Validate a submitted lead body.
	 *
	 * @param array $body Raw (already JSON-decoded) request body.
	 * @return array{
	 *   product_id:string, product_known:bool, config:array, sku:string,
	 *   client_estimate:int, server_estimate:int, estimate_overridden:bool,
	 *   client_score:?int, notes:array
	 * }
	 */
	public function validate( array $body ): array {
		$notes   = array();
		$product = isset( $body['structure'] ) && is_scalar( $body['structure'] ) ? strtolower( trim( (string) $body['structure'] ) ) : '';
		$product = preg_replace( '/[^a-z0-9_\-]/', '', $product );
		$known   = in_array( $product, array_keys( self::MODULES ), true );

		$config = array();
		foreach ( array( 'widthFt', 'depthFt', 'heightFt' ) as $dim ) {
			$res             = $this->clamp_dimension( $dim, $body[ $dim ] ?? null );
			$config[ $dim ] = $res['value'];
			if ( $res['adjusted'] ) {
				$notes[] = $dim . '_clamped';
			}
		}
		foreach ( array( 'finish' => self::FINISH, 'glazing' => self::GLAZING, 'loadZone' => self::LOAD_ZONE ) as $field => $allowed ) {
			$res              = $this->pick( $allowed, $body[ $field ] ?? null );
			$config[ $field ] = $res['value'];
			if ( $res['adjusted'] && $known ) {
				$notes[] = $field . '_defaulted';
			}
		}

		$client_estimate = self::to_number( $body['budgetMidUsd'] ?? null );
		$client_estimate = null === $client_estimate ? 0 : (int) max( 0, round( $client_estimate ) );

		$client_score = null;
		if ( isset( $body['leadScore'] ) || isset( $body['score'] ) ) {
			$raw_score = $body['leadScore'] ?? $body['score'];
			if ( is_array( $raw_score ) ) {
				$raw_score = $raw_score['total'] ?? null;
			}
			$num_score = self::to_number( $raw_score );
			if ( null !== $num_score ) {
				$client_score = (int) round( $num_score );
			}
		}

		$client_sku = isset( $body['specCode'] ) && is_scalar( $body['specCode'] ) ? substr( (string) $body['specCode'], 0, 191 ) : '';

		if ( $known ) {
			$server     = $this->compute_known( $product, $config );
			$server_est = (int) $server['budgetMidUsd'];
			$sku        = $server['specCode'];
			if ( $client_estimate !== $server_est ) {
				$notes[] = 'estimate_overridden';
			}
			if ( '' !== $client_sku && $client_sku !== $sku ) {
				$notes[] = 'sku_overridden';
			}
		} else {
			// Unknown or custom product: never trust the browser estimate.
			$server_est = 0;
			$sku        = $client_sku;
			$notes[]    = 'custom_product';
		}

		$result = array(
			'product_id'         => $product,
			'product_known'      => $known,
			'config'             => $config,
			'sku'                => $sku,
			'client_sku'         => $client_sku,
			'client_estimate'    => $client_estimate,
			'server_estimate'    => $server_est,
			'estimate_overridden' => $known && $client_estimate !== $server_est,
			'client_score'       => $client_score,
			'notes'              => $notes,
		);

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filter the server-side validation result. Custom modules can override
			 * 'server_estimate', 'sku', and 'product_known'.
			 */
			$pre_filter_estimate = (int) $result['server_estimate'];
			$has_callback = function_exists( 'has_filter' ) && false !== has_filter( 'parambay_validate_estimate' );
			$filtered     = apply_filters( 'parambay_validate_estimate', $result, $body );
			if ( is_array( $filtered ) ) {
				$result = array_merge( $result, $filtered );
			}
			if ( ! $known ) {
				// Accept only when a registered callback supplied a numeric server estimate
				// and did not explicitly reject the product.
				$supplied = is_array( $filtered )
				&& array_key_exists( 'server_estimate', $filtered )
				&& null !== self::to_number( $filtered['server_estimate'] )
				&& (
					! empty( $filtered['server_validated'] )
					|| ! empty( $filtered['product_known'] )
					|| (int) round( (float) self::to_number( $filtered['server_estimate'] ) ) !== (int) $pre_filter_estimate
				);
				$denied   = ( is_array( $filtered ) && ! empty( $filtered['rejected'] ) ) || is_wp_error_result( $filtered );
				if ( ! $has_callback || ! $supplied || $denied ) {
					$result['rejected']    = true;
					$result['reject_code'] = 'parambay_unknown_product';
				}
			}
		} elseif ( ! $known ) {
			$result['rejected']    = true;
			$result['reject_code'] = 'parambay_unknown_product';
		}

		$server_final = self::to_number( $result['server_estimate'] ?? 0 );
		$result['server_estimate'] = null === $server_final ? 0 : (int) max( 0, round( $server_final ) );
		$result['product_id']      = substr( (string) $result['product_id'], 0, 64 );
		$result['sku']             = substr( (string) $result['sku'], 0, 191 );

		return $result;
	}

	/**
	 * Clamp a computed score into the 0-100 floor/ceiling and derive the tier.
	 */
	public static function clamp_score( array $score ): array {
		$total          = (int) ( $score['total'] ?? 0 );
		$total          = max( 0, min( 100, $total ) );
		$score['total'] = $total;
		$score['tier']  = $total >= 75 ? 'Hot' : ( $total >= 50 ? 'Warm' : 'Nurture' );
		return $score;
	}
}
