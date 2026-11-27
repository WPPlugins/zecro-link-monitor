<?php
/**
 * Admin screen: Tools > Zecro Link Monitor.
 *
 * @package ZecroLinkMonitor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI and actions.
 */
class LDOC_Admin {

	const SLUG = 'zecro-link-monitor';

	/**
	 * Hook suffix returned by add_management_page().
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_ldoc_action', array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_post_ldoc_scan', array( __CLASS__, 'handle_scan' ) );
		add_action( 'admin_post_ldoc_consent', array( __CLASS__, 'handle_consent' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LDOC_FILE ), array( __CLASS__, 'plugin_links' ) );
	}

	/**
	 * Capability for the screen.
	 *
	 * @return string
	 */
	public static function cap() {
		/**
		 * Filter the capability needed to see the Zecro Link Monitor report.
		 *
		 * @since 1.0.0
		 * @param string $cap Capability.
		 */
		return (string) apply_filters( 'link_doctor_capability', 'edit_others_posts' );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		$counts = LDOC_DB::counts();
		$bubble = ! empty( $counts['broken'] ) ? ' <span class="awaiting-mod">' . absint( $counts['broken'] ) . '</span>' : '';
		self::$hook_suffix = (string) add_management_page(
			__( 'Zecro Link Monitor', 'zecro-link-monitor' ),
			__( 'Zecro Link Monitor', 'zecro-link-monitor' ) . $bubble,
			self::cap(),
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function plugin_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Report', 'zecro-link-monitor' ) . '</a>' );
		return $links;
	}

	/**
	 * Report URL.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'tools.php' ) );
	}

	/**
	 * CSS/JS on this plugin's own screens only, matched by hook suffix.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		$screens = array_filter(
			array(
				self::$hook_suffix,
				'tools_page_' . self::SLUG,
			)
		);
		if ( ! in_array( $hook, $screens, true ) ) {
			return;
		}
		wp_enqueue_style( 'ldoc-admin', plugins_url( 'assets/admin.css', LDOC_FILE ), array(), LDOC_VERSION );
		wp_enqueue_script( 'ldoc-admin', plugins_url( 'assets/admin.js', LDOC_FILE ), array(), LDOC_VERSION, true );
		wp_localize_script(
			'ldoc-admin',
			'ldocAdmin',
			array(
				'editPrompt'    => __( 'New URL for this link:', 'zecro-link-monitor' ),
				'unlinkConfirm' => __( 'Remove this link? The link text stays in your content.', 'zecro-link-monitor' ),
			)
		);
	}

	/**
	 * Run a row action.
	 */
	public static function handle_action() {
		$id = isset( $_REQUEST['link'] ) ? absint( $_REQUEST['link'] ) : 0;
		check_admin_referer( 'ldoc_action_' . $id );
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'zecro-link-monitor' ), 403 );
		}
		$do     = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		$result = new WP_Error( 'ldoc_unknown', __( 'Unknown action.', 'zecro-link-monitor' ) );
		switch ( $do ) {
			case 'unlink':
				$result = LDOC_Editor::unlink( $id );
				break;
			case 'fixed':
				$result = LDOC_Editor::mark_fixed( $id );
				break;
			case 'recheck':
				$result = LDOC_Editor::recheck( $id );
				break;
			case 'edit':
				$new    = isset( $_REQUEST['new_url'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['new_url'] ) ) : '';
				$result = LDOC_Editor::edit( $id, $new );
				break;
			default:
				/**
				 * Handle a custom row action added by an add-on. Return true or WP_Error.
				 *
				 * @since 1.0.0
				 * @param WP_Error $result Default error.
				 * @param string   $do     Action key.
				 * @param int      $id     Row ID.
				 */
				$result = apply_filters( 'link_doctor_handle_action', $result, $do, $id );
		}
		$back = isset( $_REQUEST['_wp_http_referer'] ) ? esc_url_raw( wp_unslash( $_REQUEST['_wp_http_referer'] ) ) : self::page_url();
		$back = remove_query_arg( array( 'ldoc_msg', 'ldoc_err' ), $back );
		if ( is_wp_error( $result ) ) {
			$back = add_query_arg( 'ldoc_err', rawurlencode( $result->get_error_message() ), $back );
		} else {
			$back = add_query_arg( 'ldoc_msg', $do, $back );
		}
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Start a one-time scan and check. Clicking this button is explicit consent
	 * for that run only; it does not turn on automatic background checks.
	 */
	public static function handle_scan() {
		check_admin_referer( 'ldoc_scan' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'zecro-link-monitor' ), 403 );
		}
		// One batch per click. Restart only when a previous full pass has finished,
		// so a later click continues instead of starting over.
		if ( (int) get_option( 'ldoc_scan_cursor', 0 ) < 0 ) {
			LDOC_Scanner::restart();
		}
		LDOC_Cron::run_soon();
		wp_safe_redirect( self::page_url( array( 'ldoc_msg' => 'scan' ) ) );
		exit;
	}

	/**
	 * Save the automatic-check opt-in. Off unschedules the cron.
	 */
	public static function handle_consent() {
		check_admin_referer( 'ldoc_consent' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'zecro-link-monitor' ), 403 );
		}
		$enabled = isset( $_POST['ldoc_auto_checks'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['ldoc_auto_checks'] ) );
		LDOC_Cron::set_auto_consent( $enabled );
		$msg = $enabled ? 'consent_on' : 'consent_off';
		wp_safe_redirect( self::page_url( array( 'ldoc_msg' => $msg ) ) );
		exit;
	}

	/**
	 * Sanitized Zecro Link Monitor Pro URL, or empty when the value is not a valid http(s) URL.
	 *
	 * @return string
	 */
	public static function pro_url() {
		$url = defined( 'LDOC_PRO_URL' ) ? (string) LDOC_PRO_URL : '';
		return (string) esc_url( $url, array( 'http', 'https' ) );
	}

	/**
	 * One unobtrusive Get Pro line on this screen only.
	 */
	private static function render_pro_link() {
		if ( defined( 'LDOCP_VERSION' ) ) {
			return;
		}
		$url = self::pro_url();
		if ( '' === $url ) {
			return;
		}
		echo '<p class="description ldoc-pro-link">';
		echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">';
		esc_html_e( 'Get the Pro version', 'zecro-link-monitor' );
		echo '</a>';
		echo ' ';
		esc_html_e( 'adds a daily or weekly broken-link email, CSV export, and broken-image checks.', 'zecro-link-monitor' );
		echo '</p>';
	}

	/**
	 * Render the screen.
	 */
	public static function render() {
		if ( ! current_user_can( self::cap() ) ) {
			return;
		}
		require_once LDOC_DIR . 'includes/class-ldoc-list-table.php';
		$counts  = LDOC_DB::counts();
		$table   = new LDOC_List_Table();
		$table->prepare_items();
		$notices = array(
			'unlink'      => __( 'Link removed. The text was kept.', 'zecro-link-monitor' ),
			'fixed'       => __( 'Marked as fixed.', 'zecro-link-monitor' ),
			'recheck'     => __( 'Link checked again.', 'zecro-link-monitor' ),
			'edit'        => __( 'Link updated.', 'zecro-link-monitor' ),
			'scan'        => __( 'One-time check started: up to 20 posts are scanned and up to 10 linked URLs requested in the background. Click Check now again to continue, or turn on automatic checks above.', 'zecro-link-monitor' ),
			'consent_on'  => __( 'Automatic background checks are on. The plugin will request the URLs linked from this site on a schedule.', 'zecro-link-monitor' ),
			'consent_off' => __( 'Automatic background checks are off. Scheduled requests have been stopped.', 'zecro-link-monitor' ),
		);
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$msg = isset( $_GET['ldoc_msg'] ) ? sanitize_key( wp_unslash( $_GET['ldoc_msg'] ) ) : '';
		$err = isset( $_GET['ldoc_err'] ) ? sanitize_text_field( wp_unslash( $_GET['ldoc_err'] ) ) : '';
		// phpcs:enable
		$cursor  = (int) get_option( 'ldoc_scan_cursor', 0 );
		$pending = isset( $counts['pending'] ) ? $counts['pending'] : 0;
		$last    = (int) get_option( 'ldoc_last_run', 0 );
		$auto    = LDOC_Cron::has_auto_consent();
		?>
		<div class="wrap ldoc-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Zecro Link Monitor', 'zecro-link-monitor' ); ?></h1>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ldoc-inline">
				<input type="hidden" name="action" value="ldoc_scan" />
				<?php wp_nonce_field( 'ldoc_scan' ); ?>
				<button type="submit" class="page-title-action"><?php esc_html_e( 'Check now', 'zecro-link-monitor' ); ?></button>
			</form>
			<?php endif; ?>
			<hr class="wp-header-end" />
			<?php if ( $msg && isset( $notices[ $msg ] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notices[ $msg ] ); ?></p></div>
			<?php endif; ?>
			<?php if ( $err ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $err ); ?></p></div>
			<?php endif; ?>

			<div class="ldoc-consent">
				<h2><?php esc_html_e( 'Link checks', 'zecro-link-monitor' ); ?></h2>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<p>
					<?php esc_html_e( 'This plugin requests the URLs linked from this site (pages on this site and other sites you have linked to) only after you agree. It does not contact those addresses when you activate the plugin.', 'zecro-link-monitor' ); ?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ldoc_consent" />
					<?php wp_nonce_field( 'ldoc_consent' ); ?>
					<label for="ldoc_auto_checks">
						<input type="checkbox" name="ldoc_auto_checks" id="ldoc_auto_checks" value="1" <?php checked( $auto ); ?> />
						<?php esc_html_e( 'Automatically check links in the background', 'zecro-link-monitor' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'When this is on, the plugin periodically requests the URLs linked from this site to see whether they still work. Leave it off if you do not want those automatic requests. You can turn it off at any time; automatic checks then stop and the scheduled task is removed. Clicking Check now or Recheck runs a check once and does not turn this setting on.', 'zecro-link-monitor' ); ?>
					</p>
					<?php submit_button( __( 'Save check settings', 'zecro-link-monitor' ), 'secondary', 'submit', false ); ?>
				</form>
				<?php else : ?>
				<p>
					<?php
					echo $auto
						? esc_html__( 'Automatic background checks are on. Only an administrator can change this.', 'zecro-link-monitor' )
						: esc_html__( 'Automatic background checks are off. Only an administrator can change this.', 'zecro-link-monitor' );
					?>
				</p>
				<?php endif; ?>
			</div>

			<div class="ldoc-cards">
				<div class="ldoc-card ldoc-broken"><span class="ldoc-num"><?php echo absint( $counts['broken'] ); ?></span><?php esc_html_e( 'Broken', 'zecro-link-monitor' ); ?></div>
				<div class="ldoc-card ldoc-unverified"><span class="ldoc-num"><?php echo absint( $counts['unverified'] ); ?></span><?php esc_html_e( 'Unverified', 'zecro-link-monitor' ); ?></div>
				<div class="ldoc-card ldoc-ok"><span class="ldoc-num"><?php echo absint( $counts['ok'] ); ?></span><?php esc_html_e( 'Working', 'zecro-link-monitor' ); ?></div>
				<div class="ldoc-card ldoc-pending"><span class="ldoc-num"><?php echo absint( $pending ); ?></span><?php esc_html_e( 'Waiting to check', 'zecro-link-monitor' ); ?></div>
			</div>
			<p class="description">
				<?php
				if ( $auto && $cursor >= 0 ) {
					esc_html_e( 'Scanning your content in small batches.', 'zecro-link-monitor' );
				} elseif ( ! $auto && $cursor >= 0 ) {
					esc_html_e( 'Content scan not finished. Click Check now to continue, or turn on automatic checks.', 'zecro-link-monitor' );
				} else {
					esc_html_e( 'Content scan complete.', 'zecro-link-monitor' );
				}
				echo ' ';
				if ( $last ) {
					/* translators: %s: human time difference, e.g. "3 mins". */
					echo esc_html( sprintf( __( 'Last background run: %s ago.', 'zecro-link-monitor' ), human_time_diff( $last ) ) );
				}
				echo ' ';
				esc_html_e( '"Unverified" means the other site blocked our automated check, so open the link yourself to confirm.', 'zecro-link-monitor' );
				?>
			</p>

			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
				<?php
				$table->views();
				$table->search_box( __( 'Search links', 'zecro-link-monitor' ), 'ldoc-search' );
				$table->display();
				?>
			</form>
			<?php
			self::render_pro_link();
			/**
			 * Fires below the report. Add-ons can add panels here.
			 *
			 * @since 1.0.0
			 * @param array $counts Counts by status.
			 */
			do_action( 'link_doctor_after_report', $counts );
			?>
		</div>
		<?php
	}
}
