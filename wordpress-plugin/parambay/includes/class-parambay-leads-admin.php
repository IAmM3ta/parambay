<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP Admin "Leads" page and nonce-protected CSV export.
 */
class ParamBay_Leads_Admin {
	public const PAGE_SLUG     = 'parambay-leads';
	public const EXPORT_ACTION = 'parambay_export_leads';
	public const CAPABILITY    = 'manage_options';

	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( $this, 'handle_export' ) );
	}

	public function add_menu(): void {
		add_menu_page(
			'ParamBay',
			'ParamBay',
			self::CAPABILITY,
			'parambay',
			array( $this, 'render_settings_redirect' ),
			'dashicons-building',
			58
		);
		add_submenu_page( 'parambay', 'ParamBay Settings', 'Settings', self::CAPABILITY, 'parambay', array( $this, 'render_settings_redirect' ) );
		add_submenu_page( 'parambay', 'ParamBay Leads', 'Leads', self::CAPABILITY, self::PAGE_SLUG, array( $this, 'render_page' ) );
	}

	public function render_settings_redirect(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'parambay' ) );
		}
		$settings = new ParamBay_Admin_Settings();
		$settings->render_page();
	}

	public static function export_url(): string {
		return wp_nonce_url(
			admin_url( 'admin-post.php?action=' . self::EXPORT_ACTION ),
			self::EXPORT_ACTION
		);
	}

	public function handle_export(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to export leads.', 'parambay' ), 403 );
		}
		check_admin_referer( self::EXPORT_ACTION );

		$rows = ParamBay_Lead_Store::recent( 10000, 0 );
		$csv  = ParamBay_Lead_Store::to_csv( $rows );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="parambay-leads-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo "\xEF\xBB\xBF"; // UTF-8 BOM for spreadsheet apps.
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	private static function status_label( string $status ): string {
		$map = array(
			'synced'   => 'Synced',
			'failed'   => 'Failed',
			'disabled' => 'CRM disabled',
			'pending'  => 'Pending',
		);
		return $map[ $status ] ?? ucfirst( $status );
	}

	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to view leads.', 'parambay' ) );
		}

		$rows  = ParamBay_Lead_Store::recent( 200, 0 );
		$total = ParamBay_Lead_Store::count();

		echo '<div class="wrap"><h1 class="wp-heading-inline">ParamBay Leads</h1> ';
		if ( $total > 0 ) {
			printf( '<a href="%s" class="page-title-action">Export CSV</a>', esc_url( self::export_url() ) );
		}
		echo '<hr class="wp-header-end" />';
		printf( '<p>%s stored lead(s). Every quote is saved here before CRM dispatch, so no lead is lost if a CRM sync fails.</p>', esc_html( number_format_i18n( $total ) ) );

		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( 'Date (UTC)', 'Lead Ref', 'Contact', 'Company', 'Product / SKU', 'Server Estimate', 'Score / Tier', 'CRM Sync' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		if ( empty( $rows ) ) {
			echo '<tr><td colspan="8">No leads stored yet.</td></tr>';
		}

		foreach ( $rows as $row ) {
			$status = (string) ( $row['crm_status'] ?? '' );
			echo '<tr>';
			echo '<td>' . esc_html( (string) $row['created_at'] ) . '</td>';
			echo '<td><code>' . esc_html( (string) $row['lead_ref'] ) . '</code></td>';
			echo '<td>' . esc_html( (string) $row['full_name'] ) . '<br /><a href="mailto:' . esc_attr( (string) $row['email'] ) . '">' . esc_html( (string) $row['email'] ) . '</a>';
			if ( ! empty( $row['phone'] ) ) {
				echo '<br />' . esc_html( (string) $row['phone'] );
			}
			echo '</td>';
			echo '<td>' . esc_html( (string) $row['company'] ) . '</td>';
			echo '<td>' . esc_html( (string) $row['product_id'] ) . '<br /><code>' . esc_html( (string) $row['sku'] ) . '</code></td>';
			echo '<td>$' . esc_html( number_format_i18n( (int) $row['estimated_price'] ) );
			if ( (int) $row['client_estimated_price'] !== (int) $row['estimated_price'] ) {
				echo '<br /><small>Client sent $' . esc_html( number_format_i18n( (int) $row['client_estimated_price'] ) ) . '</small>';
			}
			echo '</td>';
			echo '<td>' . esc_html( (string) (int) $row['lead_score'] ) . ' / ' . esc_html( (string) $row['lead_tier'] ) . '</td>';
			echo '<td>' . esc_html( self::status_label( $status ) );
			if ( ! empty( $row['crm_provider'] ) ) {
				echo ' <small>(' . esc_html( (string) $row['crm_provider'] ) . ')</small>';
			}
			if ( ! empty( $row['crm_response_code'] ) ) {
				echo ' <small>HTTP ' . esc_html( (string) (int) $row['crm_response_code'] ) . '</small>';
			}
			if ( ! empty( $row['crm_error'] ) ) {
				echo '<br /><small>' . esc_html( (string) $row['crm_error'] ) . '</small>';
			}
			echo '</td>';
			echo '</tr>';
		}

		echo '</tbody></table></div>';
	}
}
