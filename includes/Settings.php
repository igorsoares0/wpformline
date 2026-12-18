<?php
/**
 * Global plugin settings (the `formline_settings` option).
 *
 * @package Formline
 */

namespace Formline;

use Formline\Submission\ClientIp;

defined( 'ABSPATH' ) || exit;

/**
 * Read and write access to global settings, with defaults and sanitization.
 * Per-form settings in the schema can override some of these (rate limit, spam action, retention).
 */
final class Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'formline_settings';

	/**
	 * Keys that hold secrets: never sent back to the browser.
	 */
	const SECRETS = array( 'turnstile_secret', 'recaptcha_secret' );

	/**
	 * Default values.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			// What to do with submissions flagged as spam: `discard` or `mark` (store with status=spam).
			'spam_action'              => 'discard',
			// Maximum submissions per IP per minute. 0 disables rate limiting.
			'rate_limit'               => 5,
			// Where the visitor IP comes from: `direct` (REMOTE_ADDR) or `cloudflare` (CF-Connecting-IP from Cloudflare addresses).
			'client_ip_source'         => 'direct',
			// Minimum seconds between page render and submit.
			'min_submit_time'          => 3,
			// Treat submissions containing words from Settings › Discussion › Disallowed Comment Keys as spam.
			'use_comment_blocklist'    => false,
			'captcha_provider'         => 'none', // none | turnstile | recaptcha.
			'turnstile_site_key'       => '',
			'turnstile_secret'         => '',
			'recaptcha_site_key'       => '',
			'recaptcha_secret'         => '',
			'recaptcha_threshold'      => 0.5,
			'from_name'                => '',
			'from_email'               => '',
			'store_ip'                 => true,
			'store_user_agent'         => true,
			// Days to keep entries; 0 keeps them forever. Forms can override it.
			'retention_days'           => 0,
			'form_page_base'           => 'form',
			'delete_data_on_uninstall' => false,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Single setting value.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Settings safe to send to the browser: secrets are replaced by `has_<key>` flags.
	 *
	 * @return array<string, mixed>
	 */
	public static function public_values() {
		$all = self::all();
		foreach ( self::SECRETS as $key ) {
			$all[ 'has_' . $key ] = '' !== (string) $all[ $key ];
			unset( $all[ $key ] );
		}
		return $all;
	}

	/**
	 * Sanitizes and stores a partial update. Unknown keys are ignored; an empty secret keeps the stored one.
	 *
	 * @param array<string, mixed> $input Changes.
	 * @return array<string, mixed> Stored settings.
	 */
	public static function update( array $input ) {
		$current = self::all();
		$clean   = $current;

		foreach ( self::defaults() as $key => $default ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$value = $input[ $key ];

			if ( in_array( $key, self::SECRETS, true ) ) {
				if ( '' !== trim( (string) $value ) ) {
					$clean[ $key ] = sanitize_text_field( (string) $value );
				}
				continue;
			}

			switch ( $key ) {
				case 'spam_action':
					$clean[ $key ] = 'mark' === $value ? 'mark' : 'discard';
					break;
				case 'client_ip_source':
					$clean[ $key ] = in_array( $value, ClientIp::SOURCES, true ) ? $value : 'direct';
					break;
				case 'captcha_provider':
					$clean[ $key ] = in_array( $value, array( 'none', 'turnstile', 'recaptcha' ), true ) ? $value : 'none';
					break;
				case 'rate_limit':
				case 'retention_days':
					$clean[ $key ] = max( 0, min( 3650, (int) $value ) );
					break;
				case 'min_submit_time':
					$clean[ $key ] = max( 0, min( 60, (int) $value ) );
					break;
				case 'recaptcha_threshold':
					$clean[ $key ] = max( 0.0, min( 1.0, (float) $value ) );
					break;
				case 'from_email':
					$clean[ $key ] = sanitize_email( (string) $value );
					break;
				case 'form_page_base':
					$base          = sanitize_title( (string) $value );
					$clean[ $key ] = '' !== $base ? $base : 'form';
					break;
				default:
					$clean[ $key ] = is_bool( $default ) ? (bool) $value : sanitize_text_field( (string) $value );
			}
		}

		update_option( self::OPTION, $clean, false );

		if ( $clean['form_page_base'] !== $current['form_page_base'] ) {
			/**
			 * Fires when the base of the form page URL changes (rewrite rules need a flush).
			 *
			 * @param string $base New base.
			 */
			do_action( 'formline_form_page_base_changed', $clean['form_page_base'] );
		}

		return $clean;
	}

	/**
	 * "From" name for notifications.
	 *
	 * @return string
	 */
	public static function from_name() {
		$name = (string) self::get( 'from_name' );
		return '' !== $name ? $name : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * "From" address for notifications (wordpress@site-domain by default, like wp_mail()).
	 *
	 * @return string
	 */
	public static function from_email() {
		$email = (string) self::get( 'from_email' );
		if ( is_email( $email ) ) {
			return $email;
		}
		$host = wp_parse_url( network_home_url(), PHP_URL_HOST );
		if ( is_string( $host ) && 0 === strpos( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}
		return 'wordpress@' . $host;
	}
}
