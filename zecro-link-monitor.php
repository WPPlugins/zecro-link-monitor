<?php
/**
 * Plugin Name:       Zecro Link Monitor
 * Plugin URI:        https://wordpress.org/plugins/zecro-link-monitor/
 * Description:       Find and fix broken links and 404s on your WordPress site.
 * Version:           1.0.4
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Zecro LLC
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       zecro-link-monitor
 *
 * @package ZecroLinkMonitor
 */

defined( 'ABSPATH' ) || exit;

define( 'LDOC_VERSION', '1.0.4' );
define( 'LDOC_FILE', __FILE__ );
define( 'LDOC_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Purchase URL for Zecro Link Monitor Pro.
 *
 * The report-screen Get Pro link is shown only when this value
 * is a valid http(s) URL and Zecro Link Monitor Pro is not already loaded.
 * You can override this constant in wp-config.php.
 */
if ( ! defined( 'LDOC_PRO_URL' ) ) {
	define( 'LDOC_PRO_URL', 'https://payhip.com/b/8EryD' );
}

require_once LDOC_DIR . 'includes/class-ldoc-db.php';
require_once LDOC_DIR . 'includes/class-ldoc-extractor.php';
require_once LDOC_DIR . 'includes/class-ldoc-checker.php';
require_once LDOC_DIR . 'includes/class-ldoc-scanner.php';
require_once LDOC_DIR . 'includes/class-ldoc-editor.php';
require_once LDOC_DIR . 'includes/class-ldoc-cron.php';
require_once LDOC_DIR . 'includes/functions.php';

if ( is_admin() ) {
	require_once LDOC_DIR . 'includes/class-ldoc-admin.php';
}

register_activation_hook( __FILE__, array( 'LDOC_Cron', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'LDOC_Cron', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		LDOC_DB::maybe_upgrade();
		LDOC_Cron::init();
		LDOC_Scanner::init();
		if ( is_admin() ) {
			LDOC_Admin::init();
		}
		/**
		 * Fires once Zecro Link Monitor is fully loaded. Add-ons should hook here.
		 *
		 * @since 1.0.0
		 */
		do_action( 'link_doctor_loaded' );
	}
);
