<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Local lead persistence in {$wpdb->prefix}parambay_leads.
 * Every accepted lead is written here BEFORE any external CRM dispatch.
 */
class ParamBay_Lead_Store {
	public const DB_VERSION        = '1.1.0';
	public const DB_VERSION_OPTION = 'parambay_db_version';

	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'parambay_leads';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			lead_ref varchar(64) NOT NULL DEFAULT '',
			product_id varchar(64) NOT NULL DEFAULT '',
			sku varchar(191) NOT NULL DEFAULT '',
			full_name varchar(191) NOT NULL DEFAULT '',
			email varchar(191) NOT NULL DEFAULT '',
			company varchar(191) NOT NULL DEFAULT '',
			phone varchar(64) NOT NULL DEFAULT '',
			project_notes text NULL,
			config_json longtext NULL,
			estimated_price bigint(20) NOT NULL DEFAULT 0,
			client_estimated_price bigint(20) NOT NULL DEFAULT 0,
			lead_score smallint(5) unsigned NOT NULL DEFAULT 0,
			client_lead_score smallint(6) NOT NULL DEFAULT -1,
			lead_tier varchar(20) NOT NULL DEFAULT '',
			utm_json text NULL,
			referrer text NULL,
			crm_provider varchar(40) NOT NULL DEFAULT '',
			crm_status varchar(32) NOT NULL DEFAULT 'pending',
			crm_response_code smallint(6) NOT NULL DEFAULT 0,
			crm_error text NULL,
			ip_hash char(64) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY lead_ref (lead_ref),
			KEY created_at (created_at),
			KEY email (email)
		) {$charset_collate};";

		dbDelta( $sql );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Create or upgrade the table if the stored schema version is stale or the table is missing.
	 */
	public static function maybe_install(): void {
		global $wpdb;
		if ( get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION ) {
			return;
		}
		self::install();
		// Defensive: if dbDelta could not run, confirm the table exists.
		$table = self::table_name();
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $found !== $table ) {
			delete_option( self::DB_VERSION_OPTION );
		}
	}

	/**
	 * Insert a lead row. Returns the inserted row id, or 0 on failure.
	 */
	public static function insert( array $row ): int {
		global $wpdb;
		self::maybe_install();

		$data = array(
			'created_at'             => (string) ( $row['created_at'] ?? current_time( 'mysql', true ) ),
			'lead_ref'               => substr( (string) ( $row['lead_ref'] ?? '' ), 0, 64 ),
			'product_id'             => substr( (string) ( $row['product_id'] ?? '' ), 0, 64 ),
			'sku'                    => substr( (string) ( $row['sku'] ?? '' ), 0, 191 ),
			'full_name'              => substr( (string) ( $row['full_name'] ?? '' ), 0, 191 ),
			'email'                  => substr( (string) ( $row['email'] ?? '' ), 0, 191 ),
			'company'                => substr( (string) ( $row['company'] ?? '' ), 0, 191 ),
			'phone'                  => substr( (string) ( $row['phone'] ?? '' ), 0, 64 ),
			'project_notes'          => (string) ( $row['project_notes'] ?? '' ),
			'config_json'            => (string) ( $row['config_json'] ?? '' ),
			'estimated_price'        => (int) ( $row['estimated_price'] ?? 0 ),
			'client_estimated_price' => (int) ( $row['client_estimated_price'] ?? 0 ),
			'lead_score'             => max( 0, min( 100, (int) ( $row['lead_score'] ?? 0 ) ) ),
			'client_lead_score'      => isset( $row['client_lead_score'] ) ? (int) $row['client_lead_score'] : -1,
			'lead_tier'              => substr( (string) ( $row['lead_tier'] ?? '' ), 0, 20 ),
			'utm_json'               => (string) ( $row['utm_json'] ?? '' ),
			'referrer'               => (string) ( $row['referrer'] ?? '' ),
			'crm_provider'           => substr( (string) ( $row['crm_provider'] ?? '' ), 0, 40 ),
			'crm_status'             => substr( (string) ( $row['crm_status'] ?? 'pending' ), 0, 32 ),
			'crm_response_code'      => (int) ( $row['crm_response_code'] ?? 0 ),
			'crm_error'              => (string) ( $row['crm_error'] ?? '' ),
			'ip_hash'                => substr( (string) ( $row['ip_hash'] ?? '' ), 0, 64 ),
		);

		$ok = $wpdb->insert( self::table_name(), $data );
		if ( false === $ok ) {
			// Table may have been dropped manually; recreate once and retry.
			delete_option( self::DB_VERSION_OPTION );
			self::maybe_install();
			$ok = $wpdb->insert( self::table_name(), $data );
			if ( false === $ok ) {
				return 0;
			}
		}
		return (int) $wpdb->insert_id;
	}

	public static function update_crm( int $id, string $status, int $code, string $error, string $provider ): void {
		global $wpdb;
		if ( $id <= 0 ) {
			return;
		}
		$wpdb->update(
			self::table_name(),
			array(
				'crm_status'        => substr( $status, 0, 32 ),
				'crm_response_code' => $code,
				'crm_error'         => $error,
				'crm_provider'      => substr( $provider, 0, 40 ),
			),
			array( 'id' => $id ),
			array( '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);
	}

	public static function recent( int $limit = 100, int $offset = 0 ): array {
		global $wpdb;
		self::maybe_install();
		$table = self::table_name();
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", max( 1, $limit ), max( 0, $offset ) ),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	public static function count(): int {
		global $wpdb;
		self::maybe_install();
		$table = self::table_name();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * Neutralize CSV formula injection: prefix cells starting with = + - @ (or tab/CR) with a single quote.
	 */
	public static function csv_safe( $value ): string {
		$value = (string) $value;
		if ( '' === $value ) {
			return '';
		}
		$first = $value[0];
		if ( in_array( $first, array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			// Keep plain negative numbers numeric (e.g. "-1" sentinel) but escape anything else.
			if ( '-' === $first && is_numeric( $value ) ) {
				return $value;
			}
			return "'" . $value;
		}
		// Leading whitespace followed by a formula trigger.
		if ( preg_match( '/^\s+[=+\-@]/', $value ) ) {
			return "'" . $value;
		}
		return $value;
	}

	public static function csv_columns(): array {
		return array(
			'id'                     => 'ID',
			'created_at'             => 'Created (UTC)',
			'lead_ref'               => 'Lead Ref',
			'product_id'             => 'Product',
			'sku'                    => 'SKU',
			'full_name'              => 'Full Name',
			'email'                  => 'Email',
			'company'                => 'Company',
			'phone'                  => 'Phone',
			'project_notes'          => 'Project Notes',
			'estimated_price'        => 'Server Estimate (USD)',
			'client_estimated_price' => 'Client Estimate (USD)',
			'lead_score'             => 'Lead Score',
			'client_lead_score'      => 'Client Lead Score',
			'lead_tier'              => 'Tier',
			'crm_provider'           => 'CRM Provider',
			'crm_status'             => 'CRM Status',
			'crm_response_code'      => 'CRM Response Code',
			'crm_error'              => 'CRM Error',
			'utm_json'               => 'UTM',
			'referrer'               => 'Referrer',
			'config_json'            => 'Configuration',
		);
	}

	/**
	 * Build a CSV string from lead rows with formula neutralization on every cell.
	 */
	public static function to_csv( array $rows ): string {
		$columns = self::csv_columns();
		$fh      = fopen( 'php://temp', 'r+' );
		fputcsv( $fh, array_values( $columns ), ',', '"', '\\' );
		foreach ( $rows as $row ) {
			$line = array();
			foreach ( array_keys( $columns ) as $key ) {
				$line[] = self::csv_safe( $row[ $key ] ?? '' );
			}
			fputcsv( $fh, $line, ',', '"', '\\' );
		}
		rewind( $fh );
		$csv = (string) stream_get_contents( $fh );
		fclose( $fh );
		return $csv;
	}

	public static function drop(): void {
		global $wpdb;
		$table = self::table_name();
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL
		delete_option( self::DB_VERSION_OPTION );
	}
}
