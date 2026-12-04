<?php
/**
 * The `formline/form` Gutenberg block.
 *
 * @package Formline
 */

namespace Formline\Blocks;

use Formline\Admin\AdminPage;
use Formline\Render\FormRenderer;

defined( 'ABSPATH' ) || exit;

/**
 * Server-rendered block: the editor picks a form; the front end prints the same HTML as the shortcode.
 */
final class FormBlock {

	/**
	 * Registers the block from build/block (block.json copied there by the build).
	 *
	 * @return void
	 */
	public static function register() {
		$dir = FORMLINE_PLUGIN_DIR . 'build/block';
		if ( ! file_exists( $dir . '/block.json' ) ) {
			return;
		}
		// The editor preview uses the same stylesheet as the site.
		if ( ! wp_style_is( 'formline-form', 'registered' ) ) {
			wp_register_style( 'formline-form', FORMLINE_PLUGIN_URL . 'assets/css/form.css', array(), FORMLINE_VERSION );
		}
		register_block_type(
			$dir,
			array( 'render_callback' => array( __CLASS__, 'render' ) )
		);
		wp_add_inline_script(
			'formline-form-editor-script',
			'window.formlineBlock=' . wp_json_encode(
				array(
					'formsUrl'  => admin_url( 'admin.php?page=' . AdminPage::SLUG ),
					'canManage' => current_user_can( \Formline\Install\Installer::CAPABILITY ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Render callback.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string
	 */
	public static function render( $attributes ) {
		$form_id = isset( $attributes['formId'] ) ? absint( $attributes['formId'] ) : 0;
		if ( ! $form_id ) {
			return '';
		}
		$html = FormRenderer::render( $form_id );
		if ( '' === $html ) {
			return '';
		}
		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $html );
	}
}
