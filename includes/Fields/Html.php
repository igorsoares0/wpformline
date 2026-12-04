<?php
/**
 * Free HTML block.
 *
 * @package Formline
 */

namespace Formline\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * `html`: layout-only content, filtered with wp_kses_post when the schema is saved.
 */
class Html extends AbstractField {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'html';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'HTML', 'formline' );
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
		return '</>';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Your own text or markup between fields.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function has_value() {
		return false;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 */
	public function sanitize_definition( array $raw ) {
		return array(
			'content' => isset( $raw['content'] ) && is_string( $raw['content'] ) ? wp_kses_post( $raw['content'] ) : '',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_control( array $field, array $ctx ) {
		// Re-run kses on output too, in case the schema was edited outside the plugin.
		return '<div class="formline-html">' . wp_kses_post( isset( $field['content'] ) ? $field['content'] : '' ) . '</div>';
	}
}
