<?php
/**
 * Calculation field: shows a live total and stores the value recomputed on the server.
 *
 * @package Formline
 */

namespace Formline\Pro\Fields;

use Formline\Fields\AbstractField;
use Formline\Pro\Assets;
use Formline\Pro\Calculations;
use Formline\Schema\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * `calculation`: { formula, format: number|currency, currency, decimals, display: visible|hidden }.
 * Whatever the browser sends is ignored; Calculations::compute() fills the value before saving.
 */
class Calculation extends AbstractField {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'calculation';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Calculation', 'formline' );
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
		return '∑';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Totals and quotes computed from other answers.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 */
	public function sanitize_definition( array $raw ) {
		$currency = isset( $raw['currency'] ) && preg_match( '/^[A-Za-z]{3}$/', (string) $raw['currency'] ) ? strtoupper( $raw['currency'] ) : 'USD';
		return array(
			'formula'  => isset( $raw['formula'] ) && is_string( $raw['formula'] ) ? substr( wp_strip_all_tags( $raw['formula'] ), 0, 500 ) : '',
			'format'   => isset( $raw['format'] ) && 'currency' === $raw['format'] ? 'currency' : 'number',
			'currency' => $currency,
			'decimals' => isset( $raw['decimals'] ) && is_numeric( $raw['decimals'] ) ? max( 0, min( 4, (int) $raw['decimals'] ) ) : 2,
			'display'  => isset( $raw['display'] ) && 'hidden' === $raw['display'] ? 'hidden' : 'visible',
		);
	}

	/**
	 * The browser's value is never used.
	 *
	 * @param mixed                $raw   Raw value.
	 * @param array<string, mixed> $field Field.
	 * @return string
	 */
	public function sanitize_value( $raw, array $field ) {
		return '';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $value Stored value.
	 * @param array<string, mixed> $field Field.
	 */
	public function format_value( $value, array $field ) {
		if ( '' === (string) $value ) {
			return '';
		}
		return Calculations::format( (float) $value, $field );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	public function render( array $field, array $ctx ) {
		$html = parent::render( $field, $ctx );
		if ( 'hidden' === $field['display'] ) {
			$html = (string) preg_replace( '/^<div /', '<div hidden data-formline-calc-hidden ', $html, 1 );
		}
		return $html;
	}

	/**
	 * Labels point at the output element.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 * @return string
	 */
	protected function render_label( array $field, array $ctx ) {
		if ( '' === (string) $field['label'] ) {
			return '';
		}
		return sprintf( '<span class="formline-label" id="%s">%s</span>', esc_attr( self::html_id( $field, $ctx, 'label' ) ), esc_html( $field['label'] ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_control( array $field, array $ctx ) {
		Assets::need();
		$schema = isset( $ctx['schema'] ) && $ctx['schema'] instanceof Schema ? $ctx['schema'] : null;
		$config = array(
			'formula'  => $field['formula'],
			'format'   => $field['format'],
			'currency' => $field['currency'],
			'decimals' => $field['decimals'],
			'symbol'   => Calculations::symbol( $field['currency'] ),
			'locale'   => str_replace( '_', '-', get_locale() ),
			'refs'     => $schema ? Calculations::reference_map( $field['formula'], $schema ) : (object) array(),
		);
		return sprintf(
			'<output class="formline-calc" id="%s" aria-labelledby="%s" aria-live="polite" data-formline-calc="%s">%s</output>',
			esc_attr( self::html_id( $field, $ctx ) ),
			esc_attr( self::html_id( $field, $ctx, 'label' ) ),
			esc_attr( (string) wp_json_encode( $config ) ),
			esc_html( Calculations::format( 0, $field ) )
		);
	}
}
