<?php
/**
 * Uninstall: drop the plugin table, options and capabilities.
 *
 * @package MME_SEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-install.php';

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $mme_seo_site_id ) {
		switch_to_blog( $mme_seo_site_id );
		MME_SEO_Install::uninstall();
		restore_current_blog();
	}
} else {
	MME_SEO_Install::uninstall();
}
