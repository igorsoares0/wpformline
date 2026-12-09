<?php
/**
 * Webhook: POST the entry as JSON (works with Zapier, Make, n8n, your own API).
 *
 * @package Formline
 */

namespace Formline\Pro\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Settings: { url, secret }. With a secret, the body is signed: `X-Formline-Signature: sha256=<hex hmac>`.
 */
final class Webhook implements Integration {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'webhook';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw settings.
	 */
	public function sanitize( array $raw ) {
		return array(
			'url'    => isset( $raw['url'] ) ? esc_url_raw( (string) $raw['url'], array( 'https', 'http' ) ) : '',
			'secret' => isset( $raw['secret'] ) ? sanitize_text_field( (string) $raw['secret'] ) : '',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $config  Settings.
	 * @param array<string, mixed> $payload Payload.
	 */
	public function deliver( array $config, array $payload ) {
		if ( '' === $config['url'] ) {
			return Result::skipped( __( 'No URL set.', 'formline' ) );
		}
		$body    = (string) wp_json_encode( $payload['webhook'] );
		$headers = array(
			'Content-Type' => 'application/json',
			'User-Agent'   => 'Formline/' . FORMLINE_VERSION,
		);
		if ( '' !== $config['secret'] ) {
			$headers['X-Formline-Signature'] = 'sha256=' . hash_hmac( 'sha256', $body, $config['secret'] );
		}
		// wp_safe_remote_post refuses private/local addresses unless filtered (SSRF protection).
		$response = wp_safe_remote_post(
			$config['url'],
			array(
				'timeout' => 10,
				'headers' => $headers,
				'body'    => $body,
			)
		);
		return Result::from_http( $response );
	}
}
