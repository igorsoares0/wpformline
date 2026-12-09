<?php
/**
 * Extra data attached to entries by Pro modules (deliveries, payments).
 *
 * @package Formline
 */

namespace Formline\Pro;

defined( 'ABSPATH' ) || exit;

/**
 * `{prefix}formline_entry_meta`: one row per key and entry, value stored as JSON.
 */
final class EntryMeta {

	const DB_VERSION = '1';
	const OPTION     = 'formline_pro_db_version';

	/**
	 * Registers hooks and creates the table when needed.
	 *
	 * @return void
	 */
	public static function register() {
		if ( get_option( self::OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
		add_action( 'formline_before_delete_entries', array( __CLASS__, 'delete_for_entries' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'formline_entry_meta';
	}

	/**
	 * Creates the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  entry_id bigint(20) unsigned NOT NULL,
  meta_key varchar(64) NOT NULL,
  meta_value longtext NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY entry_key (entry_id,meta_key)
) {$wpdb->get_charset_collate()};"
		);
		update_option( self::OPTION, self::DB_VERSION, false );
	}

	/**
	 * Reads a value.
	 *
	 * @param int    $entry_id Entry ID.
	 * @param string $key      Key.
	 * @return mixed|null
	 */
	public static function get( $entry_id, $key ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE entry_id = %d AND meta_key = %s', self::table(), $entry_id, $key ) );
		return null === $raw ? null : json_decode( $raw, true );
	}

	/**
	 * Writes a value.
	 *
	 * @param int    $entry_id Entry ID.
	 * @param string $key      Key.
	 * @param mixed  $value    JSON-serializable value.
	 * @return void
	 */
	public static function set( $entry_id, $key, $value ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (entry_id, meta_key, meta_value, updated_at) VALUES (%d, %s, %s, %s) ON DUPLICATE KEY UPDATE meta_value = VALUES(meta_value), updated_at = VALUES(updated_at)',
				self::table(),
				$entry_id,
				$key,
				wp_json_encode( $value ),
				current_time( 'mysql', true )
			)
		);
	}

	/**
	 * Entry IDs with a given key whose JSON value has `$field` equal to `$expected` (small, indexed lookups).
	 *
	 * @param string $key      Key.
	 * @param string $field    Property inside the JSON value.
	 * @param string $expected Expected value.
	 * @return int[]
	 */
	public static function find_entries( $key, $field, $expected ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( '"' . $field . '":' . wp_json_encode( $expected ) ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT entry_id FROM %i WHERE meta_key = %s AND meta_value LIKE %s', self::table(), $key, $like ) ) );
	}

	/**
	 * Deletes the metadata of deleted entries.
	 *
	 * @param int[] $ids Entry IDs.
	 * @return void
	 */
	public static function delete_for_entries( $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
		if ( ! $ids ) {
			return;
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE entry_id IN ({$placeholders})", array_merge( array( self::table() ), $ids ) ) );
	}
}
