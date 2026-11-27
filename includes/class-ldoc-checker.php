<?php
/**
 * Checks a URL and classifies the result conservatively.
 *
 * @package ZecroLinkMonitor
 */

defined( 'ABSPATH' ) || exit;

/**
 * URL checker.
 */
class LDOC_Checker {

	/**
	 * Generic User-Agent. Does not include the site URL (Guideline 7).
	 *
	 * @return string
	 */
	public static function user_agent() {
		return 'BrokenLinkMonitor/' . LDOC_VERSION;
	}

	/**
	 * Check one URL.
	 *
	 * @param string $url        URL.
	 * @param int    $fail_count Previous consecutive failures.
	 * @return array status, code, message, fail_count, recheck_in.
	 */
	public static function check( $url, $fail_count = 0 ) {
		$args = array(
			'timeout'             => (int) apply_filters( 'link_doctor_timeout', 10 ),
			'redirection'         => 5,
			'user-agent'          => self::user_agent(),
			'sslverify'           => true,
			'limit_response_size' => 4096,
		);
		$response = wp_safe_remote_head( $url, $args );
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		// Many servers mishandle HEAD; confirm anything that is not a success with GET.
		if ( $code < 200 || $code >= 400 ) {
			$response = wp_safe_remote_get( $url, $args );
			$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		}
		$error = '';
		if ( is_wp_error( $response ) ) {
			// WordPress refuses hosts that do not resolve or point to a private network.
			$error = 'http_request_failed' === $response->get_error_code() && false === stripos( $response->get_error_message(), 'valid URL' )
				? $response->get_error_message()
				: __( 'Could not reach this address', 'zecro-link-monitor' );
		}
		$result = self::classify( $code, $error, (int) $fail_count );
		/**
		 * Filter a check result before it is saved.
		 *
		 * @since 1.0.0
		 * @param array  $result Result.
		 * @param string $url    URL.
		 */
		$result = apply_filters( 'link_doctor_check_result', $result, $url );
		/**
		 * Fires after a URL has been checked.
		 *
		 * @since 1.0.0
		 * @param string $url    URL.
		 * @param array  $result Result.
		 */
		do_action( 'link_doctor_link_checked', $url, $result );
		return $result;
	}

	/**
	 * Classify a response. A link is only reported broken when the answer is
	 * clear (404/410) or when a failure repeats on two separate checks.
	 *
	 * @param int    $code       HTTP code, 0 on network error.
	 * @param string $error      Network error text.
	 * @param int    $fail_count Previous consecutive failures.
	 * @return array
	 */
	public static function classify( $code, $error = '', $fail_count = 0 ) {
		$hour = HOUR_IN_SECONDS;
		if ( $code >= 200 && $code < 400 ) {
			return self::result( 'ok', $code, 'OK', 0, 7 * DAY_IN_SECONDS );
		}
		if ( in_array( $code, array( 404, 410 ), true ) ) {
			/* translators: %d: HTTP status code. */
			return self::result( 'broken', $code, sprintf( __( 'Not found (%d)', 'zecro-link-monitor' ), $code ), $fail_count + 1, DAY_IN_SECONDS );
		}
		// Bot protection and rate limits do not mean the page is gone.
		if ( in_array( $code, array( 401, 403, 405, 406, 429, 999 ), true ) ) {
			/* translators: %d: HTTP status code. */
			return self::result( 'unverified', $code, sprintf( __( 'Site blocked the automated check (%d). Open it to confirm.', 'zecro-link-monitor' ), $code ), 0, 3 * DAY_IN_SECONDS );
		}
		$fails = $fail_count + 1;
		if ( 0 === $code ) {
			$timeout = false !== stripos( (string) $error, 'timed out' );
			$message = $timeout ? __( 'Timed out', 'zecro-link-monitor' ) : __( 'Could not connect to this site', 'zecro-link-monitor' );
		} else {
			/* translators: %d: HTTP status code. */
			$message = sprintf( __( 'Server error (%d)', 'zecro-link-monitor' ), $code );
			$timeout = false;
		}
		// Timeouts and server errors are often temporary: need 2 failures (3 for timeouts), spaced out.
		$needed = $timeout ? 3 : 2;
		if ( $fails >= $needed ) {
			return self::result( 'broken', $code, $message, $fails, DAY_IN_SECONDS );
		}
		return self::result( 'pending', $code, $message, $fails, 6 * $hour );
	}

	/**
	 * Build a result array.
	 *
	 * @param string $status  Status.
	 * @param int    $code    Code.
	 * @param string $message Message.
	 * @param int    $fails   Fail count.
	 * @param int    $recheck Seconds to next check.
	 * @return array
	 */
	private static function result( $status, $code, $message, $fails, $recheck ) {
		return array(
			'status'     => $status,
			'code'       => (int) $code,
			'message'    => $message,
			'fail_count' => (int) $fails,
			'recheck_in' => (int) $recheck,
		);
	}
}
