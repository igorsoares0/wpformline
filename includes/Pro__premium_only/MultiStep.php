<?php
/**
 * Multi-step forms: page breaks and the progress indicator.
 *
 * @package Formline
 */

namespace Formline\Pro;

use Formline\Pro\Fields\PageBreak;

defined( 'ABSPATH' ) || exit;

/**
 * Multi-step module. `settings.progress` is `bar`, `steps`, `dots` or `none`.
 */
final class MultiStep {

	const PROGRESS = array( 'bar', 'steps', 'dots', 'none' );

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action(
			'formline_register_field_types',
			static function ( $registry ) {
				$registry->register( new PageBreak() );
			}
		);
		add_filter( 'formline_sanitize_schema', array( __CLASS__, 'sanitize' ), 10, 2 );
		add_filter( 'formline_form_html', array( __CLASS__, 'mark_form' ), 10, 2 );
	}

	/**
	 * Keeps `settings.progress`.
	 *
	 * @param array<string, mixed> $clean Sanitized schema.
	 * @param array<string, mixed> $raw   Raw schema.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $clean, $raw ) {
		$progress                      = isset( $raw['settings']['progress'] ) ? $raw['settings']['progress'] : 'bar';
		$clean['settings']['progress'] = in_array( $progress, self::PROGRESS, true ) ? $progress : 'bar';
		return $clean;
	}

	/**
	 * Tells the script which progress style to draw.
	 *
	 * @param string                  $html   Form HTML.
	 * @param \Formline\Schema\Schema $schema Schema.
	 * @return string
	 */
	public static function mark_form( $html, $schema ) {
		if ( false === strpos( $html, 'data-formline-break' ) ) {
			return $html;
		}
		$settings = $schema->settings();
		$progress = isset( $settings['progress'] ) ? $settings['progress'] : 'bar';
		return (string) preg_replace( '/<form /', '<form data-formline-progress="' . esc_attr( $progress ) . '" ', $html, 1 );
	}
}
