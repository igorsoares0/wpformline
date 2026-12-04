<?php
/**
 * Sanitizes and validates submitted values against the server-side schema.
 *
 * @package Formline
 */

namespace Formline\Submission;

use Formline\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Only fields that exist in the schema are read; anything else in the request is ignored.
 */
final class Validator {

	/**
	 * Validates input.
	 *
	 * @param array<int, array<string, mixed>> $fields Fields to validate (already filtered for visibility).
	 * @param array<string, mixed>             $input  Raw values keyed by field id.
	 * @return array{values: array<string, mixed>, errors: array<string, string>}
	 */
	public static function validate( array $fields, array $input ) {
		$registry = Plugin::instance()->fields();
		$values   = array();
		$errors   = array();

		foreach ( $fields as $field ) {
			$type = $registry->get( isset( $field['type'] ) ? $field['type'] : '' );
			if ( ! $type || ! $type->has_value() ) {
				continue;
			}

			$id    = $field['id'];
			$raw   = isset( $input[ $id ] ) ? $input[ $id ] : '';
			$value = $type->sanitize_value( $raw, $field );

			if ( $type->is_empty( $value ) ) {
				if ( ! empty( $field['required'] ) ) {
					$errors[ $id ] = __( 'This field is required.', 'formline' );
				}
				continue;
			}

			$error = $type->validate_value( $value, $field );
			if ( null !== $error ) {
				$errors[ $id ] = $error;
				continue;
			}

			$values[ $id ] = $value;
		}

		return array(
			'values' => $values,
			'errors' => $errors,
		);
	}
}
