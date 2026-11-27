<?php
/**
 * Database layer. All data lives in one custom table in the WordPress database.
 *
 * @package ZecroLinkMonitor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Table management and queries.
 */
class LDOC_DB {

	const DB_VERSION = '1';

	const STATUSES = array( 'pending', 'ok', 'broken', 'unverified', 'fixed' );

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'ldoc_links';
	}

	/**
	 * Create or upgrade the table when needed.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'ldoc_db_version' ) === self::DB_VERSION ) {
			return;
		}
		self::install();
	}

	/**
	 * Create the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			url text NOT NULL,
			url_hash char(32) NOT NULL,
			source_type varchar(20) NOT NULL DEFAULT 'post',
			source_id bigint(20) unsigned NOT NULL DEFAULT 0,
			anchor varchar(255) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'pending',
			http_code smallint(5) NOT NULL DEFAULT 0,
			message varchar(255) NOT NULL DEFAULT '',
			fail_count smallint(5) unsigned NOT NULL DEFAULT 0,
			last_checked datetime DEFAULT NULL,
			next_check datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (id),
			KEY url_hash (url_hash),
			KEY source (source_type,source_id),
			KEY status (status),
			KEY next_check (next_check)
			) {$charset};"
		);
		update_option( 'ldoc_db_version', self::DB_VERSION, false );
	}

	/**
	 * Replace all links stored for one source.
	 *
	 * @param string $type  Source type (post|menu).
	 * @param int    $id    Source ID.
	 * @param array  $links List of array( 'url' => ..., 'anchor' => ... ).
	 */
	public static function replace_source_links( $type, $id, array $links ) {
		global $wpdb;
		$table = self::table();
		// Keep previous results so unchanged URLs are not rechecked.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$old  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE source_type = %s AND source_id = %d', $table, $type, $id ), ARRAY_A );
		$prev = array();
		if ( ! is_array( $old ) ) {
			$old = array();
		}
		foreach ( $old as $row ) {
			$prev[ $row['url_hash'] ] = $row;
		}
		self::delete_source( $type, $id );
		foreach ( $links as $link ) {
			$hash = md5( $link['url'] );
			$row  = array(
				'url'         => $link['url'],
				'url_hash'    => $hash,
				'source_type' => $type,
				'source_id'   => (int) $id,
				'anchor'      => self::clip( $link['anchor'] ),
			);
			$known = isset( $prev[ $hash ] ) ? $prev[ $hash ] : self::latest_for_hash( $hash );
			if ( $known ) {
				foreach ( array( 'status', 'http_code', 'message', 'fail_count', 'last_checked', 'next_check' ) as $col ) {
					$row[ $col ] = $known[ $col ];
				}
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert( $table, $row );
		}
	}

	/**
	 * Most recent result for a URL from any source.
	 *
	 * @param string $hash URL hash.
	 * @return array|null
	 */
	public static function latest_for_hash( $hash ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE url_hash = %s AND status <> 'fixed' ORDER BY last_checked DESC LIMIT 1", $table, $hash ), ARRAY_A );
	}

	/**
	 * Delete links for a source.
	 *
	 * @param string $type Source type.
	 * @param int    $id   Source ID.
	 */
	public static function delete_source( $type, $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete(
			self::table(),
			array(
				'source_type' => $type,
				'source_id'   => (int) $id,
			)
		);
	}

	/**
	 * Distinct URLs due for checking.
	 *
	 * @param int $limit Max URLs.
	 * @return array
	 */
	public static function due_urls( $limit ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT url_hash, MIN(url) AS url, MAX(fail_count) AS fail_count FROM %i WHERE status <> 'fixed' AND next_check <= %s GROUP BY url_hash ORDER BY MIN(next_check) ASC LIMIT %d", $table, current_time( 'mysql', true ), $limit ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Save a check result on every row sharing the URL, except rows marked fixed.
	 * Pass $row_id to also update that one row even if it is marked fixed.
	 *
	 * @param string $hash   URL hash.
	 * @param array  $result Result from LDOC_Checker.
	 * @param int    $row_id Optional row to update regardless of its status.
	 */
	public static function save_result( $hash, array $result, $row_id = 0 ) {
		global $wpdb;
		$data = array(
			'status'       => $result['status'],
			'http_code'    => (int) $result['code'],
			'message'      => self::clip( $result['message'] ),
			'fail_count'   => (int) $result['fail_count'],
			'last_checked' => current_time( 'mysql', true ),
			'next_check'   => gmdate( 'Y-m-d H:i:s', time() + (int) $result['recheck_in'] ),
		);
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET status = %s, http_code = %d, message = %s, fail_count = %d, last_checked = %s, next_check = %s WHERE url_hash = %s AND ( status <> 'fixed' OR id = %d )",
				$table,
				$data['status'],
				$data['http_code'],
				$data['message'],
				$data['fail_count'],
				$data['last_checked'],
				$data['next_check'],
				$hash,
				(int) $row_id
			)
		);
	}

	/**
	 * Get one row.
	 *
	 * @param int $id Row ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
	}

	/**
	 * Update one row.
	 *
	 * @param int   $id   Row ID.
	 * @param array $data Columns.
	 */
	public static function update( $id, array $data ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( self::table(), $data, array( 'id' => (int) $id ) );
	}

	/**
	 * Delete one row.
	 *
	 * @param int $id Row ID.
	 */
	public static function delete( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::table(), array( 'id' => (int) $id ) );
	}

	/**
	 * Query rows for the report.
	 *
	 * @param array $args status, search, per_page, page.
	 * @return array array( rows, total ).
	 */
	public static function query( array $args ) {
		global $wpdb;
		$args  = wp_parse_args(
			$args,
			array(
				'status'   => 'broken',
				'search'   => '',
				'per_page' => 20,
				'page'     => 1,
			)
		);
		$table  = self::table();
		$status = ( 'all' === $args['status'] || in_array( $args['status'], self::STATUSES, true ) ) ? $args['status'] : 'broken';
		$search = (string) $args['search'];
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		$limit  = max( 1, (int) $args['per_page'] );
		$offset = max( 0, ( (int) $args['page'] - 1 ) * $limit );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( %s = 'all' OR status = %s ) AND ( %s = '' OR url LIKE %s OR anchor LIKE %s )",
				$table,
				$status,
				$status,
				$search,
				$like,
				$like
			)
		);
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( %s = 'all' OR status = %s ) AND ( %s = '' OR url LIKE %s OR anchor LIKE %s ) ORDER BY last_checked DESC, id DESC LIMIT %d OFFSET %d",
				$table,
				$status,
				$status,
				$search,
				$like,
				$like,
				$limit,
				$offset
			),
			ARRAY_A
		);
		// phpcs:enable
		return array( $rows, $total );
	}

	/**
	 * Row counts by status.
	 *
	 * @return array
	 */
	public static function counts() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', $table ), ARRAY_A );
		$out  = array_fill_keys( self::STATUSES, 0 );
		if ( ! is_array( $rows ) ) {
			$rows = array();
		}
		foreach ( $rows as $r ) {
			$out[ $r['status'] ] = (int) $r['n'];
		}
		$out['all'] = array_sum( $out );
		return $out;
	}

	/**
	 * Empty the table.
	 */
	public static function truncate() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
	}

	/**
	 * Truncate a string. Uses mb_substr when the mbstring extension is present.
	 *
	 * @param string $text Text.
	 * @param int    $len  Max length.
	 * @return string
	 */
	private static function clip( $text, $len = 250 ) {
		$text = (string) $text;
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $len ) : substr( $text, 0, $len );
	}
}
