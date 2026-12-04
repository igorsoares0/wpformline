<?php
/**
 * Phone field.
 *
 * @package Formline
 */

namespace Formline\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * `phone`: digits plus spaces and `+()-`.
 */
class Phone extends Text {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'phone';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Phone', 'formline' );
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
		return '+()';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Phone numbers with digits, spaces and + ( ) -.', 'formline' );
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
	 * @param mixed                $value Sanitized value.
	 * @param array<string, mixed> $field Field definition.
	 */
	public function validate_value( $value, array $field ) {
		$value = (string) $value;
		if ( ! preg_match( '/^[0-9 +()\-]+$/', $value ) || preg_match_all( '/[0-9]/', $value ) < 3 ) {
			return __( 'Please enter a valid phone number.', 'formline' );
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function input_type() {
		return 'tel';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 */
	protected function extra_attributes( array $field ) {
		return array( 'autocomplete' => 'tel' );
	}
}
