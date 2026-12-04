<?php
/**
 * Entry storage.
 *
 * @package Formline
 */

namespace Formline\Entries;

use Formline\Install\Installer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes entries. Values are stored one row per field, keyed by the immutable field id.
 */
final class Repository {

	/**
	 * Allowed statuses.
	 */
	const STATUSES = array( 'new', 'read', 'spam', 'trash' );

	/**
	 * Creates an entry and its values atomically.
	 *
	 * @param int                  $form_id Form ID.
	 * @param array<string, mixed> $values  Values keyed by field id.
	 * @param array<string, mixed> $meta    Entry columns: status, user_id, ip_hash, user_agent, source_url, schema_version.
	 * @return int|WP_Error Entry ID.
	 */
	public function create( $form_id, array $values, array $meta = array() ) {
		global $wpdb;

		$now    = current_time( 'mysql', true );
		$status = isset( $meta['status'] ) && in_array( $meta['status'], self::STATUSES, true ) ? $meta['status'] : 'new';

		$row = array(
			'form_id'        => (int) $form_id,
			'status'         => $status,
			'starred'        => 0,
			'user_id'        => ! empty( $meta['user_id'] ) ? (int) $meta['user_id'] : null,
			'ip_hash'        => ! empty( $meta['ip_hash'] ) ? (string) $meta['ip_hash'] : null,
			'user_agent'     => ! empty( $meta['user_agent'] ) ? substr( (string) $meta['user_agent'], 0, 255 ) : null,
			'source_url'     => isset( $meta['source_url'] ) ? substr( (string) $meta['source_url'], 0, 2083 ) : '',
			'schema_version' => isset( $meta['schema_version'] ) ? (int) $meta['schema_version'] : 1,
			'created_at'     => $now,
			'updated_at'     => $now,
		);

		$use_transaction = self::use_transactions();
		if ( $use_transaction ) {
			$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok       = $wpdb->insert( Installer::entries_table(), $row, array( '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s' ) );
		$entry_id = (int) $wpdb->insert_id;

		if ( $ok ) {
			foreach ( $values as $field_id => $value ) {
				$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
					Installer::values_table(),
					array(
						'entry_id' => $entry_id,
						'field_id' => substr( (string) $field_id, 0, 32 ),
						'value'    => self::encode_value( $value ),
					),
					array( '%d', '%s', '%s' )
				);
				if ( ! $ok ) {
					break;
				}
			}
		}

		if ( ! $ok ) {
			if ( $use_transaction ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			return new WP_Error( 'formline_entry_save_failed', __( 'The entry could not be saved.', 'formline' ), array( 'status' => 500 ) );
		}

		if ( $use_transaction ) {
			$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		return $entry_id;
	}

	/**
	 * Finds an entry with its values.
	 *
	 * @param int $entry_id Entry ID.
	 * @return array<string, mixed>|null Entry columns plus `values` keyed by field id.
	 */
	public function find( $entry_id ) {
		global $wpdb;

		$entries = Installer::entries_table();
		$values  = Installer::values_table();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are internal.
		$entry = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $entries, $entry_id ), ARRAY_A );
		if ( ! $entry ) {
			return null;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT field_id, value FROM %i WHERE entry_id = %d ORDER BY id ASC', $values, $entry_id ), ARRAY_A );
		// phpcs:enable

		$entry['values'] = array();
		foreach ( $rows as $row ) {
			$entry['values'][ $row['field_id'] ] = self::decode_value( $row['value'] );
		}
		return $entry;
	}

	/**
	 * Lists entries.
	 *
	 * @param array<string, mixed> $args `form_id`, `view` (all|unread|starred|spam|trash), `search`, `page`, `per_page`.
	 * @return array{items: array<int, array<string, mixed>>, total: int, pages: int}
	 */
	public function query( array $args ) {
		global $wpdb;

		$entries                = Installer::entries_table();
		$per_page               = isset( $args['per_page'] ) ? max( 1, min( 200, (int) $args['per_page'] ) ) : 25;
		$page                   = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		list( $where, $params ) = $this->where( $args );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is built from fixed SQL fragments and placeholders only; values go through prepare().
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i e WHERE {$where}", array_merge( array( $entries ), $params ) ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT e.* FROM %i e WHERE {$where} ORDER BY e.created_at DESC, e.id DESC LIMIT %d OFFSET %d",
				array_merge( array( $entries ), $params, array( $per_page, ( $page - 1 ) * $per_page ) )
			),
			ARRAY_A
		);
		// phpcs:enable

		return array(
			'items' => $this->with_values( $rows ),
			'total' => $total,
			'pages' => (int) ceil( $total / $per_page ),
		);
	}

	/**
	 * Iterates over all matching entries in batches (for CSV export), oldest first.
	 *
	 * @param array<string, mixed> $args     Same filters as query().
	 * @param callable             $callback Called with each entry (columns + values).
	 * @param int                  $batch    Batch size.
	 * @return int Entries visited.
	 */
	public function each( array $args, callable $callback, $batch = 500 ) {
		global $wpdb;

		$entries                = Installer::entries_table();
		list( $where, $params ) = $this->where( $args );
		$last                   = 0;
		$count                  = 0;

		do {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- see query().
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT e.* FROM %i e WHERE {$where} AND e.id > %d ORDER BY e.id ASC LIMIT %d",
					array_merge( array( $entries ), $params, array( $last, $batch ) )
				),
				ARRAY_A
			);
			// phpcs:enable
			foreach ( $this->with_values( $rows ) as $entry ) {
				$callback( $entry );
				$last = (int) $entry['id'];
				++$count;
			}
			$fetched = count( $rows );
		} while ( $fetched === $batch );

		return $count;
	}

	/**
	 * Counts per view for one form.
	 *
	 * @param int $form_id Form ID.
	 * @return array<string, int> `all`, `unread`, `starred`, `spam`, `trash`.
	 */
	public function counts( $form_id ) {
		global $wpdb;
		$entries = Installer::entries_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					SUM(status IN ('new','read')) AS `all`,
					SUM(status = 'new') AS unread,
					SUM(starred = 1 AND status IN ('new','read')) AS starred,
					SUM(status = 'spam') AS spam,
					SUM(status = 'trash') AS trash,
					MAX(CASE WHEN status IN ('new','read') THEN created_at END) AS latest
				FROM %i WHERE form_id = %d",
				$entries,
				$form_id
			),
			ARRAY_A
		);
		$out = array();
		foreach ( array( 'all', 'unread', 'starred', 'spam', 'trash' ) as $key ) {
			$out[ $key ] = isset( $row[ $key ] ) ? (int) $row[ $key ] : 0;
		}
		$out['latest'] = ! empty( $row['latest'] ) ? mysql_to_rfc3339( $row['latest'] ) : null;
		return $out;
	}

	/**
	 * Updates entry columns (`status`, `starred`, `notification_status`).
	 *
	 * @param int                  $entry_id Entry ID.
	 * @param array<string, mixed> $changes  Changes.
	 * @return bool
	 */
	public function update( $entry_id, array $changes ) {
		return $this->update_many( array( $entry_id ), $changes ) > 0;
	}

	/**
	 * Updates several entries.
	 *
	 * @param int[]                $ids     Entry IDs.
	 * @param array<string, mixed> $changes Changes.
	 * @return int Rows matched.
	 */
	public function update_many( array $ids, array $changes ) {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		$set = array();
		$val = array();
		if ( isset( $changes['status'] ) && in_array( $changes['status'], self::STATUSES, true ) ) {
			$set[] = 'status = %s';
			$val[] = $changes['status'];
		}
		if ( isset( $changes['starred'] ) ) {
			$set[] = 'starred = %d';
			$val[] = $changes['starred'] ? 1 : 0;
		}
		if ( array_key_exists( 'notification_status', $changes ) ) {
			$set[] = 'notification_status = %s';
			$val[] = substr( (string) $changes['notification_status'], 0, 20 );
		}
		if ( ! $ids || ! $set ) {
			return 0;
		}
		$set[] = 'updated_at = %s';
		$val[] = current_time( 'mysql', true );

		$table        = Installer::entries_table();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $set and $placeholders only hold fixed SQL with placeholders.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET ' . implode( ', ', $set ) . " WHERE id IN ({$placeholders})", array_merge( array( $table ), $val, $ids ) ) );
		return count( $ids );
	}

	/**
	 * Permanently deletes entries and their values.
	 *
	 * @param int[] $ids Entry IDs.
	 * @return int Entries deleted.
	 */
	public function delete( array $ids ) {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$entries      = Installer::entries_table();
		$values       = Installer::values_table();

		/**
		 * Fires before entries are permanently deleted (e.g. to remove uploaded files).
		 *
		 * @param int[] $ids Entry IDs.
		 */
		do_action( 'formline_before_delete_entries', $ids );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE entry_id IN ({$placeholders})", array_merge( array( $values ), $ids ) ) );
		$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$placeholders})", array_merge( array( $entries ), $ids ) ) );
		// phpcs:enable
		return $deleted;
	}

	/**
	 * IDs of entries with a value equal to an email address (privacy export/erase).
	 *
	 * @param string $email Email.
	 * @param int    $limit Max IDs.
	 * @param int    $page  1-based page.
	 * @return int[]
	 */
	public function ids_by_email( $email, $limit = 100, $page = 1 ) {
		global $wpdb;
		$values = Installer::values_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT entry_id FROM %i WHERE value = %s ORDER BY entry_id ASC LIMIT %d OFFSET %d',
				$values,
				$email,
				$limit,
				( max( 1, $page ) - 1 ) * $limit
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * IDs of entries of a form created before a date (retention clean-up).
	 *
	 * @param int    $form_id Form ID.
	 * @param string $before  UTC MySQL datetime.
	 * @param int    $limit   Max IDs.
	 * @return int[]
	 */
	public function ids_older_than( $form_id, $before, $limit = 500 ) {
		global $wpdb;
		$entries = Installer::entries_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE form_id = %d AND created_at < %s ORDER BY id ASC LIMIT %d',
				$entries,
				$form_id,
				$before,
				$limit
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * WHERE clause (with placeholders) and its parameters for list filters.
	 *
	 * @param array<string, mixed> $args Filters.
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	private function where( array $args ) {
		global $wpdb;

		$where  = array( 'e.form_id = %d' );
		$params = array( isset( $args['form_id'] ) ? (int) $args['form_id'] : 0 );

		$view = isset( $args['view'] ) ? $args['view'] : 'all';
		switch ( $view ) {
			case 'unread':
				$where[] = "e.status = 'new'";
				break;
			case 'starred':
				$where[] = "e.starred = 1 AND e.status IN ('new','read')";
				break;
			case 'spam':
			case 'trash':
				$where[]  = 'e.status = %s';
				$params[] = $view;
				break;
			default:
				$where[] = "e.status IN ('new','read')";
		}

		if ( ! empty( $args['ids'] ) && is_array( $args['ids'] ) ) {
			$ids     = array_values( array_filter( array_map( 'absint', $args['ids'] ) ) );
			$where[] = 'e.id IN (' . implode( ',', array_fill( 0, max( 1, count( $ids ) ), '%d' ) ) . ')';
			$params  = array_merge( $params, $ids ? $ids : array( 0 ) );
		}

		if ( isset( $args['search'] ) && '' !== trim( (string) $args['search'] ) ) {
			$values   = Installer::values_table();
			$where[]  = 'EXISTS (SELECT 1 FROM %i v WHERE v.entry_id = e.id AND v.value LIKE %s)';
			$params[] = $values;
			$params[] = '%' . $wpdb->esc_like( trim( (string) $args['search'] ) ) . '%';
		}

		return array( implode( ' AND ', $where ), $params );
	}

	/**
	 * Attaches values to entry rows (one query for the whole batch).
	 *
	 * @param array<int, array<string, mixed>> $rows Entry rows.
	 * @return array<int, array<string, mixed>>
	 */
	private function with_values( array $rows ) {
		global $wpdb;
		if ( ! $rows ) {
			return array();
		}
		$ids          = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
		$values       = Installer::values_table();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$all = $wpdb->get_results( $wpdb->prepare( "SELECT entry_id, field_id, value FROM %i WHERE entry_id IN ({$placeholders}) ORDER BY id ASC", array_merge( array( $values ), $ids ) ), ARRAY_A );

		$by_entry = array();
		foreach ( $all as $row ) {
			$by_entry[ (int) $row['entry_id'] ][ $row['field_id'] ] = self::decode_value( $row['value'] );
		}
		foreach ( $rows as &$row ) {
			$row['values'] = isset( $by_entry[ (int) $row['id'] ] ) ? $by_entry[ (int) $row['id'] ] : array();
		}
		unset( $row );
		return $rows;
	}

	/**
	 * Stores arrays as JSON, scalars as strings.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function encode_value( $value ) {
		return is_array( $value ) ? (string) wp_json_encode( array_values( $value ), JSON_UNESCAPED_UNICODE ) : (string) $value;
	}

	/**
	 * Reverses encode_value() for JSON arrays.
	 *
	 * @param string $value Stored value.
	 * @return mixed
	 */
	private static function decode_value( $value ) {
		if ( '' !== $value && '[' === $value[0] ) {
			$decoded = json_decode( $value, true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}
		return $value;
	}

	/**
	 * Whether to wrap writes in a transaction. The WP test suite already runs each test in
	 * a transaction (MySQL has no nested transactions), so tests turn this off.
	 *
	 * @return bool
	 */
	private static function use_transactions() {
		/**
		 * Filters whether entry writes use a database transaction.
		 *
		 * @param bool $use Default true.
		 */
		return (bool) apply_filters( 'formline_use_db_transactions', true );
	}
}
