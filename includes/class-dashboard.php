<?php
/**
 * F1 monthly report dashboard + F7 freshness bar.
 *
 * @package MME_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin menu, dashboard rendering and freshness state.
 */
class MME_SEO_Dashboard {

	const SLUG = 'mme-seo';

	/**
	 * Hook suffixes of our screens.
	 *
	 * @var string[]
	 */
	private static $hooks = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Dashboard URL.
	 *
	 * @param string|null $period Optional period.
	 * @return string
	 */
	public static function url( $period = null ) {
		$args = array( 'page' => self::SLUG );
		if ( $period ) {
			$args['period'] = $period;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Register menu pages.
	 */
	public static function menu() {
		$brand = MME_SEO_Settings::brand_name();

		self::$hooks[] = add_menu_page(
			$brand,
			$brand,
			MME_SEO_Install::CAP_VIEW,
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-chart-area',
			3
		);
		self::$hooks[] = add_submenu_page(
			self::SLUG,
			$brand,
			__( 'Báo cáo tháng', 'mme-seo-connector' ),
			MME_SEO_Install::CAP_VIEW,
			self::SLUG,
			array( __CLASS__, 'render' )
		);
		self::$hooks[] = add_submenu_page(
			self::SLUG,
			$brand . ' · ' . __( 'Cài đặt', 'mme-seo-connector' ),
			__( 'Cài đặt', 'mme-seo-connector' ),
			MME_SEO_Install::CAP_MANAGE,
			MME_SEO_Settings::PAGE,
			array( 'MME_SEO_Settings', 'render' )
		);
	}

	/**
	 * Enqueue CSS/JS on our screens only.
	 *
	 * @param string $hook Current hook suffix.
	 */
	public static function assets( $hook ) {
		if ( ! in_array( $hook, self::$hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'mme-seo-dashboard', MME_SEO_URL . 'assets/css/dashboard.css', array(), MME_SEO_VERSION );
		wp_enqueue_script( 'mme-seo-charts', MME_SEO_URL . 'assets/js/mme-seo-charts.js', array(), MME_SEO_VERSION, true );
		wp_enqueue_script( 'mme-seo-dashboard', MME_SEO_URL . 'assets/js/dashboard.js', array( 'mme-seo-charts' ), MME_SEO_VERSION, true );
	}

	/* ------------------------------------------------------------------ */
	/* Date helpers                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * YYYY-MM-DD → d/m/Y.
	 *
	 * @param string|null $date ISO date.
	 * @return string
	 */
	public static function format_date( $date ) {
		if ( ! $date || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $date, $m ) ) {
			return '';
		}
		return "{$m[3]}/{$m[2]}/{$m[1]}";
	}

	/**
	 * YYYY-MM → "11/2026".
	 *
	 * @param string $period Period.
	 * @return string
	 */
	public static function format_month( $period ) {
		list( $y, $m ) = array_map( 'intval', explode( '-', $period ) );
		return sprintf( '%d/%d', $m, $y );
	}

	/**
	 * Add months to a period.
	 *
	 * @param string $period Period.
	 * @param int    $months Months to add.
	 * @return string YYYY-MM
	 */
	public static function add_months( $period, $months ) {
		list( $y, $m ) = array_map( 'intval', explode( '-', $period ) );
		$index = $y * 12 + ( $m - 1 ) + $months;
		return sprintf( '%04d-%02d', intdiv( $index, 12 ), $index % 12 + 1 );
	}

	/**
	 * Expected date of the next period when the report gives none:
	 * the 10th of the month after the following month (2026-11 → 2027-01-10).
	 *
	 * @param string $period Period.
	 * @return string
	 */
	public static function default_eta( $period ) {
		return self::add_months( $period, 2 ) . '-10';
	}

	/**
	 * Today in the site timezone.
	 *
	 * @return string YYYY-MM-DD
	 */
	public static function today() {
		return (string) apply_filters( 'mme_seo_today', wp_date( 'Y-m-d' ) );
	}

	/* ------------------------------------------------------------------ */
	/* F7 freshness                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Freshness state computed from the latest *published* period (what clients see).
	 *
	 * @return array{state:string, message:string, since:?string, period:?string}
	 */
	public static function freshness() {
		$latest = MME_SEO_Periods::latest_published();
		$paused = 'paused' === MME_SEO_Settings::service_state();

		if ( $paused ) {
			$contact = MME_SEO_Settings::contact();
			$msg     = $latest
				/* translators: %s: last data date. */
				? sprintf( __( 'Gói dịch vụ SEO đã tạm dừng – số liệu không còn được cập nhật kể từ %s.', 'mme-seo-connector' ), self::format_date( $latest['data_through'] ) )
				: __( 'Gói dịch vụ SEO đã tạm dừng.', 'mme-seo-connector' );
			if ( '' !== $contact ) {
				/* translators: %s: contact info. */
				$msg .= ' ' . sprintf( __( 'Liên hệ %s để tiếp tục.', 'mme-seo-connector' ), $contact );
			}
			return array(
				'state'   => 'paused',
				'message' => $msg,
				'since'   => $latest ? $latest['data_through'] : null,
				'period'  => $latest ? $latest['period'] : null,
			);
		}

		if ( ! $latest ) {
			return array(
				'state'   => 'empty',
				'message' => __( 'Chưa có báo cáo nào được xuất bản.', 'mme-seo-connector' ),
				'since'   => null,
				'period'  => null,
			);
		}

		$period = $latest['period'];
		$eta    = $latest['next_update_eta'] ? $latest['next_update_eta'] : self::default_eta( $period );

		if ( self::today() > $eta ) {
			return array(
				'state'   => 'waiting',
				'message' => sprintf(
					/* translators: 1: next month (11/2026), 2: last data date. */
					__( 'Báo cáo tháng %1$s đang được chuẩn bị. Số liệu hiện có tính đến %2$s.', 'mme-seo-connector' ),
					self::format_month( self::add_months( $period, 1 ) ),
					self::format_date( $latest['data_through'] )
				),
				'since'   => $latest['data_through'],
				'period'  => $period,
			);
		}

		$report = $latest['report'];
		$by     = ! empty( $report['prepared_by'] ) ? $report['prepared_by'] : MME_SEO_Settings::provider();
		$parts  = array(
			/* translators: %s: month (11/2026). */
			sprintf( __( 'Báo cáo tháng %s', 'mme-seo-connector' ), self::format_month( $period ) ),
			/* translators: %s: date. */
			sprintf( __( 'số liệu đến %s', 'mme-seo-connector' ), self::format_date( $latest['data_through'] ) ),
		);
		$published = $latest['published_at'] ? get_date_from_gmt( $latest['published_at'], 'Y-m-d' ) : '';
		if ( '' !== $by && $published ) {
			/* translators: 1: who, 2: date. */
			$parts[] = sprintf( __( 'cập nhật bởi %1$s ngày %2$s', 'mme-seo-connector' ), $by, self::format_date( $published ) );
		} elseif ( $published ) {
			/* translators: %s: date. */
			$parts[] = sprintf( __( 'cập nhật ngày %s', 'mme-seo-connector' ), self::format_date( $published ) );
		}
		/* translators: %s: date. */
		$parts[] = sprintf( __( 'kỳ tiếp theo dự kiến: %s', 'mme-seo-connector' ), self::format_date( $eta ) );

		return array(
			'state'   => 'fresh',
			'message' => implode( ' · ', $parts ),
			'since'   => $latest['data_through'],
			'period'  => $period,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Rendering                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Render the dashboard.
	 */
	public static function render() {
		if ( ! current_user_can( MME_SEO_Install::CAP_VIEW ) ) {
			wp_die( esc_html__( 'Bạn không có quyền truy cập trang này.', 'mme-seo-connector' ), 403 );
		}

		$visible   = MME_SEO_Periods::visible_for_current_user();
		$requested = isset( $_GET['period'] ) ? sanitize_text_field( wp_unslash( $_GET['period'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view.
		$row       = null;
		$not_found = false;

		if ( '' !== $requested ) {
			$row       = MME_SEO_Periods::get_visible( $requested );
			$not_found = ! $row;
		}
		if ( ! $row && $visible ) {
			$row = MME_SEO_Periods::get( $visible[0]['period'] );
		}

		$brand = MME_SEO_Settings::brand_name();
		$logo  = MME_SEO_Settings::logo_url();
		?>
		<div class="wrap mme-seo">
			<header class="mme-seo-header">
				<div class="mme-seo-brand">
					<?php if ( $logo ) : ?>
						<img src="<?php echo esc_url( $logo ); ?>" alt="" class="mme-seo-logo" width="40" height="40">
					<?php endif; ?>
					<h1><?php echo esc_html( $brand ); ?></h1>
				</div>
				<?php self::render_period_picker( $visible, $row ? $row['period'] : '' ); ?>
			</header>

			<?php self::render_freshness_bar(); ?>

			<?php if ( $not_found ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php
					/* translators: %s: requested period. */
					echo esc_html( sprintf( __( 'Không tìm thấy báo cáo kỳ %s.', 'mme-seo-connector' ), $requested ) );
					?>
				</p></div>
			<?php endif; ?>

			<?php
			if ( ! $row ) {
				echo '<div class="mme-seo-empty"><p>' . esc_html__( 'Chưa có báo cáo nào. Báo cáo tháng sẽ hiện ở đây sau khi được xuất bản.', 'mme-seo-connector' ) . '</p></div></div>';
				return;
			}

			if ( MME_SEO_Periods::STATUS_PUBLISHED !== $row['status'] ) {
				echo '<div class="mme-seo-draft" role="status"><strong>' . esc_html__( 'BẢN NHÁP', 'mme-seo-connector' ) . '</strong> ';
				/* translators: 1: period, 2: CLI command. */
				echo esc_html( sprintf( __( 'Kỳ %1$s chưa xuất bản – khách chưa thấy. Xuất bản: %2$s', 'mme-seo-connector' ), $row['period'], 'wp mme-seo publish ' . $row['period'] ) );
				echo '</div>';
			}

			self::render_report( $row );
			?>
		</div>
		<?php
	}

	/**
	 * Period dropdown.
	 *
	 * @param array[] $visible Periods.
	 * @param string  $current Current period.
	 */
	private static function render_period_picker( array $visible, $current ) {
		if ( count( $visible ) < 1 ) {
			return;
		}
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="mme-seo-picker">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
			<label for="mme-seo-period"><?php esc_html_e( 'Kỳ báo cáo', 'mme-seo-connector' ); ?></label>
			<select id="mme-seo-period" name="period" onchange="this.form.submit()">
				<?php foreach ( $visible as $p ) : ?>
					<option value="<?php echo esc_attr( $p['period'] ); ?>" <?php selected( $p['period'], $current ); ?>>
						<?php
						/* translators: %s: month. */
						$label = sprintf( __( 'Tháng %s', 'mme-seo-connector' ), self::format_month( $p['period'] ) );
						if ( MME_SEO_Periods::STATUS_PUBLISHED !== $p['status'] ) {
							$label .= ' (' . __( 'nháp', 'mme-seo-connector' ) . ')';
						}
						echo esc_html( $label );
						?>
					</option>
				<?php endforeach; ?>
			</select>
			<noscript><button class="button"><?php esc_html_e( 'Xem', 'mme-seo-connector' ); ?></button></noscript>
		</form>
		<?php
	}

	/**
	 * F7 bar.
	 */
	private static function render_freshness_bar() {
		$f      = self::freshness();
		$labels = array(
			'fresh'   => __( 'Đang cập nhật', 'mme-seo-connector' ),
			'waiting' => __( 'Chờ kỳ mới', 'mme-seo-connector' ),
			'paused'  => __( 'Gói tạm dừng', 'mme-seo-connector' ),
			'empty'   => __( 'Chưa có báo cáo', 'mme-seo-connector' ),
		);
		$provider = MME_SEO_Settings::provider();
		$contact  = MME_SEO_Settings::contact();
		?>
		<div class="mme-seo-fresh mme-seo-fresh--<?php echo esc_attr( $f['state'] ); ?>" role="status">
			<span class="mme-seo-fresh-badge"><span class="mme-seo-fresh-dot" aria-hidden="true"></span><?php echo esc_html( $labels[ $f['state'] ] ); ?></span>
			<span class="mme-seo-fresh-msg"><?php echo esc_html( $f['message'] ); ?></span>
			<?php if ( 'paused' !== $f['state'] && ( '' !== $provider || '' !== $contact ) ) : ?>
				<span class="mme-seo-fresh-contact">
					<?php
					$bits = array();
					if ( '' !== $provider ) {
						/* translators: %s: provider name. */
						$bits[] = sprintf( __( 'Thực hiện bởi %s', 'mme-seo-connector' ), $provider );
					}
					if ( '' !== $contact ) {
						/* translators: %s: contact. */
						$bits[] = sprintf( __( 'Liên hệ: %s', 'mme-seo-connector' ), $contact );
					}
					echo esc_html( implode( ' · ', $bits ) );
					?>
				</span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Report body.
	 *
	 * @param array $row Period row with 'report'.
	 */
	private static function render_report( array $row ) {
		$r     = $row['report'];
		$t     = $r['totals'];
		$prev  = isset( $r['prev_totals'] ) && is_array( $r['prev_totals'] ) ? $r['prev_totals'] : array();
		$month = self::format_month( $row['period'] );
		?>
		<section class="mme-seo-card">
			<h2>
				<?php
				/* translators: %s: month. */
				echo esc_html( sprintf( __( 'Tổng quan tháng %s', 'mme-seo-connector' ), $month ) );
				?>
				<span class="mme-seo-sub"><?php echo esc_html( sprintf( /* translators: %s: date */ __( 'Google Search Console · số liệu đến %s · so với tháng trước', 'mme-seo-connector' ), self::format_date( $row['data_through'] ) ) ); ?></span>
			</h2>
			<div class="mme-seo-kpis">
				<?php
				self::kpi( __( 'Lượt click', 'mme-seo-connector' ), $t, $prev, 'clicks', 0, false );
				self::kpi( __( 'Lượt hiển thị', 'mme-seo-connector' ), $t, $prev, 'impressions', 0, false );
				self::kpi( __( 'CTR', 'mme-seo-connector' ), $t, $prev, 'ctr', 1, false, true );
				self::kpi( __( 'Vị trí trung bình', 'mme-seo-connector' ), $t, $prev, 'position', 1, true );
				?>
			</div>
			<?php self::render_daily( $r ); ?>
		</section>

		<?php self::render_keywords( $r ); ?>
		<?php self::render_pages( $r ); ?>

		<div class="mme-seo-grid">
			<?php self::render_work_log( $r, $month ); ?>
			<?php self::render_plan( $r ); ?>
		</div>

		<?php if ( ! empty( $r['note'] ) ) : ?>
			<section class="mme-seo-card mme-seo-note">
				<h2><?php esc_html_e( 'Ghi chú của chuyên viên', 'mme-seo-connector' ); ?></h2>
				<div class="mme-seo-note-body"><?php echo wp_kses_post( wpautop( $r['note'] ) ); ?></div>
				<?php if ( ! empty( $r['prepared_by'] ) ) : ?>
					<p class="mme-seo-sub">— <?php echo esc_html( $r['prepared_by'] ); ?></p>
				<?php endif; ?>
			</section>
		<?php endif; ?>
		<?php
	}

	/**
	 * One KPI tile.
	 *
	 * @param string $label    Label.
	 * @param array  $t        Totals.
	 * @param array  $prev     Previous totals.
	 * @param string $key      Metric key.
	 * @param int    $decimals Decimals.
	 * @param bool   $lower_is_better Position.
	 * @param bool   $percent  Show as percent.
	 */
	private static function kpi( $label, array $t, array $prev, $key, $decimals, $lower_is_better, $percent = false ) {
		if ( ! isset( $t[ $key ] ) ) {
			return;
		}
		$value = $t[ $key ];
		$shown = $percent ? self::num( $value * 100, $decimals ) . '%' : self::num( $value, $decimals );
		$delta = '';
		$class = 'flat';
		if ( isset( $prev[ $key ] ) ) {
			$d = $value - $prev[ $key ];
			if ( $percent ) {
				$d_txt = self::num( abs( $d ) * 100, 1 ) . ' điểm %';
			} elseif ( $prev[ $key ] > 0 && ! $lower_is_better ) {
				$d_txt = self::num( abs( $d ) / $prev[ $key ] * 100, 0 ) . '%';
			} else {
				$d_txt = self::num( abs( $d ), $decimals );
			}
			if ( abs( $d ) < 1e-9 ) {
				$class = 'flat';
				$arrow = '→';
			} else {
				$better = $lower_is_better ? $d < 0 : $d > 0;
				$class  = $better ? 'up' : 'down';
				$arrow  = $d > 0 ? '▲' : '▼';
			}
			$prev_shown = $percent ? self::num( $prev[ $key ] * 100, $decimals ) . '%' : self::num( $prev[ $key ], $decimals );
			/* translators: 1: arrow, 2: change, 3: previous value. */
			$delta = sprintf( __( '%1$s %2$s · tháng trước %3$s', 'mme-seo-connector' ), $arrow, $d_txt, $prev_shown );
		}
		?>
		<div class="mme-seo-kpi">
			<div class="mme-seo-kpi-label"><?php echo esc_html( $label ); ?></div>
			<div class="mme-seo-kpi-value"><?php echo esc_html( $shown ); ?></div>
			<?php if ( $delta ) : ?>
				<div class="mme-seo-kpi-delta mme-seo-<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $delta ); ?></div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Daily charts (small multiples) + data table.
	 *
	 * @param array $r Report.
	 */
	private static function render_daily( array $r ) {
		if ( empty( $r['daily'] ) ) {
			return;
		}
		$daily = $r['daily'];
		usort(
			$daily,
			function ( $a, $b ) {
				return strcmp( $a['date'], $b['date'] );
			}
		);
		$series = array(
			'clicks'      => array( __( 'Lượt click theo ngày', 'mme-seo-connector' ), __( 'Click', 'mme-seo-connector' ), 0, false ),
			'impressions' => array( __( 'Lượt hiển thị theo ngày', 'mme-seo-connector' ), __( 'Hiển thị', 'mme-seo-connector' ), 0, false ),
			'position'    => array( __( 'Vị trí trung bình theo ngày (thấp hơn là tốt hơn)', 'mme-seo-connector' ), __( 'Vị trí', 'mme-seo-connector' ), 1, true ),
		);
		echo '<div class="mme-seo-charts">';
		foreach ( $series as $key => $meta ) {
			$points = array();
			$has    = false;
			foreach ( $daily as $day ) {
				$y        = isset( $day[ $key ] ) ? $day[ $key ] : null;
				$has      = $has || null !== $y;
				$points[] = array(
					'x' => $day['date'],
					'y' => $y,
				);
			}
			if ( ! $has ) {
				continue;
			}
			$config = array(
				'points'  => $points,
				'options' => array(
					'label'    => $meta[1],
					'decimals' => $meta[2],
					'invert'   => $meta[3],
				),
			);
			echo '<figure class="mme-seo-chart"><figcaption>' . esc_html( $meta[0] ) . '</figcaption>';
			echo '<div class="mme-seo-chart-canvas" data-mme-chart="' . esc_attr( wp_json_encode( $config ) ) . '"></div></figure>';
		}
		echo '</div>';
		?>
		<details class="mme-seo-table-toggle">
			<summary><?php esc_html_e( 'Xem bảng số liệu theo ngày', 'mme-seo-connector' ); ?></summary>
			<table class="widefat striped mme-seo-table">
				<thead><tr>
					<th><?php esc_html_e( 'Ngày', 'mme-seo-connector' ); ?></th>
					<th class="num"><?php esc_html_e( 'Click', 'mme-seo-connector' ); ?></th>
					<th class="num"><?php esc_html_e( 'Hiển thị', 'mme-seo-connector' ); ?></th>
					<th class="num"><?php esc_html_e( 'Vị trí', 'mme-seo-connector' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $daily as $day ) : ?>
					<tr>
						<td><?php echo esc_html( self::format_date( $day['date'] ) ); ?></td>
						<td class="num"><?php echo esc_html( self::num( $day['clicks'], 0 ) ); ?></td>
						<td class="num"><?php echo esc_html( self::num( $day['impressions'], 0 ) ); ?></td>
						<td class="num"><?php echo esc_html( isset( $day['position'] ) ? self::num( $day['position'], 1 ) : '–' ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</details>
		<?php
	}

	/**
	 * Tracked keywords.
	 *
	 * @param array $r Report.
	 */
	private static function render_keywords( array $r ) {
		if ( empty( $r['keywords'] ) ) {
			return;
		}
		?>
		<section class="mme-seo-card">
			<h2><?php esc_html_e( 'Từ khoá theo dõi', 'mme-seo-connector' ); ?>
				<span class="mme-seo-sub"><?php esc_html_e( 'Vị trí trên Google đầu và cuối tháng', 'mme-seo-connector' ); ?></span>
			</h2>
			<div class="mme-seo-scroll">
			<table class="widefat striped mme-seo-table">
				<thead><tr>
					<th><?php esc_html_e( 'Từ khoá', 'mme-seo-connector' ); ?></th>
					<th><?php esc_html_e( 'Ngôn ngữ', 'mme-seo-connector' ); ?></th>
					<th class="num"><?php esc_html_e( 'Đầu tháng', 'mme-seo-connector' ); ?></th>
					<th class="num"><?php esc_html_e( 'Cuối tháng', 'mme-seo-connector' ); ?></th>
					<th class="num"><?php esc_html_e( 'Thay đổi', 'mme-seo-connector' ); ?></th>
					<th><?php esc_html_e( 'URL xếp hạng', 'mme-seo-connector' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $r['keywords'] as $k ) : ?>
					<?php
					$start = isset( $k['start'] ) ? $k['start'] : null;
					$end   = isset( $k['end'] ) ? $k['end'] : null;
					list( $change, $class ) = self::position_change( $start, $end );
					?>
					<tr>
						<td><strong><?php echo esc_html( $k['keyword'] ); ?></strong></td>
						<td><?php echo esc_html( isset( $k['lang'] ) ? strtoupper( $k['lang'] ) : '' ); ?></td>
						<td class="num"><?php echo esc_html( null === $start ? '–' : self::num( $start, 1 ) ); ?></td>
						<td class="num"><?php echo esc_html( null === $end ? '–' : self::num( $end, 1 ) ); ?></td>
						<td class="num mme-seo-<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $change ); ?></td>
						<td><?php self::url_cell( isset( $k['url'] ) ? $k['url'] : null ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
		</section>
		<?php
	}

	/**
	 * Position change text + class.
	 *
	 * @param float|null $start Start.
	 * @param float|null $end   End.
	 * @return array{0:string,1:string}
	 */
	private static function position_change( $start, $end ) {
		if ( null === $start && null === $end ) {
			return array( '–', 'flat' );
		}
		if ( null === $start ) {
			return array( __( 'Mới vào', 'mme-seo-connector' ), 'up' );
		}
		if ( null === $end ) {
			return array( __( 'Rớt khỏi bảng', 'mme-seo-connector' ), 'down' );
		}
		$d = $start - $end; // Positive = moved up.
		if ( abs( $d ) < 0.05 ) {
			return array( '→ 0', 'flat' );
		}
		return array( ( $d > 0 ? '▲ ' : '▼ ' ) . self::num( abs( $d ), 1 ), $d > 0 ? 'up' : 'down' );
	}

	/**
	 * Top pages: gainers/losers + top table, and top queries.
	 *
	 * @param array $r Report.
	 */
	private static function render_pages( array $r ) {
		$pages   = isset( $r['top_pages'] ) ? $r['top_pages'] : array();
		$queries = isset( $r['top_queries'] ) ? $r['top_queries'] : array();
		if ( ! $pages && ! $queries ) {
			return;
		}

		$with_change = array_values(
			array_filter(
				$pages,
				function ( $p ) {
					return isset( $p['change_clicks'] ) && 0 !== (int) $p['change_clicks'];
				}
			)
		);
		$gainers = array_filter(
			$with_change,
			function ( $p ) {
				return $p['change_clicks'] > 0;
			}
		);
		$losers  = array_filter(
			$with_change,
			function ( $p ) {
				return $p['change_clicks'] < 0;
			}
		);
		usort(
			$gainers,
			function ( $a, $b ) {
				return $b['change_clicks'] - $a['change_clicks'];
			}
		);
		usort(
			$losers,
			function ( $a, $b ) {
				return $a['change_clicks'] - $b['change_clicks'];
			}
		);

		if ( $gainers || $losers ) :
			?>
			<section class="mme-seo-card">
				<h2><?php esc_html_e( 'Trang tăng/giảm nhiều nhất', 'mme-seo-connector' ); ?>
					<span class="mme-seo-sub"><?php esc_html_e( 'Theo số click so với tháng trước', 'mme-seo-connector' ); ?></span>
				</h2>
				<div class="mme-seo-grid">
					<?php self::mover_list( __( 'Tăng nhiều nhất', 'mme-seo-connector' ), array_slice( $gainers, 0, 5 ), 'up' ); ?>
					<?php self::mover_list( __( 'Giảm nhiều nhất', 'mme-seo-connector' ), array_slice( $losers, 0, 5 ), 'down' ); ?>
				</div>
			</section>
			<?php
		endif;
		?>
		<div class="mme-seo-grid">
			<?php if ( $pages ) : ?>
			<section class="mme-seo-card">
				<h2><?php esc_html_e( 'Trang nhiều click nhất', 'mme-seo-connector' ); ?></h2>
				<div class="mme-seo-scroll">
				<table class="widefat striped mme-seo-table">
					<thead><tr>
						<th><?php esc_html_e( 'Trang', 'mme-seo-connector' ); ?></th>
						<th class="num"><?php esc_html_e( 'Click', 'mme-seo-connector' ); ?></th>
						<th class="num"><?php esc_html_e( 'Hiển thị', 'mme-seo-connector' ); ?></th>
						<th class="num"><?php esc_html_e( 'Vị trí', 'mme-seo-connector' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( array_slice( $pages, 0, 15 ) as $p ) : ?>
						<tr>
							<td><?php self::url_cell( $p['url'] ); ?></td>
							<td class="num"><?php echo esc_html( self::num( $p['clicks'], 0 ) ); ?></td>
							<td class="num"><?php echo esc_html( self::num( $p['impressions'], 0 ) ); ?></td>
							<td class="num"><?php echo esc_html( isset( $p['position'] ) ? self::num( $p['position'], 1 ) : '–' ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			</section>
			<?php endif; ?>
			<?php if ( $queries ) : ?>
			<section class="mme-seo-card">
				<h2><?php esc_html_e( 'Truy vấn hàng đầu', 'mme-seo-connector' ); ?></h2>
				<div class="mme-seo-scroll">
				<table class="widefat striped mme-seo-table">
					<thead><tr>
						<th><?php esc_html_e( 'Truy vấn', 'mme-seo-connector' ); ?></th>
						<th class="num"><?php esc_html_e( 'Click', 'mme-seo-connector' ); ?></th>
						<th class="num"><?php esc_html_e( 'Hiển thị', 'mme-seo-connector' ); ?></th>
						<th class="num"><?php esc_html_e( 'Vị trí', 'mme-seo-connector' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( array_slice( $queries, 0, 15 ) as $q ) : ?>
						<tr>
							<td><?php echo esc_html( $q['query'] ); ?></td>
							<td class="num"><?php echo esc_html( self::num( $q['clicks'], 0 ) ); ?></td>
							<td class="num"><?php echo esc_html( self::num( $q['impressions'], 0 ) ); ?></td>
							<td class="num"><?php echo esc_html( isset( $q['position'] ) ? self::num( $q['position'], 1 ) : '–' ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			</section>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Gainers or losers list.
	 *
	 * @param string $title Title.
	 * @param array  $items Pages.
	 * @param string $class up|down.
	 */
	private static function mover_list( $title, array $items, $class ) {
		?>
		<div>
			<h3><?php echo esc_html( $title ); ?></h3>
			<?php if ( ! $items ) : ?>
				<p class="mme-seo-sub"><?php esc_html_e( 'Không có', 'mme-seo-connector' ); ?></p>
			<?php else : ?>
				<ul class="mme-seo-movers">
				<?php foreach ( $items as $p ) : ?>
					<li>
						<?php self::url_cell( $p['url'] ); ?>
						<span class="mme-seo-<?php echo esc_attr( $class ); ?>"><?php echo esc_html( ( $p['change_clicks'] > 0 ? '▲ +' : '▼ ' ) . $p['change_clicks'] . ' ' . __( 'click', 'mme-seo-connector' ) ); ?></span>
					</li>
				<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Work done this month.
	 *
	 * @param array  $r     Report.
	 * @param string $month Month label.
	 */
	private static function render_work_log( array $r, $month ) {
		$types = array(
			'technical' => __( 'Kỹ thuật', 'mme-seo-connector' ),
			'onpage'    => __( 'On-page', 'mme-seo-connector' ),
			'content'   => __( 'Nội dung', 'mme-seo-connector' ),
			'redirect'  => __( 'Chuyển hướng', 'mme-seo-connector' ),
			'link'      => __( 'Liên kết', 'mme-seo-connector' ),
			'report'    => __( 'Báo cáo', 'mme-seo-connector' ),
		);
		$items = isset( $r['work_log'] ) ? $r['work_log'] : array();
		usort(
			$items,
			function ( $a, $b ) {
				return strcmp( $a['date'], $b['date'] );
			}
		);
		?>
		<section class="mme-seo-card">
			<h2>
				<?php
				/* translators: %s: month. */
				echo esc_html( sprintf( __( 'Việc đã làm trong tháng %s', 'mme-seo-connector' ), $month ) );
				?>
			</h2>
			<?php if ( ! $items ) : ?>
				<p class="mme-seo-sub"><?php esc_html_e( 'Chưa có mục nào.', 'mme-seo-connector' ); ?></p>
			<?php else : ?>
				<ul class="mme-seo-log">
				<?php foreach ( $items as $item ) : ?>
					<li>
						<span class="mme-seo-log-date"><?php echo esc_html( self::format_date( $item['date'] ) ); ?></span>
						<span class="mme-seo-tag mme-seo-tag--<?php echo esc_attr( $item['type'] ); ?>"><?php echo esc_html( isset( $types[ $item['type'] ] ) ? $types[ $item['type'] ] : $item['type'] ); ?></span>
						<span class="mme-seo-log-title"><?php echo esc_html( $item['title'] ); ?></span>
						<?php if ( ! empty( $item['detail'] ) ) : ?>
							<span class="mme-seo-log-detail"><?php echo esc_html( $item['detail'] ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $item['url'] ) ) : ?>
							<span class="mme-seo-log-url"><?php self::url_cell( $item['url'] ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Plan for next month.
	 *
	 * @param array $r Report.
	 */
	private static function render_plan( array $r ) {
		$items = isset( $r['plan'] ) ? $r['plan'] : array();
		usort(
			$items,
			function ( $a, $b ) {
				$pa = isset( $a['priority'] ) ? $a['priority'] : 99;
				$pb = isset( $b['priority'] ) ? $b['priority'] : 99;
				return $pa - $pb;
			}
		);
		?>
		<section class="mme-seo-card">
			<h2><?php esc_html_e( 'Kế hoạch tháng tới', 'mme-seo-connector' ); ?></h2>
			<?php if ( ! $items ) : ?>
				<p class="mme-seo-sub"><?php esc_html_e( 'Chưa có mục nào.', 'mme-seo-connector' ); ?></p>
			<?php else : ?>
				<ol class="mme-seo-plan">
				<?php foreach ( $items as $item ) : ?>
					<li>
						<?php if ( isset( $item['priority'] ) ) : ?>
							<span class="mme-seo-prio mme-seo-prio--<?php echo esc_attr( (string) $item['priority'] ); ?>">
								<?php
								/* translators: %d: priority. */
								echo esc_html( sprintf( __( 'Ưu tiên %d', 'mme-seo-connector' ), $item['priority'] ) );
								?>
							</span>
						<?php endif; ?>
						<span class="mme-seo-log-title"><?php echo esc_html( $item['title'] ); ?></span>
						<?php if ( ! empty( $item['detail'] ) ) : ?>
							<span class="mme-seo-log-detail"><?php echo esc_html( $item['detail'] ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Print a URL as a short link (path relative to the site when possible).
	 *
	 * @param string|null $url URL.
	 */
	private static function url_cell( $url ) {
		if ( empty( $url ) ) {
			echo '<span class="mme-seo-sub">–</span>';
			return;
		}
		$label = preg_replace( '~^https?://[^/]+~i', '', $url );
		if ( '' === $label ) {
			$label = '/';
		}
		printf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer" class="mme-seo-url" title="%2$s">%3$s</a>',
			esc_url( $url ),
			esc_attr( $url ),
			esc_html( rawurldecode( $label ) )
		);
	}

	/**
	 * Vietnamese number format.
	 *
	 * @param int|float $value    Value.
	 * @param int       $decimals Decimals.
	 * @return string
	 */
	private static function num( $value, $decimals ) {
		return number_format( (float) $value, $decimals, ',', '.' );
	}
}
