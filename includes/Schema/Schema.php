<?php
/**
 * Read-only view of a form schema.
 *
 * @package Formline
 */

namespace Formline\Schema;

use Formline\Forms\PostType;
use Formline\Style\Style;

defined( 'ABSPATH' ) || exit;

/**
 * Wraps the decoded, migrated JSON schema of a form.
 */
final class Schema {

	/**
	 * Form post ID (0 for unsaved schemas).
	 *
	 * @var int
	 */
	private $form_id;

	/**
	 * Schema data.
	 *
	 * @var array<string, mixed>
	 */
	private $data;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $data    Schema data (already migrated).
	 * @param int                  $form_id Form post ID.
	 */
	public function __construct( array $data, $form_id = 0 ) {
		$this->data    = $data;
		$this->form_id = (int) $form_id;
	}

	/**
	 * Loads the schema of a form post.
	 *
	 * @param int  $form_id        Form post ID.
	 * @param bool $require_active Only return published (active) forms.
	 * @return Schema|null Null when the form does not exist (or is inactive and $require_active is true).
	 */
	public static function load( $form_id, $require_active = false ) {
		$post = get_post( (int) $form_id );
		if ( ! $post || PostType::NAME !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		if ( $require_active && 'publish' !== $post->post_status ) {
			return null;
		}

		$data = Migrator::migrate( self::decode( $post->post_content ) );

		/**
		 * Filters the schema before it is rendered or used for validation.
		 *
		 * @param array<string, mixed> $data    Schema.
		 * @param int                  $form_id Form post ID.
		 */
		$data = apply_filters( 'formline_form_schema', $data, (int) $post->ID );

		return new self( is_array( $data ) ? $data : array(), (int) $post->ID );
	}

	/**
	 * Decodes JSON into an array (empty array on failure).
	 *
	 * @param string $json JSON.
	 * @return array<string, mixed>
	 */
	public static function decode( $json ) {
		$data = json_decode( (string) $json, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Form post ID.
	 *
	 * @return int
	 */
	public function form_id() {
		return $this->form_id;
	}

	/**
	 * Schema version.
	 *
	 * @return int
	 */
	public function version() {
		return isset( $this->data['version'] ) ? (int) $this->data['version'] : Migrator::CURRENT_VERSION;
	}

	/**
	 * All fields, in order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function fields() {
		return isset( $this->data['fields'] ) && is_array( $this->data['fields'] ) ? array_values( array_filter( $this->data['fields'], 'is_array' ) ) : array();
	}

	/**
	 * Finds a field by its immutable id.
	 *
	 * @param string $id Field id.
	 * @return array<string, mixed>|null
	 */
	public function field_by_id( $id ) {
		foreach ( $this->fields() as $field ) {
			if ( isset( $field['id'] ) && $field['id'] === $id ) {
				return $field;
			}
		}
		return null;
	}

	/**
	 * Finds a field by its readable name.
	 *
	 * @param string $name Field name.
	 * @return array<string, mixed>|null
	 */
	public function field_by_name( $name ) {
		foreach ( $this->fields() as $field ) {
			if ( isset( $field['name'] ) && $field['name'] === $name ) {
				return $field;
			}
		}
		return null;
	}

	/**
	 * Form-level settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function settings() {
		$settings = isset( $this->data['settings'] ) && is_array( $this->data['settings'] ) ? $this->data['settings'] : array();
		return array_replace_recursive( Sanitizer::default_settings(), $settings );
	}

	/**
	 * Confirmation settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function confirmation() {
		$confirmation = isset( $this->data['confirmation'] ) && is_array( $this->data['confirmation'] ) ? $this->data['confirmation'] : array();
		return array_merge( Sanitizer::default_confirmation(), $confirmation );
	}

	/**
	 * Effective style (preset defaults plus the form's overrides).
	 *
	 * @return array<string, mixed>
	 */
	public function style() {
		$style = isset( $this->data['style'] ) && is_array( $this->data['style'] ) ? $this->data['style'] : array();
		return Style::resolve( $style );
	}

	/**
	 * Notifications (enabled or not).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function notifications() {
		return isset( $this->data['notifications'] ) && is_array( $this->data['notifications'] ) ? array_values( array_filter( $this->data['notifications'], 'is_array' ) ) : array();
	}

	/**
	 * A per-form setting, falling back to the global one when the form leaves it null.
	 *
	 * @param string $form_key   Key in schema settings (e.g. rateLimit).
	 * @param string $global_key Key in global settings (e.g. rate_limit).
	 * @return mixed
	 */
	public function setting_or_global( $form_key, $global_key ) {
		$settings = $this->settings();
		return isset( $settings[ $form_key ] ) && null !== $settings[ $form_key ] ? $settings[ $form_key ] : \Formline\Settings::get( $global_key );
	}

	/**
	 * Raw schema array.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array() {
		return $this->data;
	}
}
