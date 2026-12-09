<?php
/**
 * Visual display for radio and checkbox groups: cards with an icon or image, and toggles.
 *
 * @package Formline
 */

namespace Formline\Pro\Fields;

use Formline\Fields\Image;
use Formline\Pro\Icons;

defined( 'ABSPATH' ) || exit;

/**
 * Shared by the Pro Radio and Checkbox classes.
 */
trait ChoiceDisplay {

	/**
	 * Adds `display` and per-option `icon` / `image` to the core definition.
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 * @return array<string, mixed>
	 */
	public function sanitize_definition( array $raw ) {
		$def      = parent::sanitize_definition( $raw );
		$displays = 'checkbox' === $this->type() ? array( 'list', 'cards', 'toggle' ) : array( 'list', 'cards' );

		$def['display'] = isset( $raw['display'] ) && in_array( $raw['display'], $displays, true ) ? $raw['display'] : 'list';
		$raw_options    = isset( $raw['options'] ) && is_array( $raw['options'] ) ? array_values( $raw['options'] ) : array();
		$icons          = Icons::paths();

		foreach ( $def['options'] as $i => &$option ) {
			$item = isset( $raw_options[ $i ] ) && is_array( $raw_options[ $i ] ) ? $raw_options[ $i ] : array();
			if ( ! empty( $item['icon'] ) && isset( $icons[ $item['icon'] ] ) ) {
				$option['icon'] = $item['icon'];
			}
			$image = Image::sanitize_image( isset( $item['image'] ) ? $item['image'] : null );
			if ( $image ) {
				$option['image'] = $image;
			}
		}
		unset( $option );
		return $def;
	}

	/**
	 * Cards and toggles are a different look of the same inputs, so values and validation don't change.
	 *
	 * @param array<string, mixed> $field    Field definition.
	 * @param array<string, mixed> $ctx      Render context.
	 * @param string               $type     radio or checkbox.
	 * @param string               $name     Input name.
	 * @param string[]             $selected Selected values.
	 * @return string
	 */
	protected function render_group( array $field, array $ctx, $type, $name, array $selected ) {
		$display = isset( $field['display'] ) ? $field['display'] : 'list';
		$html    = parent::render_group( $field, $ctx, $type, $name, $selected );
		if ( 'list' === $display ) {
			return $html;
		}

		$html = str_replace( 'class="formline-choices"', 'class="formline-choices formline-choices--' . esc_attr( $display ) . '"', $html );
		if ( 'cards' !== $display ) {
			return $html;
		}

		// Put each option's icon or image inside its card, before the label text.
		foreach ( $field['options'] as $index => $option ) {
			$media = '';
			if ( ! empty( $option['image'] ) ) {
				$media = Image::render_image( $option['image'], 'medium', 'formline-choice__image' );
			} elseif ( ! empty( $option['icon'] ) ) {
				$media = Icons::svg( $option['icon'], 'formline-choice__icon' );
			}
			if ( '' === $media ) {
				continue;
			}
			$id   = esc_attr( self::html_id( $field, $ctx, (string) $index ) );
			$html = (string) preg_replace( '/(id="' . preg_quote( $id, '/' ) . '"[^>]*>)( <span>)/', '$1' . str_replace( '$', '\$', $media ) . '$2', $html, 1 );
		}
		return $html;
	}
}
