<?php
/**
 * Hidden field.
 *
 * @package Formline
 */

namespace Formline\Fields;

use Formline\Render\SmartTags;

defined( 'ABSPATH' ) || exit;

/**
 * `hidden`: carries a default value (smart tags allowed, resolved at render time).
 * The value comes back from the browser, so it must never be trusted for anything privileged.
 */
class Hidden extends AbstractField {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'hidden';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Hidden', 'formline' );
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
		return '{ }';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Sends a value the visitor doesn\'t see, like the page URL.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	public function render( array $field, array $ctx ) {
		return $this->render_control( $field, $ctx );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_control( array $field, array $ctx ) {
		$default = isset( $field['defaultValue'] ) ? (string) $field['defaultValue'] : '';
		$value   = SmartTags::replace( $default, SmartTags::context_for_render( $ctx ), 'text' );

		return sprintf(
			'<input type="hidden" name="%s" value="%s">',
			esc_attr( self::input_name( $field ) ),
			esc_attr( $value )
		);
	}
}
