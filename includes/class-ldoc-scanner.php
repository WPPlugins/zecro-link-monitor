<?php
/**
 * Finds links in content, a few posts at a time.
 *
 * @package ZecroLinkMonitor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Content scanner.
 */
class LDOC_Scanner {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'on_delete_post' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status_change' ), 10, 3 );
	}

	/**
	 * Post types to scan.
	 *
	 * @return array
	 */
	public static function post_types() {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		/**
		 * Filter the post types Zecro Link Monitor scans.
		 *
		 * @since 1.0.0
		 * @param array $types Post type names.
		 */
		return array_values( (array) apply_filters( 'link_doctor_post_types', $types ) );
	}

	/**
	 * Rescan a post when it is saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function on_save_post( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( 'nav_menu_item' === $post->post_type ) {
			self::scan_menu_item( $post_id );
			return;
		}
		self::scan_post( $post );
	}

	/**
	 * Drop links when a post is deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_delete_post( $post_id ) {
		LDOC_DB::delete_source( 'post', $post_id );
		LDOC_DB::delete_source( 'menu', $post_id );
	}

	/**
	 * Drop links when a post leaves "publish".
	 *
	 * @param string  $new  New status.
	 * @param string  $old  Old status.
	 * @param WP_Post $post Post.
	 */
	public static function on_status_change( $new, $old, $post ) {
		if ( 'publish' === $old && 'publish' !== $new ) {
			LDOC_DB::delete_source( 'post', $post->ID );
		}
	}

	/**
	 * Scan one post.
	 *
	 * @param WP_Post|int $post Post.
	 */
	public static function scan_post( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return;
		}
		if ( 'publish' !== $post->post_status || ! in_array( $post->post_type, self::post_types(), true ) ) {
			LDOC_DB::delete_source( 'post', $post->ID );
			return;
		}
		/**
		 * Filter the HTML scanned for a post.
		 *
		 * @since 1.0.0
		 * @param string  $html Post content.
		 * @param WP_Post $post Post.
		 */
		$html = apply_filters( 'link_doctor_post_html', $post->post_content, $post );
		LDOC_DB::replace_source_links( 'post', $post->ID, LDOC_Extractor::from_html( $html ) );
	}

	/**
	 * Scan a custom menu link.
	 *
	 * @param int $item_id Menu item ID.
	 */
	public static function scan_menu_item( $item_id ) {
		if ( 'custom' !== get_post_meta( $item_id, '_menu_item_type', true ) ) {
			LDOC_DB::delete_source( 'menu', $item_id );
			return;
		}
		$url   = LDOC_Extractor::normalize( (string) get_post_meta( $item_id, '_menu_item_url', true ) );
		$links = $url ? array(
			array(
				'url'    => $url,
				'anchor' => get_the_title( $item_id ),
			),
		) : array();
		LDOC_DB::replace_source_links( 'menu', $item_id, $links );
	}

	/**
	 * Scan the next batch of content. Returns true when the full pass is finished.
	 *
	 * @param int $batch Posts per batch.
	 * @return bool
	 */
	public static function scan_batch( $batch = 20 ) {
		$cursor = (int) get_option( 'ldoc_scan_cursor', 0 );
		if ( $cursor < 0 ) {
			return true; // Full pass done.
		}
		$types   = self::post_types();
		$types[] = 'nav_menu_item';
		$ids     = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => 'publish',
				'posts_per_page'   => $batch,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'fields'           => 'ids',
				'suppress_filters' => false,
				'ldoc_after_id'    => $cursor,
			)
		);
		if ( empty( $ids ) ) {
			update_option( 'ldoc_scan_cursor', -1, false );
			update_option( 'ldoc_last_full_scan', time(), false );
			return true;
		}
		foreach ( $ids as $id ) {
			if ( 'nav_menu_item' === get_post_type( $id ) ) {
				self::scan_menu_item( $id );
			} else {
				self::scan_post( $id );
			}
		}
		update_option( 'ldoc_scan_cursor', (int) end( $ids ), false );
		return false;
	}

	/**
	 * Start a new full pass.
	 */
	public static function restart() {
		update_option( 'ldoc_scan_cursor', 0, false );
	}
}

add_filter(
	'posts_where',
	static function ( $where, $query ) {
		$after = $query->get( 'ldoc_after_id' );
		if ( '' !== $after && null !== $after ) {
			global $wpdb;
			$where .= $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", (int) $after );
		}
		return $where;
	},
	10,
	2
);
