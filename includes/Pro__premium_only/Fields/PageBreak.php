<?php
/**
 * Page break: splits a form into steps.
 *
 * @package Formline
 */

namespace Formline\Pro\Fields;

use Formline\Fields\AbstractField;
use Formline\Pro\Assets;

defined( 'ABSPATH' ) || exit;

/**
 * `page_break`: everything after it is the next step. Without JS the whole form shows at once.
 */
class PageBreak extends AbstractField {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'page_break';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Page break', 'formline' );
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
		return '⤓';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Split a long form into steps with a progress bar.', 'formline' );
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
			// Title of the step that starts here.
			'stepTitle' => isset( $raw['stepTitle'] ) && is_scalar( $raw['stepTitle'] ) ? sanitize_text_field( (string) $raw['stepTitle'] ) : '',
			'nextLabel' => isset( $raw['nextLabel'] ) && is_scalar( $raw['nextLabel'] ) ? sanitize_text_field( (string) $raw['nextLabel'] ) : '',
			'prevLabel' => isset( $raw['prevLabel'] ) && is_scalar( $raw['prevLabel'] ) ? sanitize_text_field( (string) $raw['prevLabel'] ) : '',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	public function render( array $field, array $ctx ) {
		Assets::need();
		return sprintf(
			'<div class="formline-page-break formline-w-1-1" data-formline-break data-step-title="%s" data-next="%s" data-prev="%s"></div>',
			esc_attr( isset( $field['stepTitle'] ) ? $field['stepTitle'] : '' ),
			esc_attr( ! empty( $field['nextLabel'] ) ? $field['nextLabel'] : __( 'Next', 'formline' ) ),
			esc_attr( ! empty( $field['prevLabel'] ) ? $field['prevLabel'] : __( 'Back', 'formline' ) )
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_control( array $field, array $ctx ) {
		return '';
	}
}
