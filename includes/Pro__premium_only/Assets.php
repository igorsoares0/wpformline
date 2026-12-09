<?php
/**
 * Front-end script and styles for Pro features, loaded only on pages whose forms need them.
 *
 * @package Formline
 */

namespace Formline\Pro;

use Formline\Render\Assets as CoreAssets;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues form-pro__premium_only.js/.css on demand.
 */
final class Assets {

	const HANDLE = 'formline-form-pro';

	/**
	 * Marks the current page as needing the Pro front-end assets.
	 *
	 * @return void
	 */
	public static function need() {
		CoreAssets::enqueue();
		if ( wp_script_is( self::HANDLE, 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style( self::HANDLE, FORMLINE_PLUGIN_URL . 'assets/css/form-pro__premium_only.css', array( CoreAssets::HANDLE ), FORMLINE_VERSION );
		wp_enqueue_script(
			self::HANDLE,
			FORMLINE_PLUGIN_URL . 'assets/js/form-pro__premium_only.js',
			array( CoreAssets::HANDLE ),
			FORMLINE_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.formlinePro=' . wp_json_encode(
				array(
					'i18n' => array(
						'next'      => __( 'Next', 'formline' ),
						'back'      => __( 'Back', 'formline' ),
						/* translators: 1: current step, 2: number of steps. */
						'stepOf'    => __( 'Step %1$d of %2$d', 'formline' ),
						'fileType'  => __( 'This file type isn’t allowed.', 'formline' ),
						/* translators: %s: size limit, e.g. "5 MB". */
						'fileSize'  => __( 'Files can be up to %s.', 'formline' ),
						/* translators: %d: maximum number of files. */
						'fileCount' => __( 'You can attach up to %d files.', 'formline' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
