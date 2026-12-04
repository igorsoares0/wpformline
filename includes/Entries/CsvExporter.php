<?php
/**
 * CSV export of entries.
 *
 * @package Formline
 */

namespace Formline\Entries;

use Formline\Plugin;
use Formline\Schema\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Streams a CSV with one column per value field of the current schema.
 */
final class CsvExporter {

	/**
	 * Column headers and field list for a schema.
	 *
	 * @param Schema $schema Schema.
	 * @return array{headers: string[], fields: array<int, array<string, mixed>>}
	 */
	public static function columns( Schema $schema ) {
		$registry = Plugin::instance()->fields();
		$fields   = array();
		foreach ( $schema->fields() as $field ) {
			$type = $registry->get( $field['type'] );
			if ( $type && $type->has_value() ) {
				$fields[] = $field;
			}
		}
		$headers = array_merge(
			array( __( 'Entry ID', 'formline' ), __( 'Received', 'formline' ), __( 'Status', 'formline' ) ),
			array_map(
				static function ( $field ) {
					return '' !== $field['label'] ? $field['label'] : $field['name'];
				},
				$fields
			),
			array( __( 'Page', 'formline' ) )
		);
		return array(
			'headers' => $headers,
			'fields'  => $fields,
		);
	}

	/**
	 * One CSV row for an entry.
	 *
	 * @param array<string, mixed>             $entry  Entry with values.
	 * @param array<int, array<string, mixed>> $fields Value fields.
	 * @return string[]
	 */
	public static function row( array $entry, array $fields ) {
		$registry = Plugin::instance()->fields();
		$row      = array(
			(string) $entry['id'],
			get_date_from_gmt( $entry['created_at'], 'Y-m-d H:i:s' ),
			'new' === $entry['status'] ? 'unread' : (string) $entry['status'],
		);
		foreach ( $fields as $field ) {
			$value = isset( $entry['values'][ $field['id'] ] ) ? $entry['values'][ $field['id'] ] : '';
			$type  = $registry->get( $field['type'] );
			$row[] = $type ? $type->format_value( $value, $field ) : ( is_array( $value ) ? implode( ', ', $value ) : (string) $value );
		}
		$row[] = (string) $entry['source_url'];

		/**
		 * Filters a CSV row (add columns, change formatting).
		 *
		 * @param string[]             $row   Cells.
		 * @param array<string, mixed> $entry Entry with values.
		 */
		$row = (array) apply_filters( 'formline_export_row', $row, $entry );

		return array_map( array( __CLASS__, 'neutralize' ), $row );
	}

	/**
	 * Prevents CSV/formula injection: cells that a spreadsheet would run get a leading apostrophe.
	 *
	 * @param mixed $cell Cell.
	 * @return string
	 */
	public static function neutralize( $cell ) {
		$cell = (string) $cell;
		if ( '' !== $cell && in_array( $cell[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $cell;
		}
		return $cell;
	}

	/**
	 * Writes the CSV for a form to a stream.
	 *
	 * @param resource             $out    Writable stream.
	 * @param Schema               $schema Schema.
	 * @param array<string, mixed> $args   Repository filters (view, search, ids).
	 * @return int Rows written.
	 */
	public static function write( $out, Schema $schema, array $args ) {
		$columns = self::columns( $schema );
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM so Excel reads accents.
		fputcsv( $out, $columns['headers'], ',', '"', '\\' );

		return ( new Repository() )->each(
			array_merge( $args, array( 'form_id' => $schema->form_id() ) ),
			static function ( $entry ) use ( $out, $columns ) {
				fputcsv( $out, self::row( $entry, $columns['fields'] ), ',', '"', '\\' );
			}
		);
	}
}
