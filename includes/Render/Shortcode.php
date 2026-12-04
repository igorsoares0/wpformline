<?php
/**
 * `[formline id=""]` shortcode.
 *
 * @package Formline
 */

namespace Formline\Render;

defined( 'ABSPATH' ) || exit;

/**
 * Embeds a form in any content.
 */
final class Shortcode {

	const TAG = 'formline';

	/**
	 * Registers the shortcode.
	 *
	 * @return void
	 */
	public static function register() {
		add_shortcode( self::TAG, array( __CLASS__, 'render' ) );
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 * @return string
	 */
	public static function render( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), is_array( $atts ) ? $atts : array(), self::TAG );
		return FormRenderer::render( absint( $atts['id'] ) );
	}
}
