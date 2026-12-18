<?php
/**
 * File upload field.
 *
 * @package Formline
 */

namespace Formline\Pro\Fields;

use Formline\Fields\AbstractField;
use Formline\Pro\Assets;
use Formline\Pro\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * `file`: allowed extensions, size limit and number of files. The real MIME type is checked on the
 * server; executables and PHP files are always refused.
 */
class File extends AbstractField {

	const DEFAULT_TYPES = array( 'pdf', 'jpg', 'jpeg', 'png', 'docx' );
	const BLOCKED       = array( 'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'phar', 'phps', 'pht', 'exe', 'sh', 'bat', 'cmd', 'com', 'js', 'html', 'htm', 'svg', 'shtml', 'cgi', 'pl', 'py', 'jsp', 'asp', 'aspx', 'htaccess' );

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'file';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'File upload', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'more';
	}

	/**
	 * {@inheritDoc}
	 */
	public function glyph() {
		return '↥';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Let people attach files, with type and size limits.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 */
	public function sanitize_definition( array $raw ) {
		$types = array();
		$list  = isset( $raw['allowedTypes'] ) ? $raw['allowedTypes'] : self::DEFAULT_TYPES;
		if ( is_string( $list ) ) {
			$list = preg_split( '/[\s,]+/', $list );
		}
		foreach ( (array) $list as $ext ) {
			$ext = strtolower( ltrim( sanitize_key( (string) $ext ), '.' ) );
			if ( '' !== $ext && ! in_array( $ext, self::BLOCKED, true ) && self::mime_for( $ext ) ) {
				$types[] = $ext;
			}
		}
		$max_mb = (int) floor( wp_max_upload_size() / MB_IN_BYTES );
		return array(
			'allowedTypes' => array_values( array_unique( $types ) ),
			'maxSizeMb'    => isset( $raw['maxSizeMb'] ) && is_numeric( $raw['maxSizeMb'] ) ? max( 1, min( max( 1, $max_mb ), (int) $raw['maxSizeMb'] ) ) : min( 5, max( 1, $max_mb ) ),
			'maxFiles'     => isset( $raw['maxFiles'] ) && is_numeric( $raw['maxFiles'] ) ? max( 1, min( 10, (int) $raw['maxFiles'] ) ) : 1,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Sanitized field definition.
	 */
	public function definition_errors( array $field ) {
		return $field['allowedTypes'] ? array() : array( __( 'Allow at least one file type.', 'formline' ) );
	}

	/**
	 * Pending uploads for this field: `[ { name, type, tmp_name, error, size } ]`.
	 *
	 * @param mixed                $raw   Normalized $_FILES entries (see Uploads::collect()).
	 * @param array<string, mixed> $field Field definition.
	 * @return array<int, array<string, mixed>>
	 */
	public function sanitize_value( $raw, array $field ) {
		$files = array();
		foreach ( is_array( $raw ) ? $raw : array() as $file ) {
			if ( is_array( $file ) && isset( $file['tmp_name'], $file['error'] ) && UPLOAD_ERR_NO_FILE !== (int) $file['error'] ) {
				$files[] = array(
					'name'     => sanitize_file_name( (string) $file['name'] ),
					'type'     => isset( $file['type'] ) ? (string) $file['type'] : '',
					'tmp_name' => (string) $file['tmp_name'],
					'error'    => (int) $file['error'],
					'size'     => (int) $file['size'],
				);
			}
		}
		return $files;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $value Pending uploads.
	 * @param array<string, mixed> $field Field definition.
	 */
	public function validate_value( $value, array $field ) {
		if ( count( $value ) > $field['maxFiles'] ) {
			/* translators: %d: maximum number of files. */
			return sprintf( _n( 'You can attach %d file.', 'You can attach up to %d files.', $field['maxFiles'], 'formline' ), $field['maxFiles'] );
		}
		foreach ( $value as $file ) {
			if ( UPLOAD_ERR_OK !== $file['error'] || ! Uploads::is_upload( $file['tmp_name'] ) ) {
				return __( 'The upload didn’t finish. Please try again.', 'formline' );
			}
			if ( $file['size'] > $field['maxSizeMb'] * MB_IN_BYTES ) {
				/* translators: %d: size limit in MB. */
				return sprintf( __( 'Files can be up to %d MB.', 'formline' ), $field['maxSizeMb'] );
			}
			$ext = strtolower( (string) pathinfo( $file['name'], PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, $field['allowedTypes'], true ) || in_array( $ext, self::BLOCKED, true ) ) {
				/* translators: %s: allowed extensions. */
				return sprintf( __( 'Allowed file types: %s.', 'formline' ), implode( ', ', $field['allowedTypes'] ) );
			}
			// Check the real content type, not just the name.
			$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], self::mimes( $field['allowedTypes'] ) );
			if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
				return __( 'This file’s content doesn’t match its type.', 'formline' );
			}
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed $value Value.
	 */
	public function is_empty( $value ) {
		return ! is_array( $value ) || ! $value;
	}

	/**
	 * Stored files are shown by their original names.
	 *
	 * @param mixed                $value Stored value.
	 * @param array<string, mixed> $field Field definition.
	 * @return string
	 */
	public function format_value( $value, array $field ) {
		$names = array();
		foreach ( is_array( $value ) ? $value : array() as $file ) {
			if ( is_array( $file ) && isset( $file['name'] ) ) {
				$names[] = $file['name'];
			}
		}
		return implode( ', ', $names );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_control( array $field, array $ctx ) {
		Assets::need();
		$attrs = $this->base_attributes( $field, $ctx );
		unset( $attrs['placeholder'] );
		$attrs['type']           = 'file';
		$attrs['name']           = self::input_name( $field ) . '[]';
		$attrs['accept']         = implode( ',', array_map( static fn( $e ) => '.' . $e, $field['allowedTypes'] ) );
		$attrs['multiple']       = $field['maxFiles'] > 1;
		$attrs['data-max-size']  = (string) ( $field['maxSizeMb'] * MB_IN_BYTES );
		$attrs['data-max-files'] = (string) $field['maxFiles'];
		$attrs['class']          = 'formline-input formline-file';

		$hint = sprintf(
			/* translators: 1: allowed types, 2: size limit in MB. */
			__( '%1$s · up to %2$d MB', 'formline' ),
			strtoupper( implode( ', ', $field['allowedTypes'] ) ),
			$field['maxSizeMb']
		);
		return '<input' . self::attributes( $attrs ) . '><p class="formline-file__hint">' . esc_html( $hint ) . '</p>';
	}

	/**
	 * MIME types for a list of extensions, from WordPress' allowed list.
	 *
	 * @param string[] $exts Extensions.
	 * @return array<string, string> `ext|ext2` => mime.
	 */
	public static function mimes( array $exts ) {
		$out = array();
		foreach ( $exts as $ext ) {
			$mime = self::mime_for( $ext );
			if ( $mime ) {
				$out[ $ext ] = $mime;
			}
		}
		return $out;
	}

	/**
	 * MIME type WordPress allows for an extension, or null.
	 *
	 * @param string $ext Extension.
	 * @return string|null
	 */
	public static function mime_for( $ext ) {
		foreach ( get_allowed_mime_types() as $exts => $mime ) {
			if ( in_array( $ext, explode( '|', $exts ), true ) ) {
				return $mime;
			}
		}
		return null;
	}
}
