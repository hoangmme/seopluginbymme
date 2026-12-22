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
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_widget' ) );
	}

	/**
	 * wp-admin Dashboard widget: latest published period at a glance.
	 */
	public static function register_widget() {
		if ( ! current_user_can( MME_SEO_Install::CAP_VIEW ) ) {
			return;
		}
		wp_add_dashboard_widget( 'mme_seo_widget', MME_SEO_Settings::brand_name(), array( __CLASS__, 'render_widget' ) );
	}

	/**
	 * Widget body.
	 */
	public static function render_widget() {
		$row = MME_SEO_Periods::latest_published();
		$f   = self::freshness();
		echo '<div class="mme-seo-widget">';
		echo '<p class="mme-seo-widget-status mme-seo-widget-status--' . esc_attr( $f['state'] ) . '">' . esc_html( $f['message'] ) . '</p>';
		if ( $row ) {
			$r    = $row['report'];
			$t    = $r['totals'];
			$prev = isset( $r['prev_totals'] ) && is_array( $r['prev_totals'] ) ? $r['prev_totals'] : array();
			list( $s, $e ) = MME_SEO_Periods::date_range( $row );
			$delta = function ( $key ) use ( $t, $prev ) {
				if ( empty( $prev[ $key ] ) ) {
					return '';
				}
				$pct = ( $t[ $key ] - $prev[ $key ] ) / $prev[ $key ] * 100;
				return sprintf( ' (%s%s%%)', $pct >= 0 ? '+' : '−', number_format( abs( $pct ), 0, ',', '.' ) );
			};
			$work = isset( $r['work_log'] ) ? count( $r['work_log'] ) : 0;
			$open = MME_SEO_Client_Todo::open_count( $row );
			echo '<p class="mme-seo-widget-source">' . esc_html( MME_SEO_Report_View::system_label( 'Google Search Console' ) . ' · ' . MME_SEO_Report_View::range_label( $s, $e ) ) . '</p>';
			echo '<ul class="mme-seo-widget-stats">';
			echo '<li><strong>' . esc_html( MME_SEO_Report_View::num( $t['clicks'] ) ) . '</strong> ' . esc_html__( 'click', 'mme-seo-connector' ) . esc_html( $delta( 'clicks' ) ) . '</li>';
			echo '<li><strong>' . esc_html( MME_SEO_Report_View::num( $t['impressions'] ) ) . '</strong> ' . esc_html__( 'lượt hiển thị', 'mme-seo-connector' ) . esc_html( $delta( 'impressions' ) ) . '</li>';
			echo '<li><strong>' . esc_html( (string) $work ) . '</strong> ' . esc_html__( 'việc MME đã làm', 'mme-seo-connector' ) . '</li>';
			echo '<li><strong>' . esc_html( (string) $open ) . '</strong> ' . esc_html__( 'việc khách cần làm còn mở', 'mme-seo-connector' ) . '</li>';
			echo '</ul>';
		}
		echo '<p><a class="button button-primary" href="' . esc_url( self::url( $row ? $row['period'] : null ) ) . '">' . esc_html__( 'Mở báo cáo SEO', 'mme-seo-connector' ) . '</a></p>';
		echo '</div>';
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
			MME_SEO_Install::CAP_SETTINGS,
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
		if ( 'index.php' === $hook ) {
			wp_enqueue_style( 'mme-seo-dashboard', MME_SEO_URL . 'assets/css/dashboard.css', array(), MME_SEO_VERSION );
			return;
		}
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
		$inactive = MME_SEO_Settings::STATUS_INACTIVE === MME_SEO_Settings::status();

		if ( $inactive ) {
			$msg = $latest
				/* translators: %s: last data date. */
				? sprintf( __( 'Số liệu SEO không còn được cập nhật kể từ %s.', 'mme-seo-connector' ), self::format_date( $latest['data_through'] ) )
				: __( 'Số liệu SEO hiện không được cập nhật.', 'mme-seo-connector' );
			/* translators: %s: agency name and contact. */
			$msg .= ' ' . sprintf( __( 'Liên hệ %s để tiếp tục.', 'mme-seo-connector' ), MME_SEO_Settings::agency_name() );
			return array(
				'state'   => 'inactive',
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

		$by    = MME_SEO_Settings::agency_name();
		$parts = array(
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
				<div class="mme-seo-header-actions">
					<?php self::render_period_picker( $visible, $row ? $row['period'] : '' ); ?>
					<?php if ( $row ) : ?>
						<button type="button" class="button mme-seo-print" onclick="window.print()"><?php esc_html_e( 'In / Lưu PDF', 'mme-seo-connector' ); ?></button>
					<?php endif; ?>
				</div>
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

			$tab = isset( $_GET['tab'] ) && 'detail' === $_GET['tab'] ? 'detail' : 'report'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view.
			if ( isset( $_GET['todo_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				echo '<div class="notice notice-success inline is-dismissible mme-seo-noprint"><p>' . esc_html__( 'Đã lưu việc cần làm.', 'mme-seo-connector' ) . '</p></div>';
			}
			$tabs = array(
				'report' => __( 'Báo cáo tháng', 'mme-seo-connector' ),
				'detail' => __( 'Chi tiết', 'mme-seo-connector' ),
			);
			echo '<nav class="nav-tab-wrapper mme-seo-tabs">';
			foreach ( $tabs as $key => $label ) {
				$url = add_query_arg(
					array(
						'page'   => self::SLUG,
						'period' => $row['period'],
						'tab'    => $key,
					),
					admin_url( 'admin.php' )
				);
				echo '<a class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( $url ) . '"' . ( $key === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
			}
			echo '</nav>';
			/* translators: 1: brand, 2: month. */
			echo '<p class="mme-seo-print-title">' . esc_html( sprintf( __( '%1$s · Báo cáo SEO tháng %2$s', 'mme-seo-connector' ), $brand, self::format_month( $row['period'] ) ) ) . '</p>';

			if ( 'detail' === $tab ) {
				MME_SEO_Report_View::render_detail_tab( $row );
			} else {
				MME_SEO_Report_View::render_report_tab( $row );
			}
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
			'fresh'    => __( 'Đang cập nhật', 'mme-seo-connector' ),
			'waiting'  => __( 'Chờ kỳ mới', 'mme-seo-connector' ),
			'inactive' => __( 'Không hoạt động', 'mme-seo-connector' ),
			'empty'    => __( 'Chưa có báo cáo', 'mme-seo-connector' ),
		);
		$provider = MME_SEO_Settings::agency_name();
		$contact  = MME_SEO_Settings::agency_contact_html();
		?>
		<div class="mme-seo-fresh mme-seo-fresh--<?php echo esc_attr( $f['state'] ); ?>" role="status">
			<span class="mme-seo-fresh-badge"><span class="mme-seo-fresh-dot" aria-hidden="true"></span><?php echo esc_html( $labels[ $f['state'] ] ); ?></span>
			<span class="mme-seo-fresh-msg"><?php echo esc_html( $f['message'] ); ?></span>
			<span class="mme-seo-fresh-contact">
				<?php
				/* translators: %s: agency name. */
				echo esc_html( sprintf( __( 'Thực hiện bởi %s', 'mme-seo-connector' ), $provider ) );
				if ( '' !== $contact ) {
					echo ' · ' . $contact; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in agency_contact_html().
				}
				?>
			</span>
		</div>
		<?php
	}
}
