<?php
/**
 * Dropdown field.
 *
 * @package Formline
 */

namespace Formline\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * `select`: single choice from a dropdown.
 */
class Select extends AbstractChoiceField {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'select';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Dropdown', 'formline' );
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
		return '▾';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'One answer from a compact dropdown list.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_control( array $field, array $ctx ) {
		$attrs = $this->base_attributes( $field, $ctx );
		unset( $attrs['placeholder'] );
		$selected = self::selected_values( $ctx );

		$placeholder = self::placeholder( $field, $ctx );
		$placeholder = '' !== $placeholder ? $placeholder : __( 'Select…', 'formline' );
		$html        = '<select' . self::attributes( $attrs ) . '>';
		$html       .= sprintf( '<option value="">%s</option>', esc_html( $placeholder ) );
		foreach ( $field['options'] as $option ) {
			$html .= sprintf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $option['value'] ),
				selected( in_array( (string) $option['value'], $selected, true ), true, false ),
				esc_html( $option['label'] )
			);
		}
		return $html . '</select>';
	}
}
