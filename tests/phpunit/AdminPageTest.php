<?php
/**
 * Admin screen tests.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Admin\AdminPage;

/**
 * @covers \Formline\Admin\AdminPage
 */
class AdminPageTest extends TestCase {

	public function test_menu_is_registered_for_managers_only() {
		global $menu;
		$menu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
		AdminPage::add_menu();

		$this->assertContains( AdminPage::SLUG, wp_list_pluck( $menu, 2 ) );
	}

	public function test_builder_body_class() {
		$_GET['page'] = AdminPage::SLUG;
		$_GET['form'] = '12';
		$this->assertStringContainsString( 'formline-is-builder', AdminPage::body_class( 'wp-admin' ) );

		unset( $_GET['form'] );
		$this->assertStringNotContainsString( 'formline-is-builder', AdminPage::body_class( 'wp-admin' ) );
		unset( $_GET['page'] );
	}

	public function test_field_types_expose_builder_metadata() {
		$meta = \Formline\Plugin::instance()->fields()->get( 'email' )->to_builder_meta();

		$this->assertSame( 'email', $meta['type'] );
		$this->assertSame( 'basic', $meta['group'] );
		$this->assertSame( '@', $meta['glyph'] );
		$this->assertTrue( $meta['hasValue'] );
		$this->assertNotEmpty( $meta['description'] );
		$this->assertFalse( \Formline\Plugin::instance()->fields()->get( 'divider' )->to_builder_meta()['hasValue'] );
	}
}
