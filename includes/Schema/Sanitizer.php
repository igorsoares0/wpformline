<?php
/**
 * Sanitizes and validates a schema before it is saved.
 *
 * @package Formline
 */

namespace Formline\Schema;

use Formline\Fields\AbstractField;
use Formline\Plan;
use Formline\Plugin;
use Formline\Style\Style;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Turns untrusted JSON (REST, WP-CLI) into a clean schema, or a WP_Error listing every problem.
 * Unknown keys are dropped; extensions can keep theirs with the `formline_sanitize_schema` filter.
 */
final class Sanitizer {

	/**
	 * Field types registry.
	 *
	 * @var FieldRegistry
	 */
	private $registry;

	/**
	 * Problems found, as `[ 'path' => 'fields.0.name', 'message' => '…' ]`.
	 *
	 * @var array<int, array{path: string, message: string}>
	 */
	private $errors = array();

	/**
	 * Constructor.
	 *
	 * @param FieldRegistry|null $registry Field registry (defaults to the plugin's).
	 */
	public function __construct( $registry = null ) {
		$this->registry = $registry ? $registry : Plugin::instance()->fields();
	}

	/**
	 * Default form settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings() {
		return array(
			'submitLabel'   => __( 'Send', 'formline' ),
			'layout'        => 'stacked',
			'cssClass'      => '',
			// Full-screen page at /{base}/{slug}.
			'formPage'      => array(
				'enabled' => true,
				'noindex' => true,
			),
			// Challenge provider: none, turnstile or recaptcha. Keys live in global settings.
			'challenge'     => 'none',
			// For the next three, null means "use the global setting".
			// spamAction is discard or mark; retentionDays 0 keeps entries forever.
			'rateLimit'     => null,
			'spamAction'    => null,
			'retentionDays' => null,
		);
	}

	/**
	 * Default confirmation.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_confirmation() {
		return array(
			'type'        => 'message',
			'message'     => __( 'Thanks! Your submission has been received.', 'formline' ),
			'redirectUrl' => '',
		);
	}

	/**
	 * Sanitizes a raw schema.
	 *
	 * @param mixed $raw Decoded JSON.
	 * @return array<string, mixed>|WP_Error Clean schema, or an error with `data.errors`.
	 */
	public function sanitize( $raw ) {
		$this->errors = array();

		if ( ! is_array( $raw ) ) {
			$this->add_error( '', __( 'The schema must be a JSON object.', 'formline' ) );
			return $this->to_error();
		}

		$raw = Migrator::migrate( $raw );

		$clean = array(
			'version'       => Migrator::CURRENT_VERSION,
			'settings'      => $this->sanitize_settings( isset( $raw['settings'] ) ? $raw['settings'] : array() ),
			'fields'        => $this->sanitize_fields( isset( $raw['fields'] ) ? $raw['fields'] : array() ),
			'notifications' => $this->sanitize_notifications( isset( $raw['notifications'] ) ? $raw['notifications'] : array() ),
			'confirmation'  => $this->sanitize_confirmation( isset( $raw['confirmation'] ) ? $raw['confirmation'] : array() ),
			'style'         => $this->sanitize_style( isset( $raw['style'] ) ? $raw['style'] : array() ),
		);

		/**
		 * Filters the sanitized schema. Extensions use it to keep and sanitize their own keys.
		 *
		 * @param array<string, mixed> $clean Sanitized schema.
		 * @param array<string, mixed> $raw   Raw (migrated) schema. Untrusted.
		 */
		$clean = apply_filters( 'formline_sanitize_schema', $clean, $raw );

		if ( $this->errors ) {
			return $this->to_error();
		}
		return $clean;
	}

	/**
	 * Sanitizes form settings.
	 *
	 * @param mixed $raw Raw settings.
	 * @return array<string, mixed>
	 */
	private function sanitize_settings( $raw ) {
		$raw      = is_array( $raw ) ? $raw : array();
		$defaults = self::default_settings();

		$layout = isset( $raw['layout'] ) ? sanitize_key( $raw['layout'] ) : '';

		$page = isset( $raw['formPage'] ) && is_array( $raw['formPage'] ) ? $raw['formPage'] : array();

		return array(
			'submitLabel'   => isset( $raw['submitLabel'] ) && '' !== trim( (string) $raw['submitLabel'] )
				? sanitize_text_field( (string) $raw['submitLabel'] )
				: $defaults['submitLabel'],
			'layout'        => '' !== $layout ? $layout : $defaults['layout'],
			'cssClass'      => isset( $raw['cssClass'] ) ? self::sanitize_classes( $raw['cssClass'] ) : '',
			'formPage'      => array(
				'enabled' => isset( $page['enabled'] ) ? (bool) $page['enabled'] : $defaults['formPage']['enabled'],
				'noindex' => isset( $page['noindex'] ) ? (bool) $page['noindex'] : $defaults['formPage']['noindex'],
			),
			'challenge'     => isset( $raw['challenge'] ) && in_array( $raw['challenge'], array( 'none', 'turnstile', 'recaptcha' ), true ) ? $raw['challenge'] : 'none',
			'rateLimit'     => self::nullable_int( $raw, 'rateLimit', 0, 1000 ),
			'spamAction'    => isset( $raw['spamAction'] ) && in_array( $raw['spamAction'], array( 'discard', 'mark' ), true ) ? $raw['spamAction'] : null,
			'retentionDays' => self::nullable_int( $raw, 'retentionDays', 0, 3650 ),
		);
	}

	/**
	 * Sanitizes the field list.
	 *
	 * @param mixed $raw Raw fields.
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_fields( $raw ) {
		if ( ! is_array( $raw ) ) {
			$this->add_error( 'fields', __( 'fields must be an array.', 'formline' ) );
			return array();
		}

		$fields = array();
		$ids    = array();
		$names  = array();

		foreach ( array_values( $raw ) as $index => $item ) {
			$path = 'fields.' . $index;
			if ( ! is_array( $item ) ) {
				$this->add_error( $path, __( 'Each field must be an object.', 'formline' ) );
				continue;
			}

			$type = isset( $item['type'] ) ? (string) $item['type'] : '';
			$impl = $this->registry->get( $type );
			if ( ! $impl ) {
				/* translators: %s: field type. */
				$this->add_error( $path . '.type', sprintf( __( 'Unknown field type "%s".', 'formline' ), $type ) );
				continue;
			}

			$field = $this->sanitize_common( $item, $impl, $path );

			if ( isset( $ids[ $field['id'] ] ) ) {
				/* translators: %s: field id. */
				$this->add_error( $path . '.id', sprintf( __( 'Duplicate field id "%s".', 'formline' ), $field['id'] ) );
			}
			$ids[ $field['id'] ] = true;

			if ( '' !== $field['name'] ) {
				if ( isset( $names[ $field['name'] ] ) ) {
					if ( isset( $item['name'] ) && '' !== $item['name'] ) {
						/* translators: %s: field name. */
						$this->add_error( $path . '.name', sprintf( __( 'Duplicate field name "%s".', 'formline' ), $field['name'] ) );
					} else {
						$field['name'] = self::unique_name( $field['name'], $names );
					}
				}
				$names[ $field['name'] ] = true;
			}

			$field = array_merge( $field, $impl->sanitize_definition( $item ) );

			/**
			 * Filters one sanitized field. Extensions keep and sanitize their own keys here (e.g. conditions).
			 *
			 * @param array<string, mixed> $field Sanitized field.
			 * @param array<string, mixed> $item  Raw field. Untrusted.
			 * @param AbstractField        $impl  Field type.
			 */
			$field = (array) apply_filters( 'formline_sanitize_field', $field, $item, $impl );
			foreach ( $impl->definition_errors( $field ) as $message ) {
				$this->add_error( $path, $message );
			}

			$fields[] = $field;
		}

		return $fields;
	}

	/**
	 * Sanitizes keys shared by every field.
	 *
	 * @param array<string, mixed> $item Raw field.
	 * @param AbstractField        $impl Field type.
	 * @param string               $path Error path.
	 * @return array<string, mixed>
	 */
	private function sanitize_common( array $item, AbstractField $impl, $path ) {
		$id = isset( $item['id'] ) ? (string) $item['id'] : '';
		if ( '' === $id ) {
			// Hand-written JSON may omit ids; the builder always sends them.
			$id = 'f_' . strtolower( wp_generate_password( 6, false, false ) );
		} elseif ( ! preg_match( '/^f_[a-z0-9]{1,30}$/', $id ) ) {
			/* translators: %s: field id. */
			$this->add_error( $path . '.id', sprintf( __( 'Invalid field id "%s". Use "f_" followed by lowercase letters or digits.', 'formline' ), $id ) );
		}

		$label = isset( $item['label'] ) && is_scalar( $item['label'] ) ? sanitize_text_field( (string) $item['label'] ) : '';

		$name = '';
		if ( $impl->has_value() ) {
			if ( isset( $item['name'] ) && '' !== $item['name'] ) {
				$name = (string) $item['name'];
				if ( ! preg_match( '/^[a-z][a-z0-9_]{0,63}$/', $name ) ) {
					/* translators: %s: field name. */
					$this->add_error( $path . '.name', sprintf( __( 'Invalid field name "%s". Use lowercase letters, digits and underscores, starting with a letter.', 'formline' ), $name ) );
				}
			} else {
				$name = self::name_from_label( '' !== $label ? $label : $impl->type() );
			}
		}

		$width = isset( $item['width'] ) ? (string) $item['width'] : '1/1';
		if ( ! in_array( $width, AbstractField::WIDTHS, true ) ) {
			/* translators: %s: width value. */
			$this->add_error( $path . '.width', sprintf( __( 'Invalid width "%s". Use 1/1, 1/2, 1/3 or 2/3.', 'formline' ), $width ) );
		}

		$field = array(
			'id'    => $id,
			'type'  => $impl->type(),
			'name'  => $name,
			'label' => $label,
			'width' => $width,
		);

		if ( $impl->has_value() ) {
			$field['required']     = ! empty( $item['required'] );
			$field['placeholder']  = isset( $item['placeholder'] ) && is_scalar( $item['placeholder'] ) ? sanitize_text_field( (string) $item['placeholder'] ) : '';
			$field['description']  = isset( $item['description'] ) && is_scalar( $item['description'] ) ? sanitize_text_field( (string) $item['description'] ) : '';
			$field['defaultValue'] = isset( $item['defaultValue'] ) && is_scalar( $item['defaultValue'] ) ? sanitize_text_field( (string) $item['defaultValue'] ) : '';
		}
		$field['cssClass'] = isset( $item['cssClass'] ) ? self::sanitize_classes( $item['cssClass'] ) : '';

		return $field;
	}

	/**
	 * Sanitizes notifications. Sending them arrives in phase 3; the data is kept so nothing is lost.
	 *
	 * @param mixed $raw Raw notifications.
	 * @return array<int, array<string, mixed>>
	 */
	private function sanitize_notifications( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		/**
		 * Filters how many notifications a form may have. The free plugin sends two: a team alert
		 * and a copy to the person who answered.
		 *
		 * @param int $max Maximum notifications.
		 */
		$max = max( 1, (int) apply_filters( 'formline_max_notifications', 2 ) );

		$out = array();
		foreach ( array_slice( array_values( $raw ), 0, $max ) as $index => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$out[] = array(
				'id'      => isset( $item['id'] ) ? sanitize_key( $item['id'] ) : 'n' . ( $index + 1 ),
				'enabled' => ! isset( $item['enabled'] ) || ! empty( $item['enabled'] ),
				'to'      => isset( $item['to'] ) ? sanitize_text_field( (string) $item['to'] ) : '{admin_email}',
				'replyTo' => isset( $item['replyTo'] ) ? sanitize_text_field( (string) $item['replyTo'] ) : '',
				'subject' => isset( $item['subject'] ) ? sanitize_text_field( (string) $item['subject'] ) : '',
				'body'    => isset( $item['body'] ) ? wp_kses_post( (string) $item['body'] ) : '{all_fields}',
			);
		}
		return $out;
	}

	/**
	 * Sanitizes the confirmation.
	 *
	 * @param mixed $raw Raw confirmation.
	 * @return array<string, mixed>
	 */
	private function sanitize_confirmation( $raw ) {
		$raw      = is_array( $raw ) ? $raw : array();
		$defaults = self::default_confirmation();

		$type = isset( $raw['type'] ) && 'redirect' === $raw['type'] ? 'redirect' : 'message';
		$url  = isset( $raw['redirectUrl'] ) ? self::sanitize_url_with_tags( (string) $raw['redirectUrl'] ) : '';

		if ( 'redirect' === $type && '' === $url ) {
			$this->add_error( 'confirmation.redirectUrl', __( 'A redirect confirmation needs a valid http(s) URL.', 'formline' ) );
		}

		return array(
			'type'        => $type,
			'message'     => isset( $raw['message'] ) && '' !== trim( (string) $raw['message'] ) ? wp_kses_post( (string) $raw['message'] ) : $defaults['message'],
			'redirectUrl' => $url,
		);
	}

	/**
	 * Sanitizes the style. Without a paid plan only the free options are kept, and Pro presets
	 * (which can be previewed freely in the builder) can't be published.
	 *
	 * @param mixed $raw Raw style.
	 * @return array<string, mixed>
	 */
	private function sanitize_style( $raw ) {
		$style = Style::sanitize( $raw );
		if ( Plan::is_pro() ) {
			return $style;
		}
		$presets = Style::presets();
		if ( ! empty( $presets[ $style['preset'] ]['pro'] ) ) {
			$this->add_error(
				'style.preset',
				/* translators: %s: preset name. */
				sprintf( __( '“%s” is a Pro preset. Choose a free preset to update the form, or upgrade to publish with it.', 'formline' ), $presets[ $style['preset'] ]['title'] )
			);
		}
		return Style::free_subset( $style );
	}

	/**
	 * Integer within bounds, or null when missing/empty (meaning "use the global setting").
	 *
	 * @param array<string, mixed> $raw Raw settings.
	 * @param string               $key Key.
	 * @param int                  $min Minimum.
	 * @param int                  $max Maximum.
	 * @return int|null
	 */
	private static function nullable_int( array $raw, $key, $min, $max ) {
		if ( ! isset( $raw[ $key ] ) || '' === $raw[ $key ] || ! is_numeric( $raw[ $key ] ) ) {
			return null;
		}
		return max( $min, min( $max, (int) $raw[ $key ] ) );
	}

	/**
	 * Records a problem.
	 *
	 * @param string $path    Dotted path to the offending key.
	 * @param string $message Message.
	 * @return void
	 */
	private function add_error( $path, $message ) {
		$this->errors[] = array(
			'path'    => $path,
			'message' => $message,
		);
	}

	/**
	 * Builds the WP_Error for the recorded problems.
	 *
	 * @return WP_Error
	 */
	private function to_error() {
		$lines = array();
		foreach ( $this->errors as $error ) {
			$lines[] = ( '' !== $error['path'] ? $error['path'] . ': ' : '' ) . $error['message'];
		}
		return new WP_Error(
			'formline_invalid_schema',
			/* translators: %s: list of problems. */
			sprintf( __( 'Invalid form schema: %s', 'formline' ), implode( ' ', $lines ) ),
			array(
				'status' => 400,
				'errors' => $this->errors,
			)
		);
	}

	/**
	 * Derives a field name from its label, e.g. "Full name" → `full_name`.
	 *
	 * @param string $label Label.
	 * @return string
	 */
	private static function name_from_label( $label ) {
		$name = str_replace( '-', '_', sanitize_title( remove_accents( $label ) ) );
		$name = preg_replace( '/[^a-z0-9_]/', '', $name );
		$name = substr( (string) $name, 0, 48 );
		if ( '' === $name || ! preg_match( '/^[a-z]/', $name ) ) {
			$name = 'field_' . $name;
		}
		return rtrim( $name, '_' );
	}

	/**
	 * Appends `_2`, `_3`… until the name is unused.
	 *
	 * @param string              $name  Base name.
	 * @param array<string, bool> $taken Names in use.
	 * @return string
	 */
	private static function unique_name( $name, array $taken ) {
		$i = 2;
		while ( isset( $taken[ $name . '_' . $i ] ) ) {
			++$i;
		}
		return $name . '_' . $i;
	}

	/**
	 * Sanitizes an http(s) URL that may contain smart tags. esc_url_raw() strips `{}`,
	 * so tags are swapped for placeholders first and restored afterwards.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function sanitize_url_with_tags( $url ) {
		$tags = array();
		$url  = (string) preg_replace_callback(
			'/\{[a-z_]+(?::[a-z0-9_]+)?\}/',
			static function ( $m ) use ( &$tags ) {
				$key          = 'fbtag' . count( $tags ) . 'x';
				$tags[ $key ] = $m[0];
				return $key;
			},
			$url
		);
		$url  = esc_url_raw( $url, array( 'http', 'https' ) );
		return strtr( $url, $tags );
	}

	/**
	 * Sanitizes a space-separated list of CSS classes.
	 *
	 * @param mixed $classes Classes.
	 * @return string
	 */
	private static function sanitize_classes( $classes ) {
		if ( ! is_string( $classes ) ) {
			return '';
		}
		$list = array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', $classes ) ) );
		return implode( ' ', $list );
	}
}
