<?php
/**
 * Public helpers for themes and add-ons.
 *
 * @package ZecroLinkMonitor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Get stored links.
 *
 * @since 1.0.0
 * @param array $args status (broken|unverified|ok|pending|fixed|all), search, per_page, page.
 * @return array array( rows, total ).
 */
function link_doctor_get_links( $args = array() ) {
	return LDOC_DB::query( $args );
}

/**
 * Get counts by status.
 *
 * @since 1.0.0
 * @return array
 */
function link_doctor_get_counts() {
	return LDOC_DB::counts();
}
