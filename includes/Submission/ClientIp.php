<?php
/**
 * Visitor IP, with opt-in support for sites behind Cloudflare.
 *
 * @package Formline
 */

namespace Formline\Submission;

use Formline\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the IP used for rate limiting and the captcha check.
 *
 * Proxy headers can be forged by anyone, so none is trusted by default. In Cloudflare mode,
 * `CF-Connecting-IP` is used only when the request itself comes from a Cloudflare address.
 */
final class ClientIp {

	/**
	 * Allowed values of the `client_ip_source` setting.
	 */
	const SOURCES = array( 'direct', 'cloudflare' );

	/**
	 * Cloudflare's published ranges (https://www.cloudflare.com/ips/, checked 2026-12-18).
	 */
	const CLOUDFLARE_RANGES = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

	/**
	 * IP of the current request, before the `formline_client_ip` filter.
	 *
	 * @return string
	 */
	public static function resolve() {
		$remote = self::server( 'REMOTE_ADDR' );

		if ( 'cloudflare' === Settings::get( 'client_ip_source' ) ) {
			$forwarded = self::server( 'HTTP_CF_CONNECTING_IP' );
			if ( '' !== $forwarded && filter_var( $forwarded, FILTER_VALIDATE_IP ) && self::in_ranges( $remote, self::cloudflare_ranges() ) ) {
				return $forwarded;
			}
		}

		return $remote;
	}

	/**
	 * Cloudflare ranges, filterable in case they change before a plugin update.
	 *
	 * @return array<int, string>
	 */
	public static function cloudflare_ranges() {
		/**
		 * Filters the addresses trusted to send `CF-Connecting-IP`.
		 *
		 * @param array<int, string> $ranges CIDR ranges.
		 */
		return (array) apply_filters( 'formline_cloudflare_ranges', self::CLOUDFLARE_RANGES );
	}

	/**
	 * Whether an IP (v4 or v6) falls in any of the CIDR ranges.
	 *
	 * @param string             $ip     IP address.
	 * @param array<int, string> $ranges CIDR ranges such as `162.158.0.0/15`.
	 * @return bool
	 */
	public static function in_ranges( $ip, array $ranges ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		$packed = inet_pton( $ip );

		foreach ( $ranges as $range ) {
			$parts = explode( '/', (string) $range, 2 );
			if ( ! filter_var( $parts[0], FILTER_VALIDATE_IP ) ) {
				continue;
			}
			$subnet = inet_pton( $parts[0] );
			if ( strlen( $subnet ) !== strlen( $packed ) ) {
				continue; // IPv4 against an IPv6 range or the other way round.
			}

			$bits  = isset( $parts[1] ) ? max( 0, min( 8 * strlen( $packed ), (int) $parts[1] ) ) : 8 * strlen( $packed );
			$bytes = intdiv( $bits, 8 );
			if ( substr( $packed, 0, $bytes ) !== substr( $subnet, 0, $bytes ) ) {
				continue;
			}

			$rest = $bits % 8;
			if ( 0 === $rest ) {
				return true;
			}
			$mask = ( 0xff << ( 8 - $rest ) ) & 0xff;
			if ( ( ord( $packed[ $bytes ] ) & $mask ) === ( ord( $subnet[ $bytes ] ) & $mask ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Trimmed `$_SERVER` value.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function server( $key ) {
		return isset( $_SERVER[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) ) : '';
	}
}
