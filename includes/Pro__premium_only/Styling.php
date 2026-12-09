<?php
/**
 * Full style editor support: every style option, split layout and background image.
 *
 * @package Formline
 */

namespace Formline\Pro;

use Formline\Fields\Image;

defined( 'ABSPATH' ) || exit;

/**
 * `style.container.type` can also be `split` (image beside the form) or `background`
 * (image behind the form, with an overlay). The core keeps every other option when the plan allows it.
 */
final class Styling {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'formline_sanitize_schema', array( __CLASS__, 'sanitize' ), 10, 2 );
		add_filter( 'formline_form_html', array( __CLASS__, 'wrap' ), 20, 3 );
	}

	/**
	 * Keeps the split/background container settings.
	 *
	 * @param array<string, mixed> $clean Sanitized schema.
	 * @param array<string, mixed> $raw   Raw schema.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $clean, $raw ) {
		$container = isset( $raw['style']['container'] ) && is_array( $raw['style']['container'] ) ? $raw['style']['container'] : array();
		$type      = isset( $container['type'] ) ? $container['type'] : '';
		if ( ! in_array( $type, array( 'split', 'background' ), true ) ) {
			return $clean;
		}
		$image = Image::sanitize_image( isset( $container['image'] ) ? $container['image'] : null );

		$clean['style']['container']['type']    = $type;
		$clean['style']['container']['image']   = $image;
		$clean['style']['container']['side']    = isset( $container['side'] ) && 'right' === $container['side'] ? 'right' : 'left';
		$clean['style']['container']['inset']   = ! empty( $container['inset'] );
		$clean['style']['container']['overlay'] = isset( $container['overlay'] ) && is_numeric( $container['overlay'] ) ? max( 0, min( 0.9, round( (float) $container['overlay'], 2 ) ) ) : 0.4;
		return $clean;
	}

	/**
	 * Wraps the form in the split or background layout.
	 *
	 * @param string                  $html   Form HTML.
	 * @param \Formline\Schema\Schema $schema Schema.
	 * @param array<string, mixed>    $style  Resolved style.
	 * @return string
	 */
	public static function wrap( $html, $schema, $style ) {
		unset( $schema );
		$container = isset( $style['container'] ) ? $style['container'] : array();
		$type      = isset( $container['type'] ) ? $container['type'] : 'none';
		if ( ! in_array( $type, array( 'split', 'background' ), true ) || empty( $container['image'] ) ) {
			return $html;
		}
		Assets::need();
		$img = Image::render_image( $container['image'], 'large', 'formline-layout__img' );

		if ( 'split' === $type ) {
			// The background color covers the whole split (both halves), not only the form.
			$surface = isset( $style['colors']['background'] ) ? (string) $style['colors']['background'] : '';
			return sprintf(
				'<div class="formline-split formline-split--%s%s%s"%s><div class="formline-split__media">%s</div><div class="formline-split__form">%s</div></div>',
				esc_attr( $container['side'] ),
				! empty( $container['inset'] ) ? ' formline-split--inset' : '',
				'' !== $surface ? ' formline-split--surface' : '',
				'' !== $surface ? ' style="' . esc_attr( '--formline-surface:' . $surface . ';--formline-radius:' . (int) $style['radius'] . 'px' ) . '"' : '',
				$img,
				$html
			);
		}
		return sprintf(
			'<div class="formline-bg"><div class="formline-bg__media" aria-hidden="true">%s<span class="formline-bg__overlay" style="opacity:%s"></span></div><div class="formline-bg__form">%s</div></div>',
			$img,
			esc_attr( (string) $container['overlay'] ),
			$html
		);
	}
}
