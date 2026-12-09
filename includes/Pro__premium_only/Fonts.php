<?php
/**
 * Bundled fonts: a small library of open-source (SIL OFL 1.1) variable fonts served from the
 * plugin, so forms can use them without loading anything from a third-party server.
 *
 * @package Formline
 */

namespace Formline\Pro;

use Formline\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the stylesheet of each bundled font a form uses (front end) or all of them (builder).
 */
final class Fonts {

	/**
	 * Family name => file slug. Mirrored in admin/pro__premium_only/src/fonts.js.
	 */
	const SERIF = array( 'Fraunces', 'Playfair Display', 'Cormorant Garamond' );

	const LIBRARY = array(
		'Inter'              => 'inter',
		'DM Sans'            => 'dm-sans',
		'Space Grotesk'      => 'space-grotesk',
		'Josefin Sans'       => 'josefin-sans',
		'Oswald'             => 'oswald',
		'Fraunces'           => 'fraunces',
		'Playfair Display'   => 'playfair-display',
		'Cormorant Garamond' => 'cormorant-garamond',
	);

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'formline_form_html', array( __CLASS__, 'enqueue_for_form' ), 5, 3 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin' ), 20 );
		add_filter( 'formline_font_stack', array( __CLASS__, 'stack' ), 10, 2 );
	}

	/**
	 * Serif fonts fall back to a serif while they load.
	 *
	 * @param string $stack  Font stack.
	 * @param string $family Family.
	 * @return string
	 */
	public static function stack( $stack, $family ) {
		return in_array( $family, self::SERIF, true ) ? '"' . $family . '", Georgia, serif' : $stack;
	}

	/**
	 * Base URL of the font files.
	 *
	 * @return string
	 */
	public static function url() {
		return FORMLINE_PLUGIN_URL . 'assets/fonts__premium_only/';
	}

	/**
	 * Bundled fonts used by a resolved style (body and headings).
	 *
	 * @param array<string, mixed> $style Resolved style.
	 * @return string[] File slugs.
	 */
	public static function used( array $style ) {
		$slugs = array();
		foreach ( array( 'family', 'heading' ) as $key ) {
			$family = isset( $style['font'][ $key ] ) ? (string) $style['font'][ $key ] : 'inherit';
			if ( isset( self::LIBRARY[ $family ] ) ) {
				$slugs[] = self::LIBRARY[ $family ];
			}
		}
		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Enqueues the fonts a rendered form uses. Runs from the form HTML filter, so it also covers
	 * shortcodes, blocks, the form page and previews.
	 *
	 * @param string                  $html   Form HTML.
	 * @param \Formline\Schema\Schema $schema Schema.
	 * @param array<string, mixed>    $style  Resolved style.
	 * @return string
	 */
	public static function enqueue_for_form( $html, $schema, $style ) {
		unset( $schema );
		foreach ( self::used( is_array( $style ) ? $style : Style::base() ) as $slug ) {
			wp_enqueue_style( 'formline-font-' . $slug, self::url() . $slug . '.css', array(), FORMLINE_VERSION );
		}
		return $html;
	}

	/**
	 * The builder previews every font (browsers only download the ones on screen).
	 *
	 * @return void
	 */
	public static function enqueue_admin() {
		if ( wp_style_is( 'formline-admin', 'enqueued' ) || wp_script_is( 'formline-admin', 'enqueued' ) ) {
			wp_enqueue_style( 'formline-fonts', self::url() . 'all.css', array(), FORMLINE_VERSION );
		}
	}
}
