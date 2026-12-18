<?php
/**
 * Stripe Checkout payments.
 *
 * @package Formline
 */

namespace Formline\Tests\Pro;

use Formline\Pro\EntryMeta;
use Formline\Pro\Payments;
use Formline\Pro\ProSettings;
use WP_REST_Request;

/**
 * @covers \Formline\Pro\Payments
 * @covers \Formline\Pro\Fields\Payment
 */
class PaymentsTest extends ProTestCase {

	/**
	 * HTTP requests to Stripe / webhooks.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private $requests = array();

	/**
	 * Mails.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $mails = array();

	public function set_up() {
		parent::set_up();
		EntryMeta::install();
		ProSettings::update(
			array(
				'stripe_secret_key'     => 'sk_test_abc',
				'stripe_webhook_secret' => 'whsec_test',
			)
		);
		$this->requests = array();
		$this->mails    = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->requests[] = array( $url, $args );
				$body             = false !== strpos( $url, 'checkout/sessions' )
					? '{"id":"cs_test_1","url":"https://checkout.stripe.com/c/pay/cs_test_1"}'
					: '{}';
				return array(
					'headers'  => array(),
					'body'     => $body,
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
		add_filter(
			'pre_wp_mail',
			function ( $short, $atts ) {
				$this->mails[] = $atts;
				return true;
			},
			10,
			2
		);
	}

	private function form() {
		$schema                  = $this->contact_schema();
		$schema['fields'][]      = array(
			'id'    => 'f_qty',
			'type'  => 'number',
			'name'  => 'qty',
			'label' => 'Seats',
		);
		$schema['fields'][]      = array(
			'id'       => 'f_tot',
			'type'     => 'calculation',
			'name'     => 'total',
			'label'    => 'Total',
			'formula'  => '{qty} * 49.9',
			'format'   => 'currency',
			'currency' => 'BRL',
		);
		$schema['fields'][]      = array(
			'id'          => 'f_pay',
			'type'        => 'payment',
			'label'       => 'Payment',
			'amountType'  => 'field',
			'amountField' => 'total',
			'currency'    => 'BRL',
			'description' => 'Workshop for {field:full_name}',
		);
		$schema['notifications'] = array( array( 'to' => 'team@example.com' ) );
		$schema['integrations']  = array(
			array(
				'type'   => 'webhook',
				'config' => array( 'url' => 'https://hooks.example.com/x' ),
			),
		);
		return $this->create_form( $schema );
	}

	private function signed_event( array $event, $secret = 'whsec_test', $time = null ) {
		$payload = (string) wp_json_encode( $event );
		$time    = null === $time ? time() : $time;
		$request = new WP_REST_Request( 'POST', '/formline/v1/stripe/webhook' );
		$request->set_body( $payload );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_header( 'Stripe-Signature', 't=' . $time . ',v1=' . hash_hmac( 'sha256', $time . '.' . $payload, $secret ) );
		return rest_do_request( $request );
	}

	public function test_checkout_flow_holds_notifications_and_integrations_until_paid() {
		$form_id  = $this->form();
		$response = $this->submit(
			$form_id,
			$this->valid_params(
				$form_id,
				array(
					'f_name'  => 'Ana',
					'f_email' => 'ana@example.com',
					'f_qty'   => '2',
					'f_pay'   => '0.01',
				)
			)
		);

		// Redirect to Stripe, with the amount computed on the server (2 × 49.90 = 99.80 BRL).
		$this->assertSame( 'redirect', $response->get_data()['type'] );
		$this->assertSame( 'https://checkout.stripe.com/c/pay/cs_test_1', $response->get_data()['url'] );
		$session = $this->requests[0][1]['body'];
		$this->assertSame( 9980, $session['line_items'][0]['price_data']['unit_amount'] );
		$this->assertSame( 'brl', $session['line_items'][0]['price_data']['currency'] );
		$this->assertSame( 'Workshop for Ana', $session['line_items'][0]['price_data']['product_data']['name'] );
		$this->assertSame( 'ana@example.com', $session['customer_email'] );
		$this->assertSame( 'Bearer sk_test_abc', $this->requests[0][1]['headers']['Authorization'] );

		global $wpdb;
		$entry_id = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}formline_entries" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( 'pending', EntryMeta::get( $entry_id, 'payment' )['status'] );
		$this->assertCount( 0, $this->mails, 'Notification held back' );
		$this->assertCount( 1, $this->requests, 'Webhook integration held back' );

		// Stripe confirms the payment.
		$event = array(
			'type' => 'checkout.session.completed',
			'data' => array(
				'object' => array(
					'id'             => 'cs_test_1',
					'payment_status' => 'paid',
					'payment_intent' => 'pi_123',
					'metadata'       => array( 'formline_entry_id' => (string) $entry_id ),
				),
			),
		);
		$this->assertSame( 200, $this->signed_event( $event )->get_status() );
		$payment = EntryMeta::get( $entry_id, 'payment' );
		$this->assertSame( 'paid', $payment['status'] );
		$this->assertSame( 'pi_123', $payment['payment_intent'] );
		$this->assertCount( 1, $this->mails, 'Notification sent after payment' );
		$this->assertCount( 2, $this->requests, 'Integration ran after payment' );

		// Stripe retries the same event: nothing is sent twice.
		$this->signed_event( $event );
		$this->assertCount( 1, $this->mails );
	}

	/**
	 * Submits the paid form and returns the pending entry (Checkout Session `cs_test_1`).
	 *
	 * @return int Entry ID.
	 */
	private function pending_entry() {
		$form_id = $this->form();
		$this->submit(
			$form_id,
			$this->valid_params(
				$form_id,
				array(
					'f_name'  => 'Ana',
					'f_email' => 'ana@example.com',
					'f_qty'   => '10',
				)
			)
		);
		global $wpdb;
		$entry_id = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}formline_entries" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( 'pending', EntryMeta::get( $entry_id, 'payment' )['status'] );
		return $entry_id;
	}

	private function session_event( $type, array $session ) {
		return array(
			'type' => $type,
			'data' => array( 'object' => $session ),
		);
	}

	public function test_a_session_from_another_site_cannot_change_the_entry() {
		$entry_id = $this->pending_entry();
		// Another site on the same Stripe account: same entry ID, different (cheaper) session.
		$foreign = array(
			'id'             => 'cs_other_site',
			'payment_status' => 'paid',
			'amount_total'   => 100,
			'payment_intent' => 'pi_other',
			'metadata'       => array( 'formline_entry_id' => (string) $entry_id ),
		);
		foreach ( array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed', 'checkout.session.expired' ) as $type ) {
			$response = $this->signed_event( $this->session_event( $type, $foreign ) );
			$this->assertSame( 200, $response->get_status(), "{$type}: answered so Stripe doesn't retry" );
			$this->assertTrue( $response->get_data()['ignored'], $type );
			$this->assertSame( 'pending', EntryMeta::get( $entry_id, 'payment' )['status'], $type );
		}
		$this->assertCount( 0, $this->mails, 'Nothing released' );
	}

	public function test_client_reference_id_alone_is_not_trusted() {
		$entry_id = $this->pending_entry();
		$response = $this->signed_event(
			$this->session_event(
				'checkout.session.completed',
				array(
					'id'                  => 'cs_test_1',
					'payment_status'      => 'paid',
					'client_reference_id' => (string) $entry_id,
				)
			)
		);
		$this->assertTrue( $response->get_data()['ignored'] );
		$this->assertSame( 'pending', EntryMeta::get( $entry_id, 'payment' )['status'] );
	}

	public function test_the_entry_own_session_can_fail_or_expire_it() {
		$entry_id = $this->pending_entry();
		$session  = array(
			'id'       => 'cs_test_1',
			'metadata' => array( 'formline_entry_id' => (string) $entry_id ),
		);
		$this->signed_event( $this->session_event( 'checkout.session.async_payment_failed', $session ) );
		$this->assertSame( 'failed', EntryMeta::get( $entry_id, 'payment' )['status'] );
		$this->signed_event( $this->session_event( 'checkout.session.expired', $session ) );
		$this->assertSame( 'expired', EntryMeta::get( $entry_id, 'payment' )['status'] );
	}

	private function checkout_calls() {
		return count(
			array_filter(
				$this->requests,
				static function ( $request ) {
					return false !== strpos( $request[0], 'checkout/sessions' );
				}
			)
		);
	}

	public function test_a_payment_hidden_by_a_condition_is_not_charged() {
		$form_id = $this->form();
		$schema  = ( new \Formline\Forms\FormRepository() )->get( $form_id )['schema'];
		foreach ( $schema['fields'] as $i => $field ) {
			if ( 'payment' === $field['type'] ) {
				$schema['fields'][ $i ]['conditions'] = array(
					'action' => 'show',
					'match'  => 'all',
					'rules'  => array(
						array(
							'field' => 'f_qty',
							'op'    => 'gt',
							'value' => '5',
						),
					),
				);
			}
		}
		( new \Formline\Forms\FormRepository() )->update( $form_id, array( 'schema' => $schema ) );

		$hidden = $this->submit(
			$form_id,
			$this->valid_params(
				$form_id,
				array(
					'f_name'  => 'Ana',
					'f_email' => 'ana@example.com',
					'f_qty'   => '2',
				)
			)
		);
		$this->assertSame( 'message', $hidden->get_data()['type'], 'Normal confirmation, no checkout' );
		$this->assertSame( 0, $this->checkout_calls() );
		global $wpdb;
		$entry_id = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}formline_entries" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertNull( EntryMeta::get( $entry_id, 'payment' ) );
		$this->assertCount( 1, $this->mails, 'Delivered like any entry' );

		$shown = $this->submit(
			$form_id,
			$this->valid_params(
				$form_id,
				array(
					'f_name'  => 'Ana',
					'f_email' => 'ana@example.com',
					'f_qty'   => '10',
				)
			)
		);
		$this->assertSame( 'redirect', $shown->get_data()['type'], 'Visible: charged' );
		$this->assertSame( 1, $this->checkout_calls() );
	}

	public function test_a_payment_shown_by_the_total_uses_the_server_total() {
		$form_id = $this->form();
		$repo    = new \Formline\Forms\FormRepository();
		$schema  = $repo->get( $form_id )['schema'];
		foreach ( $schema['fields'] as $i => $field ) {
			if ( 'payment' === $field['type'] ) {
				$schema['fields'][ $i ]['conditions'] = array(
					'action' => 'show',
					'match'  => 'all',
					'rules'  => array(
						array(
							'field' => 'f_tot',
							'op'    => 'gt',
							'value' => '100',
						),
					),
				);
			}
		}
		$repo->update( $form_id, array( 'schema' => $schema ) );

		// 10 seats = 499.00, but the visitor claims the total is 0 to hide the payment.
		$forged = $this->valid_params(
			$form_id,
			array(
				'f_name'  => 'Ana',
				'f_email' => 'ana@example.com',
				'f_qty'   => '10',
				'f_tot'   => '0',
			)
		);
		$this->assertSame( 'redirect', $this->submit( $form_id, $forged )->get_data()['type'], 'The total is computed on the server' );
		$this->assertSame( 49900, $this->requests[0][1]['body']['line_items'][0]['price_data']['unit_amount'] );

		// 1 seat = 49.90: under the threshold, so the payment is hidden and nothing is charged.
		$small = $this->valid_params(
			$form_id,
			array(
				'f_name'  => 'Ana',
				'f_email' => 'ana@example.com',
				'f_qty'   => '1',
			)
		);
		$this->assertSame( 'message', $this->submit( $form_id, $small )->get_data()['type'] );
		$this->assertSame( 1, $this->checkout_calls() );
	}

	public function test_a_payment_off_the_conversation_path_is_not_charged() {
		$form_id = $this->create_form(
			array(
				'settings' => array( 'mode' => 'conversational' ),
				'endings'  => array(
					array(
						'id'    => 'ending_default',
						'title' => 'Thanks',
					),
					array(
						'id'    => 'ending_free',
						'title' => 'See you',
					),
				),
				'fields'   => array(
					array(
						'id'       => 'f_go',
						'type'     => 'radio',
						'name'     => 'go',
						'label'    => 'Book a seat?',
						'required' => true,
						'options'  => array( 'Yes', 'No' ),
						'logic'    => array(
							array(
								'if'   => array(
									'rules' => array(
										array(
											'field' => 'f_go',
											'op'    => 'is',
											'value' => 'No',
										),
									),
								),
								'goTo' => 'ending_free',
							),
						),
					),
					array(
						'id'         => 'f_pay',
						'type'       => 'payment',
						'label'      => 'Payment',
						'amountType' => 'fixed',
						'amount'     => 50,
						'currency'   => 'BRL',
					),
				),
			)
		);

		$this->submit( $form_id, $this->valid_params( $form_id, array( 'f_go' => 'No' ) ) );
		$this->assertSame( 0, $this->checkout_calls(), 'Skipped question: nothing to pay' );

		$this->submit( $form_id, $this->valid_params( $form_id, array( 'f_go' => 'Yes' ) ) );
		$this->assertSame( 1, $this->checkout_calls() );
	}

	public function test_webhook_rejects_bad_or_stale_signatures() {
		$event = array(
			'type' => 'checkout.session.completed',
			'data' => array( 'object' => array() ),
		);
		$this->assertSame( 400, $this->signed_event( $event, 'whsec_wrong' )->get_status() );
		$this->assertSame( 400, $this->signed_event( $event, 'whsec_test', time() - 3600 )->get_status() );
		$this->assertTrue( Payments::verify_signature( 'x', 't=100,v1=' . hash_hmac( 'sha256', '100.x', 's' ), 's', 120 ) );
	}

	public function test_zero_amount_skips_checkout_and_delivers_normally() {
		$form_id  = $this->form();
		$response = $this->submit(
			$form_id,
			$this->valid_params(
				$form_id,
				array(
					'f_name'  => 'Ana',
					'f_email' => 'ana@example.com',
					'f_qty'   => '0',
				)
			)
		);
		$this->assertSame( 'message', $response->get_data()['type'] );
		$this->assertCount( 1, $this->mails );
	}

	public function test_minor_units_and_cancel_notice() {
		$this->assertSame( 1999, Payments::minor_units( 19.99, 'USD' ) );
		$this->assertSame( 500, Payments::minor_units( 500, 'JPY' ) );

		$form_id                 = $this->form();
		$_GET['formline_status'] = 'cancelled';
		$_GET['formline_form']   = (string) $form_id;
		$html                    = do_shortcode( '[formline id="' . $form_id . '"]' );
		unset( $_GET['formline_status'], $_GET['formline_form'] );
		$this->assertStringContainsString( 'The payment was cancelled', $html );
	}
}
