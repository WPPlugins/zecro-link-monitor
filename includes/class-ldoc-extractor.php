<?php
/**
 * Pulls links out of HTML.
 *
 * @package ZecroLinkMonitor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Link extraction and URL normalizing.
 */
class LDOC_Extractor {

	/**
	 * Extract <a href> links from HTML.
	 *
	 * @param string $html HTML.
	 * @return array List of array( url, anchor ). Unique by URL.
	 */
	public static function from_html( $html ) {
		$out = array();
		if ( ! is_string( $html ) || false === stripos( $html, '<a' ) ) {
			return $out;
		}
		if ( preg_match_all( '#<a\s[^>]*>(.*?)</a>#is', $html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $match ) {
				$p = new WP_HTML_Tag_Processor( $match[0] );
				if ( ! $p->next_tag( 'a' ) ) {
					continue;
				}
				$href = $p->get_attribute( 'href' );
				$url  = is_string( $href ) ? self::normalize( $href ) : '';
				if ( '' === $url || isset( $out[ $url ] ) ) {
					continue;
				}
				$anchor      = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $match[1] ) ) );
				$out[ $url ] = array(
					'url'    => $url,
					'anchor' => html_entity_decode( $anchor, ENT_QUOTES, 'UTF-8' ),
				);
			}
		}
		return array_values( $out );
	}

	/**
	 * Turn an href into an absolute http(s) URL, or '' when it should be skipped.
	 *
	 * @param string $href Raw href.
	 * @return string
	 */
	public static function normalize( $href ) {
		$href = trim( html_entity_decode( $href, ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $href || '#' === $href[0] ) {
			return '';
		}
		if ( preg_match( '#^([a-z][a-z0-9+.-]*):#i', $href, $s ) && ! in_array( strtolower( $s[1] ), array( 'http', 'https' ), true ) ) {
			return ''; // mailto:, tel:, javascript:, data: and so on.
		}
		if ( 0 === strpos( $href, '//' ) ) {
			$href = ( is_ssl() ? 'https:' : 'http:' ) . $href;
		} elseif ( ! preg_match( '#^https?://#i', $href ) ) {
			$home = untrailingslashit( home_url() );
			if ( '/' === $href[0] ) {
				$parts = wp_parse_url( $home );
				$href  = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . $href;
			} else {
				$href = $home . '/' . $href;
			}
		}
		$hash = strpos( $href, '#' );
		if ( false !== $hash ) {
			$href = substr( $href, 0, $hash );
		}
		$href = esc_url_raw( $href, array( 'http', 'https' ) );
		/**
		 * Filter a normalized URL. Return '' to skip it.
		 *
		 * @since 1.0.0
		 * @param string $href URL.
		 */
		return (string) apply_filters( 'link_doctor_normalize_url', $href );
	}
}
