<?php
/**
 * Report periods: validate, store, read, publish.
 *
 * @package MME_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Storage and lifecycle of report periods (draft → published).
 */
class MME_SEO_Periods {

	const STATUS_DRAFT     = 'draft';
	const STATUS_PUBLISHED = 'published';
	const MAX_BYTES        = 2097152; // 2 MB.
	const PERIOD_REGEX     = '/^\d{4}-(0[1-9]|1[0-2])$/';

	/**
	 * Whether a string is a valid period key (YYYY-MM).
	 *
	 * @param mixed $period Value.
	 * @return bool
	 */
	public static function is_period( $period ) {
		return is_string( $period ) && 1 === preg_match( self::PERIOD_REGEX, $period );
	}

	/**
	 * Validate a report JSON string.
	 *
	 * @param string $json Raw JSON.
	 * @return array{0: stdClass|null, 1: string[]} Decoded data (objects) and errors.
	 */
	public static function validate_json( $json ) {
		if ( strlen( $json ) > self::MAX_BYTES ) {
			return array( null, array( sprintf( 'File vượt quá giới hạn %d MB.', self::MAX_BYTES / 1048576 ) ) );
		}

		$data = json_decode( $json );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return array( null, array( 'JSON không hợp lệ: ' . json_last_error_msg() ) );
		}

		$errors = MME_SEO_Schema_Validator::report_period_v1()->validate( $data );
		if ( $errors ) {
			return array( null, $errors );
		}

		return array( $data, self::semantic_errors( $data ) );
	}

	/**
	 * Checks that JSON Schema cannot express.
	 *
	 * @param stdClass $data Report.
	 * @return string[]
	 */
	private static function semantic_errors( $data ) {
		$errors = array();
		$period = $data->period;

		if ( 0 !== strpos( $data->data_through, $period . '-' ) ) {
			$errors[] = "\$.data_through: {$data->data_through} không nằm trong kỳ {$period}";
		}

		if ( isset( $data->next_update_eta ) && null !== $data->next_update_eta && $data->next_update_eta <= $data->data_through ) {
			$errors[] = '$.next_update_eta: phải sau data_through';
		}

		foreach ( array( 'period_start', 'period_end' ) as $key ) {
			if ( isset( $data->$key ) && 0 !== strpos( $data->$key, $period . '-' ) ) {
				$errors[] = "\$.{$key}: {$data->$key} không nằm trong kỳ {$period}";
			}
		}
		if ( isset( $data->period_start, $data->period_end ) && $data->period_start > $data->period_end ) {
			$errors[] = '$.period_start: phải trước hoặc bằng period_end';
		}

		if ( ! empty( $data->client_todo ) ) {
			$ids = array();
			foreach ( $data->client_todo as $i => $todo ) {
				if ( isset( $ids[ $todo->id ] ) ) {
					$errors[] = "\$.client_todo[{$i}].id: trùng id \"{$todo->id}\"";
				}
				$ids[ $todo->id ] = true;
			}
		}

		if ( ! empty( $data->daily ) ) {
			$seen = array();
			foreach ( $data->daily as $i => $day ) {
				if ( 0 !== strpos( $day->date, $period . '-' ) ) {
					$errors[] = "\$.daily[{$i}].date: {$day->date} không nằm trong kỳ {$period}";
				} elseif ( $day->date > $data->data_through ) {
					$errors[] = "\$.daily[{$i}].date: {$day->date} sau data_through";
				} elseif ( isset( $data->period_start ) && $day->date < $data->period_start ) {
					$errors[] = "\$.daily[{$i}].date: {$day->date} trước period_start";
				}
				if ( isset( $seen[ $day->date ] ) ) {
					$errors[] = "\$.daily[{$i}].date: trùng ngày {$day->date}";
				}
				$seen[ $day->date ] = true;
			}
		}

		return $errors;
	}

	/**
	 * Import a period as draft. Overwrites an existing draft; refuses a published one.
	 *
	 * @param string $json    Raw JSON.
	 * @param int    $user_id Importing user.
	 * @return array|WP_Error { period, replaced }.
	 */
	public static function import( $json, $user_id = 0 ) {
		global $wpdb;

		list( $data, $errors ) = self::validate_json( $json );
		if ( $errors ) {
			return new WP_Error( 'mme_seo_invalid', 'Báo cáo không hợp lệ.', $errors );
		}

		$period   = $data->period;
		$existing = self::get( $period );
		if ( $existing && self::STATUS_PUBLISHED === $existing['status'] ) {
			return new WP_Error(
				'mme_seo_published',
				"Kỳ {$period} đã xuất bản. Chạy `wp mme-seo unpublish {$period}` trước khi import lại."
			);
		}

		$row = array(
			'period'          => $period,
			'status'          => self::STATUS_DRAFT,
			'data_through'    => $data->data_through,
			'next_update_eta' => isset( $data->next_update_eta ) ? $data->next_update_eta : null,
			'payload'         => wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			'imported_at'     => current_time( 'mysql', true ),
			'imported_by'     => (int) $user_id,
			'published_at'    => null,
			'published_by'    => 0,
		);

		$table = MME_SEO_Install::periods_table();
		if ( $existing ) {
			$ok = $wpdb->update( $table, $row, array( 'id' => (int) $existing['id'] ) );
		} else {
			$ok = $wpdb->insert( $table, $row );
		}

		if ( false === $ok ) {
			return new WP_Error( 'mme_seo_db', 'Lỗi ghi CSDL: ' . $wpdb->last_error );
		}

		return array(
			'period'   => $period,
			'replaced' => (bool) $existing,
		);
	}

	/**
	 * Fetch one period (any status) including its decoded payload.
	 *
	 * @param string $period YYYY-MM.
	 * @return array|null
	 */
	public static function get( $period ) {
		global $wpdb;
		if ( ! self::is_period( $period ) ) {
			return null;
		}
		$table = MME_SEO_Install::periods_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE period = %s", $period ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row ) {
			return null;
		}
		$row['report'] = json_decode( $row['payload'], true );
		return $row;
	}

	/**
	 * List periods, newest first, without payload.
	 *
	 * @param bool $include_drafts Include drafts.
	 * @return array[]
	 */
	public static function all( $include_drafts = false ) {
		global $wpdb;
		$table = MME_SEO_Install::periods_table();
		$cols  = 'id, period, status, data_through, next_update_eta, imported_at, imported_by, published_at, published_by';
		if ( $include_drafts ) {
			$sql = "SELECT {$cols} FROM {$table} ORDER BY period DESC";
			return (array) $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT {$cols} FROM {$table} WHERE status = %s ORDER BY period DESC", self::STATUS_PUBLISHED ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Latest published period with payload, or null.
	 *
	 * @return array|null
	 */
	public static function latest_published() {
		$list = self::all( false );
		return $list ? self::get( $list[0]['period'] ) : null;
	}

	/**
	 * GSC date range of a period: [start, end] as YYYY-MM-DD.
	 * Defaults: start = YYYY-MM-01, end = data_through. The end never goes past
	 * data_through, so a GSC link for a partial month shows the same days as the report.
	 *
	 * @param array $row Period row with 'report'.
	 * @return string[]
	 */
	public static function date_range( array $row ) {
		$r     = isset( $row['report'] ) ? $row['report'] : array();
		$start = ! empty( $r['period_start'] ) ? $r['period_start'] : $row['period'] . '-01';
		$end   = ! empty( $r['period_end'] ) ? $r['period_end'] : $row['data_through'];
		if ( $end > $row['data_through'] ) {
			$end = $row['data_through'];
		}
		return array( $start, $end );
	}

	/**
	 * Monthly totals of published periods, oldest first (for the history chart).
	 * When $extra is a draft row the current user may see, it is included too.
	 *
	 * @param array|null $extra Period row to include (e.g. the draft being previewed).
	 * @return array[] { period, status, clicks, impressions, ctr, position, start, end }
	 */
	public static function history( $extra = null ) {
		$rows = array();
		foreach ( array_reverse( self::all( false ) ) as $meta ) {
			$rows[ $meta['period'] ] = self::get( $meta['period'] );
		}
		if ( $extra && ! isset( $rows[ $extra['period'] ] ) ) {
			$rows[ $extra['period'] ] = $extra;
			ksort( $rows );
		}
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! $row || empty( $row['report']['totals'] ) ) {
				continue;
			}
			$t                = $row['report']['totals'];
			list( $s, $e )    = self::date_range( $row );
			$out[]            = array(
				'period'      => $row['period'],
				'status'      => $row['status'],
				'clicks'      => (int) $t['clicks'],
				'impressions' => (int) $t['impressions'],
				'ctr'         => isset( $t['ctr'] ) ? (float) $t['ctr'] : ( $t['impressions'] > 0 ? $t['clicks'] / $t['impressions'] : null ),
				'position'    => isset( $t['position'] ) ? (float) $t['position'] : null,
				'start'       => $s,
				'end'         => $e,
			);
		}
		return $out;
	}

	/**
	 * Whether the current user may see draft periods.
	 *
	 * @return bool
	 */
	public static function current_user_sees_drafts() {
		return current_user_can( MME_SEO_Install::CAP_MANAGE );
	}

	/**
	 * Periods the current user may see (published; plus drafts for managers).
	 *
	 * @return array[]
	 */
	public static function visible_for_current_user() {
		return self::all( self::current_user_sees_drafts() );
	}

	/**
	 * One period if the current user may see it, otherwise null.
	 *
	 * @param string $period YYYY-MM.
	 * @return array|null
	 */
	public static function get_visible( $period ) {
		$row = self::get( $period );
		if ( ! $row ) {
			return null;
		}
		if ( self::STATUS_PUBLISHED !== $row['status'] && ! self::current_user_sees_drafts() ) {
			return null;
		}
		return $row;
	}

	/**
	 * Publish a draft.
	 *
	 * @param string $period  YYYY-MM.
	 * @param int    $user_id Publishing user.
	 * @return true|WP_Error
	 */
	public static function publish( $period, $user_id = 0 ) {
		return self::set_status( $period, self::STATUS_PUBLISHED, $user_id );
	}

	/**
	 * Return a published period to draft.
	 *
	 * @param string $period YYYY-MM.
	 * @return true|WP_Error
	 */
	public static function unpublish( $period ) {
		return self::set_status( $period, self::STATUS_DRAFT, 0 );
	}

	/**
	 * Change status.
	 *
	 * @param string $period  YYYY-MM.
	 * @param string $status  New status.
	 * @param int    $user_id User.
	 * @return true|WP_Error
	 */
	private static function set_status( $period, $status, $user_id ) {
		global $wpdb;
		$row = self::get( $period );
		if ( ! $row ) {
			return new WP_Error( 'mme_seo_not_found', "Không có kỳ {$period}." );
		}
		if ( $row['status'] === $status ) {
			return new WP_Error( 'mme_seo_noop', "Kỳ {$period} đã ở trạng thái {$status}." );
		}
		$fields = self::STATUS_PUBLISHED === $status
			? array(
				'status'       => $status,
				'published_at' => current_time( 'mysql', true ),
				'published_by' => (int) $user_id,
			)
			: array(
				'status'       => $status,
				'published_at' => null,
				'published_by' => 0,
			);
		$ok = $wpdb->update( MME_SEO_Install::periods_table(), $fields, array( 'id' => (int) $row['id'] ) );
		return false === $ok ? new WP_Error( 'mme_seo_db', 'Lỗi ghi CSDL: ' . $wpdb->last_error ) : true;
	}

	/**
	 * Delete a period. Published periods must be unpublished first.
	 *
	 * @param string $period YYYY-MM.
	 * @return true|WP_Error
	 */
	public static function delete( $period ) {
		global $wpdb;
		$row = self::get( $period );
		if ( ! $row ) {
			return new WP_Error( 'mme_seo_not_found', "Không có kỳ {$period}." );
		}
		if ( self::STATUS_PUBLISHED === $row['status'] ) {
			return new WP_Error( 'mme_seo_published', "Kỳ {$period} đang xuất bản. Chạy unpublish trước khi xoá." );
		}
		$wpdb->delete( MME_SEO_Install::periods_table(), array( 'id' => (int) $row['id'] ) );
		return true;
	}
}
