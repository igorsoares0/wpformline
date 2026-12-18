<?php
/**
 * Calculation fields: numeric values of answers, server-side recomputation and formatting.
 *
 * @package Formline
 */

namespace Formline\Pro;

use Formline\Pro\Fields\Calculation;
use Formline\Schema\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Numbers used by formulas, per field type:
 * - number, rating, nps, calculation: the number itself;
 * - select/radio: the chosen option's `amount` (or its value, if numeric);
 * - checkbox: the sum over the checked options;
 * - anything else: the answer if it is numeric, otherwise 0.
 */
final class Calculations {

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action(
			'formline_register_field_types',
			static function ( $registry ) {
				$registry->register( new Calculation() );
			}
		);
		add_filter( 'formline_sanitize_field', array( __CLASS__, 'sanitize_amounts' ), 10, 2 );
		// Early, so later filters (uploads, payments, integrations) see the totals.
		add_filter( 'formline_before_save_entry', array( __CLASS__, 'compute' ), 5, 3 );
	}

	/**
	 * Keeps a numeric `amount` per choice option.
	 *
	 * @param array<string, mixed> $field Sanitized field.
	 * @param array<string, mixed> $raw   Raw field.
	 * @return array<string, mixed>
	 */
	public static function sanitize_amounts( $field, $raw ) {
		if ( ! in_array( $field['type'], array( 'select', 'radio', 'checkbox' ), true ) || empty( $field['options'] ) ) {
			return $field;
		}
		$raw_options = isset( $raw['options'] ) && is_array( $raw['options'] ) ? array_values( $raw['options'] ) : array();
		foreach ( $field['options'] as $i => &$option ) {
			$item = isset( $raw_options[ $i ] ) && is_array( $raw_options[ $i ] ) ? $raw_options[ $i ] : array();
			if ( isset( $item['amount'] ) && is_numeric( $item['amount'] ) ) {
				$option['amount'] = (float) $item['amount'];
			}
		}
		unset( $option );
		return $field;
	}

	/**
	 * Fills every calculation field from the other answers, in form order.
	 *
	 * @param array<string, mixed>                  $values Values keyed by field id.
	 * @param Schema                                $schema Schema.
	 * @param array<int, array<string, mixed>>|null $fields Fields in this submission (null: all).
	 * @return array<string, mixed>
	 */
	public static function compute( $values, $schema, $fields = null ) {
		$visible = null === $fields ? null : array_column( (array) $fields, 'id' );
		$vars    = array();
		foreach ( $schema->fields() as $field ) {
			$shown = null === $visible || in_array( $field['id'], $visible, true );
			if ( ! $shown ) {
				// Hidden or skipped: counts as 0 (as in the browser) and is not stored.
				unset( $values[ $field['id'] ] );
				if ( ! empty( $field['name'] ) ) {
					$vars[ $field['name'] ] = 0.0;
				}
				continue;
			}
			if ( 'calculation' === $field['type'] ) {
				$values[ $field['id'] ] = self::evaluate( $field, $vars );
			}
			if ( ! empty( $field['name'] ) ) {
				$vars[ $field['name'] ] = self::number_for( $field, isset( $values[ $field['id'] ] ) ? $values[ $field['id'] ] : '' );
			}
		}
		return $values;
	}

	/**
	 * Result of one calculation field for the answers seen before it, in form order. Used while
	 * deciding visibility, so rules on a total see the server's number, never the visitor's.
	 *
	 * @param array<string, mixed> $field Calculation field.
	 * @param array<string, mixed> $seen  Answers of the visible fields before it, keyed by id.
	 * @param Schema               $schema Schema.
	 * @return string
	 */
	public static function value_for( array $field, array $seen, $schema ) {
		$vars = array();
		foreach ( $schema->fields() as $other ) {
			if ( $other['id'] === $field['id'] ) {
				break;
			}
			if ( ! empty( $other['name'] ) ) {
				$vars[ $other['name'] ] = isset( $seen[ $other['id'] ] ) ? self::number_for( $other, $seen[ $other['id'] ] ) : 0.0;
			}
		}
		return self::evaluate( $field, $vars );
	}

	/**
	 * Evaluates a calculation field's formula, rounded to its decimals; invalid formulas give 0.
	 *
	 * @param array<string, mixed> $field Calculation field.
	 * @param array<string, float> $vars  Values by field name.
	 * @return string
	 */
	private static function evaluate( array $field, array $vars ) {
		try {
			$result = Formula::evaluate( $field['formula'], $vars );
		} catch ( \InvalidArgumentException $e ) {
			$result = 0.0;
		}
		return (string) round( $result, (int) $field['decimals'] );
	}

	/**
	 * Numeric value of an answer.
	 *
	 * @param array<string, mixed> $field Field.
	 * @param mixed                $value Answer.
	 * @return float
	 */
	public static function number_for( array $field, $value ) {
		if ( in_array( $field['type'], array( 'select', 'radio', 'checkbox' ), true ) ) {
			$total = 0.0;
			foreach ( (array) $value as $item ) {
				foreach ( $field['options'] as $option ) {
					if ( (string) $option['value'] === (string) $item ) {
						if ( isset( $option['amount'] ) ) {
							$total += (float) $option['amount'];
						} elseif ( is_numeric( $option['value'] ) ) {
							$total += (float) $option['value'];
						}
					}
				}
			}
			return $total;
		}
		return is_scalar( $value ) && is_numeric( $value ) ? (float) $value : 0.0;
	}

	/**
	 * What the front end needs to compute a formula live: referenced name → { id, type, amounts }.
	 *
	 * @param string $formula Formula.
	 * @param Schema $schema  Schema.
	 * @return array<string, array<string, mixed>>|object
	 */
	public static function reference_map( $formula, Schema $schema ) {
		$map = array();
		foreach ( Formula::references( $formula ) as $name ) {
			$field = $schema->field_by_name( $name );
			if ( ! $field ) {
				continue;
			}
			$amounts = array();
			foreach ( isset( $field['options'] ) ? $field['options'] : array() as $option ) {
				if ( isset( $option['amount'] ) ) {
					$amounts[ (string) $option['value'] ] = (float) $option['amount'];
				} elseif ( is_numeric( $option['value'] ) ) {
					$amounts[ (string) $option['value'] ] = (float) $option['value'];
				}
			}
			$map[ $name ] = array(
				'id'      => $field['id'],
				'type'    => $field['type'],
				'amounts' => (object) $amounts,
			);
		}
		return $map ? $map : (object) array();
	}

	/**
	 * Formats a result for display.
	 *
	 * @param float                $value Value.
	 * @param array<string, mixed> $field Field.
	 * @return string
	 */
	public static function format( $value, array $field ) {
		$number = number_format_i18n( $value, (int) $field['decimals'] );
		if ( 'currency' !== $field['format'] ) {
			return $number;
		}
		$symbol = self::symbol( $field['currency'] );
		return $value < 0 ? '-' . $symbol . ' ' . number_format_i18n( abs( $value ), (int) $field['decimals'] ) : $symbol . ' ' . $number;
	}

	/**
	 * Currency symbol for common codes, otherwise the code itself.
	 *
	 * @param string $code ISO 4217 code.
	 * @return string
	 */
	public static function symbol( $code ) {
		$symbols = array(
			'USD' => '$',
			'EUR' => '€',
			'GBP' => '£',
			'BRL' => 'R$',
			'JPY' => '¥',
			'CAD' => 'CA$',
			'AUD' => 'A$',
			'MXN' => 'MX$',
			'INR' => '₹',
			'CHF' => 'CHF',
		);
		return isset( $symbols[ $code ] ) ? $symbols[ $code ] : $code;
	}
}
