<?php
/**
 * Builds and sends one notification email.
 *
 * @package Formline
 */

namespace Formline\Notifications;

use Formline\Render\SmartTags;
use Formline\Schema\Schema;
use Formline\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves smart tags per destination (plain text in headers, HTML in the body) and calls wp_mail().
 */
final class Mailer {

	/**
	 * Prepares the wp_mail() arguments for a notification.
	 *
	 * @param array<string, mixed> $notification Notification from the schema.
	 * @param array<string, mixed> $context      Smart tag context (schema, values, entry_id, page_url).
	 * @return array<string, mixed>|null `{ to: string[], subject, message, headers: string[] }`, or null without valid recipients.
	 */
	public static function build( array $notification, array $context ) {
		$to = self::emails( SmartTags::replace( (string) $notification['to'], $context, 'text' ) );
		if ( ! $to ) {
			return null;
		}

		$subject = SmartTags::replace( (string) $notification['subject'], $context, 'text' );
		if ( '' === trim( $subject ) ) {
			$title = isset( $context['schema'] ) && $context['schema'] instanceof Schema ? get_the_title( $context['schema']->form_id() ) : '';
			/* translators: %s: form name. */
			$subject = sprintf( __( 'New entry: %s', 'formline' ), $title );
		}

		$body = SmartTags::replace( (string) $notification['body'], $context, 'html' );
		// Plain text bodies get paragraphs; bodies that already contain block HTML are left alone.
		if ( ! preg_match( '/<(p|table|div|br|ul|ol|h[1-6])\b/i', $body ) ) {
			$body = wpautop( $body );
		}

		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			sprintf( 'From: %s <%s>', self::header_safe( Settings::from_name() ), Settings::from_email() ),
		);
		$reply   = self::emails( SmartTags::replace( (string) $notification['replyTo'], $context, 'text' ) );
		if ( $reply ) {
			$headers[] = 'Reply-To: ' . $reply[0];
		}

		return array(
			'to'      => $to,
			'subject' => self::header_safe( $subject ),
			'message' => self::wrap( wp_kses_post( $body ) ),
			'headers' => $headers,
		);
	}

	/**
	 * Sends prepared arguments.
	 *
	 * @param array<string, mixed> $args Arguments from build() (after the formline_notification_args filter).
	 * @return bool
	 */
	public static function send( array $args ) {
		return (bool) wp_mail( $args['to'], $args['subject'], $args['message'], $args['headers'] );
	}

	/**
	 * Valid addresses from a comma/semicolon separated list.
	 *
	 * @param string $addresses List.
	 * @return string[]
	 */
	public static function emails( $addresses ) {
		$out = array();
		foreach ( preg_split( '/[,;\s]+/', (string) $addresses ) as $candidate ) {
			$email = sanitize_email( $candidate );
			if ( '' !== $email && is_email( $email ) ) {
				$out[] = $email;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Removes line breaks so values can't inject extra headers.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function header_safe( $value ) {
		return trim( (string) preg_replace( '/[\r\n]+/', ' ', wp_specialchars_decode( $value, ENT_QUOTES ) ) );
	}

	/**
	 * Minimal HTML document around the body.
	 *
	 * @param string $body Body HTML.
	 * @return string
	 */
	private static function wrap( $body ) {
		return '<!DOCTYPE html><html><body style="font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;font-size:15px;line-height:1.5;color:#1c1b19">'
			. $body
			. '</body></html>';
	}
}
