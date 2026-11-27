<?php
/**
 * Report table.
 *
 * @package ZecroLinkMonitor
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * List of links.
 */
class LDOC_List_Table extends WP_List_Table {

	/**
	 * Current status filter.
	 *
	 * @var string
	 */
	private $status = 'broken';

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'link',
				'plural'   => 'links',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		/**
		 * Filter report columns. Add-ons render custom columns with the
		 * link_doctor_column_{name} filter.
		 *
		 * @since 1.0.0
		 * @param array $columns Columns.
		 */
		return apply_filters(
			'link_doctor_columns',
			array(
				'url'    => __( 'URL', 'zecro-link-monitor' ),
				'status' => __( 'Status', 'zecro-link-monitor' ),
				'anchor' => __( 'Link text', 'zecro-link-monitor' ),
				'source' => __( 'Found in', 'zecro-link-monitor' ),
				'when'   => __( 'Last checked', 'zecro-link-monitor' ),
			)
		);
	}

	/**
	 * Load rows.
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$status       = isset( $_GET['ldoc_status'] ) ? sanitize_key( wp_unslash( $_GET['ldoc_status'] ) ) : 'broken';
		$search       = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		$this->status = ( 'all' === $status || in_array( $status, LDOC_DB::STATUSES, true ) ) ? $status : 'broken';
		$per_page     = 20;
		list( $rows, $total ) = LDOC_DB::query(
			array(
				'status'   => $this->status,
				'search'   => $search,
				'per_page' => $per_page,
				'page'     => $this->get_pagenum(),
			)
		);
		$this->items           = $rows;
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Status filter links.
	 *
	 * @return array
	 */
	protected function get_views() {
		$counts = LDOC_DB::counts();
		$labels = array(
			'broken'     => __( 'Broken', 'zecro-link-monitor' ),
			'unverified' => __( 'Unverified', 'zecro-link-monitor' ),
			'pending'    => __( 'Waiting', 'zecro-link-monitor' ),
			'ok'         => __( 'Working', 'zecro-link-monitor' ),
			'fixed'      => __( 'Marked fixed', 'zecro-link-monitor' ),
			'all'        => __( 'All', 'zecro-link-monitor' ),
		);
		$views  = array();
		foreach ( $labels as $key => $label ) {
			$views[ $key ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( LDOC_Admin::page_url( array( 'ldoc_status' => $key ) ) ),
				$key === $this->status ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				absint( $counts[ $key ] )
			);
		}
		return $views;
	}

	/**
	 * Empty message.
	 */
	public function no_items() {
		if ( 'broken' === $this->status ) {
			esc_html_e( 'No broken links found. Nice!', 'zecro-link-monitor' );
		} else {
			esc_html_e( 'Nothing here.', 'zecro-link-monitor' );
		}
	}

	/**
	 * Action URL.
	 *
	 * @param array  $item Row.
	 * @param string $do   Action.
	 * @return string
	 */
	private function action_url( $item, $do ) {
		$url = add_query_arg(
			array(
				'action'           => 'ldoc_action',
				'do'               => $do,
				'link'             => (int) $item['id'],
				'_wp_http_referer' => rawurlencode( remove_query_arg( array( 'ldoc_msg', 'ldoc_err' ) ) ),
			),
			admin_url( 'admin-post.php' )
		);
		return wp_nonce_url( $url, 'ldoc_action_' . (int) $item['id'] );
	}

	/**
	 * URL column with row actions.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_url( $item ) {
		$out = sprintf( '<a href="%1$s" target="_blank" rel="noopener noreferrer" class="ldoc-url">%2$s</a>', esc_url( $item['url'] ), esc_html( $item['url'] ) );
		if ( ! LDOC_Editor::can_edit( $item ) ) {
			return $out;
		}
		$actions = array(
			'edit'    => sprintf( '<a href="%s" class="ldoc-edit" data-url="%s">%s</a>', esc_url( $this->action_url( $item, 'edit' ) ), esc_attr( $item['url'] ), esc_html__( 'Edit URL', 'zecro-link-monitor' ) ),
			'unlink'  => sprintf( '<a href="%s" class="ldoc-unlink">%s</a>', esc_url( $this->action_url( $item, 'unlink' ) ), esc_html__( 'Unlink', 'zecro-link-monitor' ) ),
			'fixed'   => sprintf( '<a href="%s">%s</a>', esc_url( $this->action_url( $item, 'fixed' ) ), esc_html__( 'Mark as fixed', 'zecro-link-monitor' ) ),
			'recheck' => sprintf( '<a href="%s">%s</a>', esc_url( $this->action_url( $item, 'recheck' ) ), esc_html__( 'Recheck', 'zecro-link-monitor' ) ),
		);
		if ( 'menu' === $item['source_type'] ) {
			unset( $actions['unlink'] );
		}
		if ( 'fixed' === $item['status'] ) {
			unset( $actions['fixed'] );
		}
		/**
		 * Filter row actions. Handle custom keys with link_doctor_handle_action.
		 *
		 * @since 1.0.0
		 * @param array    $actions Actions HTML.
		 * @param array    $item    Row.
		 * @param callable $url_fn  Function( $do ) returning a nonced action URL.
		 */
		$actions = apply_filters(
			'link_doctor_row_actions',
			$actions,
			$item,
			function ( $do ) use ( $item ) {
				return $this->action_url( $item, sanitize_key( $do ) );
			}
		);
		return $out . $this->row_actions( $actions );
	}

	/**
	 * Status column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$labels = array(
			'broken'     => __( 'Broken', 'zecro-link-monitor' ),
			'unverified' => __( 'Unverified', 'zecro-link-monitor' ),
			'pending'    => __( 'Waiting', 'zecro-link-monitor' ),
			'ok'         => __( 'Working', 'zecro-link-monitor' ),
			'fixed'      => __( 'Marked fixed', 'zecro-link-monitor' ),
		);
		$label  = isset( $labels[ $item['status'] ] ) ? $labels[ $item['status'] ] : $item['status'];
		$out    = sprintf( '<span class="ldoc-pill ldoc-pill-%s">%s</span>', esc_attr( $item['status'] ), esc_html( $label ) );
		if ( '' !== $item['message'] && 'ok' !== $item['status'] ) {
			$out .= '<br /><span class="ldoc-msg">' . esc_html( $item['message'] ) . '</span>';
		}
		return $out;
	}

	/**
	 * Source column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_source( $item ) {
		$id = (int) $item['source_id'];
		if ( 'menu' === $item['source_type'] ) {
			return esc_html__( 'Menu item', 'zecro-link-monitor' ) . ': <a href="' . esc_url( admin_url( 'nav-menus.php' ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a>';
		}
		$title = get_the_title( $id );
		$title = '' === $title ? __( '(no title)', 'zecro-link-monitor' ) : $title;
		$edit  = get_edit_post_link( $id );
		return $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
	}

	/**
	 * Default columns.
	 *
	 * @param array  $item   Row.
	 * @param string $column Column.
	 * @return string
	 */
	protected function column_default( $item, $column ) {
		switch ( $column ) {
			case 'anchor':
				return esc_html( $item['anchor'] );
			case 'when':
				if ( empty( $item['last_checked'] ) ) {
					return esc_html__( 'Not yet', 'zecro-link-monitor' );
				}
				/* translators: %s: human time difference. */
				return esc_html( sprintf( __( '%s ago', 'zecro-link-monitor' ), human_time_diff( strtotime( $item['last_checked'] . ' UTC' ) ) ) );
		}
		/**
		 * Render a custom column.
		 *
		 * @since 1.0.0
		 * @param string $html Escaped HTML.
		 * @param array  $item Row.
		 */
		return (string) apply_filters( "link_doctor_column_{$column}", '', $item );
	}
}
