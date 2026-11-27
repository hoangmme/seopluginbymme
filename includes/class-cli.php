<?php
/**
 * WP-CLI: wp mme-seo …
 *
 * @package MME_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Push, review and publish monthly SEO report periods.
 *
 * ## EXAMPLES
 *
 *     wp mme-seo import report-2026-11.json
 *     wp mme-seo preview 2026-11
 *     wp mme-seo publish 2026-11
 *     wp mme-seo status inactive
 *     wp mme-seo grant mme
 */
class MME_SEO_CLI {

	/**
	 * Import a report JSON file as a draft period. Overwrites the period if it is still a draft.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to the report JSON (schema mme-seo/report-period@1). Use "-" to read STDIN.
	 *
	 * [--dry-run]
	 * : Only validate, do not save.
	 *
	 * ## EXAMPLES
	 *
	 *     wp mme-seo import report-2026-11.json
	 *     cat report.json | wp mme-seo import -
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function import( $args, $assoc_args ) {
		$file = $args[0];
		if ( '-' === $file ) {
			$json = stream_get_contents( STDIN, MME_SEO_Periods::MAX_BYTES + 1 );
		} else {
			if ( ! is_readable( $file ) ) {
				WP_CLI::error( "Không đọc được file: {$file}" );
			}
			if ( filesize( $file ) > MME_SEO_Periods::MAX_BYTES ) {
				WP_CLI::error( 'File vượt quá giới hạn 2 MB.' );
			}
			$json = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}
		$json = (string) $json;

		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false ) ) {
			list( $data, $errors ) = MME_SEO_Periods::validate_json( $json );
			if ( $errors ) {
				$this->print_errors( $errors );
				WP_CLI::error( 'Báo cáo không hợp lệ.' );
			}
			WP_CLI::success( "Hợp lệ: kỳ {$data->period} (chưa lưu, --dry-run)." );
			return;
		}

		$result = MME_SEO_Periods::import( $json, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			if ( is_array( $data ) ) {
				$this->print_errors( $data );
			}
			WP_CLI::error( $result->get_error_message() );
		}

		$verb = $result['replaced'] ? 'Đã ghi đè kỳ nháp' : 'Đã tạo kỳ nháp';
		WP_CLI::success( "{$verb} {$result['period']}. Khách chưa thấy kỳ này cho tới khi chạy `wp mme-seo publish {$result['period']}`." );
	}

	/**
	 * Print a summary of a period to check before publishing.
	 *
	 * ## OPTIONS
	 *
	 * <period>
	 * : Period, YYYY-MM.
	 *
	 * [--format=<format>]
	 * : text (summary) or json (full stored payload).
	 * ---
	 * default: text
	 * options:
	 *   - text
	 *   - json
	 * ---
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function preview( $args, $assoc_args ) {
		$row = $this->require_period( $args[0] );
		$r   = $row['report'];

		if ( 'json' === WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'text' ) ) {
			WP_CLI::line( wp_json_encode( $r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
			return;
		}

		$t    = $r['totals'];
		$p    = isset( $r['prev_totals'] ) && is_array( $r['prev_totals'] ) ? $r['prev_totals'] : null;
		$diff = function ( $key ) use ( $t, $p ) {
			if ( ! $p || ! isset( $t[ $key ], $p[ $key ] ) ) {
				return '';
			}
			$d = $t[ $key ] - $p[ $key ];
			return sprintf( ' (trước: %s, %s%s)', $p[ $key ], $d >= 0 ? '+' : '', round( $d, 3 ) );
		};

		WP_CLI::line( "Kỳ:              {$row['period']}  [{$row['status']}]" );
		WP_CLI::line( "Số liệu đến:     {$row['data_through']}" );
		WP_CLI::line( 'Kỳ tiếp dự kiến: ' . ( $row['next_update_eta'] ? $row['next_update_eta'] : '(tự tính)' ) );
		WP_CLI::line( 'Thực hiện bởi:   ' . MME_SEO_Settings::agency_name() . ( ! empty( $r['prepared_by'] ) ? " (prepared_by trong JSON: {$r['prepared_by']})" : '' ) );
		WP_CLI::line( "Import lúc:      {$row['imported_at']} UTC" );
		if ( $row['published_at'] ) {
			WP_CLI::line( "Xuất bản lúc:    {$row['published_at']} UTC" );
		}
		WP_CLI::line( '' );
		WP_CLI::line( 'Click:           ' . $t['clicks'] . $diff( 'clicks' ) );
		WP_CLI::line( 'Hiển thị:        ' . $t['impressions'] . $diff( 'impressions' ) );
		if ( isset( $t['ctr'] ) ) {
			WP_CLI::line( 'CTR:             ' . $t['ctr'] . $diff( 'ctr' ) );
		}
		if ( isset( $t['position'] ) ) {
			WP_CLI::line( 'Vị trí TB:       ' . $t['position'] . $diff( 'position' ) );
		}
		WP_CLI::line( '' );

		$counts = array();
		foreach ( array( 'daily', 'top_pages', 'top_queries', 'keywords', 'work_log', 'plan', 'suggestions' ) as $key ) {
			$counts[] = $key . '=' . ( isset( $r[ $key ] ) ? count( $r[ $key ] ) : 0 );
		}
		$counts[] = 'by_url=' . ( isset( $r['by_url'] ) ? count( $r['by_url'] ) : 0 );
		WP_CLI::line( 'Số mục:          ' . implode( '  ', $counts ) );

		if ( ! empty( $r['work_log'] ) ) {
			WP_CLI::line( '' );
			WP_CLI::line( 'Việc đã làm:' );
			foreach ( $r['work_log'] as $item ) {
				WP_CLI::line( "  {$item['date']}  [{$item['type']}]  {$item['title']}" );
			}
		}
		if ( ! empty( $r['plan'] ) ) {
			WP_CLI::line( '' );
			WP_CLI::line( 'Kế hoạch tháng tới:' );
			foreach ( $r['plan'] as $item ) {
				$prio = isset( $item['priority'] ) ? "P{$item['priority']}" : '  ';
				WP_CLI::line( "  {$prio}  {$item['title']}" );
			}
		}
	}

	/**
	 * Publish a draft period: clients start seeing it.
	 *
	 * ## OPTIONS
	 *
	 * <period>
	 * : Period, YYYY-MM.
	 *
	 * @param array $args Positional args.
	 */
	public function publish( $args ) {
		$this->require_period( $args[0] );
		$result = MME_SEO_Periods::publish( $args[0], get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( "Đã xuất bản kỳ {$args[0]}." );
	}

	/**
	 * Return a published period to draft (hidden from clients).
	 *
	 * ## OPTIONS
	 *
	 * <period>
	 * : Period, YYYY-MM.
	 *
	 * @param array $args Positional args.
	 */
	public function unpublish( $args ) {
		$this->require_period( $args[0] );
		$result = MME_SEO_Periods::unpublish( $args[0] );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( "Đã rút kỳ {$args[0]} về nháp." );
	}

	/**
	 * Delete a draft period.
	 *
	 * ## OPTIONS
	 *
	 * <period>
	 * : Period, YYYY-MM.
	 *
	 * [--yes]
	 * : Skip confirmation.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function delete( $args, $assoc_args ) {
		$this->require_period( $args[0] );
		WP_CLI::confirm( "Xoá kỳ {$args[0]}?", $assoc_args );
		$result = MME_SEO_Periods::delete( $args[0] );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( "Đã xoá kỳ {$args[0]}." );
	}

	/**
	 * List periods (drafts included).
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 * ---
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function list_( $args, $assoc_args ) {
		$rows = MME_SEO_Periods::all( true );
		WP_CLI\Utils\format_items(
			WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' ),
			$rows,
			array( 'period', 'status', 'data_through', 'next_update_eta', 'imported_at', 'published_at' )
		);
	}

	/**
	 * Show or set the status (Active/Inactive) shown in the status bar.
	 *
	 * When inactive, the dashboard says the data is no longer updated since
	 * the latest period's data_through. Only MME (WP-CLI or mme_seo_manage) can change it.
	 *
	 * ## OPTIONS
	 *
	 * [<status>]
	 * : active or inactive. Omit to print the current status.
	 * ---
	 * options:
	 *   - active
	 *   - inactive
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp mme-seo status
	 *     wp mme-seo status inactive
	 *
	 * @alias service
	 *
	 * @param array $args Positional args.
	 */
	public function status( $args ) {
		if ( empty( $args ) ) {
			WP_CLI::line( MME_SEO_Settings::status() );
			return;
		}
		update_option( 'mme_seo_status', $args[0] );
		WP_CLI::success( 'Trạng thái: ' . MME_SEO_Settings::status_label( MME_SEO_Settings::status() ) . '.' );
	}

	/**
	 * Grant (or revoke) mme_seo_manage to a user: see drafts, import/publish, settings.
	 *
	 * ## OPTIONS
	 *
	 * <user>
	 * : User ID, login or email.
	 *
	 * [--revoke]
	 * : Remove the capability instead.
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function grant( $args, $assoc_args ) {
		$key  = $args[0];
		$user = is_numeric( $key ) ? get_user_by( 'id', (int) $key ) : get_user_by( 'login', $key );
		if ( ! $user && is_email( $key ) ) {
			$user = get_user_by( 'email', $key );
		}
		if ( ! $user ) {
			WP_CLI::error( "Không tìm thấy user: {$key}" );
		}
		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'revoke', false ) ) {
			$user->remove_cap( MME_SEO_Install::CAP_MANAGE );
			WP_CLI::success( "Đã thu hồi mme_seo_manage của {$user->user_login}." );
			return;
		}
		$user->add_cap( MME_SEO_Install::CAP_MANAGE );
		WP_CLI::success( "Đã cấp mme_seo_manage cho {$user->user_login}." );
	}

	/**
	 * Load a period or exit with an error.
	 *
	 * @param string $period YYYY-MM.
	 * @return array
	 */
	private function require_period( $period ) {
		if ( ! MME_SEO_Periods::is_period( $period ) ) {
			WP_CLI::error( "Kỳ phải có dạng YYYY-MM, nhận: {$period}" );
		}
		$row = MME_SEO_Periods::get( $period );
		if ( ! $row ) {
			WP_CLI::error( "Không có kỳ {$period}. Xem `wp mme-seo list`." );
		}
		return $row;
	}

	/**
	 * Print validation errors.
	 *
	 * @param string[] $errors Messages.
	 */
	private function print_errors( array $errors ) {
		foreach ( array_slice( $errors, 0, 50 ) as $error ) {
			WP_CLI::warning( $error );
		}
		if ( count( $errors ) > 50 ) {
			WP_CLI::warning( sprintf( '… và %d lỗi khác.', count( $errors ) - 50 ) );
		}
	}
}
