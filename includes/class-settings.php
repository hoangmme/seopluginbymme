<?php
/**
 * Settings: brand name, logo, provider, contact, service state.
 *
 * @package MME_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Options and the settings screen (mme_seo_manage only).
 */
class MME_SEO_Settings {

	const PAGE   = 'mme-seo-settings';
	const GROUP  = 'mme_seo_settings';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'option_page_capability_' . self::GROUP, array( __CLASS__, 'option_page_capability' ) );
	}

	/**
	 * Settings API save needs mme_seo_manage, not manage_options.
	 *
	 * @return string
	 */
	public static function option_page_capability() {
		return MME_SEO_Install::CAP_MANAGE;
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
	 * "Thực hiện bởi …" text; empty = hidden.
	 *
	 * @return string
	 */
	public static function provider() {
		return trim( (string) get_option( 'mme_seo_provider', '' ) );
	}

	/**
	 * Contact text; empty = hidden.
	 *
	 * @return string
	 */
	public static function contact() {
		return trim( (string) get_option( 'mme_seo_contact', '' ) );
	}

	/**
	 * active|paused.
	 *
	 * @return string
	 */
	public static function service_state() {
		return 'paused' === get_option( 'mme_seo_service_state', 'active' ) ? 'paused' : 'active';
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
			'mme_seo_provider',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);
		register_setting(
			self::GROUP,
			'mme_seo_contact',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);
		register_setting(
			self::GROUP,
			'mme_seo_service_state',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_service_state' ),
				'default'           => 'active',
			)
		);
	}

	/**
	 * Sanitize service state.
	 *
	 * @param mixed $value Raw.
	 * @return string
	 */
	public static function sanitize_service_state( $value ) {
		return 'paused' === $value ? 'paused' : 'active';
	}

	/**
	 * Render the settings screen.
	 */
	public static function render() {
		if ( ! current_user_can( MME_SEO_Install::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'Bạn không có quyền truy cập trang này.', 'mme-seo-connector' ), 403 );
		}
		wp_enqueue_media();
		$periods = MME_SEO_Periods::all( true );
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
						<th scope="row"><label for="mme_seo_provider"><?php esc_html_e( 'Thực hiện bởi', 'mme-seo-connector' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="mme_seo_provider" name="mme_seo_provider" value="<?php echo esc_attr( self::provider() ); ?>" placeholder="MME Digital">
							<p class="description"><?php esc_html_e( 'Hiện ở thanh trạng thái. Để trống thì ẩn.', 'mme-seo-connector' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mme_seo_contact"><?php esc_html_e( 'Liên hệ', 'mme-seo-connector' ); ?></label></th>
						<td>
							<input type="text" class="large-text" id="mme_seo_contact" name="mme_seo_contact" value="<?php echo esc_attr( self::contact() ); ?>" placeholder="seo@mme.vn · 0900 000 000">
							<p class="description"><?php esc_html_e( 'Email/điện thoại hiện ở thanh trạng thái. Để trống thì ẩn.', 'mme-seo-connector' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mme_seo_service_state"><?php esc_html_e( 'Gói dịch vụ', 'mme-seo-connector' ); ?></label></th>
						<td>
							<select id="mme_seo_service_state" name="mme_seo_service_state">
								<option value="active" <?php selected( self::service_state(), 'active' ); ?>><?php esc_html_e( 'Đang hoạt động', 'mme-seo-connector' ); ?></option>
								<option value="paused" <?php selected( self::service_state(), 'paused' ); ?>><?php esc_html_e( 'Tạm dừng', 'mme-seo-connector' ); ?></option>
							</select>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Các kỳ báo cáo', 'mme-seo-connector' ); ?></h2>
			<p><?php esc_html_e( 'Đẩy và xuất bản kỳ bằng WP-CLI: wp mme-seo import <file>, wp mme-seo publish <YYYY-MM>.', 'mme-seo-connector' ); ?></p>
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
