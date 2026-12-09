<?php
/**
 * Google Sheets: append each entry as a row, through a service account.
 *
 * @package Formline
 */

namespace Formline\Pro\Integrations;

use Formline\Pro\ProSettings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings: { spreadsheetId, sheet }. The service-account JSON key is a global Pro setting; the
 * spreadsheet must be shared (Editor) with the service account's email. A header row is written
 * when the sheet is empty.
 */
final class GoogleSheets implements Integration {

	const SCOPE = 'https://www.googleapis.com/auth/spreadsheets';

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'sheets';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw settings.
	 */
	public function sanitize( array $raw ) {
		$id = isset( $raw['spreadsheetId'] ) ? (string) $raw['spreadsheetId'] : '';
		// Accept a pasted URL: https://docs.google.com/spreadsheets/d/<id>/edit…
		if ( preg_match( '#/spreadsheets/d/([A-Za-z0-9_-]+)#', $id, $m ) ) {
			$id = $m[1];
		}
		return array(
			'spreadsheetId' => preg_replace( '/[^A-Za-z0-9_-]/', '', $id ),
			'sheet'         => isset( $raw['sheet'] ) && '' !== trim( (string) $raw['sheet'] ) ? substr( sanitize_text_field( (string) $raw['sheet'] ), 0, 100 ) : 'Sheet1',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $config  Settings.
	 * @param array<string, mixed> $payload Payload.
	 */
	public function deliver( array $config, array $payload ) {
		if ( '' === $config['spreadsheetId'] ) {
			return Result::failed( 0, __( 'No spreadsheet set.', 'formline' ), false );
		}
		$token = self::access_token();
		if ( is_wp_error( $token ) ) {
			return Result::failed( 0, $token->get_error_message(), 'formline_google_auth_network' === $token->get_error_code() );
		}

		$range = rawurlencode( "'" . str_replace( "'", "''", $config['sheet'] ) . "'" );
		$base  = 'https://sheets.googleapis.com/v4/spreadsheets/' . $config['spreadsheetId'] . '/values/';
		$auth  = array(
			'Authorization' => 'Bearer ' . $token,
			'Content-Type'  => 'application/json',
		);

		// Header row when the sheet is empty.
		$first = wp_remote_get(
			$base . $range . '!1:1',
			array(
				'timeout' => 10,
				'headers' => $auth,
			)
		);
		$check = Result::from_http( $first );
		if ( 'sent' !== $check['status'] ) {
			if ( 403 === $check['code'] || 404 === $check['code'] ) {
				/* translators: %s: service account email. */
				$check['message'] = sprintf( __( 'Google refused access. Share the spreadsheet with %s as Editor and check the sheet name.', 'formline' ), self::client_email() );
			}
			return $check;
		}
		$rows   = array();
		$header = json_decode( (string) wp_remote_retrieve_body( $first ), true );
		if ( empty( $header['values'] ) ) {
			$rows[] = $payload['sheetHeader'];
		}
		$rows[] = $payload['sheetRow'];
		$rows   = array_map( array( __CLASS__, 'literal_row' ), $rows );

		$response = wp_remote_post(
			$base . $range . '!A1:append?valueInputOption=USER_ENTERED&insertDataOption=INSERT_ROWS',
			array(
				'timeout' => 10,
				'headers' => $auth,
				'body'    => wp_json_encode( array( 'values' => $rows ) ),
			)
		);
		return Result::from_http( $response );
	}

	/**
	 * Service account email (for "share the sheet with…").
	 *
	 * @return string
	 */
	public static function client_email() {
		$account = json_decode( ProSettings::get( 'google_service_account' ), true );
		return is_array( $account ) && isset( $account['client_email'] ) ? $account['client_email'] : '';
	}

	/**
	 * OAuth access token for the service account (JWT bearer grant), cached for 50 minutes.
	 *
	 * @return string|\WP_Error
	 */
	public static function access_token() {
		$account = json_decode( ProSettings::get( 'google_service_account' ), true );
		if ( ! is_array( $account ) || empty( $account['client_email'] ) || empty( $account['private_key'] ) ) {
			return new \WP_Error( 'formline_google_not_connected', __( 'Google isn’t connected: paste the service-account key in Settings › Integrations.', 'formline' ) );
		}
		$cache_key = 'formline_gtoken_' . md5( $account['client_email'] );
		$cached    = get_transient( $cache_key );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$now       = time();
		$header    = self::base64url(
			(string) wp_json_encode(
				array(
					'alg' => 'RS256',
					'typ' => 'JWT',
				)
			)
		);
		$claims    = self::base64url(
			(string) wp_json_encode(
				array(
					'iss'   => $account['client_email'],
					'scope' => self::SCOPE,
					'aud'   => $account['token_uri'],
					'iat'   => $now,
					'exp'   => $now + 3600,
				)
			)
		);
		$signature = '';
		$key       = openssl_pkey_get_private( $account['private_key'] );
		if ( ! $key || ! openssl_sign( $header . '.' . $claims, $signature, $key, OPENSSL_ALGO_SHA256 ) ) {
			return new \WP_Error( 'formline_google_bad_key', __( 'The service-account private key couldn’t be read. Paste the JSON key again.', 'formline' ) );
		}
		$response = wp_remote_post(
			$account['token_uri'],
			array(
				'timeout' => 10,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $header . '.' . $claims . '.' . self::base64url( $signature ),
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'formline_google_auth_network', $response->get_error_message() );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( empty( $data['access_token'] ) ) {
			$reason = isset( $data['error_description'] ) ? $data['error_description'] : __( 'Google didn’t accept the service account.', 'formline' );
			return new \WP_Error( 'formline_google_auth', $reason );
		}
		set_transient( $cache_key, $data['access_token'], 50 * MINUTE_IN_SECONDS );
		return $data['access_token'];
	}

	/**
	 * URL-safe base64 without padding.
	 *
	 * @param string $data Data.
	 * @return string
	 */
	private static function base64url( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- JWT encoding.
	}

	/**
	 * Cells go in with USER_ENTERED (so numbers and dates are typed), but anything a visitor typed
	 * that Sheets would run as a formula (=, +, -, @…) is kept as text. Plain numbers stay numbers.
	 *
	 * @param array<int, mixed> $row Row.
	 * @return array<int, string>
	 */
	public static function literal_row( array $row ) {
		return array_map(
			static function ( $cell ) {
				return is_numeric( $cell ) ? (string) $cell : \Formline\Entries\CsvExporter::neutralize( $cell );
			},
			array_values( $row )
		);
	}
}
