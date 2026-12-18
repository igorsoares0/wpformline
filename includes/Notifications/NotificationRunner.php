<?php
/**
 * Sends a form's notifications after an entry is stored.
 *
 * @package Formline
 */

namespace Formline\Notifications;

use Formline\Entries\Repository;
use Formline\Schema\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks `formline_entry_created`. Emails go out after the response is flushed, so visitors don't wait for SMTP.
 */
final class NotificationRunner {

	/**
	 * Entries waiting to be notified at shutdown.
	 *
	 * @var array<int, array{0: int, 1: array<string, mixed>, 2: Schema, 3: string}>
	 */
	private static $queue = array();

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'formline_entry_created', array( __CLASS__, 'on_entry_created' ), 10, 3 );
	}

	/**
	 * Queues (or, when async is off, sends) the notifications of a new entry.
	 *
	 * @param int                  $entry_id Entry ID.
	 * @param array<string, mixed> $values   Values keyed by field id.
	 * @param Schema               $schema   Form schema.
	 * @return void
	 */
	public static function on_entry_created( $entry_id, $values, $schema ) {
		if ( ! $schema instanceof Schema || ! $schema->notifications() ) {
			return;
		}
		$entry    = ( new Repository() )->find( (int) $entry_id );
		$page_url = $entry ? (string) $entry['source_url'] : '';

		/**
		 * Filters whether notifications are sent after the response (default) or inline.
		 *
		 * @param bool $async Send after the response.
		 */
		if ( ! apply_filters( 'formline_send_notifications_async', true ) ) {
			self::send_for_entry( (int) $entry_id, (array) $values, $schema, $page_url );
			return;
		}

		if ( ! self::$queue ) {
			add_action( 'shutdown', array( __CLASS__, 'flush_queue' ), 1 );
		}
		self::$queue[] = array( (int) $entry_id, (array) $values, $schema, $page_url );
	}

	/**
	 * Finishes the HTTP response when possible, then sends queued notifications.
	 *
	 * @return void
	 */
	public static function flush_queue() {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		}
		$queue       = self::$queue;
		self::$queue = array();
		foreach ( $queue as $item ) {
			self::send_for_entry( $item[0], $item[1], $item[2], $item[3] );
		}
	}

	/**
	 * Sends every enabled notification of a form for one entry and records the result.
	 *
	 * @param int                  $entry_id Entry ID.
	 * @param array<string, mixed> $values   Values keyed by field id.
	 * @param Schema               $schema   Form schema.
	 * @param string               $page_url Source page.
	 * @return bool Whether all sends succeeded.
	 */
	public static function send_for_entry( $entry_id, array $values, Schema $schema, $page_url ) {
		$context = array(
			'schema'   => $schema,
			'values'   => $values,
			'entry_id' => $entry_id,
			'page_url' => $page_url,
		);
		$entry   = array(
			'id'     => $entry_id,
			'values' => $values,
		);

		$sent = 0;
		$ok   = true;
		foreach ( $schema->notifications() as $notification ) {
			if ( empty( $notification['enabled'] ) ) {
				continue;
			}

			/**
			 * Filters whether a notification goes out for this entry (e.g. conditional notifications).
			 *
			 * @param bool                 $send         Default true.
			 * @param array<string, mixed> $notification Notification from the schema.
			 * @param array<string, mixed> $entry        `{ id, values }`.
			 * @param Schema               $form         Form schema.
			 */
			if ( ! apply_filters( 'formline_send_notification', true, $notification, $entry, $schema ) ) {
				continue;
			}
			$args = Mailer::build( $notification, $context );
			if ( null === $args ) {
				// A copy to the person who answered, who left the (optional) email empty: nothing to send.
				if ( false !== strpos( (string) $notification['to'], '{field:' ) ) {
					continue;
				}
				$ok = false;
				continue;
			}

			/**
			 * Filters the wp_mail() arguments of a notification.
			 *
			 * @param array<string, mixed> $args         `{ to, subject, message, headers }`.
			 * @param array<string, mixed> $notification Notification from the schema.
			 * @param array<string, mixed> $entry        `{ id, values }`.
			 */
			$args = (array) apply_filters( 'formline_notification_args', $args, $notification, $entry );
			$ok   = Mailer::send( $args ) && $ok;
			++$sent;
		}

		if ( $sent > 0 || ! $ok ) {
			( new Repository() )->update( $entry_id, array( 'notification_status' => $ok ? 'sent' : 'failed' ) );
		}
		return $ok;
	}
}
