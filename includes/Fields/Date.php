<?php
/**
 * Date field.
 *
 * @package Formline
 */

namespace Formline\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * `date`: `Y-m-d` with optional min/max.
 */
class Date extends AbstractField {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'date';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Date', 'formline' );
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
		return '31';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'A date picker. You can set the earliest and latest day.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 */
	public function sanitize_definition( array $raw ) {
		return array(
			'min' => isset( $raw['min'] ) && self::is_date( $raw['min'] ) ? $raw['min'] : null,
			'max' => isset( $raw['max'] ) && self::is_date( $raw['max'] ) ? $raw['max'] : null,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Sanitized field definition.
	 */
	public function definition_errors( array $field ) {
		if ( isset( $field['min'], $field['max'] ) && $field['min'] > $field['max'] ) {
			return array( __( 'min cannot be later than max.', 'formline' ) );
		}
		return array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $value Sanitized value.
	 * @param array<string, mixed> $field Field definition.
	 */
	public function validate_value( $value, array $field ) {
		if ( ! self::is_date( $value ) ) {
			return __( 'Please enter a valid date.', 'formline' );
		}
		// Y-m-d strings compare chronologically.
		if ( isset( $field['min'] ) && $value < $field['min'] ) {
			/* translators: %s: earliest allowed date. */
			return sprintf( __( 'Please enter a date on or after %s.', 'formline' ), $field['min'] );
		}
		if ( isset( $field['max'] ) && $value > $field['max'] ) {
			/* translators: %s: latest allowed date. */
			return sprintf( __( 'Please enter a date on or before %s.', 'formline' ), $field['max'] );
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_control( array $field, array $ctx ) {
		$attrs          = $this->base_attributes( $field, $ctx );
		$attrs['type']  = 'date';
		$attrs['value'] = isset( $ctx['value'] ) && self::is_date( $ctx['value'] ) ? $ctx['value'] : '';
		unset( $attrs['placeholder'] );
		foreach ( array( 'min', 'max' ) as $key ) {
			if ( isset( $field[ $key ] ) ) {
				$attrs[ $key ] = $field[ $key ];
			}
		}
		return '<input' . self::attributes( $attrs ) . '>';
	}

	/**
	 * Whether a value is a real calendar date in `Y-m-d` format.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}
}
