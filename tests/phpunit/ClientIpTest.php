<?php
/**
 * Visitor IP behind a proxy.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Settings;
use Formline\Submission\Antispam;
use Formline\Submission\ClientIp;

/**
 * @covers \Formline\Submission\ClientIp
 */
class ClientIpTest extends TestCase {

	/**
	 * $_SERVER before the test.
	 *
	 * @var array<string, mixed>
	 */
	private $server;

	public function set_up() {
		parent::set_up();
		$this->server = $_SERVER;
	}

	public function tear_down() {
		$_SERVER = $this->server;
		remove_all_filters( 'formline_client_ip' );
		parent::tear_down();
	}

	private function request( $remote, $header = null ) {
		$_SERVER['REMOTE_ADDR'] = $remote;
		unset( $_SERVER['HTTP_CF_CONNECTING_IP'] );
		if ( null !== $header ) {
			$_SERVER['HTTP_CF_CONNECTING_IP'] = $header;
		}
	}

	public function test_direct_connection_is_the_default_and_ignores_the_header() {
		$this->assertSame( 'direct', Settings::get( 'client_ip_source' ) );
		$this->request( '173.245.48.10', '203.0.113.7' );
		$this->assertSame( '173.245.48.10', Antispam::client_ip(), 'Headers can be forged, so they are not trusted by default' );
	}

	public function test_cloudflare_mode_reads_the_header_from_cloudflare_addresses() {
		Settings::update( array( 'client_ip_source' => 'cloudflare' ) );

		$this->request( '173.245.48.10', '203.0.113.7' );
		$this->assertSame( '203.0.113.7', Antispam::client_ip() );

		$this->request( '2606:4700:10::6816:1', '2001:db8::5' );
		$this->assertSame( '2001:db8::5', Antispam::client_ip(), 'IPv6 Cloudflare addresses work too' );
	}

	public function test_cloudflare_mode_ignores_the_header_from_other_addresses() {
		Settings::update( array( 'client_ip_source' => 'cloudflare' ) );
		$this->request( '198.51.100.20', '203.0.113.7' );
		$this->assertSame( '198.51.100.20', Antispam::client_ip(), 'A visitor hitting the server directly cannot pick their IP' );
	}

	public function test_an_invalid_header_falls_back_to_remote_addr() {
		Settings::update( array( 'client_ip_source' => 'cloudflare' ) );
		$this->request( '173.245.48.10', 'not-an-ip' );
		$this->assertSame( '173.245.48.10', Antispam::client_ip() );
		$this->request( '173.245.48.10', '203.0.113.7, 198.51.100.1' );
		$this->assertSame( '173.245.48.10', Antispam::client_ip() );
	}

	public function test_the_filter_still_has_the_last_word() {
		Settings::update( array( 'client_ip_source' => 'cloudflare' ) );
		$this->request( '173.245.48.10', '203.0.113.7' );
		add_filter(
			'formline_client_ip',
			function ( $ip ) {
				return '203.0.113.7' === $ip ? '192.0.2.99' : 'wrong';
			}
		);
		$this->assertSame( '192.0.2.99', Antispam::client_ip() );
	}

	public function test_unknown_setting_values_fall_back_to_direct() {
		Settings::update( array( 'client_ip_source' => 'x-forwarded-for' ) );
		$this->assertSame( 'direct', Settings::get( 'client_ip_source' ) );
	}

	public function test_range_matching() {
		$this->assertTrue( ClientIp::in_ranges( '162.159.1.1', array( '162.158.0.0/15' ) ) );
		$this->assertFalse( ClientIp::in_ranges( '162.160.0.1', array( '162.158.0.0/15' ) ) );
		$this->assertTrue( ClientIp::in_ranges( '2a06:98c7::1', array( '2a06:98c0::/29' ) ) );
		$this->assertFalse( ClientIp::in_ranges( '2a06:98c8::1', array( '2a06:98c0::/29' ) ) );
		$this->assertFalse( ClientIp::in_ranges( '173.245.48.1', array( '2400:cb00::/32' ) ), 'IPv4 never matches an IPv6 range' );
		$this->assertFalse( ClientIp::in_ranges( 'nope', array( '0.0.0.0/0' ) ) );
	}
}
