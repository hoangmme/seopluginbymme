<?php
/**
 * Report rendering: tier 1 (GSC), tier 2 (MME metrics), tier 3 (work) and the detail tab.
 *
 * Rules (spec §4 F1): every data block carries a source + date label; GSC blocks link to
 * Search Console for the same date range; missing values render "Chưa đo", never a guess.
 *
 * @package MME_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders one report period.
 */
class MME_SEO_Report_View {

	/**
	 * Current period row.
	 *
	 * @var array
	 */
	private static $row;

	/**
	 * Render the "report" tab.
	 *
	 * @param array $row Period row with 'report'.
	 */
	public static function render_report_tab( array $row ) {
		self::$row = $row;
		$r         = $row['report'];
		$mme       = isset( $r['mme'] ) && is_array( $r['mme'] ) ? $r['mme'] : array();

		// What MMe SEO measures itself comes first; periods without a rank check keep the block further down.
		$ranked = self::has_measured_ranks( $mme );
		if ( $ranked ) {
			self::tier_header( 'mme', __( 'MMe SEO theo dõi thứ hạng', 'mme-seo-connector' ), __( 'MMe SEO tự đo vị trí của web trên Google cho các từ khoá đã chọn, ở từng nước khách mua. Google Search Console không có số liệu này.', 'mme-seo-connector' ), '' );
			self::block_mme_keywords( $r, $mme );
		}

		self::tier_header( 'gsc', __( 'Số liệu Google xác nhận', 'mme-seo-connector' ), self::gsc_label(), self::gsc_button( '', array(), __( 'Đối chiếu trên Google Search Console', 'mme-seo-connector' ), true ) );
		self::gsc_hint();
		self::block_overview( $r );
		self::block_history();
		// The insight column needs room: stack the two tables instead of placing them side by side.
		$wide = self::pluck( isset( $r['top_queries'] ) ? $r['top_queries'] : array(), 'insight' ) || self::pluck( isset( $r['top_pages'] ) ? $r['top_pages'] : array(), 'insight' );
		echo '<div class="mme-seo-grid' . ( $wide ? ' mme-seo-grid--stack' : '' ) . '">';
		self::block_queries( $r, 15 );
		self::block_pages( $r, 15 );
		echo '</div>';
		self::block_movers( $r );
		echo '<div class="mme-seo-grid">';
		self::block_countries( $r );
		self::block_devices( $r );
		echo '</div>';

		self::tier_header( 'mme-more', __( 'MMe SEO phân tích thêm (Google không có)', 'mme-seo-connector' ), __( 'Nguồn ghi rõ ở từng mục. Ô "Chưa đo" là chỉ số chưa được đo trong kỳ này.', 'mme-seo-connector' ), '' );
		if ( ! $ranked ) {
			self::block_mme_keywords( $r, $mme );
		}
		echo '<div class="mme-seo-grid">';
		self::block_backlinks( $mme );
		self::block_technical( $mme );
		echo '</div>';
		self::block_competitors( $mme );
		self::block_pillars( $mme );
		self::block_roadmap( $mme );

		self::tier_header( 'work', __( 'Công việc', 'mme-seo-connector' ), '', '' );
		echo '<div class="mme-seo-grid">';
		self::block_work_log( $r );
		self::block_plan( $r );
		echo '</div>';
		self::block_client_todo( $row );
		self::block_note( $r );
	}

	/**
	 * Render the "detail" tab: full tables and the live content audit.
	 *
	 * @param array $row Period row with 'report'.
	 */
	public static function render_detail_tab( array $row ) {
		self::$row = $row;
		$r         = $row['report'];
		$mme       = isset( $r['mme'] ) && is_array( $r['mme'] ) ? $r['mme'] : array();
		if ( self::has_measured_ranks( $mme ) ) {
			self::tier_header( 'mme', __( 'MMe SEO theo dõi thứ hạng', 'mme-seo-connector' ), __( 'MMe SEO tự đo vị trí của web trên Google, trên máy tính và điện thoại, ở từng nước khách mua. Google Search Console không có số liệu này.', 'mme-seo-connector' ), '' );
			self::block_mme_keywords( $r, $mme, true );
		}
		self::tier_header( 'gsc', __( 'Chi tiết số liệu Google', 'mme-seo-connector' ), self::gsc_label(), self::gsc_button( '', array(), __( 'Đối chiếu trên Google Search Console', 'mme-seo-connector' ), true ) );
		self::block_daily_table( $r );
		self::block_history_table();
		self::block_queries( $r, 0 );
		self::block_pages( $r, 0 );
		self::tier_header( 'site', __( 'MMe SEO kiểm tra nội dung trên web', 'mme-seo-connector' ), '', '' );
		self::block_content_audit();
	}

	/* ------------------------------------------------------------------ */
	/* Labels, links, formatting                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * "Nguồn: Google Search Console · 01/11–26/11/2026 · property" – plain Google numbers, no MMe SEO chip.
	 *
	 * @return string
	 */
	private static function gsc_label() {
		list( $s, $e ) = MME_SEO_Periods::date_range( self::$row );
		$prop          = isset( self::$row['report']['gsc_property'] ) ? self::$row['report']['gsc_property'] : '';
		$label         = __( 'Nguồn: Google Search Console', 'mme-seo-connector' ) . ' · ' . self::range_label( $s, $e );
		return '' !== $prop ? $label . ' · ' . $prop : $label;
	}

	/**
	 * "MMe SEO · nguồn: <origin>" – only for blocks MMe SEO measures, compares or analyses itself.
	 *
	 * @param string $origin Origin, e.g. "Google Search Console". Empty = MMe SEO's own data.
	 * @return string
	 */
	public static function system_label( $origin = '' ) {
		if ( '' === $origin ) {
			return MME_SEO_SYSTEM_NAME;
		}
		/* translators: %s: data origin. */
		return MME_SEO_SYSTEM_NAME . ' · ' . sprintf( __( 'nguồn: %s', 'mme-seo-connector' ), $origin );
	}

	/**
	 * Source line HTML; a leading "MMe SEO" becomes a chip.
	 *
	 * @param string $source Source label (plain text).
	 * @return string Safe HTML.
	 */
	private static function source_html( $source ) {
		$lead = MME_SEO_SYSTEM_NAME . ' · ';
		if ( 0 === strpos( $source, $lead ) ) {
			return '<p class="mme-seo-source"><span class="mme-seo-system">' . esc_html( MME_SEO_SYSTEM_NAME ) . '</span> ' . esc_html( substr( $source, strlen( $lead ) ) ) . '</p>';
		}
		return '<p class="mme-seo-source">' . esc_html( $source ) . '</p>';
	}

	/**
	 * Rank: number, "Ngoài top N" (measured, not found) or "Chưa đo".
	 *
	 * @param int|float|null $rank  Rank.
	 * @param int            $depth Results checked, 0 = not measured.
	 * @return string
	 */
	private static function rank_text( $rank, $depth ) {
		if ( null === $rank && $depth ) {
			/* translators: %d: number of results checked. */
			return sprintf( __( 'Ngoài top %d', 'mme-seo-connector' ), $depth );
		}
		return self::na( $rank, is_float( $rank ) ? 1 : 0 );
	}

	/**
	 * Whether this period has at least one keyword that was really checked.
	 *
	 * @param array $mme MME block.
	 * @return bool
	 */
	private static function has_measured_ranks( array $mme ) {
		$rows = isset( $mme['keywords']['rows'] ) ? $mme['keywords']['rows'] : array();
		foreach ( $rows as $k ) {
			if ( isset( $k['rank'] ) || ! empty( $k['checked_depth'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Column heading "MMe SEO Nhận định".
	 *
	 * @return string Safe HTML.
	 */
	private static function insight_heading() {
		return '<span class="mme-seo-system">' . esc_html( MME_SEO_SYSTEM_NAME ) . '</span> ' . esc_html__( 'Nhận định', 'mme-seo-connector' );
	}

	/**
	 * One insight cell. Levels: action (needs work), watch, good, ignore (not a target).
	 *
	 * @param array|null $insight { text, level }.
	 * @return string Safe HTML.
	 */
	private static function insight_html( $insight ) {
		if ( ! is_array( $insight ) || empty( $insight['text'] ) ) {
			return '<span class="mme-seo-sub">–</span>';
		}
		$labels = array(
			'action' => __( 'Cần làm', 'mme-seo-connector' ),
			'watch'  => __( 'Theo dõi', 'mme-seo-connector' ),
			'good'   => __( 'Tốt', 'mme-seo-connector' ),
			'ignore' => __( 'Bỏ qua', 'mme-seo-connector' ),
		);
		$level  = isset( $insight['level'], $labels[ $insight['level'] ] ) ? $insight['level'] : 'watch';
		return '<span class="mme-seo-insight mme-seo-insight--' . esc_attr( $level ) . '">' . esc_html( $labels[ $level ] ) . '</span> ' . esc_html( $insight['text'] );
	}

	/**
	 * Whether a date range stops before the last day of its month.
	 *
	 * @param string $end YYYY-MM-DD.
	 * @return bool
	 */
	private static function is_partial( $end ) {
		return gmdate( 'Y-m-t', strtotime( $end . ' UTC' ) ) !== $end;
	}

	/**
	 * "01/11–26/11/2026".
	 *
	 * @param string $start YYYY-MM-DD.
	 * @param string $end   YYYY-MM-DD.
	 * @return string
	 */
	public static function range_label( $start, $end ) {
		$s = explode( '-', $start );
		$e = explode( '-', $end );
		if ( 3 !== count( $s ) || 3 !== count( $e ) ) {
			return '';
		}
		$left = $s[0] === $e[0] ? "{$s[2]}/{$s[1]}" : "{$s[2]}/{$s[1]}/{$s[0]}";
		return "{$left}–{$e[2]}/{$e[1]}/{$e[0]}";
	}

	/**
	 * "MMe SEO · nguồn: DataForSEO Backlinks · đo 03/12/2026" / "MMe SEO · rank tracking · Chưa đo".
	 *
	 * @param array $block Block with source/measured_at.
	 * @return string
	 */
	private static function mme_label( array $block ) {
		$name   = MME_SEO_SYSTEM_NAME;
		$source = ! empty( $block['source'] ) ? trim( str_ireplace( "(qua {$name})", '', $block['source'] ) ) : '';
		if ( 0 === stripos( $source, $name ) ) {
			// "MMe SEO audit" → our own measurement.
			$own    = trim( substr( $source, strlen( $name ) ) );
			$source = '' === $own ? $name : $name . ' · ' . $own;
		} else {
			$source = self::system_label( $source );
		}
		$date   = ! empty( $block['measured_at'] )
			/* translators: %s: date. */
			? sprintf( __( 'đo %s', 'mme-seo-connector' ), MME_SEO_Dashboard::format_date( $block['measured_at'] ) )
			: __( 'Chưa đo', 'mme-seo-connector' );
		return $source . ' · ' . $date;
	}

	/**
	 * GSC button/link HTML ('' when the report has no gsc_property).
	 *
	 * @param string $breakdown Breakdown.
	 * @param array  $filters   Filters.
	 * @param string $text      Link text.
	 * @param bool   $button    Render as button.
	 * @return string
	 */
	private static function gsc_button( $breakdown, array $filters, $text, $button = false ) {
		$url = MME_SEO_GSC_Link::for_period( self::$row, $breakdown, $filters );
		if ( '' === $url ) {
			return '';
		}
		return sprintf(
			'<a class="%1$s" href="%2$s" target="_blank" rel="noopener noreferrer" title="%3$s">%4$s</a>',
			$button ? 'button button-secondary mme-seo-gsc' : 'mme-seo-gsc-link',
			esc_url( $url ),
			esc_attr__( 'Mở Google Search Console với cùng khoảng ngày (cần quyền xem property)', 'mme-seo-connector' ),
			esc_html( $text ) . ( $button ? ' <span aria-hidden="true">↗</span>' : '' )
		);
	}

	/**
	 * Tier heading.
	 *
	 * @param string $key    Slug.
	 * @param string $title  Title.
	 * @param string $sub    Subtitle (plain text).
	 * @param string $action Safe HTML (button).
	 */
	private static function tier_header( $key, $title, $sub, $action ) {
		?>
		<div class="mme-seo-tier mme-seo-tier--<?php echo esc_attr( $key ); ?>" id="mme-seo-tier-<?php echo esc_attr( $key ); ?>">
			<div>
				<h2 class="mme-seo-tier-title"><?php echo esc_html( $title ); ?></h2>
				<?php if ( '' !== $sub ) : ?>
					<?php echo self::source_html( $sub ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in source_html(). ?>
				<?php endif; ?>
			</div>
			<?php echo $action; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in gsc_button(). ?>
		</div>
		<?php
	}

	/**
	 * Card opening with title, source label and optional action.
	 *
	 * @param string $title  Title.
	 * @param string $source Source label (plain text).
	 * @param string $action Safe HTML.
	 * @param string $id     Optional id.
	 */
	private static function card_open( $title, $source, $action = '', $id = '' ) {
		echo '<section class="mme-seo-card"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>';
		echo '<div class="mme-seo-card-head"><div><h3>' . esc_html( $title ) . '</h3>';
		if ( '' !== $source ) {
			echo self::source_html( $source ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in source_html().
		}
		echo '</div>' . $action . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- action is built escaped.
	}

	/**
	 * Card closing.
	 */
	private static function card_close() {
		echo '</section>';
	}

	/**
	 * Number or "Chưa đo".
	 *
	 * @param mixed $value    Value.
	 * @param int   $decimals Decimals.
	 * @return string
	 */
	public static function na( $value, $decimals = 0 ) {
		if ( null === $value || '' === $value ) {
			return __( 'Chưa đo', 'mme-seo-connector' );
		}
		return self::num( $value, $decimals );
	}

	/**
	 * Vietnamese number format.
	 *
	 * @param int|float $value    Value.
	 * @param int       $decimals Decimals.
	 * @return string
	 */
	public static function num( $value, $decimals = 0 ) {
		return number_format( (float) $value, $decimals, ',', '.' );
	}

	/**
	 * Percent from a 0–1 ratio.
	 *
	 * @param float|null $ratio Ratio.
	 * @return string
	 */
	private static function pct( $ratio ) {
		return null === $ratio ? '–' : self::num( $ratio * 100, 1 ) . '%';
	}

	/**
	 * Values of one key across rows; rows without the key are skipped (no warnings).
	 *
	 * @param array[] $rows Rows.
	 * @param string  $key  Key.
	 * @return array
	 */
	private static function pluck( array $rows, $key ) {
		$out = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row[ $key ] ) ) {
				$out[] = $row[ $key ];
			}
		}
		return $out;
	}

	/**
	 * Shorten long text (some GSC queries are hundreds of characters).
	 *
	 * @param string $text   Text.
	 * @param int    $max    Max characters.
	 * @param string $suffix Suffix when cut.
	 * @return string
	 */
	private static function shorten( $text, $max, $suffix = '…' ) {
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > $max ) {
			return rtrim( mb_substr( $text, 0, $max, 'UTF-8' ) ) . $suffix;
		}
		return $text;
	}

	/**
	 * Escaped "Chưa đo" cell class.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function na_class( $value ) {
		return null === $value || '' === $value ? ' mme-seo-na' : '';
	}

	/**
	 * Print a URL as a short link (path relative to the site).
	 *
	 * @param string|null $url URL.
	 */
	public static function url_cell( $url ) {
		if ( empty( $url ) ) {
			echo '<span class="mme-seo-sub">–</span>';
			return;
		}
		$label = preg_replace( '~^https?://[^/]+~i', '', $url );
		printf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer" class="mme-seo-url" title="%2$s">%3$s</a>',
			esc_url( $url ),
			esc_attr( $url ),
			esc_html( '' === $label ? '/' : rawurldecode( $label ) )
		);
	}

	/**
	 * Vietnamese country name from GSC alpha-3 code.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function country_name( $code ) {
		$names = array(
			'vnm' => 'Việt Nam', 'usa' => 'Hoa Kỳ', 'ind' => 'Ấn Độ', 'chn' => 'Trung Quốc', 'twn' => 'Đài Loan',
			'kor' => 'Hàn Quốc', 'jpn' => 'Nhật Bản', 'idn' => 'Indonesia', 'tha' => 'Thái Lan', 'mys' => 'Malaysia',
			'sgp' => 'Singapore', 'phl' => 'Philippines', 'hkg' => 'Hồng Kông', 'khm' => 'Campuchia', 'lao' => 'Lào',
			'mmr' => 'Myanmar', 'deu' => 'Đức', 'fra' => 'Pháp', 'gbr' => 'Anh', 'ita' => 'Ý', 'esp' => 'Tây Ban Nha',
			'nld' => 'Hà Lan', 'bel' => 'Bỉ', 'che' => 'Thuỵ Sĩ', 'swe' => 'Thuỵ Điển', 'pol' => 'Ba Lan', 'tur' => 'Thổ Nhĩ Kỳ',
			'rus' => 'Nga', 'ukr' => 'Ukraina', 'bra' => 'Brazil', 'mex' => 'Mexico', 'can' => 'Canada', 'aus' => 'Úc',
			'pak' => 'Pakistan', 'bgd' => 'Bangladesh', 'lka' => 'Sri Lanka', 'are' => 'UAE', 'sau' => 'Ả Rập Xê Út',
			'irn' => 'Iran', 'egy' => 'Ai Cập', 'nga' => 'Nigeria', 'cmr' => 'Cameroon', 'civ' => 'Bờ Biển Ngà',
			'zaf' => 'Nam Phi', 'arg' => 'Argentina', 'chl' => 'Chile', 'col' => 'Colombia', 'per' => 'Peru',
			'kaz' => 'Kazakhstan', 'blr' => 'Belarus', 'cze' => 'Séc', 'ken' => 'Kenya', 'lbr' => 'Liberia', 'tza' => 'Tanzania',
			'gha' => 'Ghana', 'dnk' => 'Đan Mạch', 'hrv' => 'Croatia', 'cyp' => 'Síp', 'brn' => 'Brunei', 'isr' => 'Israel', 'ltu' => 'Litva',
			'svn' => 'Slovenia', 'aut' => 'Áo', 'rou' => 'Romania', 'hun' => 'Hungary', 'prt' => 'Bồ Đào Nha', 'grc' => 'Hy Lạp', 'fin' => 'Phần Lan', 'nor' => 'Na Uy', 'irl' => 'Ireland', 'nzl' => 'New Zealand', 'zzz' => 'Không xác định',
		);
		$key = strtolower( $code );
		return isset( $names[ $key ] ) ? $names[ $key ] : strtoupper( $code );
	}

	/* ------------------------------------------------------------------ */
	/* Tier 1 – GSC                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Hint: ask for restricted GSC access.
	 */
	private static function gsc_hint() {
		if ( empty( self::$row['report']['gsc_property'] ) ) {
			return;
		}
		echo '<p class="mme-seo-hint">' . esc_html__( 'Lượt click, hiển thị và vị trí ở phần này là số của Google, giữ nguyên. Chỗ nào có nhãn MMe SEO là phần hệ thống của MME làm thêm: nhận định từng dòng, so sánh các tháng, đo thứ hạng theo từng nước, backlink và kiểm tra nội dung. Bấm "Đối chiếu" để mở GSC cùng khoảng ngày (cần quyền xem property – có thể nhờ MME cấp quyền "người dùng hạn chế").', 'mme-seo-connector' ) . '</p>';
	}

	/**
	 * KPI tiles + daily charts.
	 *
	 * @param array $r Report.
	 */
	private static function block_overview( array $r ) {
		$t    = $r['totals'];
		$prev = isset( $r['prev_totals'] ) && is_array( $r['prev_totals'] ) ? $r['prev_totals'] : array();
		$end  = MME_SEO_Periods::date_range( self::$row )[1];
		/* translators: %s: last day with data. */
		$partial = self::is_partial( $end ) ? ' ' . sprintf( __( '(tạm tính đến %s)', 'mme-seo-connector' ), MME_SEO_Dashboard::format_date( $end ) ) : '';
		self::card_open(
			/* translators: %s: month. */
			sprintf( __( 'Tổng quan tháng %s', 'mme-seo-connector' ), MME_SEO_Dashboard::format_month( self::$row['period'] ) ) . $partial,
			self::gsc_label() . ( $prev ? ' · ' . __( 'so với tháng trước', 'mme-seo-connector' ) : '' ),
			self::gsc_button( '', array(), __( 'Đối chiếu', 'mme-seo-connector' ), true )
		);
		echo '<div class="mme-seo-kpis">';
		self::kpi( __( 'Lượt click', 'mme-seo-connector' ), $t, $prev, 'clicks', 0, false );
		self::kpi( __( 'Lượt hiển thị', 'mme-seo-connector' ), $t, $prev, 'impressions', 0, false );
		self::kpi( __( 'CTR', 'mme-seo-connector' ), $t, $prev, 'ctr', 1, false, true );
		self::kpi( __( 'Vị trí trung bình', 'mme-seo-connector' ), $t, $prev, 'position', 1, true );
		echo '</div>';
		self::daily_charts( $r );
		self::card_close();
	}

	/**
	 * One KPI tile.
	 *
	 * @param string $label           Label.
	 * @param array  $t               Totals.
	 * @param array  $prev            Previous totals.
	 * @param string $key             Metric key.
	 * @param int    $decimals        Decimals.
	 * @param bool   $lower_is_better Position.
	 * @param bool   $percent         Show as percent.
	 */
	private static function kpi( $label, array $t, array $prev, $key, $decimals, $lower_is_better, $percent = false ) {
		$value = isset( $t[ $key ] ) ? $t[ $key ] : null;
		if ( 'ctr' === $key && null === $value && ! empty( $t['impressions'] ) ) {
			$value = $t['clicks'] / $t['impressions'];
		}
		$shown = null === $value ? __( 'Chưa đo', 'mme-seo-connector' ) : ( $percent ? self::num( $value * 100, $decimals ) . '%' : self::num( $value, $decimals ) );
		$delta = '';
		$class = 'flat';
		if ( null !== $value && isset( $prev[ $key ] ) ) {
			$d = $value - $prev[ $key ];
			if ( $percent ) {
				$d_txt = self::num( abs( $d ) * 100, 1 ) . ' điểm %';
			} elseif ( $prev[ $key ] > 0 && ! $lower_is_better ) {
				$d_txt = self::num( abs( $d ) / $prev[ $key ] * 100, 0 ) . '%';
			} else {
				$d_txt = self::num( abs( $d ), $decimals );
			}
			if ( abs( $d ) < 1e-9 ) {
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
			<div class="mme-seo-kpi-value<?php echo esc_attr( self::na_class( $value ) ); ?>"><?php echo esc_html( $shown ); ?></div>
			<?php if ( $delta ) : ?>
				<div class="mme-seo-kpi-delta mme-seo-<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $delta ); ?></div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Sorted daily rows.
	 *
	 * @param array $r Report.
	 * @return array[]
	 */
	private static function daily( array $r ) {
		$daily = isset( $r['daily'] ) ? $r['daily'] : array();
		usort(
			$daily,
			function ( $a, $b ) {
				return strcmp( $a['date'], $b['date'] );
			}
		);
		return $daily;
	}

	/**
	 * Daily small multiples.
	 *
	 * @param array $r Report.
	 */
	private static function daily_charts( array $r ) {
		$daily = self::daily( $r );
		if ( ! $daily ) {
			return;
		}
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
				'type'    => 'line',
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
	}

	/**
	 * Monthly history (published periods).
	 */
	private static function block_history() {
		$include = MME_SEO_Periods::STATUS_PUBLISHED !== self::$row['status'] ? self::$row : null;
		$hist    = MME_SEO_Periods::history( $include );
		if ( count( $hist ) < 2 ) {
			return;
		}
		$first = $hist[0];
		$last  = $hist[ count( $hist ) - 1 ];
		self::card_open(
			__( 'Lịch sử theo tháng', 'mme-seo-connector' ),
			/* translators: 1: date range, 2: count. */
			self::system_label() . ' · ' . sprintf( __( 'lưu và tổng hợp từng tháng từ Google Search Console · %1$s · %2$d kỳ đã xuất bản', 'mme-seo-connector' ), self::range_label( $first['start'], $last['end'] ), count( array_filter( $hist, function ( $h ) { return MME_SEO_Periods::STATUS_PUBLISHED === $h['status']; } ) ) ), // phpcs:ignore Generic.Formatting.MultipleStatementAlignment
			''
		);
		echo '<div class="mme-seo-charts">';
		foreach ( array(
			'clicks'      => __( 'Lượt click mỗi tháng', 'mme-seo-connector' ),
			'impressions' => __( 'Lượt hiển thị mỗi tháng', 'mme-seo-connector' ),
		) as $key => $title ) {
			$points = array();
			foreach ( $hist as $h ) {
				$points[] = array(
					'x'         => MME_SEO_Dashboard::format_month( $h['period'] ) . ( self::is_partial( $h['end'] ) ? '*' : '' ),
					'y'         => $h[ $key ],
					'highlight' => $h['period'] === self::$row['period'],
					'note'      => self::range_label( $h['start'], $h['end'] ) . ( MME_SEO_Periods::STATUS_PUBLISHED !== $h['status'] ? ' (nháp)' : '' ),
				);
			}
			$config = array(
				'type'    => 'bars',
				'points'  => $points,
				'options' => array( 'label' => 'clicks' === $key ? __( 'Click', 'mme-seo-connector' ) : __( 'Hiển thị', 'mme-seo-connector' ) ),
			);
			echo '<figure class="mme-seo-chart"><figcaption>' . esc_html( $title ) . '</figcaption>';
			echo '<div class="mme-seo-chart-canvas" data-mme-chart="' . esc_attr( wp_json_encode( $config ) ) . '"></div></figure>';
		}
		echo '</div>';
		$has_partial = (bool) array_filter(
			$hist,
			function ( $h ) {
				return self::is_partial( $h['end'] );
			}
		);
		echo '<p class="mme-seo-sub">' . esc_html__( 'Cột đậm là tháng đang xem. Bảng số liệu đầy đủ ở tab "Chi tiết".', 'mme-seo-connector' ) . ( $has_partial ? ' ' . esc_html__( '* Tháng chưa đủ ngày, số tạm tính.', 'mme-seo-connector' ) : '' ) . '</p>';
		self::card_close();
	}

	/**
	 * Top queries, with optional group filter.
	 *
	 * @param array $r     Report.
	 * @param int   $limit 0 = all.
	 */
	private static function block_queries( array $r, $limit ) {
		$rows = isset( $r['top_queries'] ) ? $r['top_queries'] : array();
		if ( ! $rows ) {
			return;
		}
		$groups = array_values( array_unique( array_filter( self::pluck( $rows, 'group' ) ) ) );
		sort( $groups );
		$table_id = 'mme-seo-queries-' . ( $limit ? 'top' : 'all' );
		$insights = (bool) self::pluck( $rows, 'insight' );
		self::card_open(
			$limit ? __( 'Truy vấn hàng đầu', 'mme-seo-connector' ) : __( 'Tất cả truy vấn trong báo cáo', 'mme-seo-connector' ),
			self::gsc_label(),
			self::gsc_button( 'query', array(), __( 'Đối chiếu', 'mme-seo-connector' ), true )
		);
		if ( $groups ) {
			echo '<p class="mme-seo-filter"><label>' . esc_html__( 'Nhóm', 'mme-seo-connector' ) . ' <select data-mme-filter="' . esc_attr( $table_id ) . '"><option value="">' . esc_html__( 'Tất cả', 'mme-seo-connector' ) . '</option>';
			foreach ( $groups as $g ) {
				echo '<option value="' . esc_attr( $g ) . '">' . esc_html( $g ) . '</option>';
			}
			echo '</select></label></p>';
		}
		$shown = $limit ? array_slice( $rows, 0, $limit ) : $rows;
		?>
		<div class="mme-seo-scroll">
		<table class="widefat striped mme-seo-table" id="<?php echo esc_attr( $table_id ); ?>">
			<thead><tr>
				<th><?php esc_html_e( 'Truy vấn', 'mme-seo-connector' ); ?></th>
				<?php if ( $groups ) : ?><th><?php esc_html_e( 'Nhóm', 'mme-seo-connector' ); ?></th><?php endif; ?>
				<th class="num"><?php esc_html_e( 'Click', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Hiển thị', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'CTR', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Vị trí', 'mme-seo-connector' ); ?></th>
				<?php if ( $insights ) : ?><th><?php echo self::insight_heading(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th><?php endif; ?>
			</tr></thead>
			<tbody>
			<?php foreach ( $shown as $q ) : ?>
				<?php $ctr = isset( $q['ctr'] ) ? $q['ctr'] : ( $q['impressions'] > 0 ? $q['clicks'] / $q['impressions'] : null ); ?>
				<tr data-group="<?php echo esc_attr( isset( $q['group'] ) ? $q['group'] : '' ); ?>">
					<td class="mme-seo-query" title="<?php echo esc_attr( $q['query'] ); ?>"><?php echo esc_html( self::shorten( $q['query'], 120 ) ); ?> <?php echo self::gsc_button( '', array( 'query' => self::shorten( $q['query'], 200, '' ) ), '↗' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<?php if ( $groups ) : ?><td><?php echo esc_html( isset( $q['group'] ) ? $q['group'] : '' ); ?></td><?php endif; ?>
					<td class="num"><?php echo esc_html( self::num( $q['clicks'] ) ); ?></td>
					<td class="num"><?php echo esc_html( self::num( $q['impressions'] ) ); ?></td>
					<td class="num"><?php echo esc_html( self::pct( $ctr ) ); ?></td>
					<td class="num"><?php echo esc_html( isset( $q['position'] ) ? self::num( $q['position'], 1 ) : '–' ); ?></td>
					<?php if ( $insights ) : ?><td class="mme-seo-insight-cell"><?php echo self::insight_html( isset( $q['insight'] ) ? $q['insight'] : null ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td><?php endif; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
		if ( $limit && count( $rows ) > $limit ) {
			/* translators: %d: number of rows. */
			echo '<p class="mme-seo-sub">' . esc_html( sprintf( __( 'Hiện %1$d/%2$d truy vấn. Xem đủ ở tab "Chi tiết".', 'mme-seo-connector' ), $limit, count( $rows ) ) ) . '</p>';
		}
		self::card_close();
	}

	/**
	 * Top pages.
	 *
	 * @param array $r     Report.
	 * @param int   $limit 0 = all.
	 */
	private static function block_pages( array $r, $limit ) {
		$rows = isset( $r['top_pages'] ) ? $r['top_pages'] : array();
		if ( ! $rows ) {
			return;
		}
		self::card_open(
			$limit ? __( 'Trang hàng đầu', 'mme-seo-connector' ) : __( 'Tất cả trang trong báo cáo', 'mme-seo-connector' ),
			self::gsc_label(),
			self::gsc_button( 'page', array(), __( 'Đối chiếu', 'mme-seo-connector' ), true )
		);
		$shown    = $limit ? array_slice( $rows, 0, $limit ) : $rows;
		$insights = (bool) self::pluck( $rows, 'insight' );
		?>
		<div class="mme-seo-scroll">
		<table class="widefat striped mme-seo-table">
			<thead><tr>
				<th><?php esc_html_e( 'Trang', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Click', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Hiển thị', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Vị trí', 'mme-seo-connector' ); ?></th>
				<?php if ( $insights ) : ?><th><?php echo self::insight_heading(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th><?php endif; ?>
			</tr></thead>
			<tbody>
			<?php foreach ( $shown as $p ) : ?>
				<tr>
					<td><?php self::url_cell( $p['url'] ); ?> <?php echo self::gsc_button( '', array( 'page' => $p['url'] ), '↗' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<td class="num"><?php echo esc_html( self::num( $p['clicks'] ) ); ?></td>
					<td class="num"><?php echo esc_html( self::num( $p['impressions'] ) ); ?></td>
					<td class="num"><?php echo esc_html( isset( $p['position'] ) ? self::num( $p['position'], 1 ) : '–' ); ?></td>
					<?php if ( $insights ) : ?><td class="mme-seo-insight-cell"><?php echo self::insight_html( isset( $p['insight'] ) ? $p['insight'] : null ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td><?php endif; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
		if ( $limit && count( $rows ) > $limit ) {
			/* translators: %d: number of rows. */
			echo '<p class="mme-seo-sub">' . esc_html( sprintf( __( 'Hiện %1$d/%2$d trang. Xem đủ ở tab "Chi tiết".', 'mme-seo-connector' ), $limit, count( $rows ) ) ) . '</p>';
		}
		self::card_close();
	}

	/**
	 * Gainers / losers by click change.
	 *
	 * @param array $r Report.
	 */
	private static function block_movers( array $r ) {
		$pages   = isset( $r['top_pages'] ) ? $r['top_pages'] : array();
		$gainers = array();
		$losers  = array();
		foreach ( $pages as $p ) {
			if ( ! isset( $p['change_clicks'] ) || 0 === (int) $p['change_clicks'] ) {
				continue;
			}
			if ( $p['change_clicks'] > 0 ) {
				$gainers[] = $p;
			} else {
				$losers[] = $p;
			}
		}
		if ( ! $gainers && ! $losers ) {
			return;
		}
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
		self::card_open( __( 'Trang tăng/giảm nhiều nhất', 'mme-seo-connector' ), self::system_label() . ' · ' . __( 'so sánh số click với tháng trước, từ số liệu Google Search Console', 'mme-seo-connector' ) );
		echo '<div class="mme-seo-grid mme-seo-grid--inner">';
		foreach ( array(
			array( __( 'Tăng nhiều nhất', 'mme-seo-connector' ), array_slice( $gainers, 0, 5 ), 'up' ),
			array( __( 'Giảm nhiều nhất', 'mme-seo-connector' ), array_slice( $losers, 0, 5 ), 'down' ),
		) as $list ) {
			echo '<div><h4>' . esc_html( $list[0] ) . '</h4>';
			if ( ! $list[1] ) {
				echo '<p class="mme-seo-sub">' . esc_html__( 'Không có', 'mme-seo-connector' ) . '</p></div>';
				continue;
			}
			echo '<ul class="mme-seo-movers">';
			foreach ( $list[1] as $p ) {
				echo '<li>';
				self::url_cell( $p['url'] );
				echo '<span class="mme-seo-' . esc_attr( $list[2] ) . '">' . esc_html( ( $p['change_clicks'] > 0 ? '▲ +' : '▼ ' ) . $p['change_clicks'] . ' click' ) . '</span></li>';
			}
			echo '</ul></div>';
		}
		echo '</div>';
		self::card_close();
	}

	/**
	 * Countries.
	 *
	 * @param array $r Report.
	 */
	private static function block_countries( array $r ) {
		$rows = isset( $r['countries'] ) ? $r['countries'] : array();
		if ( ! $rows ) {
			return;
		}
		self::card_open( __( 'Quốc gia', 'mme-seo-connector' ), self::gsc_label(), self::gsc_button( 'country', array(), __( 'Đối chiếu', 'mme-seo-connector' ), true ) );
		?>
		<div class="mme-seo-scroll">
		<table class="widefat striped mme-seo-table">
			<thead><tr>
				<th><?php esc_html_e( 'Quốc gia', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Click', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Hiển thị', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'CTR', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Vị trí', 'mme-seo-connector' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( array_slice( $rows, 0, 15 ) as $c ) : ?>
				<?php $ctr = isset( $c['ctr'] ) ? $c['ctr'] : ( $c['impressions'] > 0 ? $c['clicks'] / $c['impressions'] : null ); ?>
				<tr>
					<td><?php echo esc_html( self::country_name( $c['country'] ) ); ?> <?php echo self::gsc_button( '', array( 'country' => $c['country'] ), '↗' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<td class="num"><?php echo esc_html( self::num( $c['clicks'] ) ); ?></td>
					<td class="num"><?php echo esc_html( self::num( $c['impressions'] ) ); ?></td>
					<td class="num"><?php echo esc_html( self::pct( $ctr ) ); ?></td>
					<td class="num"><?php echo esc_html( isset( $c['position'] ) ? self::num( $c['position'], 1 ) : '–' ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
		self::card_close();
	}

	/**
	 * Devices with share bars.
	 *
	 * @param array $r Report.
	 */
	private static function block_devices( array $r ) {
		$rows = isset( $r['devices'] ) ? $r['devices'] : array();
		if ( ! $rows ) {
			return;
		}
		$labels = array(
			'DESKTOP' => __( 'Máy tính', 'mme-seo-connector' ),
			'MOBILE'  => __( 'Điện thoại', 'mme-seo-connector' ),
			'TABLET'  => __( 'Máy tính bảng', 'mme-seo-connector' ),
		);
		$total  = array_sum( self::pluck( $rows, 'clicks' ) );
		self::card_open( __( 'Thiết bị', 'mme-seo-connector' ), self::gsc_label(), self::gsc_button( 'device', array(), __( 'Đối chiếu', 'mme-seo-connector' ), true ) );
		?>
		<table class="widefat striped mme-seo-table">
			<thead><tr>
				<th><?php esc_html_e( 'Thiết bị', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Click', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Tỷ lệ click', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Hiển thị', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Vị trí', 'mme-seo-connector' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $rows as $d ) : ?>
				<?php
				$key   = strtoupper( $d['device'] );
				$share = $total > 0 ? $d['clicks'] / $total : 0;
				?>
				<tr>
					<td><?php echo esc_html( isset( $labels[ $key ] ) ? $labels[ $key ] : $key ); ?></td>
					<td class="num"><?php echo esc_html( self::num( $d['clicks'] ) ); ?></td>
					<td><span class="mme-seo-share" aria-hidden="true"><span style="width:<?php echo esc_attr( (string) round( $share * 100, 1 ) ); ?>%"></span></span> <?php echo esc_html( self::num( $share * 100, 0 ) . '%' ); ?></td>
					<td class="num"><?php echo esc_html( self::num( $d['impressions'] ) ); ?></td>
					<td class="num"><?php echo esc_html( isset( $d['position'] ) ? self::num( $d['position'], 1 ) : '–' ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		self::card_close();
	}

	/* ------------------------------------------------------------------ */
	/* Tier 2 – MME metrics                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Target keywords (mme.keywords), or the legacy v1 "keywords" list.
	 *
	 * @param array $r      Report.
	 * @param array $mme    MME block.
	 * @param bool  $detail Also show the rank on phones, when it was measured.
	 */
	private static function block_mme_keywords( array $r, array $mme, $detail = false ) {
		if ( ! empty( $mme['keywords'] ) ) {
			$block = $mme['keywords'];
			$rows  = isset( $block['rows'] ) ? $block['rows'] : array();
		} elseif ( ! empty( $r['keywords'] ) ) {
			// Legacy v1 rows: start/end positions only.
			$block = array(
				'source'      => __( 'Theo dõi thứ hạng (MMe)', 'mme-seo-connector' ),
				'measured_at' => null,
			);
			$rows  = array();
			foreach ( $r['keywords'] as $k ) {
				$rows[] = array(
					'keyword'   => $k['keyword'],
					'market'    => isset( $k['lang'] ) ? strtoupper( $k['lang'] ) : '',
					'rank'      => isset( $k['end'] ) ? $k['end'] : null,
					'prev_rank' => isset( $k['start'] ) ? $k['start'] : null,
					'url'       => isset( $k['url'] ) ? $k['url'] : null,
				);
			}
		} else {
			self::card_open( __( 'Từ khoá mục tiêu', 'mme-seo-connector' ), __( 'Chưa đo', 'mme-seo-connector' ) );
			echo '<p class="mme-seo-sub">' . esc_html__( 'Kỳ này chưa có số liệu từ khoá mục tiêu.', 'mme-seo-connector' ) . '</p>';
			self::card_close();
			return;
		}

		if ( ! $rows ) {
			self::card_open( __( 'Từ khoá mục tiêu', 'mme-seo-connector' ), self::mme_label( $block ) );
			echo '<p class="mme-seo-sub mme-seo-na">' . esc_html__( 'Chưa đo – kỳ này chưa có số liệu từ khoá mục tiêu.', 'mme-seo-connector' ) . '</p>';
			self::card_close();
			return;
		}
		$groups = array_values( array_unique( array_filter( self::pluck( $rows, 'group' ) ) ) );
		sort( $groups );
		self::card_open( __( 'Từ khoá mục tiêu', 'mme-seo-connector' ), self::mme_label( $block ) );
		if ( $groups ) {
			echo '<p class="mme-seo-filter"><label>' . esc_html__( 'Nhóm', 'mme-seo-connector' ) . ' <select data-mme-filter="mme-seo-keywords"><option value="">' . esc_html__( 'Tất cả', 'mme-seo-connector' ) . '</option>';
			foreach ( $groups as $g ) {
				echo '<option value="' . esc_attr( $g ) . '">' . esc_html( $g ) . '</option>';
			}
			echo '</select></label></p>';
		}
		?>
		<div class="mme-seo-scroll">
		<?php $has_mobile = $detail && ( self::pluck( $rows, 'rank_mobile' ) || self::pluck( $rows, 'mobile_checked_depth' ) ); ?>
		<?php $has_metrics = self::pluck( $rows, 'volume' ) || self::pluck( $rows, 'difficulty' ) || self::pluck( $rows, 'intent' ); ?>
		<table class="widefat striped mme-seo-table" id="mme-seo-keywords">
			<thead><tr>
				<th><?php esc_html_e( 'Từ khoá', 'mme-seo-connector' ); ?></th>
				<?php if ( $groups ) : ?><th><?php esc_html_e( 'Nhóm', 'mme-seo-connector' ); ?></th><?php endif; ?>
				<th><?php esc_html_e( 'Thị trường', 'mme-seo-connector' ); ?></th>
				<?php if ( $has_metrics ) : ?>
				<th class="num"><?php esc_html_e( 'Lượt tìm/tháng', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Độ khó', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Ý định', 'mme-seo-connector' ); ?></th>
				<?php endif; ?>
				<th class="num"><?php echo esc_html( $has_mobile ? __( 'Máy tính', 'mme-seo-connector' ) : __( 'Thứ hạng', 'mme-seo-connector' ) ); ?></th>
				<?php if ( $has_mobile ) : ?><th class="num"><?php esc_html_e( 'Điện thoại', 'mme-seo-connector' ); ?></th><?php endif; ?>
				<th class="num"><?php echo esc_html( $has_mobile ? __( 'Kỳ trước (máy tính)', 'mme-seo-connector' ) : __( 'Kỳ trước', 'mme-seo-connector' ) ); ?></th>
				<th class="num"><?php esc_html_e( 'Thay đổi', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'URL xếp hạng', 'mme-seo-connector' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $rows as $k ) : ?>
				<?php
				$vol   = isset( $k['volume'] ) ? $k['volume'] : null;
				$kd    = isset( $k['difficulty'] ) ? $k['difficulty'] : null;
				$int   = isset( $k['intent'] ) ? $k['intent'] : null;
				$rank  = isset( $k['rank'] ) ? $k['rank'] : null;
				$prev  = isset( $k['prev_rank'] ) ? $k['prev_rank'] : null;
				$depth  = isset( $k['checked_depth'] ) ? (int) $k['checked_depth'] : 0;
				$pdepth = isset( $k['prev_checked_depth'] ) ? (int) $k['prev_checked_depth'] : 0;
				$mobile = isset( $k['rank_mobile'] ) ? $k['rank_mobile'] : null;
				$mdepth = isset( $k['mobile_checked_depth'] ) ? (int) $k['mobile_checked_depth'] : 0;
				$chg   = '–';
				$cls   = 'flat';
				if ( null !== $rank && null !== $prev ) {
					$d   = $prev - $rank;
					$chg = abs( $d ) < 0.05 ? '→ 0' : ( $d > 0 ? '▲ ' : '▼ ' ) . self::num( abs( $d ), 0 );
					$cls = abs( $d ) < 0.05 ? 'flat' : ( $d > 0 ? 'up' : 'down' );
				} elseif ( null !== $prev && $depth ) {
					$chg = '▼ ' . __( 'rời top', 'mme-seo-connector' );
					$cls = 'down';
				} elseif ( null !== $rank && $pdepth ) {
					$chg = '▲ ' . __( 'mới vào', 'mme-seo-connector' );
					$cls = 'up';
				}
				?>
				<tr data-group="<?php echo esc_attr( isset( $k['group'] ) ? $k['group'] : '' ); ?>">
					<td><strong><?php echo esc_html( $k['keyword'] ); ?></strong></td>
					<?php if ( $groups ) : ?><td><?php echo esc_html( isset( $k['group'] ) ? $k['group'] : '' ); ?></td><?php endif; ?>
					<td><?php echo esc_html( isset( $k['market'] ) ? $k['market'] : '' ); ?></td>
					<?php if ( $has_metrics ) : ?>
					<td class="num<?php echo esc_attr( self::na_class( $vol ) ); ?>"><?php echo esc_html( self::na( $vol ) ); ?></td>
					<td class="num<?php echo esc_attr( self::na_class( $kd ) ); ?>"><?php echo esc_html( self::na( $kd ) ); ?></td>
					<td class="<?php echo esc_attr( trim( self::na_class( $int ) ) ); ?>"><?php echo esc_html( null === $int ? __( 'Chưa đo', 'mme-seo-connector' ) : $int ); ?></td>
					<?php endif; ?>
					<td class="num<?php echo esc_attr( self::na_class( $rank ) ); ?>"><?php echo esc_html( self::rank_text( $rank, $depth ) ); ?></td>
					<?php if ( $has_mobile ) : ?><td class="num<?php echo esc_attr( self::na_class( $mobile ) ); ?>"><?php echo esc_html( self::rank_text( $mobile, $mdepth ) ); ?></td><?php endif; ?>
					<td class="num<?php echo esc_attr( self::na_class( $prev ) ); ?>"><?php echo esc_html( self::rank_text( $prev, $pdepth ) ); ?></td>
					<td class="num mme-seo-<?php echo esc_attr( $cls ); ?>"><?php echo esc_html( $chg ); ?></td>
					<td><?php self::url_cell( isset( $k['url'] ) ? $k['url'] : null ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
		self::card_close();
	}

	/**
	 * Backlink profile.
	 *
	 * @param array $mme MME block.
	 */
	private static function block_backlinks( array $mme ) {
		if ( empty( $mme['backlinks'] ) ) {
			return;
		}
		$b = $mme['backlinks'];
		self::card_open( __( 'Hồ sơ backlink', 'mme-seo-connector' ), self::mme_label( $b ) );
		$stats = array(
			array( __( 'Backlink', 'mme-seo-connector' ), isset( $b['backlinks'] ) ? $b['backlinks'] : null ),
			array( __( 'Domain trỏ về', 'mme-seo-connector' ), isset( $b['referring_domains'] ) ? $b['referring_domains'] : null ),
			array( __( 'Domain mới trong tháng', 'mme-seo-connector' ), isset( $b['new_domains'] ) ? $b['new_domains'] : null ),
			array( __( 'Domain mất trong tháng', 'mme-seo-connector' ), isset( $b['lost_domains'] ) ? $b['lost_domains'] : null ),
			array( __( 'Điểm spam (0–100, thấp là tốt)', 'mme-seo-connector' ), isset( $b['spam_score'] ) ? $b['spam_score'] : null ),
		);
		echo '<dl class="mme-seo-stats">';
		foreach ( $stats as $s ) {
			echo '<div><dt>' . esc_html( $s[0] ) . '</dt><dd class="' . esc_attr( trim( self::na_class( $s[1] ) ) ) . '">' . esc_html( self::na( $s[1] ) ) . '</dd></div>';
		}
		echo '</dl>';
		if ( ! empty( $b['top_domains'] ) ) {
			echo '<h4>' . esc_html__( 'Domain trỏ về nhiều nhất', 'mme-seo-connector' ) . '</h4><ul class="mme-seo-movers">';
			foreach ( array_slice( $b['top_domains'], 0, 10 ) as $d ) {
				echo '<li><span>' . esc_html( $d['domain'] ) . '</span><span>' . esc_html( self::na( isset( $d['backlinks'] ) ? $d['backlinks'] : null ) ) . '</span></li>';
			}
			echo '</ul>';
		}
		self::card_close();
	}

	/**
	 * Technical health.
	 *
	 * @param array $mme MME block.
	 */
	private static function block_technical( array $mme ) {
		if ( empty( $mme['technical'] ) ) {
			return;
		}
		$t      = $mme['technical'];
		$sev    = array(
			'critical' => __( 'Nghiêm trọng', 'mme-seo-connector' ),
			'high'     => __( 'Cao', 'mme-seo-connector' ),
			'medium'   => __( 'Trung bình', 'mme-seo-connector' ),
			'low'      => __( 'Thấp', 'mme-seo-connector' ),
		);
		$status = array(
			'open'        => __( 'Chưa xử lý', 'mme-seo-connector' ),
			'in_progress' => __( 'Đang xử lý', 'mme-seo-connector' ),
			'fixed'       => __( 'Đã sửa', 'mme-seo-connector' ),
		);
		$score  = isset( $t['score'] ) ? $t['score'] : null;
		self::card_open( __( 'Sức khoẻ kỹ thuật', 'mme-seo-connector' ), self::mme_label( $t ) );
		echo '<dl class="mme-seo-stats"><div><dt>' . esc_html__( 'Điểm audit (0–100)', 'mme-seo-connector' ) . '</dt><dd class="' . esc_attr( trim( self::na_class( $score ) ) ) . '">' . esc_html( self::na( $score ) ) . '</dd></div></dl>';
		$issues = isset( $t['issues'] ) ? $t['issues'] : array();
		if ( ! $issues ) {
			echo '<p class="mme-seo-sub">' . esc_html( empty( $t['measured_at'] ) ? __( 'Chưa đo trong kỳ này.', 'mme-seo-connector' ) : __( 'Không có lỗi được ghi nhận.', 'mme-seo-connector' ) ) . '</p>';
		} else {
			echo '<ul class="mme-seo-issues">';
			foreach ( $issues as $i ) {
				$s = isset( $i['severity'] ) ? $i['severity'] : '';
				echo '<li>';
				if ( $s ) {
					echo '<span class="mme-seo-sev mme-seo-sev--' . esc_attr( $s ) . '">' . esc_html( isset( $sev[ $s ] ) ? $sev[ $s ] : $s ) . '</span> ';
				}
				echo '<span>' . esc_html( $i['title'] ) . '</span>';
				if ( isset( $i['count'] ) && null !== $i['count'] ) {
					echo ' <span class="mme-seo-sub">(' . esc_html( self::num( $i['count'] ) ) . ')</span>';
				}
				if ( ! empty( $i['status'] ) ) {
					echo ' <span class="mme-seo-tag">' . esc_html( isset( $status[ $i['status'] ] ) ? $status[ $i['status'] ] : $i['status'] ) . '</span>';
				}
				echo '</li>';
			}
			echo '</ul>';
		}
		self::card_close();
	}

	/**
	 * SERP competitors (optional).
	 *
	 * @param array $mme MME block.
	 */
	private static function block_competitors( array $mme ) {
		if ( empty( $mme['competitors']['rows'] ) ) {
			return;
		}
		$c = $mme['competitors'];
		self::card_open( __( 'Đối thủ trên kết quả tìm kiếm', 'mme-seo-connector' ), self::mme_label( $c ) );
		?>
		<table class="widefat striped mme-seo-table">
			<thead><tr>
				<th><?php esc_html_e( 'Domain', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Từ khoá chung', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Vị trí TB', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Ghi chú', 'mme-seo-connector' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $c['rows'] as $row ) : ?>
				<?php
				$ks = isset( $row['keywords_shared'] ) ? $row['keywords_shared'] : null;
				$ap = isset( $row['avg_position'] ) ? $row['avg_position'] : null;
				?>
				<tr>
					<td><?php echo esc_html( $row['domain'] ); ?></td>
					<td class="num<?php echo esc_attr( self::na_class( $ks ) ); ?>"><?php echo esc_html( self::na( $ks ) ); ?></td>
					<td class="num<?php echo esc_attr( self::na_class( $ap ) ); ?>"><?php echo esc_html( self::na( $ap, 1 ) ); ?></td>
					<td><?php echo esc_html( isset( $row['note'] ) ? $row['note'] : '' ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		self::card_close();
	}

	/**
	 * Pillar pages with live edit links.
	 *
	 * @param array $mme MME block.
	 */
	private static function block_pillars( array $mme ) {
		if ( empty( $mme['pillars'] ) ) {
			return;
		}
		$labels = array(
			'live'       => __( 'Đang chạy', 'mme-seo-connector' ),
			'needs_work' => __( 'Cần tối ưu', 'mme-seo-connector' ),
			'planned'    => __( 'Chưa có', 'mme-seo-connector' ),
		);
		self::card_open( __( 'Trang trụ cột (pillars)', 'mme-seo-connector' ), __( 'MMe SEO · kế hoạch nội dung · trang trên site kiểm tra lúc xem', 'mme-seo-connector' ) );
		?>
		<div class="mme-seo-scroll">
		<table class="widefat striped mme-seo-table">
			<thead><tr>
				<th><?php esc_html_e( 'Trang trụ cột', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Từ khoá chính', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Đánh giá của MMe', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Trên site', 'mme-seo-connector' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $mme['pillars'] as $p ) : ?>
				<?php
				$url  = isset( $p['url'] ) ? $p['url'] : null;
				$post = MME_SEO_Site_Content::resolve( $url );
				$edit = $post ? get_edit_post_link( $post->ID, 'raw' ) : '';
				$st   = isset( $p['status'] ) ? $p['status'] : '';
				?>
				<tr>
					<td>
						<strong><?php echo esc_html( $p['title'] ); ?></strong>
						<?php if ( ! empty( $p['role'] ) ) : ?><span class="mme-seo-sub"> · <?php echo esc_html( $p['role'] ); ?></span><?php endif; ?>
						<br><?php self::url_cell( $url ); ?>
						<?php if ( ! empty( $p['note'] ) ) : ?><br><span class="mme-seo-sub"><?php echo esc_html( $p['note'] ); ?></span><?php endif; ?>
					</td>
					<td><?php echo esc_html( ! empty( $p['keywords'] ) ? implode( ', ', $p['keywords'] ) : '–' ); ?></td>
					<td><?php echo $st ? '<span class="mme-seo-tag mme-seo-tag--' . esc_attr( $st ) . '">' . esc_html( $labels[ $st ] ) . '</span>' : '–'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<td><?php echo esc_html( self::live_status_label( $post ) ); ?></td>
					<td class="mme-seo-actions">
						<?php if ( $edit ) : ?>
							<a class="button button-small" href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Sửa trang ✎', 'mme-seo-connector' ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
		self::card_close();
	}

	/**
	 * Live status label for a resolved post.
	 *
	 * @param WP_Post|null $post Post.
	 * @return string
	 */
	private static function live_status_label( $post ) {
		$s = MME_SEO_Site_Content::status_of( $post );
		if ( 'published' === $s ) {
			return __( 'Đã xuất bản', 'mme-seo-connector' );
		}
		if ( 'writing' === $s ) {
			return __( 'Bản nháp', 'mme-seo-connector' );
		}
		return __( 'Không tìm thấy trên site', 'mme-seo-connector' );
	}

	/**
	 * Satellite content roadmap.
	 *
	 * @param array $mme MME block.
	 */
	private static function block_roadmap( array $mme ) {
		if ( empty( $mme['roadmap'] ) ) {
			return;
		}
		$items = array();
		$done  = 0;
		foreach ( $mme['roadmap'] as $it ) {
			$post = MME_SEO_Site_Content::resolve( isset( $it['url'] ) ? $it['url'] : null, isset( $it['slug'] ) ? $it['slug'] : '' );
			$live = $post ? MME_SEO_Site_Content::status_of( $post ) : ( isset( $it['status'] ) ? $it['status'] : 'planned' );
			if ( ! $post && 'published' === $live ) {
				$live = 'planned'; // Claimed published but not found on the site.
			}
			$done   += 'published' === $live ? 1 : 0;
			$items[] = array( $it, $post, $live );
		}
		$labels = array(
			'published' => __( 'Đã xuất bản', 'mme-seo-connector' ),
			'writing'   => __( 'Đang viết (nháp)', 'mme-seo-connector' ),
			'planned'   => __( 'Chưa viết', 'mme-seo-connector' ),
		);
		self::card_open(
			__( 'Roadmap bài vệ tinh', 'mme-seo-connector' ),
			/* translators: 1: published, 2: total. */
			sprintf( __( 'MMe SEO · kế hoạch nội dung · trạng thái kiểm tra trên site lúc xem · %1$d/%2$d đã xuất bản', 'mme-seo-connector' ), $done, count( $items ) )
		);
		$can_write = current_user_can( 'edit_posts' );
		?>
		<div class="mme-seo-progress" role="img" aria-label="<?php echo esc_attr( "{$done}/" . count( $items ) ); ?>"><span style="width:<?php echo esc_attr( (string) ( $items ? round( $done / count( $items ) * 100 ) : 0 ) ); ?>%"></span></div>
		<div class="mme-seo-scroll">
		<table class="widefat striped mme-seo-table">
			<thead><tr>
				<th><?php esc_html_e( 'Bài viết', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Trụ cột', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Ngôn ngữ', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Từ khoá', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Trạng thái', 'mme-seo-connector' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $items as $entry ) : ?>
				<?php list( $it, $post, $live ) = $entry; ?>
				<tr>
					<td><strong><?php echo esc_html( $it['title'] ); ?></strong><?php if ( $post ) : ?><br><?php self::url_cell( get_permalink( $post ) ); ?><?php endif; ?></td>
					<td><?php echo esc_html( isset( $it['pillar'] ) ? $it['pillar'] : '' ); ?></td>
					<td><?php echo esc_html( isset( $it['lang'] ) ? strtoupper( $it['lang'] ) : '' ); ?></td>
					<td><?php echo esc_html( isset( $it['keyword'] ) ? $it['keyword'] : '' ); ?></td>
					<td><span class="mme-seo-tag mme-seo-tag--<?php echo esc_attr( $live ); ?>"><?php echo esc_html( $labels[ $live ] ); ?></span></td>
					<td class="mme-seo-actions">
						<?php if ( $post && ( $edit = get_edit_post_link( $post->ID, 'raw' ) ) ) : // phpcs:ignore Squiz.PHP.DisallowMultipleAssignments ?>
							<a class="button button-small" href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( 'published' === $live ? __( 'Sửa', 'mme-seo-connector' ) : __( 'Viết tiếp', 'mme-seo-connector' ) ); ?></a>
						<?php elseif ( ! $post && $can_write ) : ?>
							<a class="button button-small" href="<?php echo esc_url( MME_SEO_Site_Content::new_post_url( $it['title'], isset( $it['lang'] ) ? $it['lang'] : '' ) ); ?>"><?php esc_html_e( 'Tạo bài mới', 'mme-seo-connector' ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
		self::card_close();
	}

	/* ------------------------------------------------------------------ */
	/* Tier 3 – work                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Work done this month.
	 *
	 * @param array $r Report.
	 */
	private static function block_work_log( array $r ) {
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
		self::card_open(
			/* translators: %s: month. */
			sprintf( __( 'Việc MME đã làm trong tháng %s', 'mme-seo-connector' ), MME_SEO_Dashboard::format_month( self::$row['period'] ) ),
			''
		);
		if ( ! $items ) {
			echo '<p class="mme-seo-sub">' . esc_html__( 'Chưa có mục nào.', 'mme-seo-connector' ) . '</p>';
		} else {
			echo '<ul class="mme-seo-log">';
			foreach ( $items as $item ) {
				echo '<li><span class="mme-seo-log-date">' . esc_html( MME_SEO_Dashboard::format_date( $item['date'] ) ) . '</span>';
				echo '<span class="mme-seo-tag mme-seo-tag--' . esc_attr( $item['type'] ) . '">' . esc_html( isset( $types[ $item['type'] ] ) ? $types[ $item['type'] ] : $item['type'] ) . '</span>';
				echo '<span class="mme-seo-log-title">' . esc_html( $item['title'] ) . '</span>';
				if ( ! empty( $item['detail'] ) ) {
					echo '<span class="mme-seo-log-detail">' . esc_html( $item['detail'] ) . '</span>';
				}
				if ( ! empty( $item['url'] ) ) {
					echo '<span class="mme-seo-log-url">';
					self::url_cell( $item['url'] );
					echo '</span>';
				}
				echo '</li>';
			}
			echo '</ul>';
		}
		self::card_close();
	}

	/**
	 * Plan for next month.
	 *
	 * @param array $r Report.
	 */
	private static function block_plan( array $r ) {
		$items = isset( $r['plan'] ) ? $r['plan'] : array();
		usort(
			$items,
			function ( $a, $b ) {
				return ( isset( $a['priority'] ) ? $a['priority'] : 99 ) - ( isset( $b['priority'] ) ? $b['priority'] : 99 );
			}
		);
		self::card_open( __( 'Kế hoạch tháng tới', 'mme-seo-connector' ), '' );
		if ( ! $items ) {
			echo '<p class="mme-seo-sub">' . esc_html__( 'Chưa có mục nào.', 'mme-seo-connector' ) . '</p>';
		} else {
			echo '<ol class="mme-seo-plan">';
			foreach ( $items as $item ) {
				echo '<li>';
				if ( isset( $item['priority'] ) ) {
					/* translators: %d: priority. */
					echo '<span class="mme-seo-prio mme-seo-prio--' . esc_attr( (string) $item['priority'] ) . '">' . esc_html( sprintf( __( 'Ưu tiên %d', 'mme-seo-connector' ), $item['priority'] ) ) . '</span>';
				} else {
					echo '<span></span>';
				}
				echo '<span class="mme-seo-log-title">' . esc_html( $item['title'] ) . '</span>';
				if ( ! empty( $item['detail'] ) ) {
					echo '<span class="mme-seo-log-detail">' . esc_html( $item['detail'] ) . '</span>';
				}
				echo '</li>';
			}
			echo '</ol>';
		}
		self::card_close();
	}

	/**
	 * Client to-do with tick boxes.
	 *
	 * @param array $row Period row.
	 */
	private static function block_client_todo( array $row ) {
		$items = MME_SEO_Client_Todo::items( $row );
		if ( ! $items ) {
			return;
		}
		$open    = count(
			array_filter(
				$items,
				function ( $i ) {
					return ! $i['done'];
				}
			)
		);
		$can     = MME_SEO_Client_Todo::current_user_can_tick();
		self::card_open(
			__( 'Việc khách hàng cần làm', 'mme-seo-connector' ),
			/* translators: 1: open, 2: total. */
			sprintf( __( 'Còn %1$d/%2$d việc · đánh dấu được lưu trên site', 'mme-seo-connector' ), $open, count( $items ) ),
			'',
			'mme-seo-todo'
		);
		echo '<ul class="mme-seo-todo">';
		foreach ( $items as $i ) {
			$form_id = 'mme-seo-todo-' . $i['id'];
			echo '<li class="' . ( $i['done'] ? 'is-done' : '' ) . '">';
			if ( $can ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="' . esc_attr( $form_id ) . '">';
				wp_nonce_field( MME_SEO_Client_Todo::ACTION . '_' . $row['period'] . '_' . $i['id'], '_wpnonce', false );
				echo '<input type="hidden" name="action" value="' . esc_attr( MME_SEO_Client_Todo::ACTION ) . '">';
				echo '<input type="hidden" name="period" value="' . esc_attr( $row['period'] ) . '">';
				echo '<input type="hidden" name="todo" value="' . esc_attr( $i['id'] ) . '">';
				echo '<label><input type="checkbox" name="done" value="1" ' . checked( $i['done'], true, false ) . ' onchange="this.form.submit()"> ';
				echo '<span class="mme-seo-log-title">' . esc_html( $i['title'] ) . '</span></label>';
				echo '<noscript><button class="button button-small">' . esc_html__( 'Lưu', 'mme-seo-connector' ) . '</button></noscript>';
				echo '</form>';
			} else {
				echo '<span aria-hidden="true">' . ( $i['done'] ? '☑' : '☐' ) . '</span> <span class="mme-seo-log-title">' . esc_html( $i['title'] ) . '</span>';
			}
			$meta = array();
			if ( $i['due'] ) {
				/* translators: %s: date. */
				$meta[] = sprintf( __( 'hạn %s', 'mme-seo-connector' ), MME_SEO_Dashboard::format_date( $i['due'] ) );
			}
			if ( $i['done'] && $i['by'] ) {
				$u = get_userdata( $i['by'] );
				/* translators: 1: user, 2: date. */
				$meta[] = sprintf( __( 'đánh dấu xong bởi %1$s ngày %2$s', 'mme-seo-connector' ), $u ? $u->display_name : '#' . $i['by'], get_date_from_gmt( $i['at'], 'd/m/Y' ) );
			}
			if ( $i['detail'] ) {
				echo '<span class="mme-seo-log-detail">' . esc_html( $i['detail'] ) . '</span>';
			}
			if ( $meta ) {
				echo '<span class="mme-seo-log-detail">' . esc_html( implode( ' · ', $meta ) ) . '</span>';
			}
			echo '</li>';
		}
		echo '</ul>';
		self::card_close();
	}

	/**
	 * Specialist note.
	 *
	 * @param array $r Report.
	 */
	private static function block_note( array $r ) {
		if ( empty( $r['note'] ) ) {
			return;
		}
		self::card_open( __( 'Ghi chú của chuyên viên', 'mme-seo-connector' ), '' );
		echo '<div class="mme-seo-note-body">' . wp_kses_post( wpautop( $r['note'] ) ) . '</div>';
		echo '<p class="mme-seo-sub">— ' . esc_html( MME_SEO_Settings::agency_name() ) . '</p>';
		self::card_close();
	}

	/* ------------------------------------------------------------------ */
	/* Detail tab                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Full daily table.
	 *
	 * @param array $r Report.
	 */
	private static function block_daily_table( array $r ) {
		$daily = self::daily( $r );
		if ( ! $daily ) {
			return;
		}
		self::card_open( __( 'Số liệu theo ngày', 'mme-seo-connector' ), self::gsc_label(), self::gsc_button( '', array(), __( 'Đối chiếu', 'mme-seo-connector' ), true ) );
		?>
		<div class="mme-seo-scroll">
		<table class="widefat striped mme-seo-table mme-seo-table--compact">
			<thead><tr>
				<th><?php esc_html_e( 'Ngày', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Click', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Hiển thị', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'CTR', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Vị trí', 'mme-seo-connector' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $daily as $day ) : ?>
				<?php $ctr = isset( $day['ctr'] ) ? $day['ctr'] : ( $day['impressions'] > 0 ? $day['clicks'] / $day['impressions'] : null ); ?>
				<tr>
					<td><?php echo esc_html( MME_SEO_Dashboard::format_date( $day['date'] ) ); ?></td>
					<td class="num"><?php echo esc_html( self::num( $day['clicks'] ) ); ?></td>
					<td class="num"><?php echo esc_html( self::num( $day['impressions'] ) ); ?></td>
					<td class="num"><?php echo esc_html( self::pct( $ctr ) ); ?></td>
					<td class="num"><?php echo esc_html( isset( $day['position'] ) ? self::num( $day['position'], 1 ) : '–' ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
		self::card_close();
	}

	/**
	 * History table.
	 */
	private static function block_history_table() {
		$include = MME_SEO_Periods::STATUS_PUBLISHED !== self::$row['status'] ? self::$row : null;
		$hist    = MME_SEO_Periods::history( $include );
		if ( ! $hist ) {
			return;
		}
		self::card_open( __( 'Lịch sử theo tháng', 'mme-seo-connector' ), self::system_label() . ' · ' . __( 'lưu và tổng hợp từng tháng từ Google Search Console', 'mme-seo-connector' ) );
		?>
		<div class="mme-seo-scroll">
		<table class="widefat striped mme-seo-table">
			<thead><tr>
				<th><?php esc_html_e( 'Tháng', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Khoảng ngày', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Click', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Hiển thị', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'CTR', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Vị trí', 'mme-seo-connector' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php foreach ( array_reverse( $hist ) as $h ) : ?>
				<?php $prop = isset( self::$row['report']['gsc_property'] ) ? self::$row['report']['gsc_property'] : ''; ?>
				<tr>
					<td><a href="<?php echo esc_url( MME_SEO_Dashboard::url( $h['period'] ) ); ?>"><?php echo esc_html( MME_SEO_Dashboard::format_month( $h['period'] ) ); ?></a><?php echo MME_SEO_Periods::STATUS_PUBLISHED !== $h['status'] ? ' <span class="mme-seo-sub">(nháp)</span>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<td><?php echo esc_html( self::range_label( $h['start'], $h['end'] ) . ( self::is_partial( $h['end'] ) ? ' ' . __( '(tạm tính)', 'mme-seo-connector' ) : '' ) ); ?></td>
					<td class="num"><?php echo esc_html( self::num( $h['clicks'] ) ); ?></td>
					<td class="num"><?php echo esc_html( self::num( $h['impressions'] ) ); ?></td>
					<td class="num"><?php echo esc_html( self::pct( $h['ctr'] ) ); ?></td>
					<td class="num"><?php echo esc_html( null === $h['position'] ? '–' : self::num( $h['position'], 1 ) ); ?></td>
					<td>
						<?php
						$u = MME_SEO_GSC_Link::url( $prop, $h['start'], $h['end'] );
						if ( $u ) {
							echo '<a class="mme-seo-gsc-link" href="' . esc_url( $u ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'GSC ↗', 'mme-seo-connector' ) . '</a>';
						}
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
		self::card_close();
	}

	/**
	 * Live content audit.
	 */
	private static function block_content_audit() {
		$rows = MME_SEO_Site_Content::audit();
		self::card_open(
			__( 'Kiểm tra nội dung (content audit)', 'mme-seo-connector' ),
			/* translators: 1: count, 2: date. */
			sprintf( __( 'MMe SEO · kiểm tra trực tiếp trên site lúc xem %2$s · %1$d bài/trang', 'mme-seo-connector' ), count( $rows ), wp_date( 'd/m/Y H:i' ) )
		);
		if ( ! $rows ) {
			echo '<p class="mme-seo-sub">' . esc_html__( 'Không có nội dung.', 'mme-seo-connector' ) . '</p>';
			self::card_close();
			return;
		}
		$types = array(
			'page'    => __( 'Trang', 'mme-seo-connector' ),
			'post'    => __( 'Bài viết', 'mme-seo-connector' ),
			'product' => __( 'Sản phẩm', 'mme-seo-connector' ),
		);
		?>
		<div class="mme-seo-scroll mme-seo-scroll--tall">
		<table class="widefat striped mme-seo-table mme-seo-table--compact">
			<thead><tr>
				<th><?php esc_html_e( 'Tiêu đề', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Loại', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Ngôn ngữ', 'mme-seo-connector' ); ?></th>
				<th class="num"><?php esc_html_e( 'Số từ', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Meta description', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Focus keyword', 'mme-seo-connector' ); ?></th>
				<th><?php esc_html_e( 'Ảnh đại diện', 'mme-seo-connector' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $rows as $p ) : ?>
				<tr>
					<td><a href="<?php echo esc_url( $p['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $p['title'] ); ?></a><?php echo 'publish' !== $p['status'] ? ' <span class="mme-seo-tag">' . esc_html__( 'nháp', 'mme-seo-connector' ) . '</span>' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<td><?php echo esc_html( isset( $types[ $p['type'] ] ) ? $types[ $p['type'] ] : $p['type'] ); ?></td>
					<td><?php echo esc_html( '' !== $p['lang'] ? strtoupper( $p['lang'] ) : '–' ); ?></td>
					<td class="num"<?php echo $p['words'] ? '' : ' title="' . esc_attr__( 'Nội dung nằm trong mẫu trang nên không đếm được ở đây.', 'mme-seo-connector' ) . '"'; ?>><?php echo esc_html( $p['words'] ? self::num( $p['words'] ) : __( 'Theo mẫu trang', 'mme-seo-connector' ) ); ?></td>
					<td class="<?php echo $p['meta'] ? 'mme-seo-up' : 'mme-seo-down'; ?>"><?php echo esc_html( $p['meta'] ? '✓ ' . __( 'Có', 'mme-seo-connector' ) : '✗ ' . __( 'Thiếu', 'mme-seo-connector' ) ); ?></td>
					<td><?php echo esc_html( '' !== $p['focus'] ? $p['focus'] : '–' ); ?></td>
					<td><?php echo esc_html( $p['thumb'] ? '✓' : '–' ); ?></td>
					<td class="mme-seo-actions"><?php if ( $p['edit'] ) : ?><a class="button button-small" href="<?php echo esc_url( $p['edit'] ); ?>"><?php esc_html_e( 'Sửa ✎', 'mme-seo-connector' ); ?></a><?php endif; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
		self::card_close();
	}
}
