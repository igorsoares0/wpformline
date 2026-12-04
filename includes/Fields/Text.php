<?php
/**
 * Single-line text field.
 *
 * @package Formline
 */

namespace Formline\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * `text`: minLength, maxLength and an optional regex pattern.
 */
class Text extends AbstractField {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'text';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Text', 'formline' );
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
		return 'Aa';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'A single line of text, like a name or a company.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 */
	public function sanitize_definition( array $raw ) {
		return array(
			'minLength' => self::int_or_null( $raw, 'minLength' ),
			'maxLength' => self::int_or_null( $raw, 'maxLength' ),
			'pattern'   => isset( $raw['pattern'] ) && is_string( $raw['pattern'] ) ? $raw['pattern'] : '',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Sanitized field definition.
	 */
	public function definition_errors( array $field ) {
		$errors = array();
		if ( isset( $field['minLength'], $field['maxLength'] ) && $field['minLength'] > $field['maxLength'] ) {
			$errors[] = __( 'minLength cannot be greater than maxLength.', 'formline' );
		}
		if ( ! empty( $field['pattern'] ) && false === self::match_pattern( $field['pattern'], '' ) ) {
			$errors[] = __( 'pattern is not a valid regular expression.', 'formline' );
		}
		return $errors;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $raw   Raw value.
	 * @param array<string, mixed> $field Field definition.
	 */
	public function sanitize_value( $raw, array $field ) {
		return is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $value Sanitized value.
	 * @param array<string, mixed> $field Field definition.
	 */
	public function validate_value( $value, array $field ) {
		$length = mb_strlen( (string) $value );

		if ( isset( $field['minLength'] ) && $length < $field['minLength'] ) {
			/* translators: %d: minimum number of characters. */
			return sprintf( __( 'Please enter at least %d characters.', 'formline' ), $field['minLength'] );
		}
		if ( isset( $field['maxLength'] ) && $field['maxLength'] > 0 && $length > $field['maxLength'] ) {
			/* translators: %d: maximum number of characters. */
			return sprintf( __( 'Please enter at most %d characters.', 'formline' ), $field['maxLength'] );
		}
		if ( ! empty( $field['pattern'] ) && 1 !== self::match_pattern( $field['pattern'], (string) $value ) ) {
			return __( 'Please match the requested format.', 'formline' );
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
		$attrs = $this->base_attributes( $field, $ctx );

		$attrs['type']  = $this->input_type();
		$attrs['value'] = isset( $ctx['value'] ) && is_scalar( $ctx['value'] ) ? (string) $ctx['value'] : '';
		if ( isset( $field['minLength'] ) ) {
			$attrs['minlength'] = (string) $field['minLength'];
		}
		if ( ! empty( $field['maxLength'] ) ) {
			$attrs['maxlength'] = (string) $field['maxLength'];
		}
		if ( ! empty( $field['pattern'] ) ) {
			$attrs['pattern'] = $field['pattern'];
		}
		$attrs = array_merge( $attrs, $this->extra_attributes( $field ) );

		return '<input' . self::attributes( $attrs ) . '>';
	}

	/**
	 * The `type` attribute of the input.
	 *
	 * @return string
	 */
	protected function input_type() {
		return 'text';
	}

	/**
	 * Additional attributes for subclasses (autocomplete, inputmode…).
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @return array<string, string>
	 */
	protected function extra_attributes( array $field ) {
		unset( $field );
		return array();
	}

	/**
	 * Matches a value against an HTML-style pattern (implicitly anchored, like the browser does).
	 *
	 * @param string $pattern Pattern without delimiters.
	 * @param string $value   Value.
	 * @return int|false 1 on match, 0 on no match, false when the pattern is invalid.
	 */
	protected static function match_pattern( $pattern, $value ) {
		$regex = '~^(?:' . str_replace( '~', '\~', $pattern ) . ')$~u';
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an invalid user pattern must not emit warnings.
		return @preg_match( $regex, $value );
	}
}
