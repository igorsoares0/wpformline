<?php
/**
 * Front-end CSS/JS.
 *
 * @package Formline
 */

namespace Formline\Render;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the front assets and enqueues them only on pages that show a form.
 */
final class Assets {

	const HANDLE = 'formline-form';

	/**
	 * Registers assets; enqueues them early when the current post has the shortcode.
	 *
	 * @return void
	 */
	public static function register() {
		self::register_handles();

		// Enqueue in <head> when we already know a form is on the page, to avoid a flash of unstyled form.
		$post = get_post();
		if ( is_singular() && $post && has_shortcode( $post->post_content, Shortcode::TAG ) ) {
			self::enqueue();
		}
	}

	/**
	 * Registers the style and script handles (idempotent).
	 *
	 * @return void
	 */
	private static function register_handles() {
		if ( wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}
		wp_register_style( self::HANDLE, FORMLINE_PLUGIN_URL . 'assets/css/form.css', array(), FORMLINE_VERSION );
		wp_register_script(
			self::HANDLE,
			FORMLINE_PLUGIN_URL . 'assets/js/form.js',
			array(),
			FORMLINE_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.formlineForms=' . wp_json_encode(
				array(
					'i18n' => array(
						'required' => __( 'This field is required.', 'formline' ),
						'email'    => __( 'Please enter a valid email address.', 'formline' ),
						'number'   => __( 'Please enter a number.', 'formline' ),
						'invalid'  => __( 'Please check this field.', 'formline' ),
						'errors'   => __( 'Please fix the highlighted fields.', 'formline' ),
						'failed'   => __( 'Something went wrong. Please try again.', 'formline' ),
						'sending'  => __( 'Sending…', 'formline' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Enqueues the assets (idempotent).
	 *
	 * @return void
	 */
	public static function enqueue() {
		self::register_handles();
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
	}
}
