<?php
/**
 * Remove all Zecro Link Monitor data, on every site of a multisite network.
 *
 * @package ZecroLinkMonitor
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove Zecro Link Monitor data from the current site.
 */
function ldoc_uninstall_site() {
	global $wpdb;
	$ldoc_table = $wpdb->prefix . 'ldoc_links';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $ldoc_table ) );
	foreach ( array( 'ldoc_db_version', 'ldoc_scan_cursor', 'ldoc_last_full_scan', 'ldoc_last_run', 'ldoc_auto_checks' ) as $ldoc_opt ) {
		delete_option( $ldoc_opt );
	}
	delete_transient( 'ldoc_lock' );
	wp_clear_scheduled_hook( 'ldoc_tick' );
	wp_clear_scheduled_hook( 'ldoc_tick_now' );
}

if ( is_multisite() ) {
	$ldoc_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $ldoc_sites as $ldoc_site_id ) {
		switch_to_blog( (int) $ldoc_site_id );
		ldoc_uninstall_site();
		restore_current_blog();
	}
} else {
	ldoc_uninstall_site();
}
