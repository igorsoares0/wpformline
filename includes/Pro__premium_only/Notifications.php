<?php
/**
 * Multiple notifications, each optionally sent only when its conditions match.
 *
 * @package Formline
 */

namespace Formline\Pro;

defined( 'ABSPATH' ) || exit;

/**
 * Notifications module.
 */
final class Notifications {

	const MAX = 20;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter(
			'formline_max_notifications',
			static function () {
				return self::MAX;
			}
		);
		add_filter( 'formline_sanitize_schema', array( __CLASS__, 'sanitize' ), 10, 2 );
		add_filter( 'formline_send_notification', array( __CLASS__, 'should_send' ), 10, 3 );
	}

	/**
	 * Keeps each notification's name and conditions (the core sanitizer drops unknown keys).
	 *
	 * @param array<string, mixed> $clean Sanitized schema.
	 * @param array<string, mixed> $raw   Raw schema.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $clean, $raw ) {
		$raw_list = isset( $raw['notifications'] ) && is_array( $raw['notifications'] ) ? array_values( $raw['notifications'] ) : array();
		foreach ( $clean['notifications'] as $index => &$notification ) {
			$item                 = isset( $raw_list[ $index ] ) && is_array( $raw_list[ $index ] ) ? $raw_list[ $index ] : array();
			$notification['name'] = isset( $item['name'] ) ? sanitize_text_field( (string) $item['name'] ) : '';
			$conditions           = Conditions::sanitize( isset( $item['conditions'] ) ? $item['conditions'] : null );
			if ( $conditions ) {
				$notification['conditions'] = $conditions;
			}
		}
		unset( $notification );
		return $clean;
	}

	/**
	 * Applies a notification's conditions to the entry.
	 *
	 * @param bool                 $send         Current decision.
	 * @param array<string, mixed> $notification Notification.
	 * @param array<string, mixed> $entry        `{ id, values }`.
	 * @return bool
	 */
	public static function should_send( $send, $notification, $entry ) {
		if ( ! $send || empty( $notification['conditions'] ) ) {
			return $send;
		}
		return Conditions::passes( $notification['conditions'], (array) $entry['values'] );
	}
}
