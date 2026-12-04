<?php
/**
 * Optional human verification: Cloudflare Turnstile or Google reCAPTCHA v3.
 *
 * @package Formline
 */

namespace Formline\Submission;

use Formline\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Keys live in global settings; each form chooses whether to use a challenge.
 */
final class Captcha {

	// Server-side verification APIs (not assets). Disclosed in readme.txt › External services.
	const TURNSTILE_VERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent
	const RECAPTCHA_VERIFY = 'https://www.google.com/recaptcha/api/siteverify';

	/**
	 * The provider a form actually uses: its choice, if that provider has both keys configured.
	 *
	 * @param string $choice Form setting (`none`, `turnstile`, `recaptcha`).
	 * @return string `none`, `turnstile` or `recaptcha`.
	 */
	public static function active_provider( $choice ) {
		if ( 'turnstile' === $choice && Settings::get( 'turnstile_site_key' ) && Settings::get( 'turnstile_secret' ) ) {
			return 'turnstile';
		}
		if ( 'recaptcha' === $choice && Settings::get( 'recaptcha_site_key' ) && Settings::get( 'recaptcha_secret' ) ) {
			return 'recaptcha';
		}
		return 'none';
	}

	/**
	 * Request key that carries the token for a provider.
	 *
	 * @param string $provider Provider.
	 * @return string
	 */
	public static function token_key( $provider ) {
		return 'turnstile' === $provider ? 'cf-turnstile-response' : 'g-recaptcha-response';
	}

	/**
	 * Verifies a token with the provider.
	 *
	 * @param string $provider Provider.
	 * @param string $token    Token from the browser.
	 * @param string $ip       Client IP.
	 * @return bool
	 */
	public static function verify( $provider, $token, $ip ) {
		if ( 'none' === $provider ) {
			return true;
		}
		if ( '' === $token ) {
			return false;
		}

		$secret = 'turnstile' === $provider ? Settings::get( 'turnstile_secret' ) : Settings::get( 'recaptcha_secret' );
		$body   = array(
			'secret'   => $secret,
			'response' => $token,
		);
		if ( '' !== $ip ) {
			$body['remoteip'] = $ip;
		}

		$response = wp_remote_post(
			'turnstile' === $provider ? self::TURNSTILE_VERIFY : self::RECAPTCHA_VERIFY,
			array(
				'timeout' => 8,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			// Fail open on network errors would let spam through; fail closed but say why in the log.
			return false;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['success'] ) ) {
			return false;
		}
		if ( 'recaptcha' === $provider && isset( $data['score'] ) ) {
			return (float) $data['score'] >= (float) Settings::get( 'recaptcha_threshold' );
		}
		return true;
	}
}
