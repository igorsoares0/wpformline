<?php
/**
 * Payment field: the amount to pay on Stripe Checkout after the form is sent.
 *
 * @package Formline
 */

namespace Formline\Pro\Fields;

use Formline\Fields\AbstractField;
use Formline\Pro\Assets;
use Formline\Pro\Calculations;

defined( 'ABSPATH' ) || exit;

/**
 * `payment`: { amountType: fixed|field, amount, amountField, currency, description }.
 * The stored value is the amount charged, always computed on the server.
 */
class Payment extends AbstractField {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'payment';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Payment', 'formline' );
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
		return '$';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Take a payment with Stripe when the form is sent.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 */
	public function sanitize_definition( array $raw ) {
		return array(
			'amountType'  => isset( $raw['amountType'] ) && 'field' === $raw['amountType'] ? 'field' : 'fixed',
			'amount'      => isset( $raw['amount'] ) && is_numeric( $raw['amount'] ) ? max( 0, round( (float) $raw['amount'], 2 ) ) : 0,
			'amountField' => isset( $raw['amountField'] ) ? sanitize_key( $raw['amountField'] ) : '',
			'currency'    => isset( $raw['currency'] ) && preg_match( '/^[A-Za-z]{3}$/', (string) $raw['currency'] ) ? strtoupper( $raw['currency'] ) : 'USD',
			'description' => isset( $raw['description'] ) && is_scalar( $raw['description'] ) ? sanitize_text_field( (string) $raw['description'] ) : '',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Sanitized field definition.
	 */
	public function definition_errors( array $field ) {
		if ( 'field' === $field['amountType'] && '' === $field['amountField'] ) {
			return array( __( 'Choose the field that holds the amount.', 'formline' ) );
		}
		return array();
	}

	/**
	 * The browser's value is never used (Payments::amount() sets it).
	 *
	 * @param mixed                $raw   Raw value.
	 * @param array<string, mixed> $field Field.
	 * @return string
	 */
	public function sanitize_value( $raw, array $field ) {
		return '';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $value Amount.
	 * @param array<string, mixed> $field Field.
	 */
	public function format_value( $value, array $field ) {
		return '' === (string) $value ? '' : Calculations::format(
			(float) $value,
			array(
				'format'   => 'currency',
				'currency' => $field['currency'],
				'decimals' => 2,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_label( array $field, array $ctx ) {
		return '' === (string) $field['label'] ? '' : '<span class="formline-label">' . esc_html( $field['label'] ) . '</span>';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_control( array $field, array $ctx ) {
		Assets::need();
		$amount = 'fixed' === $field['amountType'] ? $this->format_value( $field['amount'], $field ) : '';
		$source = '';
		if ( 'field' === $field['amountType'] && isset( $ctx['schema'] ) ) {
			$ref    = $ctx['schema']->field_by_name( $field['amountField'] );
			$source = $ref ? $ref['id'] : '';
		}
		return sprintf(
			'<div class="formline-payment"%s><span class="formline-payment__amount">%s</span><span class="formline-payment__note">%s</span></div>',
			'' !== $source ? ' data-formline-pay-from="' . esc_attr( $source ) . '"' : '',
			esc_html( $amount ),
			esc_html__( 'You’ll pay securely on Stripe after sending the form.', 'formline' )
		);
	}
}
