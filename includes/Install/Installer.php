<?php
/**
 * Database tables and capabilities.
 *
 * @package Formline
 */

namespace Formline\Install;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the plugin's tables.
 */
final class Installer {

	/**
	 * Current database schema version. Bump when the table definitions change.
	 */
	const DB_VERSION = '2';

	/**
	 * Option that stores the installed database version.
	 */
	const DB_VERSION_OPTION = 'formline_db_version';

	/**
	 * Capability required to manage forms and entries.
	 */
	const CAPABILITY = 'formline_manage_forms';

	/**
	 * Activation hook callback.
	 *
	 * @return void
	 */
	public static function activate() {
		self::install();
		\Formline\Forms\FormPage::add_rewrite_rule();
		flush_rewrite_rules( false );
	}

	/**
	 * Deactivation hook callback.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'formline_retention_cleanup' );
		flush_rewrite_rules( false );
	}

	/**
	 * Runs the installer when the stored database version is outdated.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Creates/updates tables and grants the capability to administrators.
	 *
	 * @return void
	 */
	public static function install() {
		self::create_tables();
		self::add_capabilities();
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Entries table name.
	 *
	 * @return string
	 */
	public static function entries_table() {
		global $wpdb;
		return $wpdb->prefix . 'formline_entries';
	}

	/**
	 * Entry values table name.
	 *
	 * @return string
	 */
	public static function values_table() {
		global $wpdb;
		return $wpdb->prefix . 'formline_entry_values';
	}

	/**
	 * Runs dbDelta() for every table.
	 *
	 * @return void
	 */
	private static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$entries         = self::entries_table();
		$values          = self::values_table();

		// dbDelta() is picky: two spaces after PRIMARY KEY, one field per line, KEY instead of INDEX.
		dbDelta(
			"CREATE TABLE {$entries} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'new',
  starred tinyint(1) NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NULL,
  ip_hash char(64) NULL,
  user_agent varchar(255) NULL,
  source_url varchar(2083) NOT NULL DEFAULT '',
  schema_version int(11) NOT NULL DEFAULT 1,
  notification_status varchar(20) NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY form_id (form_id),
  KEY form_status (form_id,status),
  KEY created_at (created_at)
) {$charset_collate};"
		);

		dbDelta(
			"CREATE TABLE {$values} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  entry_id bigint(20) unsigned NOT NULL,
  field_id varchar(32) NOT NULL,
  value longtext NOT NULL,
  PRIMARY KEY  (id),
  KEY entry_id (entry_id),
  KEY field_value (field_id,value(100))
) {$charset_collate};"
		);
	}

	/**
	 * Grants the plugin capability to the administrator role.
	 *
	 * @return void
	 */
	private static function add_capabilities() {
		$role = get_role( 'administrator' );
		if ( $role && ! $role->has_cap( self::CAPABILITY ) ) {
			$role->add_cap( self::CAPABILITY );
		}
	}
}
