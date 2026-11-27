<?php
/**
 * Client to-do: ticks stored on the site, per period.
 *
 * The report JSON carries the list (client_todo[].id/title/done); the client's ticks
 * are stored in the option mme_seo_todo_{YYYY_MM} as { id: { done, by, at } } so that
 * re-importing a draft keeps them.
 *
 * @package MME_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores and toggles client to-do items.
 */
class MME_SEO_Client_Todo {

	const ACTION = 'mme_seo_todo';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * Option name for a period.
	 *
	 * @param string $period YYYY-MM.
	 * @return string
	 */
	public static function option_name( $period ) {
		return 'mme_seo_todo_' . str_replace( '-', '_', $period );
	}

	/**
	 * Who can tick items: client administrators (mme_seo_apply) and MME.
	 *
	 * @return bool
	 */
	public static function current_user_can_tick() {
		return current_user_can( MME_SEO_Install::CAP_APPLY ) || current_user_can( MME_SEO_Install::CAP_MANAGE );
	}

	/**
	 * Items of a period merged with stored ticks.
	 *
	 * @param array $row Period row with 'report'.
	 * @return array[] { id, title, detail, due, done, by, at }
	 */
	public static function items( array $row ) {
		$list  = isset( $row['report']['client_todo'] ) ? (array) $row['report']['client_todo'] : array();
		$state = get_option( self::option_name( $row['period'] ), array() );
		$state = is_array( $state ) ? $state : array();
		$out   = array();
		foreach ( $list as $item ) {
			$id   = $item['id'];
			$s    = isset( $state[ $id ] ) && is_array( $state[ $id ] ) ? $state[ $id ] : null;
			$out[] = array(
				'id'     => $id,
				'title'  => $item['title'],
				'detail' => isset( $item['detail'] ) ? $item['detail'] : '',
				'due'    => isset( $item['due'] ) ? $item['due'] : '',
				'done'   => $s ? ! empty( $s['done'] ) : ! empty( $item['done'] ),
				'by'     => $s && ! empty( $s['by'] ) ? (int) $s['by'] : 0,
				'at'     => $s && ! empty( $s['at'] ) ? $s['at'] : '',
			);
		}
		return $out;
	}

	/**
	 * Number of open items.
	 *
	 * @param array $row Period row.
	 * @return int
	 */
	public static function open_count( array $row ) {
		return count(
			array_filter(
				self::items( $row ),
				function ( $i ) {
					return ! $i['done'];
				}
			)
		);
	}

	/**
	 * admin-post handler: toggle one item.
	 */
	public static function handle() {
		$period = isset( $_POST['period'] ) ? sanitize_text_field( wp_unslash( $_POST['period'] ) ) : '';
		$id     = isset( $_POST['todo'] ) ? sanitize_key( wp_unslash( $_POST['todo'] ) ) : '';
		$done   = ! empty( $_POST['done'] );

		check_admin_referer( self::ACTION . '_' . $period . '_' . $id );
		if ( ! self::current_user_can_tick() ) {
			wp_die( esc_html__( 'Bạn không có quyền thực hiện thao tác này.', 'mme-seo-connector' ), 403 );
		}

		$row = MME_SEO_Periods::get_visible( $period );
		if ( ! $row ) {
			wp_die( esc_html__( 'Không tìm thấy kỳ báo cáo.', 'mme-seo-connector' ), 404 );
		}
		$ids = wp_list_pluck( isset( $row['report']['client_todo'] ) ? $row['report']['client_todo'] : array(), 'id' );
		if ( ! in_array( $id, $ids, true ) ) {
			wp_die( esc_html__( 'Không tìm thấy việc cần làm.', 'mme-seo-connector' ), 404 );
		}

		$option = self::option_name( $period );
		$state  = get_option( $option, array() );
		$state  = is_array( $state ) ? $state : array();
		$state[ $id ] = array(
			'done' => $done,
			'by'   => get_current_user_id(),
			'at'   => current_time( 'mysql', true ),
		);
		if ( false === get_option( $option, false ) ) {
			add_option( $option, $state, '', 'no' );
		} else {
			update_option( $option, $state, false );
		}

		wp_safe_redirect( add_query_arg( 'todo_saved', '1', MME_SEO_Dashboard::url( $period ) ) . '#mme-seo-todo' );
		exit;
	}
}
