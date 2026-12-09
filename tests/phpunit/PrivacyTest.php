<?php
/**
 * Personal data export/erase and retention.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Entries\Repository;
use Formline\Privacy\Privacy;

/**
 * @covers \Formline\Privacy\Privacy
 */
class PrivacyTest extends TestCase {

	public function test_export_and_erase_by_email() {
		$form_id = $this->create_form();
		$repo    = new Repository();
		$mine    = $repo->create(
			$form_id,
			array(
				'f_name'  => 'Ana',
				'f_email' => 'ana@example.com',
				'f_topic' => 'support',
			)
		);
		$other   = $repo->create(
			$form_id,
			array(
				'f_name'  => 'Bob',
				'f_email' => 'bob@example.com',
			)
		);

		$export = Privacy::export( 'ana@example.com' );
		$this->assertTrue( $export['done'] );
		$this->assertCount( 1, $export['data'] );
		$items = wp_list_pluck( $export['data'][0]['data'], 'value', 'name' );
		$this->assertSame( 'Ana', $items['Name'] );
		$this->assertSame( 'Support', $items['Topic'] );

		$erase = Privacy::erase( 'ana@example.com' );
		$this->assertSame( 1, $erase['items_removed'] );
		$this->assertNull( $repo->find( $mine ) );
		$this->assertNotNull( $repo->find( $other ) );
	}

	public function test_exporter_and_eraser_are_registered() {
		$this->assertArrayHasKey( 'formline', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$this->assertArrayHasKey( 'formline', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );
	}

	public function test_retention_uses_form_then_global_setting() {
		global $wpdb;
		$schema                              = $this->contact_schema();
		$schema['settings']['retentionDays'] = 30;
		$short                               = $this->create_form( $schema );
		$global                              = $this->create_form();
		$repo                                = new Repository();

		$old_short  = $repo->create( $short, array( 'f_name' => 'old' ) );
		$new_short  = $repo->create( $short, array( 'f_name' => 'new' ) );
		$old_global = $repo->create( $global, array( 'f_name' => 'old' ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}formline_entries SET created_at = %s WHERE id IN (%d, %d)", gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS ), $old_short, $old_global ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Global default keeps forever.
		$this->assertSame( 1, Privacy::cleanup() );
		$this->assertNull( $repo->find( $old_short ) );
		$this->assertNotNull( $repo->find( $new_short ) );
		$this->assertNotNull( $repo->find( $old_global ) );

		update_option( 'formline_settings', array( 'retention_days' => 7 ) );
		$this->assertSame( 1, Privacy::cleanup() );
		$this->assertNull( $repo->find( $old_global ) );
	}

	public function test_cron_is_scheduled() {
		$this->assertNotFalse( wp_next_scheduled( Privacy::CRON_HOOK ) );
	}
}
