<?php
/**
 * Email field.
 *
 * @package Formline
 */

namespace Formline\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * `email`: validated with is_email().
 */
class Email extends Text {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'email';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Email', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'basic';
	}

	/**
	 * {@inheritDoc}
	 */
	public function glyph() {
		return '@';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Checks the address is valid, on the visitor\'s side and on your server.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 */
	public function sanitize_definition( array $raw ) {
		unset( $raw );
		return array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $raw   Raw value.
	 * @param array<string, mixed> $field Field definition.
	 */
	public function sanitize_value( $raw, array $field ) {
		return is_scalar( $raw ) ? trim( sanitize_text_field( (string) $raw ) ) : '';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $value Sanitized value.
	 * @param array<string, mixed> $field Field definition.
	 */
	public function validate_value( $value, array $field ) {
		if ( ! is_email( (string) $value ) ) {
			return __( 'Please enter a valid email address.', 'formline' );
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function input_type() {
		return 'email';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 */
	protected function extra_attributes( array $field ) {
		return array( 'autocomplete' => 'email' );
	}
}
