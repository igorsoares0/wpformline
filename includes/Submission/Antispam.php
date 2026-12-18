<?php
/**
 * Spam protection layers that work with page caching (no nonces).
 *
 * @package Formline
 */

namespace Formline\Submission;

use Formline\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Honeypot, signed time-trap and per-IP rate limit.
 */
final class Antispam {

	/**
	 * Request key of the time-trap token.
	 */
	const TIME_KEY = '_formline_ts';

	/**
	 * Rate-limit window in seconds.
	 */
	const RATE_WINDOW = 60;

	/**
	 * Honeypot input name for a form. Deterministic per form and site, so cached pages keep working.
	 *
	 * @param int $form_id Form ID.
	 * @return string
	 */
	public static function honeypot_name( $form_id ) {
		return 'formline_' . substr( hash_hmac( 'sha256', 'honeypot|' . (int) $form_id, self::key() ), 0, 10 );
	}

	/**
	 * Signed timestamp embedded in the rendered form: `<unix time>.<hmac>`.
	 *
	 * @param int      $form_id Form ID.
	 * @param int|null $time    Timestamp (defaults to now).
	 * @return string
	 */
	public static function time_token( $form_id, $time = null ) {
		$time = null === $time ? time() : (int) $time;
		return $time . '.' . self::sign( $time, $form_id );
	}

	/**
	 * Runs the built-in checks.
	 *
	 * @param int                  $form_id Form ID.
	 * @param array<string, mixed> $params  Request body params.
	 * @param string               $ip_hash Hashed client IP.
	 * @param int|null             $limit   Submissions per minute (null = global setting).
	 * @return string|null Reason (`honeypot`, `time_trap`, `rate_limit`) or null when the request looks legit.
	 */
	public static function check( $form_id, array $params, $ip_hash, $limit = null ) {
		// Count every attempt, so bots tripping the other layers still use up their quota. Over the
		// limit the answer is the same whatever the other layers say, so it can't be used to probe them.
		if ( self::is_rate_limited( $ip_hash, $limit ) ) {
			return 'rate_limit';
		}

		$honeypot = self::honeypot_name( $form_id );
		if ( isset( $params[ $honeypot ] ) && '' !== $params[ $honeypot ] ) {
			return 'honeypot';
		}

		$token = isset( $params[ self::TIME_KEY ] ) && is_string( $params[ self::TIME_KEY ] ) ? $params[ self::TIME_KEY ] : '';
		if ( ! self::verify_time_token( $form_id, $token ) ) {
			return 'time_trap';
		}

		return null;
	}

	/**
	 * Verifies the signature and the minimum fill time.
	 * There is no maximum age on purpose: cached pages may serve old tokens for days.
	 *
	 * @param int    $form_id Form ID.
	 * @param string $token   Token from the request.
	 * @return bool
	 */
	public static function verify_time_token( $form_id, $token ) {
		if ( ! preg_match( '/^(\d{9,12})\.([a-f0-9]{64})$/', $token, $m ) ) {
			return false;
		}
		$time = (int) $m[1];
		if ( ! hash_equals( self::sign( $time, $form_id ), $m[2] ) ) {
			return false;
		}

		$elapsed  = time() - $time;
		$min_time = (int) Settings::get( 'min_submit_time' );

		// Allow a little clock skew between web nodes, but not tokens from the far future.
		return $elapsed >= $min_time && $elapsed > -60;
	}

	/**
	 * Counts this attempt and tells whether the IP exceeded the limit in the current window.
	 *
	 * @param string   $ip_hash Hashed client IP.
	 * @param int|null $limit   Submissions per minute (null = global setting).
	 * @return bool
	 */
	public static function is_rate_limited( $ip_hash, $limit = null ) {
		$limit = null === $limit ? (int) Settings::get( 'rate_limit' ) : (int) $limit;
		if ( $limit <= 0 || '' === $ip_hash ) {
			return false;
		}

		$key    = 'formline_rl_' . substr( $ip_hash, 0, 32 );
		$bucket = get_transient( $key );
		$now    = time();

		if ( ! is_array( $bucket ) || $now - (int) $bucket['start'] >= self::RATE_WINDOW ) {
			$bucket = array(
				'start' => $now,
				'count' => 0,
			);
		}
		++$bucket['count'];
		set_transient( $key, $bucket, self::RATE_WINDOW );

		return $bucket['count'] > $limit;
	}

	/**
	 * Whether any value contains a word from Settings › Discussion › Disallowed Comment Keys.
	 *
	 * @param array<string, mixed> $values Sanitized values.
	 * @return bool
	 */
	public static function matches_blocklist( array $values ) {
		$words = array_filter( array_map( 'trim', explode( "\n", (string) get_option( 'disallowed_keys', '' ) ) ) );
		if ( ! $words ) {
			return false;
		}
		$text = strtolower( wp_strip_all_tags( implode( ' ', array_map( 'wp_json_encode', $values ) ) ) );
		foreach ( $words as $word ) {
			// Same matching as wp_check_comment_disallowed_list(): case-insensitive substring.
			if ( false !== strpos( $text, strtolower( $word ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Client IP: REMOTE_ADDR, or Cloudflare's header when Settings › Spam & security says so
	 * (see ClientIp). Other proxies can filter `formline_client_ip`.
	 *
	 * @return string
	 */
	public static function client_ip() {
		$ip = ClientIp::resolve();

		/**
		 * Filters the client IP (e.g. for a proxy other than Cloudflare).
		 *
		 * @param string $ip IP from REMOTE_ADDR, or from CF-Connecting-IP in Cloudflare mode.
		 */
		$ip = (string) apply_filters( 'formline_client_ip', $ip );

		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Salted hash of an IP. The raw IP is never stored.
	 *
	 * @param string $ip IP address.
	 * @return string 64 hex chars, or '' when there is no IP.
	 */
	public static function hash_ip( $ip ) {
		return '' === $ip ? '' : hash_hmac( 'sha256', $ip, self::key() );
	}

	/**
	 * HMAC of a timestamp for a form.
	 *
	 * @param int $time    Timestamp.
	 * @param int $form_id Form ID.
	 * @return string
	 */
	private static function sign( $time, $form_id ) {
		return hash_hmac( 'sha256', 'time|' . (int) $form_id . '|' . (int) $time, self::key() );
	}

	/**
	 * Secret key for the HMACs.
	 *
	 * @return string
	 */
	private static function key() {
		return wp_salt( 'nonce' );
	}
}
