<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the leads table and every parambay_* option (including transients) on uninstall.
 */
function parambay_uninstall_site(): void {
	global $wpdb;

	$table = $wpdb->prefix . 'parambay_leads';
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL

	$like_option    = $wpdb->esc_like( 'parambay_' ) . '%';
	$like_transient = $wpdb->esc_like( '_transient_parambay_' ) . '%';
	$like_timeout   = $wpdb->esc_like( '_transient_timeout_parambay_' ) . '%';

	$names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$like_option,
			$like_transient,
			$like_timeout
		)
	);

	foreach ( (array) $names as $name ) {
		delete_option( $name );
	}

	delete_option( 'parambay_settings' );
}

if ( is_multisite() ) {
	$site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $site_ids as $site_id ) {
		switch_to_blog( (int) $site_id );
		parambay_uninstall_site();
		restore_current_blog();
	}
} else {
	parambay_uninstall_site();
}
