<?php
/**
 * Global settings and settings API tests.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Settings;
use WP_REST_Request;

/**
 * @covers \Formline\Settings
 * @covers \Formline\Rest\SettingsController
 */
class SettingsTest extends TestCase {

	public function test_update_sanitizes_values() {
		$stored = Settings::update(
			array(
				'spam_action'      => 'explode',
				'rate_limit'       => '-3',
				'captcha_provider' => 'hcaptcha',
				'from_email'       => 'not an email',
				'form_page_base'   => 'Our Forms!',
				'store_ip'         => 0,
				'unknown_key'      => 'x',
			)
		);

		$this->assertSame( 'discard', $stored['spam_action'] );
		$this->assertSame( 0, $stored['rate_limit'] );
		$this->assertSame( 'none', $stored['captcha_provider'] );
		$this->assertSame( '', $stored['from_email'] );
		$this->assertSame( 'our-forms', $stored['form_page_base'] );
		$this->assertFalse( $stored['store_ip'] );
		$this->assertArrayNotHasKey( 'unknown_key', $stored );
	}

	public function test_secrets_are_never_returned_and_empty_keeps_them() {
		Settings::update( array( 'turnstile_secret' => 's3cret' ) );
		Settings::update( array( 'turnstile_secret' => '' ) );

		$this->assertSame( 's3cret', Settings::get( 'turnstile_secret' ) );

		$public = Settings::public_values();
		$this->assertArrayNotHasKey( 'turnstile_secret', $public );
		$this->assertTrue( $public['has_turnstile_secret'] );
		$this->assertFalse( $public['has_recaptcha_secret'] );
	}

	public function test_rest_requires_capability_and_round_trips() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/formline/v1/settings' ) )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'PUT', '/formline/v1/settings' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'rate_limit'       => 9,
					'recaptcha_secret' => 'abc',
				)
			)
		);
		$data = rest_do_request( $request )->get_data();

		$this->assertSame( 9, $data['rate_limit'] );
		$this->assertTrue( $data['has_recaptcha_secret'] );
		$this->assertArrayNotHasKey( 'recaptcha_secret', $data );
	}

	public function test_from_address_defaults_to_site_domain() {
		$this->assertMatchesRegularExpression( '/^wordpress@/', Settings::from_email() );
		Settings::update( array( 'from_email' => 'hello@example.org' ) );
		$this->assertSame( 'hello@example.org', Settings::from_email() );
	}
}
