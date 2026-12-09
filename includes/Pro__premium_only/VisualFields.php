<?php
/**
 * Visual fields: option cards, toggles, rating, NPS and icons inside inputs.
 *
 * @package Formline
 */

namespace Formline\Pro;

use Formline\Pro\Fields\Checkbox;
use Formline\Pro\Fields\Nps;
use Formline\Pro\Fields\Radio;
use Formline\Pro\Fields\Rating;

defined( 'ABSPATH' ) || exit;

/**
 * Visual fields module.
 */
final class VisualFields {

	const ICON_TYPES = array( 'text', 'email', 'phone', 'number', 'date' );

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action(
			'formline_register_field_types',
			static function ( $registry ) {
				// Same types, richer display: existing forms keep working unchanged.
				$registry->register( new Radio() );
				$registry->register( new Checkbox() );
				$registry->register( new Rating() );
				$registry->register( new Nps() );
			}
		);
		add_filter( 'formline_sanitize_field', array( __CLASS__, 'sanitize_icon' ), 10, 2 );
		add_filter( 'formline_render_field', array( __CLASS__, 'render_icon' ), 10, 2 );
	}

	/**
	 * Keeps `icon` on text-like fields.
	 *
	 * @param array<string, mixed> $field Sanitized field.
	 * @param array<string, mixed> $raw   Raw field.
	 * @return array<string, mixed>
	 */
	public static function sanitize_icon( $field, $raw ) {
		if ( in_array( $field['type'], self::ICON_TYPES, true ) && ! empty( $raw['icon'] ) && isset( Icons::paths()[ $raw['icon'] ] ) ) {
			$field['icon'] = $raw['icon'];
		}
		return $field;
	}

	/**
	 * Puts the icon inside the input.
	 *
	 * @param string               $html  Field HTML.
	 * @param array<string, mixed> $field Field.
	 * @return string
	 */
	public static function render_icon( $html, $field ) {
		if ( empty( $field['icon'] ) || ! in_array( $field['type'], self::ICON_TYPES, true ) ) {
			return $html;
		}
		Assets::need();
		$svg  = Icons::svg( $field['icon'], 'formline-input-icon__svg' );
		$html = (string) preg_replace( '/(<input\b[^>]*class="formline-input"[^>]*>)/', '<span class="formline-input-icon">' . str_replace( '$', '\$', $svg ) . '$1</span>', $html, 1 );
		return $html;
	}
}
