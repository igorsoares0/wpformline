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

	/**
	 * Folders created by a test, removed afterwards (files are not part of the DB rollback).
	 *
	 * @var string[]
	 */
	private $made = array();

	public function tear_down() {
		foreach ( $this->made as $dir ) {
			self::remove( $dir );
		}
		$role = get_role( 'administrator' );
		if ( $role ) {
			$role->add_cap( 'formline_manage_forms' );
		}
		parent::tear_down();
	}

	private static function remove( $path ) {
		if ( is_link( $path ) || is_file( $path ) ) {
			unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			return;
		}
		if ( ! is_dir( $path ) ) {
			return;
		}
		foreach ( array_diff( scandir( $path ), array( '.', '..' ) ) as $item ) {
			self::remove( $path . '/' . $item );
		}
		rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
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

	/**
	 * Pro data as a Pro site leaves it: settings with secrets, a cached Google token, a pending
	 * retry, and uploaded files (plus a symlink that must not be followed).
	 *
	 * @return array<string, string> Paths.
	 */
	private function pro_data() {
		update_option( 'formline_pro_settings', array( 'stripe_secret_key' => 'sk_test_secret' ) );
		update_option( 'formline_pro_db_version', '1' );
		set_transient( 'formline_gtoken_abc', 'ya29.token', 3600 );
		wp_schedule_single_event( time() + 300, 'formline_retry_integration', array( 12, 'i1', 2 ) );

		$base    = wp_upload_dir()['basedir'];
		$uploads = $base . '/formline-uploads';
		wp_mkdir_p( $uploads . '/2026/12' );
		file_put_contents( $uploads . '/2026/12/cv.pdf', 'pdf' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $uploads . '/.htaccess', 'Require all denied' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$outside    = $base . '/keep-me-' . wp_generate_password( 6, false );
		$this->made = array( $uploads, $outside );
		wp_mkdir_p( $outside );
		file_put_contents( $outside . '/important.txt', 'keep' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		symlink( $outside, $uploads . '/link' );

		return array(
			'uploads' => $uploads,
			'outside' => $outside,
		);
	}

	public function test_removes_pro_data_without_pro_loaded() {
		update_option( 'formline_settings', array( 'delete_data_on_uninstall' => true ) );
		$paths   = $this->pro_data();
		$queries = array();
		$record  = static function ( $query ) use ( &$queries ) {
			$queries[] = $query;
			return $query;
		};
		add_filter( 'query', $record, 1 );

		$this->uninstall();

		remove_filter( 'query', $record, 1 );
		$this->assertFalse( get_option( 'formline_pro_settings' ), 'The Stripe secret key goes too' );
		$this->assertFalse( get_option( 'formline_pro_db_version' ) );
		global $wpdb;
		$tokens = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%formline\\_gtoken\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( 0, $tokens, 'Cached Google access token (checked in the DB: the request cache is stale here)' );
		$this->assertFalse( wp_next_scheduled( 'formline_retry_integration', array( 12, 'i1', 2 ) ) );
		$this->assertMatchesRegularExpression( '/DROP (TEMPORARY )?TABLE IF EXISTS \S*formline_entry_meta/', implode( "\n", $queries ) );
		$this->assertDirectoryDoesNotExist( $paths['uploads'] );
		$this->assertFileExists( $paths['outside'] . '/important.txt', 'A symlink inside the folder is removed, not followed' );
	}

	public function test_keeps_everything_unless_the_site_opted_in() {
		Antispam::is_rate_limited( Antispam::hash_ip( '203.0.113.5' ) );

		$paths = $this->pro_data();

		$this->uninstall();

		$this->assertSame( 2, $this->rate_limit_rows() );
		$this->assertNotEmpty( get_option( 'formline_pro_settings' ) );
		$this->assertFileExists( $paths['uploads'] . '/2026/12/cv.pdf' );
	}
}
