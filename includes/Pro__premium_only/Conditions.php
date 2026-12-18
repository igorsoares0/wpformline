<?php
/**
 * Conditional logic: show or hide fields, and send notifications, based on answers.
 *
 * Shape (on a field or a notification):
 *   "conditions": { "action": "show"|"hide", "match": "all"|"any",
 *                   "rules": [ { "field": "f_ab12", "op": "is", "value": "sales" } ] }
 *
 * The same rules run in the browser (assets/js/form-pro__premium_only.js) and on the server,
 * which never trusts the browser: hidden fields are neither validated nor stored.
 *
 * @package Formline
 */

namespace Formline\Pro;

use Formline\Plugin;
use Formline\Schema\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Conditions module.
 */
final class Conditions {

	const OPERATORS = array( 'is', 'is_not', 'contains', 'gt', 'lt', 'empty', 'not_empty' );

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'formline_sanitize_field', array( __CLASS__, 'sanitize_field' ), 10, 2 );
		add_filter( 'formline_sanitize_schema', array( __CLASS__, 'prune_rules' ), 20 );
		add_filter( 'formline_submission_fields', array( __CLASS__, 'visible_fields' ), 10, 3 );
		add_filter( 'formline_render_field', array( __CLASS__, 'render_attributes' ), 10, 2 );
	}

	/**
	 * Sanitizes a conditions object.
	 *
	 * @param mixed $raw Raw conditions.
	 * @return array<string, mixed>|null Null when there are no usable rules.
	 */
	public static function sanitize( $raw ) {
		if ( ! is_array( $raw ) || empty( $raw['rules'] ) || ! is_array( $raw['rules'] ) ) {
			return null;
		}
		$rules = array();
		foreach ( $raw['rules'] as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['field'] ) || ! isset( $rule['op'] ) || ! in_array( $rule['op'], self::OPERATORS, true ) ) {
				continue;
			}
			$rules[] = array(
				'field' => sanitize_key( $rule['field'] ),
				'op'    => $rule['op'],
				'value' => isset( $rule['value'] ) && is_scalar( $rule['value'] ) ? sanitize_text_field( (string) $rule['value'] ) : '',
			);
		}
		if ( ! $rules ) {
			return null;
		}
		return array(
			'action' => isset( $raw['action'] ) && 'hide' === $raw['action'] ? 'hide' : 'show',
			'match'  => isset( $raw['match'] ) && 'any' === $raw['match'] ? 'any' : 'all',
			'rules'  => $rules,
		);
	}

	/**
	 * Keeps a field's conditions.
	 *
	 * @param array<string, mixed> $field Sanitized field.
	 * @param array<string, mixed> $raw   Raw field.
	 * @return array<string, mixed>
	 */
	public static function sanitize_field( $field, $raw ) {
		$conditions = self::sanitize( isset( $raw['conditions'] ) ? $raw['conditions'] : null );
		if ( $conditions ) {
			$field['conditions'] = $conditions;
		}
		return $field;
	}

	/**
	 * Drops rules that point to a missing field or to the field itself.
	 *
	 * @param array<string, mixed> $schema Sanitized schema.
	 * @return array<string, mixed>
	 */
	public static function prune_rules( $schema ) {
		$ids = wp_list_pluck( $schema['fields'], 'id' );
		foreach ( $schema['fields'] as &$field ) {
			if ( empty( $field['conditions'] ) ) {
				continue;
			}
			$self                         = $field['id'];
			$field['conditions']['rules'] = array_values(
				array_filter(
					$field['conditions']['rules'],
					static function ( $rule ) use ( $ids, $self ) {
						return $rule['field'] !== $self && in_array( $rule['field'], $ids, true );
					}
				)
			);
			if ( ! $field['conditions']['rules'] ) {
				unset( $field['conditions'] );
			}
		}
		unset( $field );
		return $schema;
	}

	/**
	 * Whether conditions pass for a set of answers.
	 *
	 * @param array<string, mixed>|null $conditions Conditions.
	 * @param array<string, mixed>      $values     Answers keyed by field id.
	 * @return bool True when the item should be shown/used.
	 */
	public static function passes( $conditions, array $values ) {
		if ( empty( $conditions['rules'] ) ) {
			return true;
		}
		$results = array();
		foreach ( $conditions['rules'] as $rule ) {
			$results[] = self::rule_matches( $rule, isset( $values[ $rule['field'] ] ) ? $values[ $rule['field'] ] : '' );
		}
		$matched = 'any' === $conditions['match'] ? in_array( true, $results, true ) : ! in_array( false, $results, true );
		return 'hide' === $conditions['action'] ? ! $matched : $matched;
	}

	/**
	 * Evaluates one rule.
	 *
	 * @param array<string, mixed> $rule  Rule.
	 * @param mixed                $value Answer (string or array for checkboxes).
	 * @return bool
	 */
	public static function rule_matches( array $rule, $value ) {
		$list   = is_array( $value ) ? array_map( 'strval', $value ) : ( '' === (string) $value ? array() : array( (string) $value ) );
		$target = (string) $rule['value'];

		switch ( $rule['op'] ) {
			case 'is':
				return in_array( $target, $list, true );
			case 'is_not':
				return ! in_array( $target, $list, true );
			case 'contains':
				foreach ( $list as $item ) {
					if ( '' !== $target && false !== stripos( $item, $target ) ) {
						return true;
					}
				}
				return false;
			case 'gt':
			case 'lt':
				if ( ! $list || ! is_numeric( $list[0] ) || ! is_numeric( $target ) ) {
					return false;
				}
				return 'gt' === $rule['op'] ? (float) $list[0] > (float) $target : (float) $list[0] < (float) $target;
			case 'empty':
				return ! $list;
			case 'not_empty':
				return (bool) $list;
		}
		return false;
	}

	/**
	 * Removes fields hidden by their conditions from a submission. Rules see the sanitized answers of
	 * visible fields only, in form order, so a field hidden upstream counts as empty downstream.
	 *
	 * @param array<int, array<string, mixed>> $fields Fields.
	 * @param array<string, mixed>             $input  Raw answers.
	 * @param Schema                           $schema Schema.
	 * @return array<int, array<string, mixed>>
	 */
	public static function visible_fields( $fields, $input, $schema ) {
		$registry = Plugin::instance()->fields();
		$seen     = array();
		$visible  = array();

		foreach ( $fields as $field ) {
			if ( ! empty( $field['conditions'] ) && ! self::passes( $field['conditions'], $seen ) ) {
				continue;
			}
			$visible[] = $field;
			$type      = $registry->get( $field['type'] );
			if ( 'calculation' === $field['type'] && $schema ) {
				// The server's result, in form order: what the visitor sends for a total is ignored.
				$seen[ $field['id'] ] = Calculations::value_for( $field, $seen, $schema );
			} elseif ( $type && $type->has_value() && isset( $input[ $field['id'] ] ) ) {
				$seen[ $field['id'] ] = $type->sanitize_value( $input[ $field['id'] ], $field );
			}
		}
		return $visible;
	}

	/**
	 * Adds the rules to the field wrapper for the front-end script, and enqueues it.
	 *
	 * @param string               $html  Field HTML.
	 * @param array<string, mixed> $field Field.
	 * @return string
	 */
	public static function render_attributes( $html, $field ) {
		if ( empty( $field['conditions'] ) ) {
			return $html;
		}
		Assets::need();
		return self::add_wrapper_attribute( $html, 'data-formline-conditions', (string) wp_json_encode( $field['conditions'] ) );
	}

	/**
	 * Adds an attribute to the first element of an HTML string.
	 *
	 * @param string $html  HTML.
	 * @param string $name  Attribute name.
	 * @param string $value Attribute value (escaped here).
	 * @return string
	 */
	public static function add_wrapper_attribute( $html, $name, $value ) {
		return (string) preg_replace( '/^(\s*<\w+)/', '$1 ' . $name . '="' . esc_attr( $value ) . '"', $html, 1 );
	}
}
