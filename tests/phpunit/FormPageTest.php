<?php
/**
 * Stand-alone form page and the Gutenberg block.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Blocks\FormBlock;
use Formline\Forms\FormPage;
use Formline\Forms\FormRepository;

/**
 * @covers \Formline\Forms\FormPage
 * @covers \Formline\Blocks\FormBlock
 */
class FormPageTest extends TestCase {

	public function test_url_only_for_active_forms_with_page_enabled() {
		$this->set_permalink_structure( '/%postname%/' );
		$active = get_post( $this->create_form() );
		$this->assertSame( home_url( '/form/' . $active->post_name . '/' ), FormPage::url( $active ) );

		$this->assertNull( FormPage::url( get_post( $this->create_form( null, 'draft' ) ) ) );

		$schema                             = $this->contact_schema();
		$schema['settings']['formPage']     = array( 'enabled' => false );
		$this->assertNull( FormPage::url( get_post( $this->create_form( $schema ) ) ) );
	}

	public function test_api_exposes_page_and_preview_urls() {
		$this->set_permalink_structure( '/%postname%/' );
		$form = ( new FormRepository() )->get( $this->create_form() );

		$this->assertStringContainsString( '/form/', $form['pageUrl'] );
		$this->assertStringContainsString( 'formline_form_preview=' . $form['id'], $form['previewUrl'] );
	}

	public function test_rewrite_rule_is_registered() {
		$this->set_permalink_structure( '/%postname%/' );
		FormPage::add_rewrite_rule();
		flush_rewrite_rules( false );
		$this->assertArrayHasKey( '^form/([^/]+)/?$', get_option( 'rewrite_rules' ) );
	}

	public function test_block_renders_the_form() {
		$form_id = $this->create_form();
		$html    = FormBlock::render( array( 'formId' => $form_id ) );

		$this->assertStringContainsString( 'data-formline-id="' . $form_id . '"', $html );
		$this->assertSame( '', FormBlock::render( array( 'formId' => 0 ) ) );
	}
}
