<?php
/**
 * Submit endpoint tests.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Entries\Repository;
use Formline\Submission\Antispam;

/**
 * @covers \Formline\Rest\SubmitController
 * @covers \Formline\Submission\Handler
 */
class SubmitEndpointTest extends TestCase {

	/**
	 * Valid values for the contact form.
	 *
	 * @return array<string, string>
	 */
	private function values() {
		return array(
			'f_name'  => 'Jane Doe',
			'f_email' => 'jane@example.com',
			'f_topic' => 'support',
			'f_msg'   => "Hello\nthere",
		);
	}

	public function test_valid_submission_is_stored_by_field_id() {
		$form_id  = $this->create_form();
		$created  = null;
		$callback = static function ( $entry_id ) use ( &$created ) {
			$created = $entry_id;
		};
		add_action( 'formline_entry_created', $callback );

		$response = $this->submit( $form_id, $this->valid_params( $form_id, $this->values() ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'message', $response->get_data()['type'] );
		$this->assertSame( 'Thanks, Jane Doe!', $response->get_data()['html'] );
		$this->assertIsInt( $created );

		$entry = ( new Repository() )->find( $created );
		$this->assertSame( 'new', $entry['status'] );
		$this->assertSame( (string) $form_id, $entry['form_id'] );
		$this->assertSame( 'jane@example.com', $entry['values']['f_email'] );
		$this->assertSame( "Hello\nthere", $entry['values']['f_msg'] );
		$this->assertSame( home_url( '/contact/' ), $entry['source_url'] );
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/', $entry['ip_hash'] );
	}

	public function test_checkbox_arrays_round_trip() {
		$schema             = $this->contact_schema();
		$schema['fields'][] = array(
			'id'      => 'f_box',
			'type'    => 'checkbox',
			'label'   => 'Interests',
			'options' => array( 'News', 'Offers' ),
		);
		$form_id            = $this->create_form( $schema );

		$params = $this->valid_params( $form_id, array_merge( $this->values(), array( 'f_box' => array( 'News', 'Offers' ) ) ) );
		$this->submit( $form_id, $params );

		$this->assertSame( 1, $this->count_entries( $form_id ) );
		global $wpdb;
		$entry_id = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}formline_entries" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( array( 'News', 'Offers' ), ( new Repository() )->find( $entry_id )['values']['f_box'] );
	}

	public function test_invalid_submission_returns_422_with_errors() {
		$form_id = $this->create_form();
		$values  = $this->values();

		$values['f_email'] = 'nope';
		unset( $values['f_name'] );

		$response = $this->submit( $form_id, $this->valid_params( $form_id, $values ) );
		$errors   = (array) $response->get_data()['errors'];

		$this->assertSame( 422, $response->get_status() );
		$this->assertArrayHasKey( 'f_email', $errors );
		$this->assertArrayHasKey( 'f_name', $errors );
		$this->assertSame( 0, $this->count_entries( $form_id ) );
	}

	public function test_extra_validation_filter_can_add_errors() {
		$form_id = $this->create_form();
		add_filter(
			'formline_validate_submission',
			static function ( $errors ) {
				$errors['f_msg'] = 'Nope.';
				return $errors;
			}
		);

		$response = $this->submit( $form_id, $this->valid_params( $form_id, $this->values() ) );
		$this->assertSame( 422, $response->get_status() );
	}

	public function test_draft_and_missing_forms_return_404() {
		$draft = $this->create_form( null, 'draft' );

		$this->assertSame( 404, $this->submit( $draft, $this->valid_params( $draft, $this->values() ) )->get_status() );
		$this->assertSame( 404, $this->submit( 999999, $this->valid_params( 999999, $this->values() ) )->get_status() );
	}

	public function test_spam_is_discarded_with_fake_success_by_default() {
		$form_id = $this->create_form();
		$params  = $this->valid_params( $form_id, $this->values() );

		$params[ Antispam::honeypot_name( $form_id ) ] = 'gotcha';

		$response = $this->submit( $form_id, $params );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'message', $response->get_data()['type'] );
		$this->assertSame( 0, $this->count_entries( $form_id ) );
	}

	public function test_spam_is_stored_as_spam_when_configured() {
		update_option( 'formline_settings', array( 'spam_action' => 'mark' ) );
		$form_id = $this->create_form();
		$params  = $this->valid_params( $form_id, $this->values() );

		$params[ Antispam::TIME_KEY ] = Antispam::time_token( $form_id ); // Submitted instantly.

		$fired = false;
		add_action(
			'formline_entry_created',
			static function () use ( &$fired ) {
				$fired = true;
			}
		);

		$this->assertSame( 200, $this->submit( $form_id, $params )->get_status() );
		$this->assertSame( 1, $this->count_entries( $form_id, 'spam' ) );
		$this->assertFalse( $fired, 'Spam must not trigger notifications' );
	}

	public function test_is_spam_filter() {
		$form_id = $this->create_form();
		add_filter( 'formline_is_spam', '__return_true' );

		$this->assertSame( 200, $this->submit( $form_id, $this->valid_params( $form_id, $this->values() ) )->get_status() );
		$this->assertSame( 0, $this->count_entries( $form_id ) );
	}

	public function test_spam_attempts_count_towards_the_rate_limit() {
		$form_id = $this->create_form();
		$spam    = $this->valid_params( $form_id, $this->values() );

		$spam[ Antispam::honeypot_name( $form_id ) ] = 'gotcha';

		for ( $i = 0; $i < 5; $i++ ) {
			$this->submit( $form_id, $spam );
		}
		$this->submit( $form_id, $this->valid_params( $form_id, $this->values() ) );

		$this->assertSame( 0, $this->count_entries( $form_id ) );
	}

	public function test_fake_success_matches_real_confirmation() {
		$form_id = $this->create_form();
		$params  = $this->valid_params( $form_id, $this->values() );

		$params[ Antispam::honeypot_name( $form_id ) ] = 'gotcha';

		$this->assertSame( 'Thanks, Jane Doe!', $this->submit( $form_id, $params )->get_data()['html'] );
	}

	public function test_rate_limit_tells_the_sender_to_wait() {
		$form_id = $this->create_form();
		for ( $i = 0; $i < 5; $i++ ) {
			$this->assertSame( 200, $this->submit( $form_id, $this->valid_params( $form_id, $this->values() ) )->get_status() );
		}

		$response = $this->submit( $form_id, $this->valid_params( $form_id, $this->values() ) );
		$this->assertSame( 429, $response->get_status(), 'A real person over the limit must not see a fake success' );
		$this->assertSame( 'formline_rate_limited', $response->get_data()['code'] );
		$this->assertNotEmpty( $response->get_data()['message'] );
		$this->assertSame( '60', (string) $response->get_headers()['Retry-After'] );
		$this->assertSame( 5, $this->count_entries( $form_id ) );
	}

	public function test_rate_limit_is_not_stored_as_spam_in_mark_mode() {
		update_option( 'formline_settings', array( 'spam_action' => 'mark' ) );
		$form_id = $this->create_form();
		for ( $i = 0; $i < 6; $i++ ) {
			$this->submit( $form_id, $this->valid_params( $form_id, $this->values() ) );
		}
		$this->assertSame( 5, $this->count_entries( $form_id ), 'The sender is told to retry, so nothing is kept' );
	}

	public function test_over_the_limit_the_answer_does_not_reveal_the_other_layers() {
		$form_id = $this->create_form();
		for ( $i = 0; $i < 5; $i++ ) {
			$this->submit( $form_id, $this->valid_params( $form_id, $this->values() ) );
		}
		$params = $this->valid_params( $form_id, $this->values() );

		$params[ Antispam::honeypot_name( $form_id ) ] = 'http://spam.example';

		$this->assertSame( 429, $this->submit( $form_id, $params )->get_status(), 'Same answer as a clean request over the limit' );
	}

	public function test_bots_under_the_limit_still_get_a_fake_success() {
		$form_id = $this->create_form();
		$params  = $this->valid_params( $form_id, $this->values() );

		$params[ Antispam::honeypot_name( $form_id ) ] = 'http://spam.example';

		$this->assertSame( 200, $this->submit( $form_id, $params )->get_status() );
		$this->assertSame( 0, $this->count_entries( $form_id ) );
	}

	public function test_nojs_rate_limit_redirects_with_an_error() {
		$form_id = $this->create_form();
		for ( $i = 0; $i < 5; $i++ ) {
			$this->submit( $form_id, $this->valid_params( $form_id, $this->values() ) );
		}
		$params = $this->valid_params( $form_id, $this->values() );

		$params['_formline_nojs'] = '1';

		$response = $this->submit( $form_id, $params );
		$location = $response->get_headers()['Location'];
		$this->assertSame( 303, $response->get_status() );
		$this->assertStringContainsString( 'formline_status=rate_limit', $location );
		$this->assertStringNotContainsString( 'formline_status=success', $location );

		$_GET['formline_form']   = (string) $form_id;
		$_GET['formline_status'] = 'rate_limit';
		$html                    = do_shortcode( '[formline id="' . $form_id . '"]' );
		unset( $_GET['formline_form'], $_GET['formline_status'] );
		$this->assertStringContainsString( 'Too many submissions', $html );
	}

	public function test_nojs_submission_redirects_back() {
		$form_id = $this->create_form();
		$params  = $this->valid_params( $form_id, $this->values() );

		$params['_formline_nojs'] = '1';

		$response = $this->submit( $form_id, $params );
		$location = $response->get_headers()['Location'];

		$this->assertSame( 303, $response->get_status() );
		$this->assertStringStartsWith( home_url( '/contact/' ), $location );
		$this->assertStringContainsString( 'formline_status=success', $location );
		$this->assertStringContainsString( 'formline_form=' . $form_id, $location );
	}

	public function test_nojs_never_redirects_off_site() {
		$form_id = $this->create_form();
		$params  = $this->valid_params( $form_id, array() );

		$params['_formline_nojs']   = '1';
		$params['_formline_source'] = 'https://evil.example/phish';

		$location = $this->submit( $form_id, $params )->get_headers()['Location'];
		$this->assertStringStartsWith( home_url(), $location );
		$this->assertStringContainsString( 'formline_status=error', $location );
	}

	public function test_redirect_confirmation() {
		$schema                 = $this->contact_schema();
		$schema['confirmation'] = array(
			'type'        => 'redirect',
			'redirectUrl' => 'https://example.com/thanks?name={field:full_name}',
		);
		$form_id                = $this->create_form( $schema );

		$data = $this->submit( $form_id, $this->valid_params( $form_id, $this->values() ) )->get_data();

		$this->assertSame( 'redirect', $data['type'] );
		$this->assertSame( 'https://example.com/thanks?name=Jane%20Doe', $data['url'] );
	}

	public function test_confirmation_escapes_submitted_values() {
		$form_id = $this->create_form();
		$values  = $this->values();

		$values['f_name'] = 'Jane & <i>Co</i>';

		$html = $this->submit( $form_id, $this->valid_params( $form_id, $values ) )->get_data()['html'];
		$this->assertStringNotContainsString( '<i>', $html );
	}
}
