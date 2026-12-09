<?php
/**
 * Pro-only global settings (the `formline_pro_settings` option): integration and payment credentials.
 *
 * @package Formline
 */

namespace Formline\Pro;

use Formline\Install\Installer;
use Formline\Rest\SubmitController;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Secrets are never sent to the browser (only `has_<key>` flags); an empty value keeps the stored one.
 */
final class ProSettings {

	const OPTION  = 'formline_pro_settings';
	const SECRETS = array( 'mailchimp_api_key', 'google_service_account', 'stripe_secret_key', 'stripe_webhook_secret' );

	/**
	 * Registers the REST route.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'mailchimp_api_key'      => '',
			'google_service_account' => '',
			'stripe_secret_key'      => '',
			'stripe_webhook_secret'  => '',
		);
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function get( $key ) {
		$stored = get_option( self::OPTION, array() );
		$all    = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		return isset( $all[ $key ] ) ? (string) $all[ $key ] : '';
	}

	/**
	 * Values safe for the browser.
	 *
	 * @return array<string, mixed>
	 */
	public static function public_values() {
		$out = array();
		foreach ( array_keys( self::defaults() ) as $key ) {
			$out[ 'has_' . $key ] = '' !== self::get( $key );
		}
		$account = json_decode( self::get( 'google_service_account' ), true );
		// The service account's email is what people share their spreadsheets with; it isn't secret.
		$out['google_client_email'] = is_array( $account ) && isset( $account['client_email'] ) ? (string) $account['client_email'] : '';
		$out['stripe_mode']         = 0 === strpos( self::get( 'stripe_secret_key' ), 'sk_live_' ) ? 'live' : ( '' !== self::get( 'stripe_secret_key' ) ? 'test' : '' );
		$out['stripe_webhook_url']  = rest_url( SubmitController::NAMESPACE_V1 . '/stripe/webhook' );
		return $out;
	}

	/**
	 * Stores changes. Empty strings keep the current secret; `null` clears it.
	 *
	 * @param array<string, mixed> $input Changes.
	 * @return \WP_Error|true
	 */
	public static function update( array $input ) {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( self::SECRETS as $key ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			if ( null === $input[ $key ] ) {
				$stored[ $key ] = '';
				continue;
			}
			$value = trim( (string) $input[ $key ] );
			if ( '' === $value ) {
				continue;
			}
			if ( 'google_service_account' === $key ) {
				$json = json_decode( $value, true );
				if ( ! is_array( $json ) || empty( $json['client_email'] ) || empty( $json['private_key'] ) ) {
					return new \WP_Error( 'formline_bad_service_account', __( 'That isn’t a service-account key. Paste the whole JSON file you downloaded from Google Cloud.', 'formline' ), array( 'status' => 400 ) );
				}
				$value = (string) wp_json_encode(
					array(
						'client_email' => sanitize_email( $json['client_email'] ),
						'private_key'  => (string) $json['private_key'],
						'token_uri'    => isset( $json['token_uri'] ) ? esc_url_raw( $json['token_uri'] ) : 'https://oauth2.googleapis.com/token',
					)
				);
			} else {
				$value = sanitize_text_field( $value );
			}
			$stored[ $key ] = $value;
		}
		update_option( self::OPTION, $stored, false );
		return true;
	}

	/**
	 * `GET|PUT /formline/v1/pro-settings`.
	 *
	 * @return void
	 */
	public static function routes() {
		register_rest_route(
			SubmitController::NAMESPACE_V1,
			'/pro-settings',
			array(
				'methods'             => array( 'GET', 'PUT', 'PATCH' ),
				'permission_callback' => static function () {
					return current_user_can( Installer::CAPABILITY );
				},
				'callback'            => static function ( WP_REST_Request $request ) {
					if ( 'GET' !== $request->get_method() ) {
						$result = self::update( (array) $request->get_json_params() );
						if ( is_wp_error( $result ) ) {
							return $result;
						}
					}
					return new WP_REST_Response( self::public_values() );
				},
			)
		);
	}
}
