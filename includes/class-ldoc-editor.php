<?php
/**
 * Changes links inside content: unlink, edit URL, mark fixed.
 *
 * @package ZecroLinkMonitor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Content editor.
 */
class LDOC_Editor {

	/**
	 * Whether the current user may change a row's source.
	 *
	 * @param array $row Link row.
	 * @return bool
	 */
	public static function can_edit( array $row ) {
		return current_user_can( 'edit_post', (int) $row['source_id'] );
	}

	/**
	 * Does an href (as written in content) point to the stored URL?
	 *
	 * @param string $href Raw href.
	 * @param string $url  Normalized URL.
	 * @return bool
	 */
	private static function matches( $href, $url ) {
		return is_string( $href ) && LDOC_Extractor::normalize( $href ) === $url;
	}

	/**
	 * Replace a URL in HTML. Returns the new HTML.
	 *
	 * @param string $html    HTML.
	 * @param string $url     Old normalized URL.
	 * @param string $new_url New URL.
	 * @return string
	 */
	public static function replace_in_html( $html, $url, $new_url ) {
		$p = new WP_HTML_Tag_Processor( $html );
		while ( $p->next_tag( 'a' ) ) {
			if ( self::matches( $p->get_attribute( 'href' ), $url ) ) {
				$p->set_attribute( 'href', $new_url );
			}
		}
		return $p->get_updated_html();
	}

	/**
	 * Remove <a> tags pointing at a URL but keep their text.
	 *
	 * @param string $html HTML.
	 * @param string $url  Normalized URL.
	 * @return string
	 */
	public static function unlink_in_html( $html, $url ) {
		return preg_replace_callback(
			'#<a\s[^>]*>(.*?)</a>#is',
			static function ( $m ) use ( $url ) {
				$p = new WP_HTML_Tag_Processor( $m[0] );
				if ( $p->next_tag( 'a' ) && self::matches( $p->get_attribute( 'href' ), $url ) ) {
					return $m[1];
				}
				return $m[0];
			},
			$html
		);
	}

	/**
	 * Change a link's URL everywhere in its source.
	 *
	 * @param int    $id      Row ID.
	 * @param string $new_url New URL.
	 * @return true|WP_Error
	 */
	public static function edit( $id, $new_url ) {
		$row = LDOC_DB::get( $id );
		if ( ! $row || ! self::can_edit( $row ) ) {
			return new WP_Error( 'ldoc_forbidden', __( 'You cannot edit this link.', 'zecro-link-monitor' ) );
		}
		$new_url = esc_url_raw( trim( $new_url ), array( 'http', 'https' ) );
		if ( '' === $new_url ) {
			return new WP_Error( 'ldoc_bad_url', __( 'Please enter a valid http or https URL.', 'zecro-link-monitor' ) );
		}
		if ( 'menu' === $row['source_type'] ) {
			update_post_meta( (int) $row['source_id'], '_menu_item_url', $new_url );
			LDOC_Scanner::scan_menu_item( (int) $row['source_id'] );
		} else {
			$post = get_post( (int) $row['source_id'] );
			if ( ! $post ) {
				return new WP_Error( 'ldoc_missing', __( 'The post no longer exists.', 'zecro-link-monitor' ) );
			}
			wp_update_post(
				array(
					'ID'           => $post->ID,
					'post_content' => wp_slash( self::replace_in_html( $post->post_content, $row['url'], $new_url ) ),
				)
			);
			LDOC_Scanner::scan_post( $post->ID ); // save_post also does this; harmless.
		}
		/** This action is documented in includes/class-ldoc-editor.php */
		do_action( 'link_doctor_link_edited', $row, $new_url );
		return true;
	}

	/**
	 * Remove a link but keep its text.
	 *
	 * @param int $id Row ID.
	 * @return true|WP_Error
	 */
	public static function unlink( $id ) {
		$row = LDOC_DB::get( $id );
		if ( ! $row || ! self::can_edit( $row ) ) {
			return new WP_Error( 'ldoc_forbidden', __( 'You cannot edit this link.', 'zecro-link-monitor' ) );
		}
		if ( 'menu' === $row['source_type'] ) {
			return new WP_Error( 'ldoc_menu', __( 'Menu links cannot be unlinked here. Edit the URL or remove the item under Appearance > Menus.', 'zecro-link-monitor' ) );
		}
		$post = get_post( (int) $row['source_id'] );
		if ( $post ) {
			wp_update_post(
				array(
					'ID'           => $post->ID,
					'post_content' => wp_slash( self::unlink_in_html( $post->post_content, $row['url'] ) ),
				)
			);
		}
		LDOC_DB::delete( $id );
		do_action( 'link_doctor_link_unlinked', $row );
		return true;
	}

	/**
	 * Mark as fixed. The row stays fixed until the link is removed from its content or rechecked by hand.
	 *
	 * @param int $id Row ID.
	 * @return true|WP_Error
	 */
	public static function mark_fixed( $id ) {
		$row = LDOC_DB::get( $id );
		if ( ! $row || ! self::can_edit( $row ) ) {
			return new WP_Error( 'ldoc_forbidden', __( 'You cannot edit this link.', 'zecro-link-monitor' ) );
		}
		LDOC_DB::update(
			$id,
			array(
				'status'       => 'fixed',
				'last_checked' => current_time( 'mysql', true ),
			)
		);
		return true;
	}

	/**
	 * Queue a recheck soon.
	 *
	 * @param int $id Row ID.
	 * @return true|WP_Error
	 */
	public static function recheck( $id ) {
		$row = LDOC_DB::get( $id );
		if ( ! $row || ! self::can_edit( $row ) ) {
			return new WP_Error( 'ldoc_forbidden', __( 'You cannot edit this link.', 'zecro-link-monitor' ) );
		}
		$result = LDOC_Checker::check( $row['url'], 0 );
		LDOC_DB::save_result( $row['url_hash'], $result, (int) $row['id'] );
		return true;
	}
}
