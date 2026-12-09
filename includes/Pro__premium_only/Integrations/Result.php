<?php
/**
 * Delivery results.
 *
 * @package Formline
 */

namespace Formline\Pro\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Builds `{ status, code, message, retry }` arrays.
 */
final class Result {

	/**
	 * From an HTTP response: 2xx = sent; 429/5xx/network = failed and worth retrying; other 4xx = failed for good.
	 *
	 * @param array<string, mixed>|\WP_Error $response Response.
	 * @return array{status: string, code: int, message: string, retry: bool}
	 */
	public static function from_http( $response ) {
		if ( is_wp_error( $response ) ) {
			return self::failed( 0, $response->get_error_message(), true );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			return array(
				'status'  => 'sent',
				'code'    => $code,
				'message' => '',
				'retry'   => false,
			);
		}
		$body    = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$message = '';
		if ( is_array( $body ) ) {
			foreach ( array( 'detail', 'message', 'error_description', 'title' ) as $key ) {
				if ( ! empty( $body[ $key ] ) && is_string( $body[ $key ] ) ) {
					$message = $body[ $key ];
					break;
				}
			}
			if ( '' === $message && isset( $body['error']['message'] ) ) {
				$message = (string) $body['error']['message'];
			}
		}
		if ( '' === $message ) {
			$message = (string) wp_remote_retrieve_response_message( $response );
		}
		return self::failed( $code, $message, 429 === $code || $code >= 500 );
	}

	/**
	 * Failure.
	 *
	 * @param int    $code    HTTP code (0 = network).
	 * @param string $message Message.
	 * @param bool   $retry   Worth retrying.
	 * @return array{status: string, code: int, message: string, retry: bool}
	 */
	public static function failed( $code, $message, $retry ) {
		return array(
			'status'  => 'failed',
			'code'    => (int) $code,
			'message' => substr( wp_strip_all_tags( (string) $message ), 0, 300 ),
			'retry'   => (bool) $retry,
		);
	}

	/**
	 * Nothing to do (e.g. no email answer for Mailchimp).
	 *
	 * @param string $message Reason.
	 * @return array{status: string, code: int, message: string, retry: bool}
	 */
	public static function skipped( $message ) {
		return array(
			'status'  => 'skipped',
			'code'    => 0,
			'message' => $message,
			'retry'   => false,
		);
	}
}
