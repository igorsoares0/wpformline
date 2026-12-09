<?php
/**
 * Base class for field types.
 *
 * @package Formline
 */

namespace Formline\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * A field type knows how to sanitize its definition (when the schema is saved),
 * render itself, and sanitize/validate a submitted value.
 *
 * Render context keys:
 * - `form_id` (int)    Form post ID.
 * - `uid`     (string) Unique prefix for HTML ids of this form instance.
 * - `value`   (mixed)  Pre-filled value, if any.
 */
abstract class AbstractField {

	/**
	 * Allowed column widths.
	 */
	const WIDTHS = array( '1/1', '1/2', '1/3', '2/3' );

	/**
	 * Field type slug, e.g. `text`.
	 *
	 * @return string
	 */
	abstract public function type();

	/**
	 * Human-readable name shown in the builder.
	 *
	 * @return string
	 */
	abstract public function title();

	/**
	 * Picker group: `basic`, `choice`, `layout` or `more`.
	 *
	 * @return string
	 */
	public function group() {
		return 'more';
	}

	/**
	 * Short monospace glyph shown in the builder instead of an icon (e.g. `@`).
	 *
	 * @return string
	 */
	public function glyph() {
		return '?';
	}

	/**
	 * One-sentence description shown in the field picker.
	 *
	 * @return string
	 */
	public function description() {
		return '';
	}

	/**
	 * Metadata the builder needs about this type.
	 *
	 * @return array<string, mixed>
	 */
	public function to_builder_meta() {
		return array(
			'type'        => $this->type(),
			'title'       => $this->title(),
			'group'       => $this->group(),
			'glyph'       => $this->glyph(),
			'description' => $this->description(),
			'hasValue'    => $this->has_value(),
		);
	}

	/**
	 * Renders the input control(s), without label/description/error wrappers.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 * @return string HTML.
	 */
	abstract protected function render_control( array $field, array $ctx );

	/**
	 * Whether the field collects a value. Layout-only fields (html, divider) return false.
	 *
	 * @return bool
	 */
	public function has_value() {
		return true;
	}

	/**
	 * Sanitizes the type-specific part of a field definition (called when the schema is saved).
	 * Common keys (id, type, name, label, …) are handled by the schema sanitizer.
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 * @return array<string, mixed> Sanitized type-specific keys.
	 */
	public function sanitize_definition( array $raw ) {
		unset( $raw );
		return array();
	}

	/**
	 * Returns problems in a (sanitized) field definition.
	 *
	 * @param array<string, mixed> $field Sanitized field definition.
	 * @return string[] Error messages.
	 */
	public function definition_errors( array $field ) {
		unset( $field );
		return array();
	}

	/**
	 * Sanitizes a submitted raw value.
	 *
	 * @param mixed                $raw   Raw value from the request.
	 * @param array<string, mixed> $field Field definition.
	 * @return mixed
	 */
	public function sanitize_value( $raw, array $field ) {
		unset( $field );
		return is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
	}

	/**
	 * Validates a sanitized, non-empty value. The required check happens before this is called.
	 *
	 * @param mixed                $value Sanitized value.
	 * @param array<string, mixed> $field Field definition.
	 * @return string|null Error message, or null when valid.
	 */
	public function validate_value( $value, array $field ) {
		unset( $value, $field );
		return null;
	}

	/**
	 * Whether a sanitized value counts as empty.
	 *
	 * @param mixed $value Sanitized value.
	 * @return bool
	 */
	public function is_empty( $value ) {
		return null === $value || '' === $value || array() === $value;
	}

	/**
	 * Formats a stored value for display (smart tags, exports).
	 *
	 * @param mixed                $value Stored value.
	 * @param array<string, mixed> $field Field definition.
	 * @return string Plain text.
	 */
	public function format_value( $value, array $field ) {
		unset( $field );
		if ( is_array( $value ) ) {
			return implode( ', ', array_map( 'strval', $value ) );
		}
		return (string) $value;
	}

	/**
	 * Renders the full field: wrapper, label, control, description and error slot.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 * @return string HTML.
	 */
	public function render( array $field, array $ctx ) {
		$classes = array(
			'formline-field',
			'formline-field--' . $this->type(),
			self::width_class( isset( $field['width'] ) ? $field['width'] : '1/1' ),
		);
		if ( ! empty( $field['cssClass'] ) ) {
			$classes[] = $field['cssClass'];
		}

		$html  = sprintf(
			'<div class="%s" data-formline-field="%s">',
			esc_attr( implode( ' ', $classes ) ),
			esc_attr( $field['id'] )
		);
		$html .= $this->render_label( $field, $ctx );
		$html .= $this->render_control( $field, $ctx );
		$html .= $this->render_description( $field, $ctx );
		if ( $this->has_value() ) {
			$html .= sprintf(
				'<p class="formline-error" id="%s" hidden></p>',
				esc_attr( self::html_id( $field, $ctx, 'error' ) )
			);
		}
		$html .= '</div>';

		return $html;
	}

	/**
	 * Renders the `<label>`. Choice groups override this with a fieldset legend.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 * @return string HTML.
	 */
	protected function render_label( array $field, array $ctx ) {
		if ( ! $this->has_value() || '' === (string) ( isset( $field['label'] ) ? $field['label'] : '' ) ) {
			return '';
		}
		return sprintf(
			'<label class="formline-label" for="%s">%s%s</label>',
			esc_attr( self::html_id( $field, $ctx ) ),
			esc_html( $field['label'] ),
			self::required_marker( $field )
		);
	}

	/**
	 * Renders the help text below the control.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 * @return string HTML.
	 */
	protected function render_description( array $field, array $ctx ) {
		if ( empty( $field['description'] ) ) {
			return '';
		}
		return sprintf(
			'<p class="formline-description" id="%s">%s</p>',
			esc_attr( self::html_id( $field, $ctx, 'desc' ) ),
			esc_html( $field['description'] )
		);
	}

	/**
	 * Common attributes for a single input element (id, name, required, aria-*).
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 * @return array<string, string|bool>
	 */
	protected function base_attributes( array $field, array $ctx ) {
		$describedby = array( self::html_id( $field, $ctx, 'error' ) );
		if ( ! empty( $field['description'] ) ) {
			array_unshift( $describedby, self::html_id( $field, $ctx, 'desc' ) );
		}

		$attrs = array(
			'id'               => self::html_id( $field, $ctx ),
			'name'             => self::input_name( $field ),
			'class'            => 'formline-input',
			'aria-describedby' => implode( ' ', $describedby ),
		);
		if ( ! empty( $field['required'] ) ) {
			$attrs['required'] = true;
		}
		$placeholder = self::placeholder( $field, $ctx );
		if ( '' !== $placeholder ) {
			$attrs['placeholder'] = $placeholder;
		}
		return $attrs;
	}

	/**
	 * The placeholder: the field's own, or its label when the form hides labels.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 * @return string
	 */
	protected static function placeholder( array $field, array $ctx ) {
		if ( ! empty( $field['placeholder'] ) ) {
			return (string) $field['placeholder'];
		}
		if ( isset( $ctx['labels'] ) && 'hidden' === $ctx['labels'] && ! empty( $field['label'] ) ) {
			return (string) $field['label'];
		}
		return '';
	}

	/**
	 * Builds an HTML attribute string. `true` renders a boolean attribute, `false`/null are skipped.
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @return string
	 */
	protected static function attributes( array $attrs ) {
		$out = '';
		foreach ( $attrs as $name => $value ) {
			if ( null === $value || false === $value ) {
				continue;
			}
			if ( true === $value ) {
				$out .= ' ' . esc_attr( $name );
				continue;
			}
			$out .= sprintf( ' %s="%s"', esc_attr( $name ), esc_attr( (string) $value ) );
		}
		return $out;
	}

	/**
	 * The `name` attribute for a field. Values are keyed by the immutable field id.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @return string
	 */
	protected static function input_name( array $field ) {
		return 'formline[' . $field['id'] . ']';
	}

	/**
	 * HTML id for a field element.
	 *
	 * @param array<string, mixed> $field  Field definition.
	 * @param array<string, mixed> $ctx    Render context.
	 * @param string               $suffix Optional suffix (error, desc, option index).
	 * @return string
	 */
	protected static function html_id( array $field, array $ctx, $suffix = '' ) {
		$uid = isset( $ctx['uid'] ) ? $ctx['uid'] : 'formline';
		return $uid . '-' . $field['id'] . ( '' !== $suffix ? '-' . $suffix : '' );
	}

	/**
	 * Visual marker for required fields (hidden from screen readers, which get `required`).
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @return string
	 */
	protected static function required_marker( array $field ) {
		return empty( $field['required'] ) ? '' : '<span class="formline-required" aria-hidden="true">*</span>';
	}

	/**
	 * CSS class for a column width, e.g. `1/2` → `formline-w-1-2`.
	 *
	 * @param string $width Width value.
	 * @return string
	 */
	public static function width_class( $width ) {
		if ( ! in_array( $width, self::WIDTHS, true ) ) {
			$width = '1/1';
		}
		return 'formline-w-' . str_replace( '/', '-', $width );
	}

	/**
	 * Casts a definition value to a nullable number.
	 *
	 * @param array<string, mixed> $raw Raw definition.
	 * @param string               $key Key.
	 * @return float|int|null
	 */
	protected static function number_or_null( array $raw, $key ) {
		if ( ! isset( $raw[ $key ] ) || '' === $raw[ $key ] || ! is_numeric( $raw[ $key ] ) ) {
			return null;
		}
		return $raw[ $key ] + 0;
	}

	/**
	 * Casts a definition value to a nullable non-negative integer.
	 *
	 * @param array<string, mixed> $raw Raw definition.
	 * @param string               $key Key.
	 * @return int|null
	 */
	protected static function int_or_null( array $raw, $key ) {
		$number = self::number_or_null( $raw, $key );
		return null === $number ? null : max( 0, (int) $number );
	}
}
