<?php
/**
 * Conversational mode: one question per screen, welcome and ending screens, media per question
 * and jump logic.
 *
 * Schema:
 *   settings.mode: "classic" | "conversational"
 *   welcome:  { enabled, title, text, button }
 *   endings:  [ { id: "ending_x", title, text, redirectUrl } ]   (the first one is the default)
 *   field.media: { type: "image"|"video", image: {…}, url, layout: above|split-left|split-right|background }
 *   field.logic: [ { if: { match, rules }, goTo: "<later field id>" | "<ending id>" } ]
 *
 * The server replays the path with the answers it received: only fields on that path are
 * validated and stored, and the ending is chosen the same way the browser chose it.
 *
 * @package Formline
 */

namespace Formline\Pro;

use Formline\Fields\Image;
use Formline\Render\SmartTags;
use Formline\Schema\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Conversational module.
 */
final class Conversational {

	const LAYOUTS     = array( 'above', 'split-left', 'split-right', 'background' );
	const SKIP_TYPES  = array( 'hidden', 'page_break' );
	const VIDEO_HOSTS = array( 'youtube.com', 'www.youtube.com', 'youtu.be', 'vimeo.com', 'www.vimeo.com', 'player.vimeo.com' );

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'formline_sanitize_field', array( __CLASS__, 'sanitize_field' ), 10, 2 );
		add_filter( 'formline_sanitize_schema', array( __CLASS__, 'sanitize_schema' ), 30, 2 );
		add_filter( 'formline_submission_fields', array( __CLASS__, 'path_fields' ), 20, 3 );
		add_filter( 'formline_confirmation', array( __CLASS__, 'ending_confirmation' ), 15, 3 );
		add_filter( 'formline_form_html', array( __CLASS__, 'render' ), 30, 3 );
	}

	/**
	 * Whether a schema is in conversational mode.
	 *
	 * @param Schema $schema Schema.
	 * @return bool
	 */
	public static function is_on( Schema $schema ) {
		$settings = $schema->settings();
		return isset( $settings['mode'] ) && 'conversational' === $settings['mode'];
	}

	/**
	 * Keeps a field's media and jump rules (targets are checked once the whole form is known).
	 *
	 * @param array<string, mixed> $field Sanitized field.
	 * @param array<string, mixed> $raw   Raw field.
	 * @return array<string, mixed>
	 */
	public static function sanitize_field( $field, $raw ) {
		$media = isset( $raw['media'] ) && is_array( $raw['media'] ) ? $raw['media'] : null;
		if ( $media ) {
			$layout = isset( $media['layout'] ) && in_array( $media['layout'], self::LAYOUTS, true ) ? $media['layout'] : 'above';
			if ( isset( $media['type'] ) && 'video' === $media['type'] ) {
				$url = isset( $media['url'] ) ? esc_url_raw( (string) $media['url'], array( 'https' ) ) : '';
				if ( '' !== $url && in_array( wp_parse_url( $url, PHP_URL_HOST ), self::VIDEO_HOSTS, true ) ) {
					$field['media'] = array(
						'type'   => 'video',
						'url'    => $url,
						// Videos can't sit behind text.
						'layout' => 'background' === $layout ? 'above' : $layout,
					);
				}
			} else {
				$image = Image::sanitize_image( isset( $media['image'] ) ? $media['image'] : null );
				if ( $image ) {
					$field['media'] = array(
						'type'   => 'image',
						'image'  => $image,
						'layout' => $layout,
					);
				}
			}
		}

		$logic = array();
		foreach ( isset( $raw['logic'] ) && is_array( $raw['logic'] ) ? $raw['logic'] : array() as $rule ) {
			$conditions = Conditions::sanitize( isset( $rule['if'] ) ? array_merge( (array) $rule['if'], array( 'action' => 'show' ) ) : null );
			$goto       = isset( $rule['goTo'] ) ? sanitize_key( $rule['goTo'] ) : '';
			if ( $conditions && '' !== $goto ) {
				unset( $conditions['action'] );
				$logic[] = array(
					'if'   => $conditions,
					'goTo' => $goto,
				);
			}
		}
		if ( $logic ) {
			$field['logic'] = array_slice( $logic, 0, 20 );
		}
		return $field;
	}

	/**
	 * Keeps mode, welcome and endings; drops jump rules that go backwards or nowhere.
	 *
	 * @param array<string, mixed> $clean Sanitized schema.
	 * @param array<string, mixed> $raw   Raw schema.
	 * @return array<string, mixed>
	 */
	public static function sanitize_schema( $clean, $raw ) {
		$mode                      = isset( $raw['settings']['mode'] ) && 'conversational' === $raw['settings']['mode'] ? 'conversational' : 'classic';
		$clean['settings']['mode'] = $mode;

		$welcome          = isset( $raw['welcome'] ) && is_array( $raw['welcome'] ) ? $raw['welcome'] : array();
		$clean['welcome'] = array(
			'enabled' => ! empty( $welcome['enabled'] ),
			'title'   => isset( $welcome['title'] ) ? sanitize_text_field( (string) $welcome['title'] ) : '',
			'text'    => isset( $welcome['text'] ) ? sanitize_textarea_field( (string) $welcome['text'] ) : '',
			'button'  => isset( $welcome['button'] ) && '' !== trim( (string) $welcome['button'] ) ? sanitize_text_field( (string) $welcome['button'] ) : __( 'Start', 'formline' ),
		);

		$endings = array();
		foreach ( isset( $raw['endings'] ) && is_array( $raw['endings'] ) ? array_slice( array_values( $raw['endings'] ), 0, 10 ) : array() as $i => $ending ) {
			if ( ! is_array( $ending ) ) {
				continue;
			}
			$id        = isset( $ending['id'] ) && preg_match( '/^ending_[a-z0-9_]{1,30}$/', (string) $ending['id'] ) ? $ending['id'] : 'ending_' . ( $i + 1 );
			$endings[] = array(
				'id'          => $id,
				'title'       => isset( $ending['title'] ) ? sanitize_text_field( (string) $ending['title'] ) : '',
				'text'        => isset( $ending['text'] ) ? sanitize_textarea_field( (string) $ending['text'] ) : '',
				'redirectUrl' => isset( $ending['redirectUrl'] ) ? \Formline\Schema\Sanitizer::sanitize_url_with_tags( (string) $ending['redirectUrl'] ) : '',
			);
		}
		$clean['endings'] = $endings;

		// Jump targets: a later field or an ending. Never backwards (no loops), never missing.
		$ids        = wp_list_pluck( $clean['fields'], 'id' );
		$ending_ids = wp_list_pluck( $endings, 'id' );
		foreach ( $clean['fields'] as $index => &$field ) {
			if ( empty( $field['logic'] ) ) {
				continue;
			}
			$field['logic'] = array_values(
				array_filter(
					$field['logic'],
					static function ( $rule ) use ( $ids, $index, $ending_ids ) {
						$target = array_search( $rule['goTo'], $ids, true );
						return ( false !== $target && $target > $index ) || in_array( $rule['goTo'], $ending_ids, true );
					}
				)
			);
			if ( ! $field['logic'] ) {
				unset( $field['logic'] );
			}
		}
		unset( $field );
		return $clean;
	}

	/**
	 * Replays the path the visitor took: [ field ids on the path, ending id ].
	 *
	 * @param Schema                           $schema Schema.
	 * @param array<int, array<string, mixed>> $fields Fields still in play (after conditions).
	 * @param array<string, mixed>             $answer Sanitized answers by field id.
	 * @return array{0: string[], 1: string}
	 */
	public static function path( Schema $schema, array $fields, array $answer ) {
		$data    = $schema->to_array();
		$endings = isset( $data['endings'] ) ? $data['endings'] : array();
		$ending  = $endings ? $endings[0]['id'] : '';
		$order   = wp_list_pluck( $fields, 'id' );
		$path    = array();
		$i       = 0;
		$total   = count( $fields );

		while ( $i < $total ) {
			$field  = $fields[ $i ];
			$path[] = $field['id'];
			$next   = $i + 1;
			foreach ( isset( $field['logic'] ) ? $field['logic'] : array() as $rule ) {
				if ( ! Conditions::passes( array_merge( $rule['if'], array( 'action' => 'show' ) ), $answer ) ) {
					continue;
				}
				$target = array_search( $rule['goTo'], $order, true );
				if ( false !== $target && $target > $i ) {
					$next = $target;
				} elseif ( false === $target ) {
					return array( $path, $rule['goTo'] ); // An ending.
				}
				break;
			}
			$i = $next;
		}
		return array( $path, $ending );
	}

	/**
	 * Keeps only the fields on the replayed path.
	 *
	 * @param array<int, array<string, mixed>> $fields Fields.
	 * @param array<string, mixed>             $input  Raw answers.
	 * @param Schema                           $schema Schema.
	 * @return array<int, array<string, mixed>>
	 */
	public static function path_fields( $fields, $input, $schema ) {
		if ( ! $schema instanceof Schema || ! self::is_on( $schema ) ) {
			return $fields;
		}
		list( $path ) = self::path( $schema, array_values( $fields ), self::answers( $fields, $input ) );
		return array_values(
			array_filter(
				$fields,
				static function ( $field ) use ( $path ) {
					return in_array( $field['id'], $path, true );
				}
			)
		);
	}

	/**
	 * Sanitized answers by field id.
	 *
	 * @param array<int, array<string, mixed>> $fields Fields.
	 * @param array<string, mixed>             $input  Raw answers.
	 * @return array<string, mixed>
	 */
	private static function answers( array $fields, array $input ) {
		$registry = \Formline\Plugin::instance()->fields();
		$out      = array();
		foreach ( $fields as $field ) {
			$type = $registry->get( $field['type'] );
			if ( $type && $type->has_value() && isset( $input[ $field['id'] ] ) ) {
				$out[ $field['id'] ] = $type->sanitize_value( $input[ $field['id'] ], $field );
			}
		}
		return $out;
	}

	/**
	 * Shows the ending reached by the path (or redirects).
	 *
	 * @param array<string, string>     $confirmation Confirmation.
	 * @param array<string, mixed>|null $entry        Entry (null for spam).
	 * @param Schema                    $schema       Schema.
	 * @return array<string, string>
	 */
	public static function ending_confirmation( $confirmation, $entry, $schema ) {
		if ( ! $schema instanceof Schema || ! self::is_on( $schema ) ) {
			return $confirmation;
		}
		$data    = $schema->to_array();
		$endings = isset( $data['endings'] ) ? $data['endings'] : array();
		if ( ! $endings ) {
			return $confirmation;
		}
		// Answers that weren't stored (optional, left empty) count as empty, like in the browser.
		$values              = $entry ? (array) $entry['values'] : array();
		$fields              = $schema->fields();
		list( , $ending_id ) = self::path( $schema, $fields, $values );
		$ending              = $endings[0];
		foreach ( $endings as $candidate ) {
			if ( $candidate['id'] === $ending_id ) {
				$ending = $candidate;
			}
		}

		$context = array(
			'schema'   => $schema,
			'values'   => $values,
			'entry_id' => $entry ? $entry['id'] : 0,
		);
		if ( '' !== $ending['redirectUrl'] ) {
			return array(
				'type' => 'redirect',
				'url'  => esc_url_raw( SmartTags::replace( $ending['redirectUrl'], $context, 'url' ) ),
			);
		}
		return array(
			'type' => 'message',
			'html' => '<div class="formline-ending"><h2 class="formline-ending__title">' . SmartTags::replace( esc_html( $ending['title'] ), $context, 'html' ) . '</h2>'
				. ( '' !== $ending['text'] ? '<p class="formline-ending__text">' . nl2br( SmartTags::replace( esc_html( $ending['text'] ), $context, 'html' ) ) . '</p>' : '' )
				. '</div>',
		);
	}

	/**
	 * Adds the conversational config to the form and loads the conversational script.
	 * The HTML underneath stays the classic form, which is what visitors without JS get.
	 *
	 * @param string               $html   Form HTML.
	 * @param Schema               $schema Schema.
	 * @param array<string, mixed> $style  Resolved style.
	 * @return string
	 */
	public static function render( $html, $schema, $style ) {
		unset( $style );
		if ( ! $schema instanceof Schema || ! self::is_on( $schema ) ) {
			return $html;
		}
		self::enqueue();
		$data   = $schema->to_array();
		$config = array(
			'welcome' => isset( $data['welcome'] ) ? $data['welcome'] : array( 'enabled' => false ),
			'fields'  => array(),
			'names'   => array(),
			'i18n'    => array(
				'ok'         => __( 'OK', 'formline' ),
				'enter'      => __( 'press Enter ↵', 'formline' ),
				'submit'     => $schema->settings()['submitLabel'],
				'continue'   => __( 'Continue', 'formline' ),
				'up'         => __( 'Previous question', 'formline' ),
				'down'       => __( 'Next question', 'formline' ),
				/* translators: 1: question number, 2: total. */
				'questionOf' => __( 'Question %1$d of %2$d', 'formline' ),
			),
		);
		foreach ( $schema->fields() as $field ) {
			if ( ! empty( $field['name'] ) ) {
				$config['names'][ $field['name'] ] = $field['id'];
			}
			$config['fields'][ $field['id'] ] = array(
				'type'  => $field['type'],
				'skip'  => in_array( $field['type'], self::SKIP_TYPES, true ) || ( 'calculation' === $field['type'] && 'hidden' === ( isset( $field['display'] ) ? $field['display'] : '' ) ),
				'logic' => isset( $field['logic'] ) ? $field['logic'] : array(),
				'media' => isset( $field['media'] ) ? self::media_html( $field['media'] ) : null,
			);
		}
		$config['names']  = (object) $config['names'];
		$config['fields'] = (object) $config['fields'];

		$json = (string) wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		$html = (string) preg_replace( '/<form /', '<form data-formline-mode="conversational" ', $html, 1 );
		return '<div class="formline-conv-host">' . $html . '<script type="application/json" class="formline-conv-config">' . $json . '</script></div>';
	}

	/**
	 * Media as ready-to-insert HTML (library image or YouTube/Vimeo embed).
	 *
	 * @param array<string, mixed> $media Media.
	 * @return array{layout: string, html: string}|null
	 */
	private static function media_html( array $media ) {
		if ( 'video' === $media['type'] ) {
			$embed = wp_oembed_get( $media['url'], array( 'width' => 960 ) );
			return $embed ? array(
				'layout' => $media['layout'],
				'html'   => $embed,
			) : null;
		}
		$img = Image::render_image( $media['image'], 'large', 'formline-conv__img' );
		return '' !== $img ? array(
			'layout' => $media['layout'],
			'html'   => $img,
		) : null;
	}

	/**
	 * Loads the conversational bundle (on top of the core form script).
	 *
	 * @return void
	 */
	private static function enqueue() {
		Assets::need();
		wp_enqueue_style( 'formline-conversational', FORMLINE_PLUGIN_URL . 'assets/css/conversational__premium_only.css', array( 'formline-form' ), FORMLINE_VERSION );
		wp_enqueue_script(
			'formline-conversational',
			FORMLINE_PLUGIN_URL . 'assets/js/conversational__premium_only.js',
			array( 'formline-form', Assets::HANDLE ),
			FORMLINE_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}
}
