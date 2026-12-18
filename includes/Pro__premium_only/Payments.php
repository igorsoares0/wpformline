<?php
/**
 * Stripe Checkout payments.
 *
 * Flow: the entry is saved → a Checkout Session is created for the amount (computed on the server)
 * → the visitor is redirected to Stripe → Stripe's signed webhook marks the entry paid → the
 * notifications and integrations that were held back are sent.
 *
 * @package Formline
 */

namespace Formline\Pro;

use Formline\Entries\Repository;
use Formline\Notifications\NotificationRunner;
use Formline\Pro\Fields\Payment;
use Formline\Rest\SubmitController;
use Formline\Schema\Schema;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Payment metadata on the entry (`payment`): { status: pending|paid|failed|expired|error, amount,
 * currency, session_id, payment_intent, message, updated }.
 */
final class Payments {

	const API          = 'https://api.stripe.com/v1/';
	const TOLERANCE    = 300;
	const ZERO_DECIMAL = array( 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );

	/**
	 * Checkout URL for the entry being processed in this request.
	 *
	 * @var array<int, string>
	 */
	private static $checkout = array();

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action(
			'formline_register_field_types',
			static function ( $registry ) {
				$registry->register( new Payment() );
			}
		);
		add_filter( 'formline_before_save_entry', array( __CLASS__, 'set_amount' ), 20, 3 );
		add_action( 'formline_entry_created', array( __CLASS__, 'start_checkout' ), 1, 3 );
		add_filter( 'formline_confirmation', array( __CLASS__, 'redirect_to_checkout' ), 20, 2 );
		add_filter( 'formline_send_notification', array( __CLASS__, 'hold_until_paid' ), 20, 3 );
		add_filter( 'formline_pro_deliver_now', array( __CLASS__, 'deliver_now' ), 10, 2 );
		add_filter( 'formline_status_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'formline_entry_response', array( __CLASS__, 'entry_response' ), 10, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * The form's payment field, if any (only the first one counts).
	 *
	 * @param Schema $schema Schema.
	 * @return array<string, mixed>|null
	 */
	public static function field( Schema $schema ) {
		foreach ( $schema->fields() as $field ) {
			if ( 'payment' === $field['type'] ) {
				return $field;
			}
		}
		return null;
	}

	/**
	 * Amount due, from the field settings and the (already recomputed) answers.
	 *
	 * @param array<string, mixed> $field  Payment field.
	 * @param array<string, mixed> $values Values keyed by id.
	 * @param Schema               $schema Schema.
	 * @return float
	 */
	public static function amount( array $field, array $values, Schema $schema ) {
		if ( 'fixed' === $field['amountType'] ) {
			return (float) $field['amount'];
		}
		$source = $schema->field_by_name( $field['amountField'] );
		if ( ! $source ) {
			return 0.0;
		}
		return max( 0.0, round( Calculations::number_for( $source, isset( $values[ $source['id'] ] ) ? $values[ $source['id'] ] : '' ), 2 ) );
	}

	/**
	 * Stores the amount as the payment field's value (after calculations ran).
	 *
	 * @param array<string, mixed>                  $values Values.
	 * @param Schema                                $schema Schema.
	 * @param array<int, array<string, mixed>>|null $fields Fields in this submission (null: all).
	 * @return array<string, mixed>
	 */
	public static function set_amount( $values, $schema, $fields = null ) {
		$field = self::field( $schema );
		if ( ! $field ) {
			return $values;
		}
		// A payment hidden by conditional logic, or off the conversation path, charges nothing.
		if ( null !== $fields && ! in_array( $field['id'], array_column( (array) $fields, 'id' ), true ) ) {
			unset( $values[ $field['id'] ] );
			return $values;
		}
		$values[ $field['id'] ] = (string) self::amount( $field, $values, $schema );
		return $values;
	}

	/**
	 * Creates the Checkout Session for a new entry that has something to pay.
	 *
	 * @param int                  $entry_id Entry ID.
	 * @param array<string, mixed> $values   Values.
	 * @param Schema               $schema   Schema.
	 * @return void
	 */
	public static function start_checkout( $entry_id, $values, $schema ) {
		$field = $schema instanceof Schema ? self::field( $schema ) : null;
		if ( ! $field ) {
			return;
		}
		$amount = isset( $values[ $field['id'] ] ) ? (float) $values[ $field['id'] ] : 0.0;
		if ( $amount <= 0 ) {
			return;
		}
		$entry  = ( new Repository() )->find( (int) $entry_id );
		$source = $entry && '' !== $entry['source_url'] ? $entry['source_url'] : home_url( '/' );
		$meta   = array(
			'status'   => 'pending',
			'amount'   => $amount,
			'currency' => $field['currency'],
			'updated'  => gmdate( 'c' ),
		);

		$session = self::create_session( (int) $entry_id, $field, $amount, $values, $schema, $source );
		if ( is_wp_error( $session ) ) {
			$meta['status']  = 'error';
			$meta['message'] = $session->get_error_message();
		} else {
			$meta['session_id']                = $session['id'];
			self::$checkout[ (int) $entry_id ] = $session['url'];
		}
		EntryMeta::set( (int) $entry_id, 'payment', $meta );
	}

	/**
	 * Calls Stripe to create the session.
	 *
	 * @param int                  $entry_id Entry ID.
	 * @param array<string, mixed> $field    Payment field.
	 * @param float                $amount   Amount.
	 * @param array<string, mixed> $values   Values.
	 * @param Schema               $schema   Schema.
	 * @param string               $source   Page the form was sent from.
	 * @return array{id: string, url: string}|\WP_Error
	 */
	private static function create_session( $entry_id, array $field, $amount, array $values, Schema $schema, $source ) {
		$key = ProSettings::get( 'stripe_secret_key' );
		if ( '' === $key ) {
			return new \WP_Error( 'formline_stripe_not_connected', __( 'Stripe isn’t connected.', 'formline' ) );
		}
		$form_id = $schema->form_id();
		$return  = remove_query_arg( array( 'formline_status', 'formline_form' ), $source );
		$name    = '' !== $field['description'] ? \Formline\Render\SmartTags::replace(
			$field['description'],
			array(
				'schema'   => $schema,
				'values'   => $values,
				'entry_id' => $entry_id,
			),
			'text'
		) : get_the_title( $form_id );

		$body = array(
			'mode'                => 'payment',
			'client_reference_id' => (string) $entry_id,
			'success_url'         => add_query_arg(
				array(
					'formline_status' => 'success',
					'formline_form'   => $form_id,
				),
				$return
			),
			'cancel_url'          => add_query_arg(
				array(
					'formline_status' => 'cancelled',
					'formline_form'   => $form_id,
				),
				$return
			),
			'line_items'          => array(
				array(
					'quantity'   => 1,
					'price_data' => array(
						'currency'     => strtolower( $field['currency'] ),
						'unit_amount'  => self::minor_units( $amount, $field['currency'] ),
						'product_data' => array( 'name' => '' !== trim( $name ) ? $name : __( 'Payment', 'formline' ) ),
					),
				),
			),
			'metadata'            => array(
				'formline_entry_id' => (string) $entry_id,
				'formline_form_id'  => (string) $form_id,
			),
		);
		foreach ( $schema->fields() as $f ) {
			if ( 'email' === $f['type'] && ! empty( $values[ $f['id'] ] ) && is_email( $values[ $f['id'] ] ) ) {
				$body['customer_email'] = $values[ $f['id'] ];
				break;
			}
		}

		$response = wp_remote_post(
			self::API . 'checkout/sessions',
			array(
				'timeout' => 15,
				'headers' => array(
					'Authorization'   => 'Bearer ' . $key,
					'Idempotency-Key' => 'formline-entry-' . $entry_id . '-' . wp_hash( (string) $entry_id ),
				),
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( empty( $data['id'] ) || empty( $data['url'] ) ) {
			return new \WP_Error( 'formline_stripe_error', isset( $data['error']['message'] ) ? $data['error']['message'] : __( 'Stripe didn’t create the payment page.', 'formline' ) );
		}
		return array(
			'id'  => (string) $data['id'],
			'url' => (string) $data['url'],
		);
	}

	/**
	 * Amount in the currency's smallest unit (cents, except zero-decimal currencies).
	 *
	 * @param float  $amount   Amount.
	 * @param string $currency ISO code.
	 * @return int
	 */
	public static function minor_units( $amount, $currency ) {
		return in_array( strtoupper( $currency ), self::ZERO_DECIMAL, true ) ? (int) round( $amount ) : (int) round( $amount * 100 );
	}

	/**
	 * Sends the visitor to Stripe instead of showing the confirmation, or explains a failure.
	 *
	 * @param array<string, string>     $confirmation Confirmation.
	 * @param array<string, mixed>|null $entry        Entry (null for spam).
	 * @return array<string, string>
	 */
	public static function redirect_to_checkout( $confirmation, $entry ) {
		if ( ! $entry ) {
			return $confirmation;
		}
		$id = (int) $entry['id'];
		if ( isset( self::$checkout[ $id ] ) ) {
			return array(
				'type' => 'redirect',
				'url'  => self::$checkout[ $id ],
			);
		}
		$meta = EntryMeta::get( $id, 'payment' );
		if ( is_array( $meta ) && 'error' === $meta['status'] ) {
			return array(
				'type' => 'message',
				'html' => '<p>' . esc_html__( 'We saved your answers, but couldn’t open the payment page. Please contact us to complete the payment.', 'formline' ) . '</p>',
			);
		}
		return $confirmation;
	}

	/**
	 * Whether an entry is waiting for its payment.
	 *
	 * @param int $entry_id Entry ID.
	 * @return bool
	 */
	public static function is_pending( $entry_id ) {
		$meta = EntryMeta::get( (int) $entry_id, 'payment' );
		return is_array( $meta ) && 'pending' === $meta['status'];
	}

	/**
	 * Holds notifications back until the payment succeeds.
	 *
	 * @param bool                 $send         Decision.
	 * @param array<string, mixed> $notification Notification.
	 * @param array<string, mixed> $entry        Entry `{ id, values }`.
	 * @return bool
	 */
	public static function hold_until_paid( $send, $notification, $entry ) {
		return $send && ! self::is_pending( (int) $entry['id'] );
	}

	/**
	 * Holds integrations back until the payment succeeds.
	 *
	 * @param bool $now      Decision.
	 * @param int  $entry_id Entry ID.
	 * @return bool
	 */
	public static function deliver_now( $now, $entry_id ) {
		return $now && ! self::is_pending( (int) $entry_id );
	}

	/**
	 * "Payment cancelled" notice when the visitor comes back from Stripe without paying.
	 *
	 * @param array<string, string> $notices Notices.
	 * @return array<string, string>
	 */
	public static function notices( $notices ) {
		$notices['cancelled'] = __( 'The payment was cancelled, so your submission isn’t complete. You can send the form again to pay.', 'formline' );
		return $notices;
	}

	/**
	 * Adds the payment status to entries in the REST API.
	 *
	 * @param array<string, mixed> $data  API data.
	 * @param array<string, mixed> $entry Entry.
	 * @return array<string, mixed>
	 */
	public static function entry_response( $data, $entry ) {
		$meta = EntryMeta::get( (int) $entry['id'], 'payment' );
		if ( is_array( $meta ) ) {
			$data['payment'] = $meta;
		}
		return $data;
	}

	/**
	 * `POST /formline/v1/stripe/webhook`.
	 *
	 * @return void
	 */
	public static function routes() {
		register_rest_route(
			SubmitController::NAMESPACE_V1,
			'/stripe/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'webhook' ),
				// Stripe can't log in: the request is authenticated by its signature instead.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Verifies Stripe's signature header (`t=…,v1=…`) over the raw body.
	 *
	 * @param string $payload Raw body.
	 * @param string $header  Stripe-Signature header.
	 * @param string $secret  Webhook signing secret.
	 * @param int    $now     Current time.
	 * @return bool
	 */
	public static function verify_signature( $payload, $header, $secret, $now = null ) {
		if ( '' === $secret || '' === $header ) {
			return false;
		}
		$timestamp  = 0;
		$signatures = array();
		foreach ( explode( ',', $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			if ( 't' === $pair[0] ) {
				$timestamp = (int) $pair[1];
			} elseif ( 'v1' === $pair[0] ) {
				$signatures[] = $pair[1];
			}
		}
		$now = null === $now ? time() : $now;
		if ( ! $timestamp || abs( $now - $timestamp ) > self::TOLERANCE ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
		foreach ( $signatures as $signature ) {
			if ( hash_equals( $expected, $signature ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Handles Stripe events.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function webhook( WP_REST_Request $request ) {
		$payload = (string) $request->get_body();
		if ( ! self::verify_signature( $payload, (string) $request->get_header( 'stripe_signature' ), ProSettings::get( 'stripe_webhook_secret' ) ) ) {
			return new WP_REST_Response( array( 'error' => 'invalid signature' ), 400 );
		}
		$event   = json_decode( $payload, true );
		$session = isset( $event['data']['object'] ) ? $event['data']['object'] : array();
		$type    = isset( $event['type'] ) ? $event['type'] : '';
		$entry   = isset( $session['metadata']['formline_entry_id'] ) ? (int) $session['metadata']['formline_entry_id'] : 0;
		// Several sites can share a Stripe account, and entry IDs repeat across them: only the
		// session this entry started may change it. Answer 200 either way so Stripe doesn't retry.
		if ( ! $entry || ! self::is_entry_session( $entry, isset( $session['id'] ) ? $session['id'] : '' ) ) {
			return new WP_REST_Response( array( 'ignored' => true ) );
		}

		switch ( $type ) {
			case 'checkout.session.completed':
				// Bank transfers and vouchers complete later (async_payment_succeeded).
				if ( isset( $session['payment_status'] ) && 'paid' === $session['payment_status'] ) {
					self::mark_paid( $entry, $session );
				}
				break;
			case 'checkout.session.async_payment_succeeded':
				self::mark_paid( $entry, $session );
				break;
			case 'checkout.session.async_payment_failed':
				self::update_status( $entry, 'failed' );
				break;
			case 'checkout.session.expired':
				self::update_status( $entry, 'expired' );
				break;
		}
		return new WP_REST_Response( array( 'received' => true ) );
	}

	/**
	 * Whether a Checkout Session is the one created for this entry.
	 *
	 * @param int    $entry_id   Entry ID.
	 * @param string $session_id Session ID from the event.
	 * @return bool
	 */
	public static function is_entry_session( $entry_id, $session_id ) {
		$meta = EntryMeta::get( $entry_id, 'payment' );
		return is_array( $meta ) && ! empty( $meta['session_id'] ) && is_string( $session_id ) && '' !== $session_id
			&& hash_equals( (string) $meta['session_id'], $session_id );
	}

	/**
	 * Marks the entry paid (once) and sends what was held back.
	 *
	 * @param int                  $entry_id Entry ID.
	 * @param array<string, mixed> $session  Checkout Session.
	 * @return void
	 */
	public static function mark_paid( $entry_id, array $session ) {
		$meta = EntryMeta::get( $entry_id, 'payment' );
		if ( ! is_array( $meta ) || 'paid' === $meta['status'] ) {
			return; // Unknown entry or already handled: Stripe may send an event twice.
		}
		$meta['status']         = 'paid';
		$meta['payment_intent'] = isset( $session['payment_intent'] ) ? (string) $session['payment_intent'] : '';
		$meta['updated']        = gmdate( 'c' );
		EntryMeta::set( $entry_id, 'payment', $meta );

		$entry  = ( new Repository() )->find( $entry_id );
		$schema = $entry ? Schema::load( (int) $entry['form_id'] ) : null;
		if ( $entry && $schema ) {
			NotificationRunner::send_for_entry( $entry_id, $entry['values'], $schema, (string) $entry['source_url'] );
			Integrations::run_for_entry( $entry_id, $schema );
		}
		/**
		 * Fires when an entry's payment succeeds.
		 *
		 * @param int                  $entry_id Entry ID.
		 * @param array<string, mixed> $payment  Payment metadata.
		 */
		do_action( 'formline_payment_completed', $entry_id, $meta );
	}

	/**
	 * Updates the status of an unpaid entry.
	 *
	 * @param int    $entry_id Entry ID.
	 * @param string $status   failed|expired.
	 * @return void
	 */
	private static function update_status( $entry_id, $status ) {
		$meta = EntryMeta::get( $entry_id, 'payment' );
		if ( is_array( $meta ) && 'paid' !== $meta['status'] ) {
			$meta['status']  = $status;
			$meta['updated'] = gmdate( 'c' );
			EntryMeta::set( $entry_id, 'payment', $meta );
		}
	}
}
