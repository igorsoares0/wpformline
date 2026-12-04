<?php
/**
 * Admin REST endpoints for global settings and test emails.
 *
 * @package Formline
 */

namespace Formline\Rest;

use Formline\Install\Installer;
use Formline\Notifications\Mailer;
use Formline\Plugin;
use Formline\Schema\Sanitizer;
use Formline\Schema\Schema;
use Formline\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `/formline/v1/settings` and `/formline/v1/notifications/test`.
 */
final class SettingsController {

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$ns   = SubmitController::NAMESPACE_V1;
		$auth = array( $this, 'can_manage' );

		register_rest_route(
			$ns,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => $auth,
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => $auth,
				),
			)
		);

		register_rest_route(
			$ns,
			'/notifications/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'test_email' ),
				'permission_callback' => $auth,
				'args'                => array(
					'to'           => array(
						'type'    => 'string',
						'default' => '',
					),
					'formId'       => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'schema'       => array( 'type' => 'object' ),
					'notification' => array( 'type' => 'object' ),
				),
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( Installer::CAPABILITY );
	}

	/**
	 * `GET /settings`.
	 *
	 * @return WP_REST_Response
	 */
	public function show() {
		return new WP_REST_Response( self::payload() );
	}

	/**
	 * `PUT /settings`: partial update.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function update( WP_REST_Request $request ) {
		$input = $request->get_json_params();
		Settings::update( is_array( $input ) ? $input : $request->get_body_params() );
		return new WP_REST_Response( self::payload() );
	}

	/**
	 * `POST /notifications/test`: sends a notification with sample answers.
	 * With a `notification` (and the draft `schema`), it tests the builder's unsaved settings;
	 * without, it sends a plain test to `to` to check the site can send email at all.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function test_email( WP_REST_Request $request ) {
		$notification = $request['notification'];

		if ( is_array( $notification ) ) {
			$schema = new Schema( self::draft_schema( $request['schema'] ), (int) $request['formId'] );
			$args   = Mailer::build(
				array_merge(
					array(
						'to'      => '',
						'replyTo' => '',
						'subject' => '',
						'body'    => '{all_fields}',
					),
					$notification
				),
				array(
					'schema'   => $schema,
					'values'   => self::sample_values( $schema ),
					'entry_id' => 0,
					'page_url' => home_url( '/' ),
				)
			);
			if ( null === $args ) {
				return new WP_Error( 'formline_no_recipient', __( 'Add at least one valid email address in “Send to”.', 'formline' ), array( 'status' => 400 ) );
			}
			/* translators: %s: email subject. */
			$args['subject'] = sprintf( __( '[Test] %s', 'formline' ), $args['subject'] );
		} else {
			$to = Mailer::emails( '' !== $request['to'] ? $request['to'] : wp_get_current_user()->user_email );
			if ( ! $to ) {
				return new WP_Error( 'formline_no_recipient', __( 'Enter a valid email address.', 'formline' ), array( 'status' => 400 ) );
			}
			$args = array(
				'to'      => $to,
				'subject' => __( 'Test email from your forms', 'formline' ),
				'message' => '<p>' . esc_html__( 'If you can read this, your site can send form notifications.', 'formline' ) . '</p>',
				'headers' => array(
					'Content-Type: text/html; charset=UTF-8',
					sprintf( 'From: %s <%s>', Settings::from_name(), Settings::from_email() ),
				),
			);
		}

		$error = null;
		$catch = static function ( $wp_error ) use ( &$error ) {
			$error = $wp_error;
		};
		add_action( 'wp_mail_failed', $catch );
		$sent = Mailer::send( $args );
		remove_action( 'wp_mail_failed', $catch );

		if ( ! $sent ) {
			return new WP_Error(
				'formline_mail_failed',
				__( 'WordPress couldn’t send the email. An SMTP plugin usually fixes this.', 'formline' ),
				array(
					'status' => 500,
					'detail' => $error instanceof WP_Error ? $error->get_error_message() : '',
				)
			);
		}
		return new WP_REST_Response(
			array(
				'sent' => true,
				'to'   => $args['to'],
			)
		);
	}

	/**
	 * Settings for the browser, plus a few facts the UI needs.
	 *
	 * @return array<string, mixed>
	 */
	private static function payload() {
		return array_merge(
			Settings::public_values(),
			array(
				'effective_from_name'  => Settings::from_name(),
				'effective_from_email' => Settings::from_email(),
				'site_host'            => wp_parse_url( home_url(), PHP_URL_HOST ),
			)
		);
	}

	/**
	 * Sanitized draft schema from the builder (or an empty one).
	 *
	 * @param mixed $raw Raw schema.
	 * @return array<string, mixed>
	 */
	private static function draft_schema( $raw ) {
		$clean = ( new Sanitizer() )->sanitize( is_array( $raw ) ? $raw : array() );
		return is_wp_error( $clean ) ? array( 'fields' => array() ) : $clean;
	}

	/**
	 * Plausible sample answers for each field, used by test emails.
	 *
	 * @param Schema $schema Schema.
	 * @return array<string, mixed>
	 */
	private static function sample_values( Schema $schema ) {
		$registry = Plugin::instance()->fields();
		$values   = array();
		foreach ( $schema->fields() as $field ) {
			$type = $registry->get( $field['type'] );
			if ( ! $type || ! $type->has_value() ) {
				continue;
			}
			switch ( $field['type'] ) {
				case 'email':
					$values[ $field['id'] ] = 'jane@example.com';
					break;
				case 'number':
					$values[ $field['id'] ] = '42';
					break;
				case 'phone':
					$values[ $field['id'] ] = '+1 555 010 0200';
					break;
				case 'date':
					$values[ $field['id'] ] = gmdate( 'Y-m-d' );
					break;
				case 'select':
				case 'radio':
					$values[ $field['id'] ] = isset( $field['options'][0]['value'] ) ? $field['options'][0]['value'] : '';
					break;
				case 'checkbox':
					$values[ $field['id'] ] = isset( $field['options'][0]['value'] ) ? array( $field['options'][0]['value'] ) : array();
					break;
				default:
					/* translators: %s: field label. */
					$values[ $field['id'] ] = sprintf( __( 'Sample %s', 'formline' ), strtolower( '' !== $field['label'] ? $field['label'] : $field['name'] ) );
			}
		}
		return $values;
	}
}
