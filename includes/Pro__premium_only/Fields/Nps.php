<?php
/**
 * Net Promoter Score (0–10).
 *
 * @package Formline
 */

namespace Formline\Pro\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * `nps`: 0 to 10 with labels for both ends.
 */
class Nps extends Rating {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'nps';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'NPS', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function glyph() {
		return '0–10';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'How likely are you to recommend us, from 0 to 10.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 */
	public function sanitize_definition( array $raw ) {
		return array(
			'lowLabel'  => isset( $raw['lowLabel'] ) && is_scalar( $raw['lowLabel'] ) ? sanitize_text_field( (string) $raw['lowLabel'] ) : __( 'Not likely', 'formline' ),
			'highLabel' => isset( $raw['highLabel'] ) && is_scalar( $raw['highLabel'] ) ? sanitize_text_field( (string) $raw['highLabel'] ) : __( 'Very likely', 'formline' ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $value Sanitized value.
	 * @param array<string, mixed> $field Field definition.
	 */
	public function validate_value( $value, array $field ) {
		if ( ! ctype_digit( (string) $value ) || (int) $value > 10 ) {
			return __( 'Please choose a number from 0 to 10.', 'formline' );
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $value Value.
	 * @param array<string, mixed> $field Field.
	 */
	public function format_value( $value, array $field ) {
		return (string) $value;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_control( array $field, array $ctx ) {
		\Formline\Pro\Assets::need();
		$base  = $this->base_attributes( $field, $ctx );
		$html  = sprintf( '<fieldset class="formline-nps" id="%s" aria-describedby="%s">', esc_attr( $base['id'] ), esc_attr( $base['aria-describedby'] ) );
		$html .= sprintf( '<legend class="formline-label">%s%s</legend><span class="formline-nps__options">', esc_html( $field['label'] ), self::required_marker( $field ) );
		for ( $i = 0; $i <= 10; $i++ ) {
			$html .= sprintf(
				'<label class="formline-nps__option"><input type="radio" class="formline-nps__input" name="%1$s" value="%2$d"%3$s%4$s><span>%2$d</span></label>',
				esc_attr( self::input_name( $field ) ),
				$i,
				! empty( $field['required'] ) ? ' required' : '',
				isset( $ctx['value'] ) && '' !== (string) $ctx['value'] && (string) $i === (string) $ctx['value'] ? ' checked' : ''
			);
		}
		$html .= sprintf( '</span><span class="formline-nps__labels"><span>%s</span><span>%s</span></span>', esc_html( $field['lowLabel'] ), esc_html( $field['highLabel'] ) );
		return $html . '</fieldset>';
	}
}
