<?php
/**
 * Base for fields with a fixed list of options.
 *
 * @package Formline
 */

namespace Formline\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Options are `[{ "label": "Sales", "value": "sales" }]`. A submitted value must be one of the option values.
 */
abstract class AbstractChoiceField extends AbstractField {

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 */
	public function sanitize_definition( array $raw ) {
		$options = array();
		if ( isset( $raw['options'] ) && is_array( $raw['options'] ) ) {
			foreach ( $raw['options'] as $option ) {
				if ( is_string( $option ) ) {
					$option = array( 'label' => $option );
				}
				if ( ! is_array( $option ) ) {
					continue;
				}
				$label = isset( $option['label'] ) && is_scalar( $option['label'] ) ? sanitize_text_field( (string) $option['label'] ) : '';
				$value = isset( $option['value'] ) && is_scalar( $option['value'] ) && '' !== (string) $option['value']
					? sanitize_text_field( (string) $option['value'] )
					: $label;
				if ( '' === $value ) {
					continue;
				}
				$options[] = array(
					'label' => '' !== $label ? $label : $value,
					'value' => $value,
				);
			}
		}
		return array( 'options' => $options );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Sanitized field definition.
	 */
	public function definition_errors( array $field ) {
		$values = wp_list_pluck( $field['options'], 'value' );
		$errors = array();
		if ( empty( $values ) ) {
			$errors[] = __( 'At least one option is required.', 'formline' );
		}
		if ( count( $values ) !== count( array_unique( $values ) ) ) {
			$errors[] = __( 'Option values must be unique.', 'formline' );
		}
		return $errors;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $value Sanitized value.
	 * @param array<string, mixed> $field Field definition.
	 */
	public function validate_value( $value, array $field ) {
		$allowed = array_map( 'strval', wp_list_pluck( $field['options'], 'value' ) );
		foreach ( (array) $value as $item ) {
			if ( ! in_array( (string) $item, $allowed, true ) ) {
				return __( 'Please select a valid option.', 'formline' );
			}
		}
		return null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param mixed                $value Stored value.
	 * @param array<string, mixed> $field Field definition.
	 */
	public function format_value( $value, array $field ) {
		$labels = array();
		foreach ( $field['options'] as $option ) {
			$labels[ (string) $option['value'] ] = $option['label'];
		}
		$out = array();
		foreach ( (array) $value as $item ) {
			$out[] = isset( $labels[ (string) $item ] ) ? $labels[ (string) $item ] : (string) $item;
		}
		return implode( ', ', $out );
	}

	/**
	 * Renders a group of radios or checkboxes inside a fieldset.
	 *
	 * @param array<string, mixed> $field     Field definition.
	 * @param array<string, mixed> $ctx       Render context.
	 * @param string               $type      `radio` or `checkbox`.
	 * @param string               $name      Input name.
	 * @param string[]             $selected  Selected values.
	 * @return string HTML.
	 */
	protected function render_group( array $field, array $ctx, $type, $name, array $selected ) {
		$base = $this->base_attributes( $field, $ctx );

		$html = sprintf(
			'<fieldset class="formline-choices" id="%s" aria-describedby="%s"%s>',
			esc_attr( $base['id'] ),
			esc_attr( $base['aria-describedby'] ),
			! empty( $field['required'] ) && 'radio' === $type ? ' aria-required="true"' : ''
		);
		if ( '' !== (string) $field['label'] ) {
			$html .= sprintf( '<legend class="formline-label">%s%s</legend>', esc_html( $field['label'] ), self::required_marker( $field ) );
		}

		foreach ( $field['options'] as $index => $option ) {
			$attrs = array(
				'type'     => $type,
				'id'       => self::html_id( $field, $ctx, (string) $index ),
				'name'     => $name,
				'value'    => $option['value'],
				'class'    => 'formline-choice-input',
				'checked'  => in_array( (string) $option['value'], $selected, true ),
				// A required radio group is enforced natively; required checkboxes are validated in JS/PHP.
				'required' => 'radio' === $type && ! empty( $field['required'] ),
			);
			$html .= sprintf(
				'<label class="formline-choice"><input%s> <span>%s</span></label>',
				self::attributes( $attrs ),
				esc_html( $option['label'] )
			);
		}

		return $html . '</fieldset>';
	}

	/**
	 * Selected values from the render context.
	 *
	 * @param array<string, mixed> $ctx Render context.
	 * @return string[]
	 */
	protected static function selected_values( array $ctx ) {
		if ( ! isset( $ctx['value'] ) ) {
			return array();
		}
		return array_map( 'strval', array_filter( (array) $ctx['value'], 'is_scalar' ) );
	}
}
