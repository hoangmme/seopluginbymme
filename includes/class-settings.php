<?php
/**
 * Settings: brand name, logo (site admins) and status (MME only).
 *
 * @package MME_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Options and the settings screen.
 *
 * Access: the screen needs the virtual capability mme_seo_settings (manage_options or
 * mme_seo_manage). The Active/Inactive status can only be changed with mme_seo_manage
 * (or WP-CLI). The agency (MME) name and contact are constants in includes/agency.php.
 */
class MME_SEO_Settings {

	const PAGE  = 'mme-seo-settings';
	const GROUP = 'mme_seo_settings';

	const STATUS_ACTIVE   = 'active';
	const STATUS_INACTIVE = 'inactive';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'option_page_capability_' . self::GROUP, array( __CLASS__, 'option_page_capability' ) );
	}

	/**
	 * Saving the settings group needs mme_seo_settings, not only manage_options.
	 *
	 * @return string
	 */
	public static function option_page_capability() {
		return MME_SEO_Install::CAP_SETTINGS;
	}

	/**
	 * Default brand: site name + " – SEO".
	 *
	 * @return string
	 */
	public static function default_brand_name() {
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		return trim( $site ) !== '' ? $site . ' – SEO' : 'SEO';
	}

	/**
	 * Brand name shown as menu title and dashboard heading.
	 *
	 * @return string
	 */
	public static function brand_name() {
		$value = trim( (string) get_option( 'mme_seo_brand_name', '' ) );
		return '' !== $value ? $value : self::default_brand_name();
	}

	/**
	 * Logo URL: custom, else the site icon, else empty.
	 *
	 * @return string
	 */
	public static function logo_url() {
		$value = trim( (string) get_option( 'mme_seo_logo_url', '' ) );
		if ( '' !== $value ) {
			return $value;
		}
		return (string) get_site_icon_url( 96 );
	}

	/**
	 * Agency performing the service (always MME, see includes/agency.php).
	 *
	 * @return string
	 */
	public static function agency_name() {
		return MME_SEO_AGENCY_NAME;
	}

	/**
	 * Agency contact line ("phone · email · website"); empty parts are skipped.
	 *
	 * @return string
	 */
	public static function agency_contact() {
		$parts = array_filter(
			array( MME_SEO_AGENCY_PHONE, MME_SEO_AGENCY_EMAIL, MME_SEO_AGENCY_WEBSITE ),
			function ( $v ) {
				return '' !== trim( (string) $v );
			}
		);
		return implode( ' · ', $parts );
	}

	/**
	 * Agency contact as escaped HTML links (tel:, mailto:, website); empty parts are skipped.
	 *
	 * @return string Safe HTML.
	 */
	public static function agency_contact_html() {
		$links = array();
		if ( '' !== trim( MME_SEO_AGENCY_PHONE ) ) {
			$tel     = '' !== trim( MME_SEO_AGENCY_PHONE_TEL ) ? MME_SEO_AGENCY_PHONE_TEL : preg_replace( '/[^0-9+]/', '', MME_SEO_AGENCY_PHONE );
			$links[] = '<a href="' . esc_url( 'tel:' . $tel, array( 'tel' ) ) . '">' . esc_html( MME_SEO_AGENCY_PHONE ) . '</a>';
		}
		if ( '' !== trim( MME_SEO_AGENCY_EMAIL ) && is_email( MME_SEO_AGENCY_EMAIL ) ) {
			$links[] = '<a href="' . esc_url( 'mailto:' . MME_SEO_AGENCY_EMAIL, array( 'mailto' ) ) . '">' . esc_html( MME_SEO_AGENCY_EMAIL ) . '</a>';
		}
		if ( '' !== trim( MME_SEO_AGENCY_WEBSITE ) ) {
			$label   = untrailingslashit( preg_replace( '~^https?://(www\.)?~i', '', MME_SEO_AGENCY_WEBSITE ) );
			$links[] = '<a href="' . esc_url( MME_SEO_AGENCY_WEBSITE ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a>';
		}
		return implode( ' · ', $links );
	}

	/**
	 * active|inactive.
	 *
	 * @return string
	 */
	public static function status() {
		return self::STATUS_INACTIVE === get_option( 'mme_seo_status', self::STATUS_ACTIVE ) ? self::STATUS_INACTIVE : self::STATUS_ACTIVE;
	}

	/**
	 * Human label of a status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_label( $status ) {
		return self::STATUS_INACTIVE === $status ? __( 'Không hoạt động', 'mme-seo-connector' ) : __( 'Đang hoạt động', 'mme-seo-connector' );
	}

	/**
	 * Whether the current context may change the status.
	 *
	 * @return bool
	 */
	public static function can_change_status() {
		return ( defined( 'WP_CLI' ) && WP_CLI ) || current_user_can( MME_SEO_Install::CAP_MANAGE );
	}

	/**
	 * Register options with sanitizers.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			'mme_seo_brand_name',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);
		register_setting(
			self::GROUP,
			'mme_seo_logo_url',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
				'default'           => '',
			)
		);
		register_setting(
			self::GROUP,
			'mme_seo_status',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_status' ),
				'default'           => self::STATUS_ACTIVE,
			)
		);
	}

	/**
	 * Sanitize status. Users without mme_seo_manage keep the current value,
	 * whatever they post (options.php saves every option of the group).
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_status( $value ) {
		if ( ! self::can_change_status() || ! in_array( $value, array( self::STATUS_ACTIVE, self::STATUS_INACTIVE ), true ) ) {
			return self::status();
		}
		return $value;
	}

	/**
	 * Render the settings screen.
	 */
	public static function render() {
		if ( ! current_user_can( MME_SEO_Install::CAP_SETTINGS ) ) {
			wp_die( esc_html__( 'Bạn không có quyền truy cập trang này.', 'mme-seo-connector' ), 403 );
		}
		wp_enqueue_media();
		$can_status = current_user_can( MME_SEO_Install::CAP_MANAGE );
		$periods    = MME_SEO_Periods::visible_for_current_user();
		?>
		<div class="wrap mme-seo-settings">
			<h1><?php echo esc_html( self::brand_name() ); ?> · <?php esc_html_e( 'Cài đặt', 'mme-seo-connector' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="mme_seo_brand_name"><?php esc_html_e( 'Tên hiển thị', 'mme-seo-connector' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="mme_seo_brand_name" name="mme_seo_brand_name" value="<?php echo esc_attr( get_option( 'mme_seo_brand_name', '' ) ); ?>" placeholder="<?php echo esc_attr( self::default_brand_name() ); ?>">
							<p class="description"><?php esc_html_e( 'Tên menu và tiêu đề dashboard. Để trống để dùng tên site + " – SEO".', 'mme-seo-connector' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mme_seo_logo_url"><?php esc_html_e( 'Logo', 'mme-seo-connector' ); ?></label></th>
						<td>
							<input type="url" class="regular-text" id="mme_seo_logo_url" name="mme_seo_logo_url" value="<?php echo esc_attr( get_option( 'mme_seo_logo_url', '' ) ); ?>" placeholder="<?php echo esc_attr( (string) get_site_icon_url( 96 ) ); ?>">
							<button type="button" class="button" id="mme-seo-pick-logo"><?php esc_html_e( 'Chọn ảnh', 'mme-seo-connector' ); ?></button>
							<p class="description"><?php esc_html_e( 'Để trống để dùng biểu tượng site (Site Icon).', 'mme-seo-connector' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<?php if ( $can_status ) : ?>
								<label for="mme_seo_status"><?php esc_html_e( 'Trạng thái', 'mme-seo-connector' ); ?></label>
							<?php else : ?>
								<?php esc_html_e( 'Trạng thái', 'mme-seo-connector' ); ?>
							<?php endif; ?>
						</th>
						<td>
							<?php if ( $can_status ) : ?>
								<select id="mme_seo_status" name="mme_seo_status">
									<option value="active" <?php selected( self::status(), self::STATUS_ACTIVE ); ?>><?php echo esc_html( self::status_label( self::STATUS_ACTIVE ) ); ?></option>
									<option value="inactive" <?php selected( self::status(), self::STATUS_INACTIVE ); ?>><?php echo esc_html( self::status_label( self::STATUS_INACTIVE ) ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Khi không hoạt động, thanh trạng thái báo số liệu không còn được cập nhật.', 'mme-seo-connector' ); ?></p>
							<?php else : ?>
								<strong><?php echo esc_html( self::status_label( self::status() ) ); ?></strong>
								<p class="description">
									<?php
									/* translators: %s: agency name. */
									echo esc_html( sprintf( __( 'Trạng thái do %s quản lý.', 'mme-seo-connector' ), self::agency_name() ) );
									?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Thực hiện bởi', 'mme-seo-connector' ); ?></th>
						<td>
							<strong><?php echo esc_html( self::agency_name() ); ?></strong>
							<?php if ( '' !== self::agency_contact_html() ) : ?>
								<p class="description"><?php echo self::agency_contact_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in agency_contact_html(). ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Tự kiểm chứng số liệu', 'mme-seo-connector' ); ?></th>
						<td>
							<p class="description">
								<?php
								/* translators: %s: agency name. */
								echo esc_html( sprintf( __( 'Số liệu tầng "Số liệu Google xác nhận" do hệ thống MMe SEO lấy nguyên từ Google Search Console. Nhờ %s cấp quyền xem Search Console (người dùng hạn chế) cho người phụ trách để bấm "Đối chiếu trên Google Search Console" và xem đúng khoảng ngày của kỳ.', 'mme-seo-connector' ), self::agency_name() ) );
								?>
							</p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Các kỳ báo cáo', 'mme-seo-connector' ); ?></h2>
			<table class="widefat striped" style="max-width:900px">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Kỳ', 'mme-seo-connector' ); ?></th>
						<th><?php esc_html_e( 'Trạng thái', 'mme-seo-connector' ); ?></th>
						<th><?php esc_html_e( 'Số liệu đến', 'mme-seo-connector' ); ?></th>
						<th><?php esc_html_e( 'Kỳ tiếp dự kiến', 'mme-seo-connector' ); ?></th>
						<th><?php esc_html_e( 'Xuất bản lúc', 'mme-seo-connector' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( ! $periods ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'Chưa có kỳ nào.', 'mme-seo-connector' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $periods as $p ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( MME_SEO_Dashboard::url( $p['period'] ) ); ?>"><?php echo esc_html( $p['period'] ); ?></a></td>
						<td><?php echo esc_html( MME_SEO_Periods::STATUS_PUBLISHED === $p['status'] ? __( 'Đã xuất bản', 'mme-seo-connector' ) : __( 'Nháp', 'mme-seo-connector' ) ); ?></td>
						<td><?php echo esc_html( MME_SEO_Dashboard::format_date( $p['data_through'] ) ); ?></td>
						<td><?php echo esc_html( $p['next_update_eta'] ? MME_SEO_Dashboard::format_date( $p['next_update_eta'] ) : '–' ); ?></td>
						<td><?php echo esc_html( $p['published_at'] ? get_date_from_gmt( $p['published_at'], 'd/m/Y H:i' ) : '–' ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<script>
		( function () {
			var btn = document.getElementById( 'mme-seo-pick-logo' );
			if ( ! btn || ! window.wp || ! wp.media ) { return; }
			var frame;
			btn.addEventListener( 'click', function () {
				if ( ! frame ) {
					frame = wp.media( { title: btn.textContent, library: { type: 'image' }, multiple: false } );
					frame.on( 'select', function () {
						var a = frame.state().get( 'selection' ).first().toJSON();
						document.getElementById( 'mme_seo_logo_url' ).value = a.url;
					} );
				}
				frame.open();
			} );
		} )();
		</script>
		<?php
	}
}
