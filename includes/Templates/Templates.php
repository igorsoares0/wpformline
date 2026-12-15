<?php
/**
 * Form templates: JSON files in assets/templates, plus any registered with `formline_form_templates`.
 *
 * @package Formline
 */

namespace Formline\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Each template: `{ id, title, category, description, schema, pro? }`.
 */
final class Templates {

	/**
	 * Category ids and labels shown in the library.
	 *
	 * @return array<string, string>
	 */
	public static function categories() {
		return array(
			'contact'        => __( 'Contact', 'formline' ),
			'newsletter'     => __( 'Newsletter', 'formline' ),
			'lead'           => __( 'Lead generation', 'formline' ),
			'quote'          => __( 'Quote request', 'formline' ),
			'survey'         => __( 'Survey', 'formline' ),
			'registration'   => __( 'Registration', 'formline' ),
			'booking'        => __( 'Booking', 'formline' ),
			'conversational' => __( 'Conversational', 'formline' ),
		);
	}

	/**
	 * All templates keyed by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all() {
		$templates = array();
		foreach ( (array) glob( FORMLINE_PLUGIN_DIR . 'assets/templates/*.json' ) as $file ) {
			// "{assets}" in a template points at the plugin's assets folder (sample images).
			$json = str_replace( '{assets}', untrailingslashit( esc_url_raw( FORMLINE_PLUGIN_URL . 'assets' ) ), (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			$data = json_decode( $json, true );
			if ( is_array( $data ) && ! empty( $data['id'] ) && isset( $data['schema'] ) ) {
				$templates[ $data['id'] ] = $data;
			}
		}

		/**
		 * Filters the form templates.
		 *
		 * @param array<string, array<string, mixed>> $templates Templates keyed by id.
		 */
		return (array) apply_filters( 'formline_form_templates', $templates );
	}
}
