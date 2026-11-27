<?php
/**
 * Plugin Name:       MME SEO Connector
 * Plugin URI:        https://github.com/hoangmme/seopluginbymme
 * Description:       Hiển thị báo cáo SEO hằng tháng do MME thực hiện ngay trong wp-admin. Dữ liệu được MME đẩy vào qua WP-CLI; plugin không gọi ra ngoài.
 * Version:           0.3.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            MME
 * Author URI:        https://mme.vn
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mme-seo-connector
 * Domain Path:       /languages
 *
 * @package MME_SEO
 */

defined( 'ABSPATH' ) || exit;

define( 'MME_SEO_VERSION', '0.3.0' );
define( 'MME_SEO_FILE', __FILE__ );
define( 'MME_SEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'MME_SEO_URL', plugin_dir_url( __FILE__ ) );
define( 'MME_SEO_MIN_PHP', '7.4' );
define( 'MME_SEO_MIN_WP', '6.2' );

/**
 * Whether the running PHP/WordPress meet the plugin requirements.
 *
 * @return bool
 */
function mme_seo_requirements_met() {
	global $wp_version;
	return version_compare( PHP_VERSION, MME_SEO_MIN_PHP, '>=' )
		&& version_compare( $wp_version, MME_SEO_MIN_WP, '>=' );
}

/**
 * Human readable requirement message.
 *
 * @return string
 */
function mme_seo_requirements_message() {
	/* translators: 1: minimum PHP version, 2: minimum WordPress version. */
	return sprintf( __( 'MME SEO Connector cần PHP %1$s và WordPress %2$s trở lên.', 'mme-seo-connector' ), MME_SEO_MIN_PHP, MME_SEO_MIN_WP );
}

if ( ! mme_seo_requirements_met() ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' . esc_html( mme_seo_requirements_message() ) . '</p></div>';
		}
	);
	register_activation_hook(
		__FILE__,
		function () {
			wp_die( esc_html( mme_seo_requirements_message() ), '', array( 'back_link' => true ) );
		}
	);
	return;
}

require_once MME_SEO_DIR . 'includes/agency.php';
require_once MME_SEO_DIR . 'includes/class-install.php';
require_once MME_SEO_DIR . 'includes/class-schema-validator.php';
require_once MME_SEO_DIR . 'includes/class-periods.php';
require_once MME_SEO_DIR . 'includes/class-settings.php';
require_once MME_SEO_DIR . 'includes/class-dashboard.php';
require_once MME_SEO_DIR . 'includes/class-gsc-link.php';
require_once MME_SEO_DIR . 'includes/class-site-content.php';
require_once MME_SEO_DIR . 'includes/class-client-todo.php';
require_once MME_SEO_DIR . 'includes/class-report-view.php';

register_activation_hook( __FILE__, array( 'MME_SEO_Install', 'activate' ) );

add_action( 'plugins_loaded', array( 'MME_SEO_Install', 'maybe_upgrade' ) );
add_action(
	'init',
	function () {
		load_plugin_textdomain( 'mme-seo-connector', false, dirname( plugin_basename( MME_SEO_FILE ) ) . '/languages' );
	}
);

// Virtual capabilities: manage implies view; settings for site admins and MME.
add_filter( 'user_has_cap', array( 'MME_SEO_Install', 'virtual_caps' ), 10, 1 );

MME_SEO_Settings::init();
MME_SEO_Dashboard::init();
MME_SEO_Client_Todo::init();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once MME_SEO_DIR . 'includes/class-cli.php';
	WP_CLI::add_command( 'mme-seo', 'MME_SEO_CLI' );
}
