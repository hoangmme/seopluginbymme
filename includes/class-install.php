<?php
/**
 * Install, upgrade, capabilities and uninstall.
 *
 * @package MME_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates the periods table, grants default capabilities and removes everything on uninstall.
 */
class MME_SEO_Install {

	const DB_VERSION        = '2';
	const DB_VERSION_OPTION = 'mme_seo_db_version';

	const CAP_MANAGE = 'mme_seo_manage';
	const CAP_VIEW   = 'mme_seo_view';
	const CAP_APPLY  = 'mme_seo_apply';

	/**
	 * Virtual (never stored) capability for the settings screen: granted to users
	 * with manage_options or mme_seo_manage. The status field inside it needs mme_seo_manage.
	 */
	const CAP_SETTINGS = 'mme_seo_settings';

	/**
	 * Default role → capabilities. `mme_seo_manage` is intentionally granted to no role:
	 * it is given to the MME user only (`wp mme-seo grant <user>`), so a client
	 * administrator never sees draft periods.
	 *
	 * @return array<string,string[]>
	 */
	public static function default_role_caps() {
		return array(
			'administrator' => array( self::CAP_VIEW, self::CAP_APPLY ),
			'editor'        => array( self::CAP_VIEW ),
		);
	}

	/**
	 * Option names owned by the plugin.
	 *
	 * @return string[]
	 */
	public static function option_names() {
		return array(
			self::DB_VERSION_OPTION,
			'mme_seo_brand_name',
			'mme_seo_logo_url',
			'mme_seo_status',
			// Removed in 0.2.0, listed so uninstall cleans up old installs.
			'mme_seo_provider',
			'mme_seo_contact',
			'mme_seo_service_state',
		);
	}

	/**
	 * Periods table name.
	 *
	 * @return string
	 */
	public static function periods_table() {
		global $wpdb;
		return $wpdb->prefix . 'mme_seo_periods';
	}

	/**
	 * Activation hook.
	 */
	public static function activate() {
		self::create_tables();
		self::add_role_caps();
		self::migrate_options();
		add_option( 'mme_seo_status', 'active' );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * 0.1 → 0.2: mme_seo_service_state (active|paused) becomes mme_seo_status (active|inactive);
	 * provider/contact are no longer options (see includes/agency.php).
	 */
	private static function migrate_options() {
		$old = get_option( 'mme_seo_service_state', null );
		if ( null !== $old && false === get_option( 'mme_seo_status', false ) ) {
			add_option( 'mme_seo_status', 'paused' === $old ? 'inactive' : 'active' );
		}
		delete_option( 'mme_seo_service_state' );
		delete_option( 'mme_seo_provider' );
		delete_option( 'mme_seo_contact' );
	}

	/**
	 * Run the installer when the stored DB version is behind (e.g. plugin updated by zip).
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::activate();
		}
	}

	/**
	 * Create or update tables via dbDelta.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::periods_table();
		$charset = $wpdb->get_charset_collate();

		// dbDelta is picky: two spaces after PRIMARY KEY, one field per line.
		$sql = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  period char(7) NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'draft',
  data_through date NOT NULL,
  next_update_eta date DEFAULT NULL,
  payload longtext NOT NULL,
  imported_at datetime NOT NULL,
  imported_by bigint(20) unsigned NOT NULL DEFAULT 0,
  published_at datetime DEFAULT NULL,
  published_by bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY period (period),
  KEY status (status)
) {$charset};";

		dbDelta( $sql );
	}

	/**
	 * Grant default capabilities to roles.
	 */
	public static function add_role_caps() {
		foreach ( self::default_role_caps() as $role_name => $caps ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				$role->add_cap( $cap );
			}
		}
	}

	/**
	 * `user_has_cap` filter: mme_seo_manage implies mme_seo_view; mme_seo_settings
	 * (virtual) goes to users with manage_options or mme_seo_manage.
	 *
	 * @param array $allcaps Capabilities of the user.
	 * @return array
	 */
	public static function virtual_caps( $allcaps ) {
		if ( ! empty( $allcaps[ self::CAP_MANAGE ] ) ) {
			$allcaps[ self::CAP_VIEW ] = true;
		}
		if ( ! empty( $allcaps[ self::CAP_MANAGE ] ) || ! empty( $allcaps['manage_options'] ) ) {
			$allcaps[ self::CAP_SETTINGS ] = true;
		}
		return $allcaps;
	}

	/**
	 * Remove tables, options and capabilities. Called from uninstall.php.
	 */
	public static function uninstall() {
		global $wpdb;

		$table = self::periods_table();
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		foreach ( self::option_names() as $option ) {
			delete_option( $option );
		}
		// Client to-do ticks: mme_seo_todo_YYYY_MM.
		$todo_options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'mme_seo_todo_' ) . '%' ) );
		foreach ( $todo_options as $option ) {
			delete_option( $option );
		}

		$caps = array( self::CAP_MANAGE, self::CAP_VIEW, self::CAP_APPLY );

		$roles = wp_roles();
		foreach ( array_keys( $roles->roles ) as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				$role->remove_cap( $cap );
			}
		}

		// Capabilities granted directly to users (wp mme-seo grant).
		$cap_key = $wpdb->get_blog_prefix() . 'capabilities';
		$user_ids = get_users(
			array(
				'fields'       => 'ID',
				'meta_key'     => $cap_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'   => 'mme_seo_', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'meta_compare' => 'LIKE',
			)
		);
		foreach ( $user_ids as $user_id ) {
			$user = new WP_User( (int) $user_id );
			foreach ( $caps as $cap ) {
				$user->remove_cap( $cap );
			}
		}
	}
}
