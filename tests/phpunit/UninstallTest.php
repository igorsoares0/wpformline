<?php
/**
 * Uninstall cleanup.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Submission\Antispam;

/**
 * Runs uninstall.php inside the test transaction (the test suite turns DROP TABLE into
 * DROP TEMPORARY TABLE, so the real tables stay).
 *
 * @coversNothing
 */
class UninstallTest extends TestCase {

	public function tear_down() {
		$role = get_role( 'administrator' );
		if ( $role ) {
			$role->add_cap( 'formline_manage_forms' );
		}
		parent::tear_down();
	}

	private function uninstall() {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'formline/formline.php' );
		}
		include dirname( __DIR__, 2 ) . '/uninstall.php';
	}

	private function rate_limit_rows() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_formline\\_rl\\_%' OR option_name LIKE '\\_transient\\_timeout\\_formline\\_rl\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_removes_the_rate_limit_transients() {
		update_option( 'formline_settings', array( 'delete_data_on_uninstall' => true ) );
		Antispam::is_rate_limited( Antispam::hash_ip( '203.0.113.5' ) );
		Antispam::is_rate_limited( Antispam::hash_ip( '203.0.113.6' ) );
		$this->assertSame( 4, $this->rate_limit_rows(), 'Two transients, each with its timeout' );

		$this->uninstall();

		$this->assertSame( 0, $this->rate_limit_rows() );
	}

	public function test_keeps_everything_unless_the_site_opted_in() {
		Antispam::is_rate_limited( Antispam::hash_ip( '203.0.113.5' ) );

		$this->uninstall();

		$this->assertSame( 2, $this->rate_limit_rows() );
	}
}
