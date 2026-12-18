<?php
/**
 * File uploads: collecting, storing in a protected folder, downloading and deleting.
 *
 * @package Formline
 */

namespace Formline\Pro;

use Formline\Entries\Repository;
use Formline\Install\Installer;
use Formline\Pro\Fields\File;
use Formline\Rest\SubmitController;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Files go to wp-content/uploads/formline-uploads/{year}/{month}/ with random names; the folder
 * denies direct access and downloads go through an authenticated REST endpoint.
 *
 * Stored value per field: `[ { path, name, size, type } ]` (path relative to the uploads base dir).
 */
final class Uploads {

	const DIR = 'formline-uploads';

	/**
	 * Temp files the test suite stands in for real uploads (see allow_test_upload()).
	 *
	 * @var array<string, bool>
	 */
	private static $test_uploads = array();

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action(
			'formline_register_field_types',
			static function ( $registry ) {
				$registry->register( new File() );
			}
		);
		add_filter( 'formline_submission_input', array( __CLASS__, 'collect' ), 10, 3 );
		add_filter( 'formline_before_save_entry', array( __CLASS__, 'store' ), 10, 2 );
		add_filter( 'formline_save_entry_error', array( __CLASS__, 'store_error' ), 10, 3 );
		add_action( 'formline_before_delete_entries', array( __CLASS__, 'delete_files' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Moves uploads from PHP's nested $_FILES shape into the answers: `input[field_id] = [ file, … ]`.
	 *
	 * Answers for file fields only ever come from PHP's uploads. Whatever the request body says for
	 * them is dropped first, so nobody can point `tmp_name` at a file that is already on the server.
	 *
	 * @param array<string, mixed>         $input  Raw answers.
	 * @param array<string, mixed>         $params Request params with `_files` (set from PHP's uploads).
	 * @param \Formline\Schema\Schema|null $schema Form schema.
	 * @return array<string, mixed>
	 */
	public static function collect( $input, $params, $schema = null ) {
		$file_fields = array();
		foreach ( $schema ? $schema->fields() : array() as $field ) {
			if ( 'file' === $field['type'] ) {
				$file_fields[] = $field['id'];
				unset( $input[ $field['id'] ] );
			}
		}

		$files = isset( $params['_files']['formline'] ) ? $params['_files']['formline'] : null;
		if ( ! is_array( $files ) || ! isset( $files['name'] ) || ! is_array( $files['name'] ) ) {
			return $input;
		}
		foreach ( $files['name'] as $field_id => $names ) {
			if ( ! in_array( (string) $field_id, $file_fields, true ) ) {
				continue;
			}
			$list = array();
			foreach ( (array) $names as $i => $name ) {
				$list[] = array(
					'name'     => (string) $name,
					'type'     => (string) self::pick( $files, 'type', $field_id, $i ),
					'tmp_name' => (string) self::pick( $files, 'tmp_name', $field_id, $i ),
					'error'    => (int) self::pick( $files, 'error', $field_id, $i ),
					'size'     => (int) self::pick( $files, 'size', $field_id, $i ),
				);
			}
			$input[ sanitize_key( $field_id ) ] = $list;
		}
		return $input;
	}

	/**
	 * One value out of $_FILES' nested arrays.
	 *
	 * @param array<string, mixed> $files    $_FILES['formline'].
	 * @param string               $key      name|type|tmp_name|error|size.
	 * @param string               $field_id Field id.
	 * @param int                  $i        Index.
	 * @return mixed
	 */
	private static function pick( array $files, $key, $field_id, $i ) {
		$value = isset( $files[ $key ][ $field_id ] ) ? $files[ $key ][ $field_id ] : '';
		return is_array( $value ) ? ( isset( $value[ $i ] ) ? $value[ $i ] : '' ) : $value;
	}

	/**
	 * Stores validated uploads right before the entry is saved (never for spam or invalid submissions).
	 *
	 * @param array<string, mixed>    $values Values keyed by field id.
	 * @param \Formline\Schema\Schema $schema Schema.
	 * @return array<string, mixed>
	 */
	public static function store( $values, $schema ) {
		foreach ( $schema->fields() as $field ) {
			if ( 'file' !== $field['type'] || empty( $values[ $field['id'] ] ) ) {
				continue;
			}
			$stored = array();
			foreach ( $values[ $field['id'] ] as $file ) {
				if ( ! isset( $file['tmp_name'] ) ) {
					continue; // Already stored.
				}
				$saved = self::save_file( $file, $field['allowedTypes'] );
				if ( is_wp_error( $saved ) ) {
					$stored = $saved; // Picked up by store_error(), which stops the entry.
					break;
				}
				$stored[] = $saved;
			}
			$values[ $field['id'] ] = $stored;
		}
		return $values;
	}

	/**
	 * Stops the entry when a file couldn't be stored, and removes the files stored for it so far.
	 *
	 * @param \WP_Error|null           $error  Error so far.
	 * @param array<string, mixed>    $values Values after `formline_before_save_entry`.
	 * @param \Formline\Schema\Schema $schema Schema.
	 * @return \WP_Error|null
	 */
	public static function store_error( $error, $values, $schema ) {
		$failed = false;
		foreach ( $schema->fields() as $field ) {
			if ( 'file' === $field['type'] && isset( $values[ $field['id'] ] ) && is_wp_error( $values[ $field['id'] ] ) ) {
				$failed = true;
			}
		}
		if ( ! $failed ) {
			return $error;
		}

		foreach ( $schema->fields() as $field ) {
			if ( 'file' !== $field['type'] || empty( $values[ $field['id'] ] ) || is_wp_error( $values[ $field['id'] ] ) ) {
				continue;
			}
			foreach ( $values[ $field['id'] ] as $file ) {
				$path = isset( $file['path'] ) ? self::absolute_path( $file ) : '';
				if ( $path && is_file( $path ) ) {
					wp_delete_file( $path );
				}
			}
		}
		return new WP_Error( 'formline_upload_failed', __( 'We couldn’t save your file. Please try again.', 'formline' ) );
	}

	/**
	 * Whether a path is a file PHP received as an upload in this request.
	 *
	 * @param string $path Temp path.
	 * @return bool
	 */
	public static function is_upload( $path ) {
		$path = (string) $path;
		return '' !== $path && ( is_uploaded_file( $path ) || isset( self::$test_uploads[ $path ] ) );
	}

	/**
	 * Test suite only: treats a temp file as if PHP had received it as an upload. It trusts that one
	 * path; it doesn't turn the check off.
	 *
	 * @param string $path Temp path created by the test.
	 * @return void
	 */
	public static function allow_test_upload( $path ) {
		self::$test_uploads[ (string) $path ] = true;
	}

	/**
	 * Saves one file with a random name in the protected folder.
	 *
	 * @param array<string, mixed> $file    Upload.
	 * @param string[]             $allowed Allowed extensions.
	 * @return array<string, mixed>|WP_Error Stored file info.
	 */
	public static function save_file( array $file, array $allowed ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';

		if ( ! isset( $file['tmp_name'] ) || ! self::is_upload( $file['tmp_name'] ) ) {
			return new WP_Error( 'formline_upload_failed', __( 'The upload didn’t finish. Please try again.', 'formline' ) );
		}

		$original     = $file['name'];
		$ext          = strtolower( (string) pathinfo( $original, PATHINFO_EXTENSION ) );
		$file['name'] = wp_generate_password( 24, false ) . '.' . $ext;

		$dir_filter = static function ( $dirs ) {
			$sub            = '/' . self::DIR . gmdate( '/Y/m' );
			$dirs['subdir'] = $sub;
			$dirs['path']   = $dirs['basedir'] . $sub;
			$dirs['url']    = $dirs['baseurl'] . $sub;
			return $dirs;
		};
		add_filter( 'upload_dir', $dir_filter );
		self::protect( wp_upload_dir()['basedir'] . '/' . self::DIR );
		$result = wp_handle_sideload(
			$file,
			array(
				'test_form' => false,
				'test_type' => true,
				'mimes'     => File::mimes( $allowed ),
			)
		);
		remove_filter( 'upload_dir', $dir_filter );

		if ( isset( $result['error'] ) ) {
			return new WP_Error( 'formline_upload_failed', $result['error'] );
		}
		return array(
			'path' => ltrim( str_replace( wp_normalize_path( wp_upload_dir()['basedir'] ), '', wp_normalize_path( $result['file'] ) ), '/' ),
			'name' => $original,
			'size' => (int) $file['size'],
			'type' => $result['type'],
		);
	}

	/**
	 * Blocks direct web access to the uploads folder.
	 *
	 * @param string $dir Folder.
	 * @return void
	 */
	public static function protect( $dir ) {
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	/**
	 * Absolute path of a stored file, only if it is inside our folder.
	 *
	 * @param array<string, mixed> $file Stored file info.
	 * @return string|null
	 */
	public static function absolute_path( $file ) {
		if ( ! is_array( $file ) || empty( $file['path'] ) ) {
			return null;
		}
		$base = wp_normalize_path( wp_upload_dir()['basedir'] . '/' . self::DIR . '/' );
		$path = wp_normalize_path( wp_upload_dir()['basedir'] . '/' . $file['path'] );
		$real = realpath( $path );
		if ( false === $real || 0 !== strpos( wp_normalize_path( $real ), $base ) ) {
			return null;
		}
		return $real;
	}

	/**
	 * Deletes the files of entries that are about to be deleted.
	 *
	 * @param int[] $ids Entry IDs.
	 * @return void
	 */
	public static function delete_files( $ids ) {
		$repo = new Repository();
		foreach ( $ids as $id ) {
			$entry = $repo->find( (int) $id );
			if ( ! $entry ) {
				continue;
			}
			foreach ( $entry['values'] as $value ) {
				foreach ( is_array( $value ) ? $value : array() as $file ) {
					$path = self::absolute_path( $file );
					if ( $path ) {
						wp_delete_file( $path );
					}
				}
			}
		}
	}

	/**
	 * `GET /formline/v1/files/{entry_id}/{field_id}?index=0`: authenticated download.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			SubmitController::NAMESPACE_V1,
			'/files/(?P<entry_id>\d+)/(?P<field_id>[a-z0-9_]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'download' ),
				'permission_callback' => static function () {
					return current_user_can( Installer::CAPABILITY );
				},
				'args'                => array(
					'index' => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
				),
			)
		);
	}

	/**
	 * Streams a stored file as an attachment.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_Error|void
	 */
	public static function download( WP_REST_Request $request ) {
		$entry = ( new Repository() )->find( (int) $request['entry_id'] );
		$list  = $entry && isset( $entry['values'][ $request['field_id'] ] ) ? $entry['values'][ $request['field_id'] ] : array();
		$file  = is_array( $list ) && isset( $list[ (int) $request['index'] ] ) ? $list[ (int) $request['index'] ] : null;
		$path  = self::absolute_path( $file );
		if ( ! $path || ! is_readable( $path ) ) {
			return new WP_Error( 'formline_file_not_found', __( 'File not found.', 'formline' ), array( 'status' => 404 ) );
		}

		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Content-Type: application/octet-stream' );
			header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', sanitize_file_name( $file['name'] ) ) . '"' );
			header( 'Content-Length: ' . filesize( $path ) );
			header( 'X-Content-Type-Options: nosniff' );
		}
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile

		/** This filter is documented in includes/Rest/EntriesController.php */
		if ( apply_filters( 'formline_export_exit', true ) ) {
			exit;
		}
	}
}
