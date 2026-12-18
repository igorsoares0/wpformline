<?php
/**
 * Public submit endpoint.
 *
 * @package Formline
 */

namespace Formline\Rest;

use Formline\Submission\Antispam;
use Formline\Submission\Handler;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `POST /formline/v1/submit/{form_id}`.
 *
 * No nonce on purpose: cached pages serve stale nonces, and this endpoint changes nothing privileged.
 * Protection comes from the antispam layers and the rate limit.
 */
final class SubmitController {

	const NAMESPACE_V1 = 'formline/v1';

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/submit/(?P<form_id>\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'submit' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'form_id' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Handles a submission.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function submit( WP_REST_Request $request ) {
		$params = $request->get_body_params();
		if ( ! $params ) {
			$params = (array) $request->get_json_params();
		}
		$params['_files'] = $request->get_file_params();
		// The rendered form carries `_formline_nojs=1`; the front JS flips it to 0 before sending.
		$nojs = isset( $params['_formline_nojs'] ) && '1' === (string) $params['_formline_nojs'];

		$form_id = (int) $request['form_id'];
		$result  = ( new Handler() )->submit( $form_id, $params );

		if ( $nojs ) {
			return $this->nojs_response( $result, $params, $form_id );
		}

		switch ( $result['outcome'] ) {
			case Handler::OUTCOME_NOT_FOUND:
				return new WP_REST_Response(
					array(
						'code'    => 'formline_form_not_found',
						'message' => __( 'This form is not available.', 'formline' ),
					),
					404
				);

			case Handler::OUTCOME_INVALID:
				return new WP_REST_Response( array( 'errors' => (object) $result['errors'] ), 422 );

			case Handler::OUTCOME_RATE_LIMITED:
				$response = new WP_REST_Response(
					array(
						'code'    => 'formline_rate_limited',
						'message' => Handler::rate_limit_message(),
					),
					429
				);
				$response->header( 'Retry-After', (string) Antispam::RATE_WINDOW );
				return $response;

			case Handler::OUTCOME_ERROR:
				return new WP_REST_Response(
					array(
						'code'    => $result['error']->get_error_code(),
						'message' => $result['error']->get_error_message(),
					),
					500
				);

			default:
				// Success and spam look the same to the client.
				return new WP_REST_Response( $result['confirmation'], 200 );
		}
	}

	/**
	 * Without JS the browser posted the form directly: answer with a 303 redirect back to the page
	 * (or to the redirect confirmation).
	 *
	 * @param array<string, mixed> $result  Handler result.
	 * @param array<string, mixed> $params  Request params.
	 * @param int                  $form_id Form ID.
	 * @return WP_REST_Response
	 */
	private function nojs_response( array $result, array $params, $form_id ) {
		$source = isset( $params['_formline_source'] ) && is_string( $params['_formline_source'] ) ? $params['_formline_source'] : '';
		$source = remove_query_arg( array( 'formline_status', 'formline_form' ), wp_validate_redirect( esc_url_raw( $source ), home_url( '/' ) ) );

		$success = in_array( $result['outcome'], array( Handler::OUTCOME_SUCCESS, Handler::OUTCOME_SPAM ), true );
		$status  = 'error';
		if ( $success ) {
			$status = 'success';
		} elseif ( Handler::OUTCOME_RATE_LIMITED === $result['outcome'] ) {
			$status = 'rate_limit';
		}

		if ( $success && 'redirect' === $result['confirmation']['type'] ) {
			// The redirect target was set by an admin, so any host is allowed.
			$location = $result['confirmation']['url'];
		} else {
			$location = add_query_arg(
				array(
					'formline_status' => $status,
					'formline_form'   => $form_id,
				),
				$source
			);
		}

		$response = new WP_REST_Response( null, 303 );
		$response->header( 'Location', esc_url_raw( $location ) );
		return $response;
	}
}
