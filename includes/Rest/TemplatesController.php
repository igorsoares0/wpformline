<?php
/**
 * Admin REST endpoint for form templates and style presets.
 *
 * @package Formline
 */

namespace Formline\Rest;

use Formline\Install\Installer;
use Formline\Style\Style;
use Formline\Templates\Templates;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `GET /formline/v1/templates` and `GET /formline/v1/presets`.
 */
final class TemplatesController {

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$auth = static function () {
			return current_user_can( Installer::CAPABILITY );
		};
		register_rest_route(
			SubmitController::NAMESPACE_V1,
			'/templates',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => static function () {
					return new WP_REST_Response(
						array(
							'categories' => Templates::categories(),
							'templates'  => array_values( Templates::all() ),
						)
					);
				},
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			SubmitController::NAMESPACE_V1,
			'/presets',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => static function () {
					$out = array();
					foreach ( Style::presets() as $preset ) {
						$out[] = array_merge( $preset, array( 'resolved' => Style::resolve( array( 'preset' => $preset['id'] ) ) ) );
					}
					return new WP_REST_Response( $out );
				},
				'permission_callback' => $auth,
			)
		);
	}
}
