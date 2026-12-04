<?php
/**
 * Smart tag parser: `{field:name}`, `{all_fields}`, `{admin_email}`…
 *
 * @package Formline
 */

namespace Formline\Render;

use Formline\Plugin;
use Formline\Schema\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Single parser for every place that accepts smart tags. Tag callbacks return plain text;
 * the parser escapes it for the destination (`html`, `text` or `url`).
 *
 * Context keys:
 * - `schema`   (Schema|null)          Form schema.
 * - `values`   (array<string, mixed>) Submitted values keyed by field id.
 * - `entry_id` (int)                  Entry id.
 * - `page_url` (string)               Page the form was submitted from.
 */
final class SmartTags {

	/**
	 * Replaces smart tags in a string.
	 *
	 * @param string               $text    Text with tags.
	 * @param array<string, mixed> $context Context.
	 * @param string               $escape  `html`, `text` or `url`.
	 * @return string
	 */
	public static function replace( $text, array $context, $escape = 'html' ) {
		$text = (string) $text;
		if ( false === strpos( $text, '{' ) ) {
			return $text;
		}

		$tags = self::tags();

		return (string) preg_replace_callback(
			'/\{([a-z_]+)(?::([a-z0-9_]+))?\}/',
			static function ( $m ) use ( $tags, $context, $escape ) {
				$tag = $m[1];
				$arg = isset( $m[2] ) ? $m[2] : '';

				if ( 'all_fields' === $tag && 'html' === $escape ) {
					return self::all_fields_html( $context );
				}
				if ( ! isset( $tags[ $tag ] ) || ! is_callable( $tags[ $tag ] ) ) {
					return $m[0];
				}

				$value = (string) call_user_func( $tags[ $tag ], $arg, $context );
				return self::escape( $value, $escape );
			},
			$text
		);
	}

	/**
	 * Builds the context available while rendering (no submission yet).
	 *
	 * @param array<string, mixed> $render_ctx Render context.
	 * @return array<string, mixed>
	 */
	public static function context_for_render( array $render_ctx ) {
		return array(
			'schema'   => isset( $render_ctx['schema'] ) ? $render_ctx['schema'] : null,
			'values'   => array(),
			'entry_id' => 0,
			'page_url' => isset( $render_ctx['page_url'] ) ? $render_ctx['page_url'] : self::current_url(),
		);
	}

	/**
	 * Registered tags: name => callable( string $arg, array $context ): string.
	 *
	 * @return array<string, callable>
	 */
	public static function tags() {
		$tags = array(
			'field'       => array( __CLASS__, 'tag_field' ),
			'all_fields'  => array( __CLASS__, 'all_fields_text' ),
			'admin_email' => static function () {
				return (string) get_option( 'admin_email' );
			},
			'site_name'   => static function () {
				return wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
			},
			'page_url'    => static function ( $arg, $context ) {
				return isset( $context['page_url'] ) ? (string) $context['page_url'] : '';
			},
			'entry_id'    => static function ( $arg, $context ) {
				return ! empty( $context['entry_id'] ) ? (string) (int) $context['entry_id'] : '';
			},
			'date'        => static function () {
				return (string) wp_date( (string) get_option( 'date_format' ) );
			},
		);

		/**
		 * Filters the available smart tags. Callbacks receive ( string $arg, array $context ) and return plain text.
		 *
		 * @param array<string, callable> $tags Tags.
		 */
		return apply_filters( 'formline_smart_tags', $tags );
	}

	/**
	 * `{field:name}`.
	 *
	 * @param string               $name    Field name.
	 * @param array<string, mixed> $context Context.
	 * @return string
	 */
	public static function tag_field( $name, array $context ) {
		if ( empty( $context['schema'] ) || ! $context['schema'] instanceof Schema ) {
			return '';
		}
		$field = $context['schema']->field_by_name( $name );
		if ( ! $field || ! isset( $context['values'][ $field['id'] ] ) ) {
			return '';
		}
		return self::format( $field, $context['values'][ $field['id'] ] );
	}

	/**
	 * `{all_fields}` as plain text, one "Label: value" per line.
	 *
	 * @param string               $arg     Unused.
	 * @param array<string, mixed> $context Context.
	 * @return string
	 */
	public static function all_fields_text( $arg, array $context ) {
		$lines = array();
		foreach ( self::filled_fields( $context ) as $row ) {
			$lines[] = $row['label'] . ': ' . $row['value'];
		}
		return implode( "\n", $lines );
	}

	/**
	 * `{all_fields}` as an HTML table.
	 *
	 * @param array<string, mixed> $context Context.
	 * @return string
	 */
	private static function all_fields_html( array $context ) {
		$rows = self::filled_fields( $context );
		if ( ! $rows ) {
			return '';
		}
		$html = '<table class="formline-all-fields" role="presentation">';
		foreach ( $rows as $row ) {
			$html .= sprintf(
				'<tr><th scope="row" style="text-align:left;padding:4px 12px 4px 0;vertical-align:top">%s</th><td style="padding:4px 0">%s</td></tr>',
				esc_html( $row['label'] ),
				nl2br( esc_html( $row['value'] ) )
			);
		}
		return $html . '</table>';
	}

	/**
	 * Fields with a non-empty value, as label/value pairs.
	 *
	 * @param array<string, mixed> $context Context.
	 * @return array<int, array{label: string, value: string}>
	 */
	private static function filled_fields( array $context ) {
		if ( empty( $context['schema'] ) || ! $context['schema'] instanceof Schema || empty( $context['values'] ) ) {
			return array();
		}
		$rows = array();
		foreach ( $context['schema']->fields() as $field ) {
			if ( ! isset( $context['values'][ $field['id'] ] ) || 'hidden' === $field['type'] ) {
				continue;
			}
			$value = self::format( $field, $context['values'][ $field['id'] ] );
			if ( '' === $value ) {
				continue;
			}
			$rows[] = array(
				'label' => '' !== $field['label'] ? $field['label'] : $field['name'],
				'value' => $value,
			);
		}
		return $rows;
	}

	/**
	 * Formats a value through its field type.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param mixed                $value Value.
	 * @return string
	 */
	private static function format( array $field, $value ) {
		$type = Plugin::instance()->fields()->get( $field['type'] );
		if ( $type ) {
			return $type->format_value( $value, $field );
		}
		return is_array( $value ) ? implode( ', ', $value ) : (string) $value;
	}

	/**
	 * Escapes a replacement for its destination.
	 *
	 * @param string $value  Plain text.
	 * @param string $escape `html`, `text` or `url`.
	 * @return string
	 */
	private static function escape( $value, $escape ) {
		switch ( $escape ) {
			case 'html':
				return esc_html( $value );
			case 'url':
				return rawurlencode( $value );
			default:
				// Plain text (subjects, hidden values): strip line breaks that could inject headers.
				return trim( (string) preg_replace( '/[\r\n]+/', ' ', $value ) );
		}
	}

	/**
	 * URL of the current request.
	 *
	 * @return string
	 */
	public static function current_url() {
		if ( empty( $_SERVER['HTTP_HOST'] ) || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return home_url( '/' );
		}
		$host = sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) );
		$uri  = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		return esc_url_raw( ( is_ssl() ? 'https://' : 'http://' ) . $host . $uri );
	}
}
