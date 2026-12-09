<?php
/**
 * Antispam tests.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Submission\Antispam;

/**
 * @covers \Formline\Submission\Antispam
 */
class AntispamTest extends TestCase {

	public function test_clean_request_passes() {
		$params = $this->valid_params( 7, array() );
		$this->assertNull( Antispam::check( 7, $params, Antispam::hash_ip( '198.51.100.1' ) ) );
	}

	public function test_filled_honeypot_is_spam() {
		$params                                 = $this->valid_params( 7, array() );
		$params[ Antispam::honeypot_name( 7 ) ] = 'http://spam.example';
		$this->assertSame( 'honeypot', Antispam::check( 7, $params, Antispam::hash_ip( '198.51.100.1' ) ) );
	}

	public function test_honeypot_name_is_per_form() {
		$this->assertNotSame( Antispam::honeypot_name( 1 ), Antispam::honeypot_name( 2 ) );
		$this->assertSame( Antispam::honeypot_name( 1 ), Antispam::honeypot_name( 1 ) );
	}

	public function test_too_fast_submission_is_spam() {
		$this->assertFalse( Antispam::verify_time_token( 7, Antispam::time_token( 7, time() - 1 ) ) );
		$this->assertTrue( Antispam::verify_time_token( 7, Antispam::time_token( 7, time() - 3 ) ) );
	}

	public function test_old_tokens_from_cached_pages_are_accepted() {
		$this->assertTrue( Antispam::verify_time_token( 7, Antispam::time_token( 7, time() - WEEK_IN_SECONDS ) ) );
	}

	public function test_tampered_or_foreign_tokens_are_rejected() {
		$token         = Antispam::time_token( 7, time() - 10 );
		list( $time, ) = explode( '.', $token );

		$this->assertFalse( Antispam::verify_time_token( 7, ( $time - 100 ) . '.' . substr( $token, strlen( $time ) + 1 ) ) );
		$this->assertFalse( Antispam::verify_time_token( 8, $token ), 'Token of another form' );
		$this->assertFalse( Antispam::verify_time_token( 7, '' ) );
		$this->assertFalse( Antispam::verify_time_token( 7, Antispam::time_token( 7, time() + 3600 ) ), 'Future token' );
	}

	public function test_rate_limit_blocks_the_sixth_request_per_minute() {
		$ip = Antispam::hash_ip( '198.51.100.9' );
		for ( $i = 1; $i <= 5; $i++ ) {
			$this->assertFalse( Antispam::is_rate_limited( $ip ), "Request {$i}" );
		}
		$this->assertTrue( Antispam::is_rate_limited( $ip ) );
		$this->assertFalse( Antispam::is_rate_limited( Antispam::hash_ip( '198.51.100.10' ) ), 'Other IPs are not affected' );
	}

	public function test_rate_limit_can_be_disabled() {
		update_option( 'formline_settings', array( 'rate_limit' => 0 ) );
		$ip = Antispam::hash_ip( '198.51.100.11' );
		for ( $i = 0; $i < 10; $i++ ) {
			$this->assertFalse( Antispam::is_rate_limited( $ip ) );
		}
	}

	public function test_ip_is_hashed() {
		$hash = Antispam::hash_ip( '198.51.100.1' );
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/', $hash );
		$this->assertStringNotContainsString( '198.51', $hash );
	}
}
