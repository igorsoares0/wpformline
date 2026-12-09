<?php
/**
 * Integrations: send entries to webhooks, Mailchimp and Google Sheets.
 *
 * Schema: "integrations": [ { id, type, name, enabled, conditions?, config: {…} } ]
 *
 * @package Formline
 */

namespace Formline\Pro;

use Formline\Entries\Repository;
use Formline\Install\Installer;
use Formline\Plugin;
use Formline\Pro\Integrations\GoogleSheets;
use Formline\Pro\Integrations\Integration;
use Formline\Pro\Integrations\Mailchimp;
use Formline\Pro\Integrations\Result;
use Formline\Pro\Integrations\Webhook;
use Formline\Rest\SubmitController;
use Formline\Schema\Schema;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Delivery runs after the response is sent; failures worth retrying are retried 3 times (1 min,
 * 10 min, 1 h) through WP-Cron. Every attempt is recorded in the entry's `deliveries` metadata.
 */
final class Integrations {

	const MAX          = 20;
	const RETRY_HOOK   = 'formline_retry_integration';
	const RETRY_DELAYS = array( 60, 600, 3600 );

	/**
	 * Entries waiting for delivery at shutdown.
	 *
	 * @var array<int, array{0: int, 1: Schema}>
	 */
	private static $queue = array();

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'formline_sanitize_schema', array( __CLASS__, 'sanitize' ), 10, 2 );
		add_action( 'formline_entry_created', array( __CLASS__, 'on_entry_created' ), 20, 3 );
		add_action( self::RETRY_HOOK, array( __CLASS__, 'retry' ), 10, 3 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Integration types keyed by slug.
	 *
	 * @return array<string, Integration>
	 */
	public static function types() {
		$types = array();
		foreach ( array( new Webhook(), new Mailchimp(), new GoogleSheets() ) as $type ) {
			$types[ $type->type() ] = $type;
		}
		/**
		 * Filters the integration types.
		 *
		 * @param array<string, Integration> $types Types keyed by slug.
		 */
		return (array) apply_filters( 'formline_integration_types', $types );
	}

	/**
	 * Keeps and sanitizes `integrations`.
	 *
	 * @param array<string, mixed> $clean Sanitized schema.
	 * @param array<string, mixed> $raw   Raw schema.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $clean, $raw ) {
		$types = self::types();
		$out   = array();
		foreach ( array_slice( isset( $raw['integrations'] ) && is_array( $raw['integrations'] ) ? array_values( $raw['integrations'] ) : array(), 0, self::MAX ) as $i => $item ) {
			if ( ! is_array( $item ) || empty( $item['type'] ) || ! isset( $types[ $item['type'] ] ) ) {
				continue;
			}
			$integration = array(
				'id'      => isset( $item['id'] ) && preg_match( '/^i[a-z0-9]{1,12}$/', (string) $item['id'] ) ? $item['id'] : 'i' . ( $i + 1 ),
				'type'    => $item['type'],
				'name'    => isset( $item['name'] ) ? sanitize_text_field( (string) $item['name'] ) : '',
				'enabled' => ! isset( $item['enabled'] ) || ! empty( $item['enabled'] ),
				'config'  => $types[ $item['type'] ]->sanitize( isset( $item['config'] ) && is_array( $item['config'] ) ? $item['config'] : array() ),
			);
			$conditions  = Conditions::sanitize( isset( $item['conditions'] ) ? $item['conditions'] : null );
			if ( $conditions ) {
				$integration['conditions'] = $conditions;
			}
			$out[] = $integration;
		}
		$clean['integrations'] = $out;
		return $clean;
	}

	/**
	 * Queues the new entry (unless another module, like payments, holds deliveries back).
	 *
	 * @param int                  $entry_id Entry ID.
	 * @param array<string, mixed> $values   Values.
	 * @param Schema               $schema   Schema.
	 * @return void
	 */
	public static function on_entry_created( $entry_id, $values, $schema ) {
		if ( ! $schema instanceof Schema || ! self::of( $schema ) ) {
			return;
		}
		/**
		 * Filters whether integrations run now; payments defer them until the payment succeeds.
		 *
		 * @param bool   $now      Default true.
		 * @param int    $entry_id Entry ID.
		 * @param Schema $schema   Schema.
		 */
		if ( ! apply_filters( 'formline_pro_deliver_now', true, $entry_id, $schema ) ) {
			return;
		}
		/** This filter is documented in includes/Notifications/NotificationRunner.php */
		if ( ! apply_filters( 'formline_send_notifications_async', true ) ) {
			self::run_for_entry( (int) $entry_id, $schema );
			return;
		}
		if ( ! self::$queue ) {
			add_action( 'shutdown', array( __CLASS__, 'flush_queue' ), 2 );
		}
		self::$queue[] = array( (int) $entry_id, $schema );
	}

	/**
	 * Runs queued deliveries after the response.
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
			self::run_for_entry( $item[0], $item[1] );
		}
	}

	/**
	 * Delivers an entry to every enabled integration whose conditions match.
	 *
	 * @param int    $entry_id Entry ID.
	 * @param Schema $schema   Schema.
	 * @return array<string, array<string, mixed>> Log keyed by integration id.
	 */
	public static function run_for_entry( $entry_id, Schema $schema ) {
		$entry = ( new Repository() )->find( $entry_id );
		if ( ! $entry ) {
			return array();
		}
		foreach ( self::of( $schema ) as $integration ) {
			if ( empty( $integration['enabled'] ) ) {
				continue;
			}
			if ( ! empty( $integration['conditions'] ) && ! Conditions::passes( $integration['conditions'], $entry['values'] ) ) {
				self::log( $entry_id, $integration, Result::skipped( __( 'Conditions didn’t match.', 'formline' ) ), 0 );
				continue;
			}
			self::deliver( $entry, $schema, $integration, 1 );
		}
		return (array) EntryMeta::get( $entry_id, 'deliveries' );
	}

	/**
	 * One attempt; schedules the next one when it makes sense.
	 *
	 * @param array<string, mixed> $entry       Entry.
	 * @param Schema               $schema      Schema.
	 * @param array<string, mixed> $integration Integration.
	 * @param int                  $attempt     Attempt number (1-based).
	 * @return array<string, mixed> Result.
	 */
	public static function deliver( array $entry, Schema $schema, array $integration, $attempt ) {
		$types  = self::types();
		$type   = $types[ $integration['type'] ];
		$result = $type->deliver( $integration['config'], self::payload( $schema, $entry ) );
		self::log( (int) $entry['id'], $integration, $result, $attempt );

		if ( 'failed' === $result['status'] && $result['retry'] && $attempt <= count( self::RETRY_DELAYS ) ) {
			wp_schedule_single_event( time() + self::RETRY_DELAYS[ $attempt - 1 ], self::RETRY_HOOK, array( (int) $entry['id'], $integration['id'], $attempt + 1 ) );
		}
		/**
		 * Fires after an integration attempt.
		 *
		 * @param array<string, mixed> $result      `{ status, code, message, retry }`.
		 * @param array<string, mixed> $integration Integration.
		 * @param array<string, mixed> $entry       Entry.
		 */
		do_action( 'formline_integration_delivered', $result, $integration, $entry );
		return $result;
	}

	/**
	 * Cron retry.
	 *
	 * @param int    $entry_id       Entry ID.
	 * @param string $integration_id Integration id.
	 * @param int    $attempt        Attempt number.
	 * @return void
	 */
	public static function retry( $entry_id, $integration_id, $attempt ) {
		$entry  = ( new Repository() )->find( (int) $entry_id );
		$schema = $entry ? Schema::load( (int) $entry['form_id'] ) : null;
		if ( ! $entry || ! $schema ) {
			return;
		}
		foreach ( self::of( $schema ) as $integration ) {
			if ( $integration['id'] === $integration_id && ! empty( $integration['enabled'] ) ) {
				self::deliver( $entry, $schema, $integration, (int) $attempt );
			}
		}
	}

	/**
	 * Integrations of a schema.
	 *
	 * @param Schema $schema Schema.
	 * @return array<int, array<string, mixed>>
	 */
	public static function of( Schema $schema ) {
		$data = $schema->to_array();
		return isset( $data['integrations'] ) && is_array( $data['integrations'] ) ? $data['integrations'] : array();
	}

	/**
	 * Data handed to integrations.
	 *
	 * - fields:      raw answers by field name (strings/arrays);
	 * - display:     human-readable answers by field name (option labels, file names, formatted totals);
	 * - webhook:     JSON body for webhooks;
	 * - sheetHeader / sheetRow: one row for spreadsheets.
	 *
	 * @param Schema               $schema Schema.
	 * @param array<string, mixed> $entry  Entry with values.
	 * @return array<string, mixed>
	 */
	public static function payload( Schema $schema, array $entry ) {
		$registry = Plugin::instance()->fields();
		$fields   = array();
		$display  = array();
		$labels   = array();
		$header   = array( __( 'Submitted', 'formline' ), __( 'Entry ID', 'formline' ) );
		$row      = array( get_date_from_gmt( $entry['created_at'], 'Y-m-d H:i:s' ), (string) $entry['id'] );

		foreach ( $schema->fields() as $field ) {
			$type = $registry->get( $field['type'] );
			if ( ! $type || ! $type->has_value() || empty( $field['name'] ) ) {
				continue;
			}
			$value                     = isset( $entry['values'][ $field['id'] ] ) ? $entry['values'][ $field['id'] ] : '';
			$text                      = '' === $value || array() === $value ? '' : $type->format_value( $value, $field );
			$fields[ $field['name'] ]  = $value;
			$display[ $field['name'] ] = $text;
			$labels[ $field['name'] ]  = '' !== $field['label'] ? $field['label'] : $field['name'];
			$header[]                  = $labels[ $field['name'] ];
			$row[]                     = $text;
		}

		return array(
			'fields'      => $fields,
			'display'     => $display,
			'webhook'     => array(
				'event'  => 'entry.created',
				'form'   => array(
					'id'    => $schema->form_id(),
					'title' => get_the_title( $schema->form_id() ),
				),
				'entry'  => array(
					'id'         => (int) $entry['id'],
					'created_at' => mysql_to_rfc3339( $entry['created_at'] ),
					'source_url' => (string) $entry['source_url'],
				),
				'fields' => (object) $display,
				'raw'    => (object) $fields,
				'labels' => (object) $labels,
			),
			'sheetHeader' => $header,
			'sheetRow'    => $row,
		);
	}

	/**
	 * Records an attempt in the entry's `deliveries` metadata.
	 *
	 * @param int                  $entry_id    Entry ID.
	 * @param array<string, mixed> $integration Integration.
	 * @param array<string, mixed> $result      Result.
	 * @param int                  $attempt     Attempt number.
	 * @return void
	 */
	private static function log( $entry_id, array $integration, array $result, $attempt ) {
		$log = (array) EntryMeta::get( $entry_id, 'deliveries' );

		$log[ $integration['id'] ] = array(
			'type'     => $integration['type'],
			'name'     => $integration['name'],
			'status'   => $result['status'],
			'code'     => $result['code'],
			'message'  => $result['message'],
			'attempts' => (int) $attempt,
			'pending'  => 'failed' === $result['status'] && $result['retry'] && $attempt <= count( self::RETRY_DELAYS ),
			'at'       => gmdate( 'c' ),
		);
		EntryMeta::set( $entry_id, 'deliveries', $log );
	}

	/**
	 * REST routes for the builder and the entries screen.
	 *
	 * @return void
	 */
	public static function routes() {
		$ns   = SubmitController::NAMESPACE_V1;
		$auth = static function () {
			return current_user_can( Installer::CAPABILITY );
		};

		register_rest_route(
			$ns,
			'/entries/(?P<id>\d+)/deliveries',
			array(
				'methods'             => 'GET',
				'permission_callback' => $auth,
				'callback'            => static function ( WP_REST_Request $request ) {
					return new WP_REST_Response( (object) (array) EntryMeta::get( (int) $request['id'], 'deliveries' ) );
				},
			)
		);

		register_rest_route(
			$ns,
			'/entries/(?P<id>\d+)/deliveries/(?P<integration>i[a-z0-9]+)/retry',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => static function ( WP_REST_Request $request ) {
					$entry  = ( new Repository() )->find( (int) $request['id'] );
					$schema = $entry ? Schema::load( (int) $entry['form_id'] ) : null;
					if ( ! $entry || ! $schema ) {
						return new \WP_Error( 'formline_entry_not_found', __( 'Entry not found.', 'formline' ), array( 'status' => 404 ) );
					}
					foreach ( self::of( $schema ) as $integration ) {
						if ( $integration['id'] === $request['integration'] ) {
							return new WP_REST_Response( self::deliver( $entry, $schema, $integration, 1 ) );
						}
					}
					return new \WP_Error( 'formline_integration_not_found', __( 'This integration no longer exists.', 'formline' ), array( 'status' => 404 ) );
				},
			)
		);

		register_rest_route(
			$ns,
			'/integrations/test',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'test' ),
			)
		);

		register_rest_route(
			$ns,
			'/integrations/mailchimp/lists',
			array(
				'methods'             => 'GET',
				'permission_callback' => $auth,
				'callback'            => static function () {
					$lists = Mailchimp::lists();
					return is_wp_error( $lists ) ? $lists : new WP_REST_Response( $lists );
				},
			)
		);
	}

	/**
	 * `POST /integrations/test`: sends sample answers through an unsaved integration.
	 *
	 * @param WP_REST_Request $request Request with `integration` and the draft `schema`.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function test( WP_REST_Request $request ) {
		$params = (array) $request->get_json_params();
		$draft  = ( new \Formline\Schema\Sanitizer() )->sanitize(
			array_merge(
				isset( $params['schema'] ) && is_array( $params['schema'] ) ? $params['schema'] : array(),
				array( 'integrations' => array( isset( $params['integration'] ) ? $params['integration'] : array() ) )
			)
		);
		if ( is_wp_error( $draft ) || empty( $draft['integrations'] ) ) {
			return new \WP_Error( 'formline_bad_integration', __( 'Check the integration settings.', 'formline' ), array( 'status' => 400 ) );
		}
		$schema = new Schema( $draft, isset( $params['formId'] ) ? (int) $params['formId'] : 0 );
		$values = array();
		foreach ( $schema->fields() as $field ) {
			if ( ! empty( $field['name'] ) ) {
				$values[ $field['id'] ] = 'email' === $field['type'] ? 'test@example.com' : ( isset( $field['options'][0]['value'] ) ? $field['options'][0]['value'] : __( 'Test', 'formline' ) );
			}
		}
		$types  = self::types();
		$item   = $draft['integrations'][0];
		$result = $types[ $item['type'] ]->deliver(
			$item['config'],
			self::payload(
				$schema,
				array(
					'id'         => 0,
					'created_at' => current_time( 'mysql', true ),
					'source_url' => home_url( '/' ),
					'values'     => $values,
				)
			)
		);
		return new WP_REST_Response( $result );
	}
}
