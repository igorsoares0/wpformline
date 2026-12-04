<?php
/**
 * Checkbox group field.
 *
 * @package Formline
 */

namespace Formline\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * `checkbox`: zero or more choices. A single option works as a consent checkbox.
 */
class Checkbox extends AbstractChoiceField {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'checkbox';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Checkboxes', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'choice';
	}

	/**
	 * {@inheritDoc}
	 */
	public function glyph() {
		return '□';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Any number of answers. A single option works as a consent box.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $raw   Raw value.
	 * @param array<string, mixed> $field Field definition.
	 */
	public function sanitize_value( $raw, array $field ) {
		$values = array();
		foreach ( (array) $raw as $item ) {
			if ( is_scalar( $item ) && '' !== (string) $item ) {
				$values[] = sanitize_text_field( (string) $item );
			}
		}
		return array_values( array_unique( $values ) );
	}

	/**
	 * The fieldset legend replaces the label.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 * @return string
	 */
	protected function render_label( array $field, array $ctx ) {
		return '';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_control( array $field, array $ctx ) {
		return $this->render_group( $field, $ctx, 'checkbox', self::input_name( $field ) . '[]', self::selected_values( $ctx ) );
	}
}
