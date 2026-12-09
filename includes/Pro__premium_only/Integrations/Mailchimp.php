<?php
/**
 * Mailchimp: add or update the person in an audience.
 *
 * @package Formline
 */

namespace Formline\Pro\Integrations;

use Formline\Pro\ProSettings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings: { listId, emailField, mergeFields: { FNAME: field_name }, doubleOptIn, tags: [] }.
 * The API key (with its data-center suffix, e.g. "…-us21") is a global Pro setting.
 */
final class Mailchimp implements Integration {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'mailchimp';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw settings.
	 */
	public function sanitize( array $raw ) {
		$merge = array();
		foreach ( isset( $raw['mergeFields'] ) && is_array( $raw['mergeFields'] ) ? $raw['mergeFields'] : array() as $tag => $field ) {
			$tag = strtoupper( preg_replace( '/[^A-Za-z0-9_]/', '', (string) $tag ) );
			if ( '' !== $tag && is_string( $field ) && '' !== $field ) {
				$merge[ $tag ] = sanitize_key( $field );
			}
		}
		$tags = array();
		foreach ( isset( $raw['tags'] ) && is_array( $raw['tags'] ) ? $raw['tags'] : array() as $tag ) {
			if ( is_string( $tag ) && '' !== trim( $tag ) ) {
				$tags[] = sanitize_text_field( $tag );
			}
		}
		return array(
			'listId'      => isset( $raw['listId'] ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $raw['listId'] ) ) : '',
			'emailField'  => isset( $raw['emailField'] ) ? sanitize_key( $raw['emailField'] ) : '',
			'mergeFields' => (object) $merge,
			'doubleOptIn' => ! empty( $raw['doubleOptIn'] ),
			'tags'        => array_slice( $tags, 0, 10 ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $config  Settings.
	 * @param array<string, mixed> $payload Payload.
	 */
	public function deliver( array $config, array $payload ) {
		$key = ProSettings::get( 'mailchimp_api_key' );
		if ( '' === $key || '' === $config['listId'] ) {
			return Result::failed( 0, __( 'Mailchimp isn’t connected: add the API key in Settings › Integrations and pick an audience.', 'formline' ), false );
		}
		$email = isset( $payload['fields'][ $config['emailField'] ] ) ? sanitize_email( (string) $payload['fields'][ $config['emailField'] ] ) : '';
		if ( ! is_email( $email ) ) {
			return Result::skipped( __( 'No email address in this entry.', 'formline' ) );
		}

		$merge = array();
		foreach ( (array) $config['mergeFields'] as $tag => $field ) {
			if ( isset( $payload['display'][ $field ] ) && '' !== $payload['display'][ $field ] ) {
				$merge[ $tag ] = $payload['display'][ $field ];
			}
		}
		$body = array(
			'email_address' => $email,
			'status_if_new' => $config['doubleOptIn'] ? 'pending' : 'subscribed',
		);
		if ( $merge ) {
			$body['merge_fields'] = (object) $merge;
		}

		$hash     = md5( strtolower( $email ) );
		$response = self::request( $key, 'PUT', 'lists/' . $config['listId'] . '/members/' . $hash, $body );
		$result   = Result::from_http( $response );

		if ( 'sent' === $result['status'] && $config['tags'] ) {
			$tags   = array_map(
				static function ( $name ) {
					return array(
						'name'   => $name,
						'status' => 'active',
					);
				},
				$config['tags']
			);
			$result = Result::from_http( self::request( $key, 'POST', 'lists/' . $config['listId'] . '/members/' . $hash . '/tags', array( 'tags' => $tags ) ) );
		}
		return $result;
	}

	/**
	 * Audiences of the connected account: `[ { id, name } ]`.
	 *
	 * @return array<int, array<string, string>>|\WP_Error
	 */
	public static function lists() {
		$key = ProSettings::get( 'mailchimp_api_key' );
		if ( '' === $key ) {
			return new \WP_Error( 'formline_mailchimp_not_connected', __( 'Add your Mailchimp API key first.', 'formline' ), array( 'status' => 400 ) );
		}
		$response = self::request( $key, 'GET', 'lists?count=100&fields=lists.id,lists.name', null );
		$result   = Result::from_http( $response );
		if ( 'sent' !== $result['status'] ) {
			return new \WP_Error( 'formline_mailchimp_error', $result['message'], array( 'status' => 502 ) );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$out  = array();
		foreach ( isset( $data['lists'] ) ? $data['lists'] : array() as $list ) {
			$out[] = array(
				'id'   => (string) $list['id'],
				'name' => (string) $list['name'],
			);
		}
		return $out;
	}

	/**
	 * Calls the Mailchimp Marketing API.
	 *
	 * @param string     $key    API key ("…-us21").
	 * @param string     $method Method.
	 * @param string     $path   Path after /3.0/.
	 * @param array|null $body   JSON body.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function request( $key, $method, $path, $body ) {
		$dc   = substr( strrchr( $key, '-' ), 1 );
		$dc   = preg_match( '/^[a-z]+\d+$/', (string) $dc ) ? $dc : 'us1';
		$args = array(
			'method'  => $method,
			'timeout' => 10,
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( 'formline:' . $key ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		return wp_remote_request( 'https://' . $dc . '.api.mailchimp.com/3.0/' . $path, $args );
	}
}
