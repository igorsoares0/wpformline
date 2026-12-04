<?php
/**
 * Number field.
 *
 * @package Formline
 */

namespace Formline\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * `number`: min, max and step.
 */
class Number extends AbstractField {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'number';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Number', 'formline' );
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
		return '12';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Numbers only, with an optional minimum, maximum and step.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 */
	public function sanitize_definition( array $raw ) {
		$step = self::number_or_null( $raw, 'step' );
		return array(
			'min'  => self::number_or_null( $raw, 'min' ),
			'max'  => self::number_or_null( $raw, 'max' ),
			'step' => null !== $step && $step > 0 ? $step : null,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Sanitized field definition.
	 */
	public function definition_errors( array $field ) {
		if ( isset( $field['min'], $field['max'] ) && $field['min'] > $field['max'] ) {
			return array( __( 'min cannot be greater than max.', 'formline' ) );
		}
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
		if ( ! is_numeric( $value ) ) {
			return __( 'Please enter a number.', 'formline' );
		}
		$number = $value + 0;

		if ( isset( $field['min'] ) && $number < $field['min'] ) {
			/* translators: %s: minimum value. */
			return sprintf( __( 'Please enter a value greater than or equal to %s.', 'formline' ), $field['min'] );
		}
		if ( isset( $field['max'] ) && $number > $field['max'] ) {
			/* translators: %s: maximum value. */
			return sprintf( __( 'Please enter a value less than or equal to %s.', 'formline' ), $field['max'] );
		}
		if ( ! empty( $field['step'] ) ) {
			$base  = isset( $field['min'] ) ? $field['min'] : 0;
			$steps = ( $number - $base ) / $field['step'];
			if ( abs( $steps - round( $steps ) ) > 1e-9 ) {
				/* translators: %s: step value. */
				return sprintf( __( 'Please enter a value in increments of %s.', 'formline' ), $field['step'] );
			}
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
		$attrs              = $this->base_attributes( $field, $ctx );
		$attrs['type']      = 'number';
		$attrs['inputmode'] = 'decimal';
		$attrs['value']     = isset( $ctx['value'] ) && is_scalar( $ctx['value'] ) ? (string) $ctx['value'] : '';
		foreach ( array( 'min', 'max', 'step' ) as $key ) {
			if ( isset( $field[ $key ] ) ) {
				$attrs[ $key ] = (string) $field[ $key ];
			}
		}
		return '<input' . self::attributes( $attrs ) . '>';
	}
}
