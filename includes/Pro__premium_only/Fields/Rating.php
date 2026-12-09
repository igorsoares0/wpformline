<?php
/**
 * Rating: stars or emoji.
 *
 * @package Formline
 */

namespace Formline\Pro\Fields;

use Formline\Fields\AbstractField;
use Formline\Pro\Assets;

defined( 'ABSPATH' ) || exit;

/**
 * `rating`: a number from 1 to `max` (3–10), drawn as stars or emoji. Built on radio inputs,
 * so it works with the keyboard and without JS.
 */
class Rating extends AbstractField {

	const EMOJI = array( '😞', '🙁', '😐', '🙂', '😍' );

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'rating';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Rating', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'more';
	}

	/**
	 * {@inheritDoc}
	 */
	public function glyph() {
		return '★';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Stars or emoji, from 1 to 5.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 */
	public function sanitize_definition( array $raw ) {
		$style = isset( $raw['ratingStyle'] ) && 'emoji' === $raw['ratingStyle'] ? 'emoji' : 'stars';
		$max   = isset( $raw['max'] ) && is_numeric( $raw['max'] ) ? max( 3, min( 10, (int) $raw['max'] ) ) : 5;
		return array(
			'ratingStyle' => $style,
			// Emoji has five faces.
			'max'         => 'emoji' === $style ? 5 : $max,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $value Sanitized value.
	 * @param array<string, mixed> $field Field definition.
	 */
	public function validate_value( $value, array $field ) {
		if ( ! ctype_digit( (string) $value ) || (int) $value < 1 || (int) $value > $field['max'] ) {
			return __( 'Please choose a rating.', 'formline' );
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
		return '' === (string) $value ? '' : $value . '/' . $field['max'];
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
		Assets::need();
		$base  = $this->base_attributes( $field, $ctx );
		$html  = sprintf( '<fieldset class="formline-rating formline-rating--%s" id="%s" aria-describedby="%s">', esc_attr( $field['ratingStyle'] ), esc_attr( $base['id'] ), esc_attr( $base['aria-describedby'] ) );
		$html .= sprintf( '<legend class="formline-label">%s%s</legend><span class="formline-rating__options">', esc_html( $field['label'] ), self::required_marker( $field ) );
		// Stars are laid out right-to-left in the HTML (highest first) and flipped back with CSS, so
		// "this star and the ones before it" can light up with the sibling selector.
		$values = range( 1, $field['max'] );
		if ( 'stars' === $field['ratingStyle'] ) {
			$values = array_reverse( $values );
		}
		foreach ( $values as $i ) {
			$symbol = 'emoji' === $field['ratingStyle'] ? self::EMOJI[ $i - 1 ] : '★';
			$html  .= sprintf(
				'<label class="formline-rating__option"><input type="radio" class="formline-rating__input" name="%1$s" value="%2$d"%3$s%4$s><span class="formline-rating__symbol" aria-hidden="true">%5$s</span><span class="screen-reader-text">%6$s</span></label>',
				esc_attr( self::input_name( $field ) ),
				$i,
				! empty( $field['required'] ) ? ' required' : '',
				isset( $ctx['value'] ) && (string) $i === (string) $ctx['value'] ? ' checked' : '',
				esc_html( $symbol ),
				/* translators: 1: rating, 2: maximum. */
				esc_html( sprintf( __( '%1$d of %2$d', 'formline' ), $i, $field['max'] ) )
			);
		}
		return $html . '</span></fieldset>';
	}
}
