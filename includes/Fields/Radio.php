<?php
/**
 * Radio group field.
 *
 * @package Formline
 */

namespace Formline\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * `radio`: single choice from a visible list.
 */
class Radio extends AbstractChoiceField {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'radio';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Multiple choice', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'choice';
	}

	/**
	 * {@inheritDoc}
	 */
	public function glyph() {
		return '○';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'One answer, with every option visible.', 'formline' );
	}

	/**
	 * The fieldset legend replaces the label.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 * @return string
	 */
	protected function render_label( array $field, array $ctx ) {
		return '';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_control( array $field, array $ctx ) {
		return $this->render_group( $field, $ctx, 'radio', self::input_name( $field ), self::selected_values( $ctx ) );
	}
}
