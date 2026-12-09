<?php
/**
 * Form appearance: presets, sanitization and CSS custom properties.
 *
 * @package Formline
 */

namespace Formline\Style;

defined( 'ABSPATH' ) || exit;

/**
 * The `style` object of a schema. A preset supplies defaults; keys the user changed override it.
 * The renderer turns the result into `--formline-*` variables and a few modifier classes, so the
 * front end stays a single static stylesheet.
 */
final class Style {

	const DEFAULT_PRESET = 'soft-card';

	const SPACINGS     = array( 'compact', 'comfortable', 'airy' );
	const FIELD_STYLES = array( 'filled', 'outline', 'underline' );
	const SHADOWS      = array( 'none', 'sm', 'md', 'lg' );
	const CONTAINERS   = array( 'none', 'card', 'split', 'background' );
	const HEADING_SIZE = array(
		'sm' => '1.25em',
		'md' => '1.6em',
		'lg' => '2.25em',
		'xl' => '3.25em',
	);
	const WEIGHTS      = array( 300, 400, 500, 600, 700 );

	/**
	 * Cached presets.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static $presets = null;

	/**
	 * Registered presets keyed by id: `{ id, title, style, pro? }`.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function presets() {
		if ( null === self::$presets ) {
			$presets = array();
			foreach ( (array) glob( FORMLINE_PLUGIN_DIR . 'assets/presets/*.json' ) as $file ) {
				$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
				if ( is_array( $data ) && ! empty( $data['id'] ) ) {
					$presets[ $data['id'] ] = $data;
				}
			}
			// Free presets first, then Pro ones (previewable in the free plugin, publishable with a plan).
			$order   = array( 'soft-card', 'minimal', 'outline', 'bold', 'glass', 'dark' );
			$ordered = array();
			foreach ( $order as $id ) {
				if ( isset( $presets[ $id ] ) ) {
					$ordered[ $id ] = $presets[ $id ];
				}
			}

			/**
			 * Filters the style presets. Each one: `{ id, title, style, pro? }`.
			 *
			 * @param array<string, array<string, mixed>> $presets Presets keyed by id.
			 */
			self::$presets = (array) apply_filters( 'formline_style_presets', $ordered + $presets );
		}
		return self::$presets;
	}

	/**
	 * Resets the preset cache. Intended for tests.
	 *
	 * @return void
	 */
	public static function reset() {
		self::$presets = null;
	}

	/**
	 * Base values every preset is merged onto.
	 *
	 * @return array<string, mixed>
	 */
	public static function base() {
		return array(
			'preset'        => self::DEFAULT_PRESET,
			'colors'        => array(
				'primary'    => '#2271B1',
				'text'       => '',
				'fieldBg'    => '#FFFFFF',
				'border'     => '#8C8F94',
				'background' => '',
				'heading'    => '',
				'fieldText'  => '',
			),
			'font'          => array(
				'family'        => 'inherit',
				'labelWeight'   => 600,
				'heading'       => 'inherit',
				'headingSize'   => 'md',
				'headingWeight' => 600,
				'headingCase'   => 'none',
				'controlsCase'  => 'none',
			),
			'radius'        => 6,
			'spacing'       => 'comfortable',
			'fieldStyle'    => 'outline',
			'labelPosition' => 'top',
			'align'         => 'left',
			'button'        => array(
				'width' => 'auto',
				'style' => 'solid',
				'align' => 'left',
				'shape' => 'default',
			),
			'container'     => array(
				'type'    => 'none',
				'shadow'  => 'none',
				'padding' => 0,
			),
		);
	}

	/**
	 * Sanitizes a raw `style` object. Only keys present are kept (they are the user's overrides).
	 *
	 * @param mixed $raw Raw style.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $raw ) {
		$raw   = is_array( $raw ) ? $raw : array();
		$clean = array();

		$preset          = isset( $raw['preset'] ) ? sanitize_key( $raw['preset'] ) : '';
		$clean['preset'] = isset( self::presets()[ $preset ] ) ? $preset : self::DEFAULT_PRESET;

		if ( isset( $raw['colors'] ) && is_array( $raw['colors'] ) ) {
			foreach ( array( 'primary', 'text', 'fieldBg', 'border', 'background', 'heading', 'fieldText' ) as $key ) {
				if ( isset( $raw['colors'][ $key ] ) ) {
					// Optional colors can be cleared back to "use the preset".
					if ( '' === $raw['colors'][ $key ] && in_array( $key, array( 'text', 'background', 'heading', 'fieldText' ), true ) ) {
						$clean['colors'][ $key ] = '';
						continue;
					}
					$color = self::color( $raw['colors'][ $key ] );
					if ( null !== $color ) {
						$clean['colors'][ $key ] = $color;
					}
				}
			}
		}
		if ( isset( $raw['font'] ) && is_array( $raw['font'] ) ) {
			foreach ( array( 'family', 'heading' ) as $key ) {
				if ( isset( $raw['font'][ $key ] ) ) {
					// Only "inherit" or a plain family name; never a URL or CSS fragment.
					$family                = preg_replace( '/[^A-Za-z0-9 \-]/', '', (string) $raw['font'][ $key ] );
					$clean['font'][ $key ] = '' !== trim( (string) $family ) ? trim( (string) $family ) : 'inherit';
				}
			}
			if ( isset( $raw['font']['labelWeight'] ) ) {
				$clean['font']['labelWeight'] = in_array( (int) $raw['font']['labelWeight'], array( 400, 500, 600, 700 ), true ) ? (int) $raw['font']['labelWeight'] : 600;
			}
			if ( isset( $raw['font']['headingWeight'] ) && in_array( (int) $raw['font']['headingWeight'], self::WEIGHTS, true ) ) {
				$clean['font']['headingWeight'] = (int) $raw['font']['headingWeight'];
			}
			$font = array();
			self::pick( $raw['font'], $font, 'headingSize', array_keys( self::HEADING_SIZE ) );
			self::pick( $raw['font'], $font, 'headingCase', array( 'none', 'upper' ) );
			self::pick( $raw['font'], $font, 'controlsCase', array( 'none', 'upper' ) );
			if ( $font ) {
				$clean['font'] = array_merge( isset( $clean['font'] ) ? $clean['font'] : array(), $font );
			}
		}
		if ( isset( $raw['radius'] ) && is_numeric( $raw['radius'] ) ) {
			$clean['radius'] = max( 0, min( 32, (int) $raw['radius'] ) );
		}
		self::pick( $raw, $clean, 'spacing', self::SPACINGS );
		self::pick( $raw, $clean, 'fieldStyle', self::FIELD_STYLES );
		self::pick( $raw, $clean, 'labelPosition', array( 'top', 'hidden' ) );
		self::pick( $raw, $clean, 'align', array( 'left', 'center' ) );

		if ( isset( $raw['button'] ) && is_array( $raw['button'] ) ) {
			$button = array();
			self::pick( $raw['button'], $button, 'width', array( 'full', 'auto' ) );
			self::pick( $raw['button'], $button, 'style', array( 'solid', 'outline' ) );
			self::pick( $raw['button'], $button, 'align', array( 'left', 'center', 'right' ) );
			self::pick( $raw['button'], $button, 'shape', array( 'default', 'pill' ) );
			if ( $button ) {
				$clean['button'] = $button;
			}
		}
		if ( isset( $raw['container'] ) && is_array( $raw['container'] ) ) {
			$container = array();
			self::pick( $raw['container'], $container, 'type', self::CONTAINERS );
			self::pick( $raw['container'], $container, 'shadow', self::SHADOWS );
			if ( isset( $raw['container']['padding'] ) && is_numeric( $raw['container']['padding'] ) ) {
				$container['padding'] = max( 0, min( 96, (int) $raw['container']['padding'] ) );
			}
			if ( $container ) {
				$clean['container'] = $container;
			}
		}

		return $clean;
	}

	/**
	 * The options of the free plugin: preset, primary color, corner radius and the theme font.
	 *
	 * @param array<string, mixed> $style Sanitized style.
	 * @return array<string, mixed>
	 */
	public static function free_subset( array $style ) {
		$free = array( 'preset' => $style['preset'] );
		if ( isset( $style['colors']['primary'] ) ) {
			$free['colors'] = array( 'primary' => $style['colors']['primary'] );
		}
		if ( isset( $style['radius'] ) ) {
			$free['radius'] = $style['radius'];
		}
		return $free;
	}

	/**
	 * Effective style: base ← preset ← user overrides.
	 *
	 * @param array<string, mixed> $style Sanitized style from the schema.
	 * @return array<string, mixed>
	 */
	public static function resolve( array $style ) {
		$presets = self::presets();
		$id      = isset( $style['preset'], $presets[ $style['preset'] ] ) ? $style['preset'] : self::DEFAULT_PRESET;
		$preset  = isset( $presets[ $id ]['style'] ) && is_array( $presets[ $id ]['style'] ) ? $presets[ $id ]['style'] : array();

		$resolved           = array_replace_recursive( self::base(), $preset, $style );
		$resolved['preset'] = $id;
		return $resolved;
	}

	/**
	 * CSS custom properties for a resolved style.
	 *
	 * @param array<string, mixed> $s Resolved style.
	 * @return array<string, string>
	 */
	public static function css_vars( array $s ) {
		$gaps    = array(
			'compact'     => '0.75rem',
			'comfortable' => '1.25rem',
			'airy'        => '1.75rem',
		);
		$shadows = array(
			'none' => 'none',
			'sm'   => '0 1px 3px rgba(0,0,0,.08)',
			'md'   => '0 1px 2px rgba(0,0,0,.05), 0 12px 32px -12px rgba(0,0,0,.18)',
			'lg'   => '0 2px 4px rgba(0,0,0,.06), 0 24px 60px -16px rgba(0,0,0,.28)',
		);

		$vars = array(
			'--formline-primary'           => $s['colors']['primary'],
			'--formline-primary-contrast'  => self::contrast( $s['colors']['primary'] ),
			'--formline-field-bg'          => $s['colors']['fieldBg'],
			'--formline-border'            => $s['colors']['border'],
			'--formline-radius'            => (int) $s['radius'] . 'px',
			'--formline-gap'               => $gaps[ $s['spacing'] ],
			'--formline-label-weight'      => (string) (int) $s['font']['labelWeight'],
			'--formline-shadow'            => $shadows[ $s['container']['shadow'] ],
			'--formline-container-padding' => (int) $s['container']['padding'] . 'px',
		);
		if ( '' !== $s['colors']['text'] ) {
			$vars['--formline-text'] = $s['colors']['text'];
		}
		if ( '' !== $s['colors']['background'] ) {
			$vars['--formline-surface'] = $s['colors']['background'];
		}
		if ( '' !== $s['colors']['heading'] ) {
			$vars['--formline-heading-color'] = $s['colors']['heading'];
		}
		if ( '' !== $s['colors']['fieldText'] ) {
			$vars['--formline-field-text'] = $s['colors']['fieldText'];
		}
		if ( 'inherit' !== $s['font']['family'] ) {
			$vars['--formline-font'] = self::font_stack( $s['font']['family'] );
		}
		if ( 'inherit' !== $s['font']['heading'] ) {
			$vars['--formline-heading-font'] = self::font_stack( $s['font']['heading'] );
		}
		$vars['--formline-heading-size']   = isset( self::HEADING_SIZE[ $s['font']['headingSize'] ] ) ? self::HEADING_SIZE[ $s['font']['headingSize'] ] : self::HEADING_SIZE['md'];
		$vars['--formline-heading-weight'] = (string) (int) $s['font']['headingWeight'];
		return $vars;
	}

	/**
	 * A font-family value for a chosen family. The fallback must be a generic family:
	 * `inherit` is not allowed inside a list and would void the whole declaration.
	 *
	 * @param string $family Family name (already sanitized).
	 * @return string
	 */
	public static function font_stack( $family ) {
		/**
		 * Filters the font stack of a chosen family (e.g. to fall back to a serif).
		 *
		 * @param string $stack  Default stack: the family, then sans-serif.
		 * @param string $family Family name.
		 */
		return (string) apply_filters( 'formline_font_stack', '"' . $family . '", sans-serif', $family );
	}

	/**
	 * Modifier classes for a resolved style.
	 *
	 * @param array<string, mixed> $s Resolved style.
	 * @return string[]
	 */
	public static function classes( array $s ) {
		$classes = array(
			'formline-preset-' . sanitize_html_class( $s['preset'] ),
			'formline-fields-' . $s['fieldStyle'],
			'formline-container-' . $s['container']['type'],
			'formline-button-' . $s['button']['width'],
			'formline-button-' . $s['button']['style'],
		);
		$flags   = array(
			'formline-labels-hidden'       => 'hidden' === $s['labelPosition'],
			'formline-text-center'         => 'center' === $s['align'],
			'formline-has-surface'         => '' !== $s['colors']['background'],
			'formline-heading-upper'       => 'upper' === $s['font']['headingCase'],
			// Chosen heading type beats the theme's h2 rules; untouched headings keep the theme's.
			'formline-heading-font'        => 'inherit' !== $s['font']['heading'],
			'formline-heading-sized'       => 'md' !== $s['font']['headingSize'] || 600 !== (int) $s['font']['headingWeight'],
			'formline-heading-colored'     => '' !== $s['colors']['heading'],
			'formline-controls-upper'      => 'upper' === $s['font']['controlsCase'],
			'formline-button-pill'         => 'pill' === $s['button']['shape'],
			'formline-button-align-center' => 'center' === $s['button']['align'],
			'formline-button-align-right'  => 'right' === $s['button']['align'],
		);
		foreach ( $flags as $class => $on ) {
			if ( $on ) {
				$classes[] = $class;
			}
		}
		return $classes;
	}

	/**
	 * Inline `style` attribute value with the variables.
	 *
	 * @param array<string, string> $vars Variables.
	 * @return string
	 */
	public static function inline( array $vars ) {
		$out = '';
		foreach ( $vars as $name => $value ) {
			$out .= $name . ':' . $value . ';';
		}
		return $out;
	}

	/**
	 * Validates a hex color (#RGB, #RRGGBB) or an rgb()/rgba() color.
	 *
	 * @param mixed $value Value.
	 * @return string|null Normalized color, or null when invalid.
	 */
	public static function color( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value ) ) {
			return strtoupper( $value );
		}
		if ( preg_match( '/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d+)\s*)?\)$/i', $value ) ) {
			return strtolower( $value );
		}
		return null;
	}

	/**
	 * Black or white text, whichever reads better on a background color.
	 *
	 * @param string $color Hex color (other formats fall back to white).
	 * @return string
	 */
	public static function contrast( $color ) {
		if ( ! preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $color, $m ) ) {
			return '#FFFFFF';
		}
		$hex               = 3 === strlen( $m[1] ) ? preg_replace( '/(.)/', '$1$1', $m[1] ) : $m[1];
		list( $r, $g, $b ) = array_map( 'hexdec', str_split( (string) $hex, 2 ) );
		// Relative luminance (sRGB approximation).
		$luminance = ( 0.2126 * $r + 0.7152 * $g + 0.0722 * $b ) / 255;
		return $luminance > 0.6 ? '#1C1B19' : '#FFFFFF';
	}

	/**
	 * Copies `$key` from `$from` to `$to` when its value is allowed.
	 *
	 * @param array<string, mixed> $from    Source.
	 * @param array<string, mixed> $to      Destination.
	 * @param string               $key     Key.
	 * @param string[]             $allowed Allowed values.
	 * @return void
	 */
	private static function pick( array $from, array &$to, $key, array $allowed ) {
		if ( isset( $from[ $key ] ) && in_array( $from[ $key ], $allowed, true ) ) {
			$to[ $key ] = $from[ $key ];
		}
	}
}
