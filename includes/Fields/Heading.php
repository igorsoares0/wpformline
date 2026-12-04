<?php
/**
 * Heading block.
 *
 * @package Formline
 */

namespace Formline\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * `heading`: title, optional subtitle and optional logo/image above them.
 */
class Heading extends AbstractField {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'heading';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Heading', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'layout';
	}

	/**
	 * {@inheritDoc}
	 */
	public function glyph() {
		return 'H';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'A title and a short introduction, with an optional logo.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function has_value() {
		return false;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 */
	public function sanitize_definition( array $raw ) {
		return array(
			'title'    => isset( $raw['title'] ) && is_scalar( $raw['title'] ) ? sanitize_text_field( (string) $raw['title'] ) : '',
			'subtitle' => isset( $raw['subtitle'] ) && is_scalar( $raw['subtitle'] ) ? sanitize_textarea_field( (string) $raw['subtitle'] ) : '',
			'level'    => isset( $raw['level'] ) && in_array( $raw['level'], array( 'h2', 'h3' ), true ) ? $raw['level'] : 'h2',
			'align'    => isset( $raw['align'] ) && 'center' === $raw['align'] ? 'center' : 'left',
			'image'    => Image::sanitize_image( isset( $raw['image'] ) ? $raw['image'] : null ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Sanitized field definition.
	 */
	public function definition_errors( array $field ) {
		if ( '' === $field['title'] && '' === $field['subtitle'] && empty( $field['image'] ) ) {
			return array( __( 'A heading needs a title, a subtitle or an image.', 'formline' ) );
		}
		return array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_control( array $field, array $ctx ) {
		$level = isset( $field['level'] ) && 'h3' === $field['level'] ? 'h3' : 'h2';
		$html  = sprintf( '<div class="formline-heading formline-align-%s">', esc_attr( isset( $field['align'] ) ? $field['align'] : 'left' ) );
		$html .= Image::render_image( isset( $field['image'] ) ? $field['image'] : null, 'medium', 'formline-heading__image' );
		if ( ! empty( $field['title'] ) ) {
			$html .= sprintf( '<%1$s class="formline-heading__title">%2$s</%1$s>', $level, esc_html( $field['title'] ) );
		}
		if ( ! empty( $field['subtitle'] ) ) {
			$html .= '<p class="formline-heading__subtitle">' . nl2br( esc_html( $field['subtitle'] ) ) . '</p>';
		}
		return $html . '</div>';
	}
}
