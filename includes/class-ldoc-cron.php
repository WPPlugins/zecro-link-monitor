<?php
/**
 * Background work on WP-Cron, throttled.
 *
 * @package ZecroLinkMonitor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cron runner.
 */
class LDOC_Cron {

	const HOOK = 'ldoc_tick';

	const HOOK_NOW = 'ldoc_tick_now';

	const OPTION_AUTO = 'ldoc_auto_checks';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		add_action( self::HOOK, array( __CLASS__, 'tick' ) );
		add_action( self::HOOK_NOW, array( __CLASS__, 'tick' ) );
		self::sync_schedule();
	}

	/**
	 * Whether an administrator has opted in to automatic background checks.
	 *
	 * @return bool
	 */
	public static function has_auto_consent() {
		return '1' === (string) get_option( self::OPTION_AUTO, '0' );
	}

	/**
	 * Save the automatic-check opt-in and schedule or clear events.
	 *
	 * @param bool $enabled Whether automatic checks are allowed.
	 */
	public static function set_auto_consent( $enabled ) {
		update_option( self::OPTION_AUTO, $enabled ? '1' : '0', false );
		if ( $enabled ) {
			self::schedule_auto();
		} else {
			self::unschedule();
		}
	}

	/**
	 * Keep the recurring event in sync with the opt-in.
	 *
	 * Does not schedule anything when consent is off, including after an
	 * upgrade from a version that scheduled checks on activation.
	 */
	public static function sync_schedule() {
		if ( self::has_auto_consent() ) {
			self::schedule_auto();
		} else {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Schedule the recurring background check, if it is not already scheduled.
	 */
	public static function schedule_auto() {
		if ( ! self::has_auto_consent() ) {
			return;
		}
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'ldoc_five_minutes', self::HOOK );
		}
	}

	/**
	 * Clear the recurring event and any queued one-time run.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::HOOK_NOW );
	}

	/**
	 * Five minute interval.
	 *
	 * @param array $s Schedules.
	 * @return array
	 */
	public static function schedules( $s ) {
		if ( ! is_array( $s ) ) {
			$s = array();
		}
		// Do not translate before init (WP 6.7 just-in-time textdomain notice).
		$label = 'Every 5 minutes (Zecro Link Monitor)';
		if ( did_action( 'init' ) ) {
			$label = __( 'Every 5 minutes (Zecro Link Monitor)', 'zecro-link-monitor' );
		}
		$s['ldoc_five_minutes'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => $label,
		);
		return $s;
	}

	/**
	 * Activation: create the table only. Do not schedule checks or contact other sites.
	 */
	public static function activate() {
		LDOC_DB::install();
		if ( ! self::has_auto_consent() ) {
			self::unschedule();
		}
	}

	/**
	 * Deactivation: always clear scheduled events.
	 */
	public static function deactivate() {
		self::unschedule();
	}

	/**
	 * Queue a run in the background right away, so the admin screen never waits on link checks.
	 *
	 * Call this only after an administrator has clicked Check now (explicit one-time consent).
	 */
	public static function run_soon() {
		if ( ! wp_next_scheduled( self::HOOK_NOW ) ) {
			wp_schedule_single_event( time(), self::HOOK_NOW );
		}
		spawn_cron();
	}

	/**
	 * Throttle settings.
	 *
	 * @return array
	 */
	public static function limits() {
		/**
		 * Filter throttle settings.
		 *
		 * @since 1.0.0
		 * @param array $limits scan_batch (posts per run), check_batch (URLs per run),
		 *                      per_host (URLs per host per run), time_budget (seconds), pause_ms.
		 */
		return apply_filters(
			'link_doctor_limits',
			array(
				'scan_batch'  => 20,
				'check_batch' => 10,
				'per_host'    => 2,
				'time_budget' => 20,
				'pause_ms'    => 300,
			)
		);
	}

	/**
	 * One background run: scan a batch, then check a few URLs.
	 *
	 * Recurring ticks require the automatic-check opt-in. A manual Check now
	 * run (HOOK_NOW) or an explicit $manual = true call is treated as consent for that run only.
	 *
	 * @param bool $manual Whether this is a one-time run approved by an administrator.
	 */
	public static function tick( $manual = false ) {
		$manual = $manual || ( self::HOOK_NOW === current_filter() );
		if ( ! $manual && ! self::has_auto_consent() ) {
			wp_clear_scheduled_hook( self::HOOK );
			return;
		}
		if ( get_transient( 'ldoc_lock' ) ) {
			return;
		}
		set_transient( 'ldoc_lock', 1, 2 * MINUTE_IN_SECONDS );
		$limits = self::limits();
		$start  = microtime( true );

		LDOC_Scanner::scan_batch( (int) $limits['scan_batch'] );
		// Start a fresh pass weekly to catch edits made outside the editor.
		if ( (int) get_option( 'ldoc_scan_cursor', 0 ) < 0 && time() - (int) get_option( 'ldoc_last_full_scan', 0 ) > WEEK_IN_SECONDS ) {
			LDOC_Scanner::restart();
		}

		$hosts   = array();
		$checked = 0;
		$due     = LDOC_DB::due_urls( (int) $limits['check_batch'] * 3 );
		foreach ( $due as $i => $due_row ) {
			if ( $i > 0 && ( microtime( true ) - $start ) > (int) $limits['time_budget'] ) {
				break;
			}
			if ( $checked >= (int) $limits['check_batch'] ) {
				break;
			}
			$host = (string) wp_parse_url( $due_row['url'], PHP_URL_HOST );
			if ( isset( $hosts[ $host ] ) && $hosts[ $host ] >= (int) $limits['per_host'] ) {
				continue; // Be polite to each site.
			}
			$hosts[ $host ] = isset( $hosts[ $host ] ) ? $hosts[ $host ] + 1 : 1;
			++$checked;
			LDOC_DB::save_result( $due_row['url_hash'], LDOC_Checker::check( $due_row['url'], (int) $due_row['fail_count'] ) );
			usleep( 1000 * (int) $limits['pause_ms'] );
		}
		update_option( 'ldoc_last_run', time(), false );
		delete_transient( 'ldoc_lock' );
	}
}
