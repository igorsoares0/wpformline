<?php
/**
 * Captcha verification and the comment blocklist.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Settings;
use Formline\Submission\Captcha;

/**
 * @covers \Formline\Submission\Captcha
 * @covers \Formline\Submission\Antispam::matches_blocklist
 */
class CaptchaAndBlocklistTest extends TestCase {

	private function values() {
		return array(
			'f_name'  => 'Jane',
			'f_email' => 'jane@example.com',
		);
	}

	private function fake_provider( $success, $score = null ) {
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( $success, $score ) {
				if ( false === strpos( $url, 'siteverify' ) ) {
					return $pre;
				}
				$body = array( 'success' => $success );
				if ( null !== $score ) {
					$body['score'] = $score;
				}
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $body ),
					'response' => array( 'code' => 200 ),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
	}

	private function form_with_challenge( $provider ) {
		$schema                          = $this->contact_schema();
		$schema['settings']['challenge'] = $provider;
		return $this->create_form( $schema );
	}

	public function test_provider_is_inactive_without_keys() {
		$this->assertSame( 'none', Captcha::active_provider( 'turnstile' ) );
		Settings::update(
			array(
				'turnstile_site_key' => 'site',
				'turnstile_secret'   => 'secret',
			)
		);
		$this->assertSame( 'turnstile', Captcha::active_provider( 'turnstile' ) );
		$this->assertSame( 'none', Captcha::active_provider( 'recaptcha' ) );
	}

	public function test_failed_turnstile_returns_form_error() {
		Settings::update(
			array(
				'turnstile_site_key' => 'site',
				'turnstile_secret'   => 'secret',
			)
		);
		$form_id = $this->form_with_challenge( 'turnstile' );
		$this->fake_provider( false );

		$params                          = $this->valid_params( $form_id, $this->values() );
		$params['cf-turnstile-response'] = 'token';
		$response                        = $this->submit( $form_id, $params );

		$this->assertSame( 422, $response->get_status() );
		$this->assertArrayHasKey( '_form', (array) $response->get_data()['errors'] );
		$this->assertSame( 0, $this->count_entries( $form_id ) );
	}

	public function test_passed_turnstile_saves_and_widget_renders() {
		Settings::update(
			array(
				'turnstile_site_key' => 'site-key',
				'turnstile_secret'   => 'secret',
			)
		);
		$form_id = $this->form_with_challenge( 'turnstile' );
		$this->fake_provider( true );

		$this->assertStringContainsString( 'data-sitekey="site-key"', do_shortcode( '[formline id="' . $form_id . '"]' ) );

		$params                          = $this->valid_params( $form_id, $this->values() );
		$params['cf-turnstile-response'] = 'token';
		$this->assertSame( 200, $this->submit( $form_id, $params )->get_status() );
		$this->assertSame( 1, $this->count_entries( $form_id ) );
	}

	public function test_recaptcha_score_threshold() {
		Settings::update(
			array(
				'recaptcha_site_key'  => 'k',
				'recaptcha_secret'    => 's',
				'recaptcha_threshold' => 0.5,
			)
		);
		$form_id = $this->form_with_challenge( 'recaptcha' );
		$this->fake_provider( true, 0.2 );

		$params                         = $this->valid_params( $form_id, $this->values() );
		$params['g-recaptcha-response'] = 'token';
		$this->assertSame( 422, $this->submit( $form_id, $params )->get_status() );
	}

	public function test_comment_blocklist_marks_spam_when_enabled() {
		update_option( 'disallowed_keys', "viagra\ncasino" );
		$form_id = $this->create_form();
		$values  = $this->values();

		$values['f_msg'] = 'Best CASINO deals';

		$this->submit( $form_id, $this->valid_params( $form_id, $values ) );
		$this->assertSame( 1, $this->count_entries( $form_id ), 'Off by default' );

		Settings::update( array( 'use_comment_blocklist' => true ) );
		$this->submit( $form_id, $this->valid_params( $form_id, $values ) );
		$this->assertSame( 1, $this->count_entries( $form_id ) );
	}

	public function test_per_form_spam_action_overrides_global() {
		$schema                           = $this->contact_schema();
		$schema['settings']['spamAction'] = 'mark';
		$form_id                          = $this->create_form( $schema );

		$params = $this->valid_params( $form_id, $this->values() );

		$params[ \Formline\Submission\Antispam::honeypot_name( $form_id ) ] = 'bot';
		$this->submit( $form_id, $params );

		$this->assertSame( 1, $this->count_entries( $form_id, 'spam' ) );
	}
}
