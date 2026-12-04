<?php
/**
 * WP-CLI: `wp formline form …`.
 *
 * @package Formline
 */

namespace Formline\Cli;

use Formline\Forms\FormRepository;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Manage forms from JSON files (phase 1 has no builder yet).
 */
final class FormCommand {

	/**
	 * Imports a form from a JSON schema file. Creates a new form, or updates one with --id.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to the JSON schema.
	 *
	 * [--title=<title>]
	 * : Form title. Defaults to the file name.
	 *
	 * [--status=<status>]
	 * : `publish` (active) or `draft` (inactive).
	 * ---
	 * default: draft
	 * options:
	 *   - publish
	 *   - draft
	 * ---
	 *
	 * [--id=<id>]
	 * : Update this form instead of creating a new one.
	 *
	 * [--porcelain]
	 * : Output only the form ID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp formline form import dev/forms/contact.json --title="Contact" --status=publish
	 *
	 * @param string[]              $args       Positional args.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public function import( $args, $assoc_args ) {
		$file = $args[0];
		if ( ! is_readable( $file ) ) {
			WP_CLI::error( sprintf( 'Cannot read %s.', $file ) );
		}

		$schema = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $schema ) ) {
			WP_CLI::error( sprintf( 'Invalid JSON in %s: %s', $file, json_last_error_msg() ) );
		}

		$repo   = new FormRepository();
		$status = isset( $assoc_args['status'] ) ? $assoc_args['status'] : 'draft';

		if ( ! empty( $assoc_args['id'] ) ) {
			$changes = array(
				'schema' => $schema,
				'status' => $status,
			);
			if ( isset( $assoc_args['title'] ) ) {
				$changes['title'] = $assoc_args['title'];
			}
			$id = $repo->update( (int) $assoc_args['id'], $changes );
		} else {
			$title = isset( $assoc_args['title'] ) ? $assoc_args['title'] : ucwords( str_replace( array( '-', '_' ), ' ', basename( $file, '.json' ) ) );
			$id    = $repo->create( $title, $schema, $status );
		}

		if ( is_wp_error( $id ) ) {
			$data = $id->get_error_data();
			if ( is_array( $data ) && ! empty( $data['errors'] ) ) {
				foreach ( $data['errors'] as $error ) {
					WP_CLI::warning( ( '' !== $error['path'] ? $error['path'] . ': ' : '' ) . $error['message'] );
				}
				WP_CLI::error( 'Invalid form schema.' );
			}
			WP_CLI::error( $id );
		}

		if ( ! empty( $assoc_args['porcelain'] ) ) {
			WP_CLI::line( (string) $id );
			return;
		}
		WP_CLI::success( sprintf( 'Form %d saved. Embed it with [formline id="%d"].', $id, $id ) );
	}

	/**
	 * Prints a form's schema as JSON.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Form ID.
	 *
	 * @param string[] $args Positional args.
	 * @return void
	 */
	public function export( $args ) {
		$form = ( new FormRepository() )->get( (int) $args[0] );
		if ( ! $form ) {
			WP_CLI::error( 'Form not found.' );
		}
		WP_CLI::line( (string) wp_json_encode( $form['schema'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Lists forms.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - ids
	 * ---
	 *
	 * @subcommand list
	 *
	 * @param string[]              $args       Positional args.
	 * @param array<string, string> $assoc_args Options.
	 * @return void
	 */
	public function list_( $args, $assoc_args ) {
		$result = ( new FormRepository() )->query( array( 'per_page' => 100 ) );
		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';

		if ( 'ids' === $format ) {
			WP_CLI::line( implode( ' ', wp_list_pluck( $result['items'], 'id' ) ) );
			return;
		}
		WP_CLI\Utils\format_items( $format, $result['items'], array( 'id', 'title', 'status', 'modified' ) );
	}
}
