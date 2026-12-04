<?php
/**
 * Multi-line text field.
 *
 * @package Formline
 */

namespace Formline\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * `textarea`: same rules as `text`, keeps line breaks.
 */
class Textarea extends Text {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'textarea';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Paragraph', 'formline' );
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
		return '¶';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Longer answers over several lines.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 */
	public function sanitize_definition( array $raw ) {
		$def         = parent::sanitize_definition( $raw );
		$def['rows'] = self::int_or_null( $raw, 'rows' );
		unset( $def['pattern'] );
		return $def;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $raw   Raw value.
	 * @param array<string, mixed> $field Field definition.
	 */
	public function sanitize_value( $raw, array $field ) {
		return is_scalar( $raw ) ? sanitize_textarea_field( (string) $raw ) : '';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_control( array $field, array $ctx ) {
		$attrs         = $this->base_attributes( $field, $ctx );
		$attrs['rows'] = ! empty( $field['rows'] ) ? (string) $field['rows'] : '5';
		if ( isset( $field['minLength'] ) ) {
			$attrs['minlength'] = (string) $field['minLength'];
		}
		if ( ! empty( $field['maxLength'] ) ) {
			$attrs['maxlength'] = (string) $field['maxLength'];
		}
		$value = isset( $ctx['value'] ) && is_scalar( $ctx['value'] ) ? (string) $ctx['value'] : '';

		return '<textarea' . self::attributes( $attrs ) . '>' . esc_textarea( $value ) . '</textarea>';
	}
}
