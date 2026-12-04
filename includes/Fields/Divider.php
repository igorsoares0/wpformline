<?php
/**
 * Divider block.
 *
 * @package Formline
 */

namespace Formline\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * `divider`: a horizontal rule, layout only.
 */
class Divider extends AbstractField {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'divider';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Divider', 'formline' );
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
		return '—';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'A thin line to separate groups of fields.', 'formline' );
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
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_control( array $field, array $ctx ) {
		return '<hr class="formline-divider">';
	}
}
