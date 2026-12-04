<?php
/**
 * Renderer tests.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Submission\Antispam;

/**
 * @covers \Formline\Render\FormRenderer
 * @covers \Formline\Render\Shortcode
 */
class RendererTest extends TestCase {

	public function test_shortcode_renders_the_form() {
		$form_id = $this->create_form();
		$html    = do_shortcode( '[formline id="' . $form_id . '"]' );

		$this->assertStringContainsString( 'class="formline-form"', $html );
		$this->assertStringContainsString( 'data-formline-id="' . $form_id . '"', $html );
		$this->assertStringContainsString( rest_url( 'formline/v1/submit/' . $form_id ), $html );
		$this->assertStringContainsString( 'formline-w-1-2', $html );
		$this->assertStringContainsString( 'name="formline[f_email]"', $html );
		$this->assertStringContainsString( 'type="email"', $html );
		$this->assertStringContainsString( 'name="' . Antispam::honeypot_name( $form_id ) . '"', $html );
		$this->assertStringContainsString( 'name="_formline_ts"', $html );
		$this->assertStringContainsString( 'name="_formline_nojs" value="1"', $html );
		$this->assertStringContainsString( '>Send</button>', $html );
		$this->assertTrue( wp_script_is( 'formline-form', 'enqueued' ) );
	}

	public function test_inactive_or_missing_form_renders_nothing_for_visitors() {
		$draft = $this->create_form( null, 'draft' );

		$this->assertSame( '', do_shortcode( '[formline id="' . $draft . '"]' ) );
		$this->assertSame( '', do_shortcode( '[formline id="999999"]' ) );
	}

	public function test_html_ids_are_unique_per_instance() {
		$form_id = $this->create_form();
		$html    = do_shortcode( '[formline id="' . $form_id . '"][formline id="' . $form_id . '"]' );

		$this->assertStringContainsString( 'id="formline-' . $form_id . '-1-f_email"', $html );
		$this->assertStringContainsString( 'id="formline-' . $form_id . '-2-f_email"', $html );
	}

	public function test_render_field_filter() {
		$form_id = $this->create_form();
		add_filter(
			'formline_render_field_email',
			static function ( $html ) {
				return $html . '<!-- custom -->';
			}
		);
		$this->assertStringContainsString( '<!-- custom -->', do_shortcode( '[formline id="' . $form_id . '"]' ) );
	}

	public function test_output_is_escaped() {
		$schema                         = $this->contact_schema();
		$schema['fields'][0]['label']   = 'Name "><script>x</script>';
		$schema['settings']             = array( 'submitLabel' => '<b>Go</b>' );
		$form_id                        = $this->create_form( $schema );
		$html                           = do_shortcode( '[formline id="' . $form_id . '"]' );

		$this->assertStringNotContainsString( '<script>x', $html );
		$this->assertStringNotContainsString( '<b>Go', $html );
	}

	public function test_nojs_success_shows_confirmation() {
		$form_id           = $this->create_form();
		$_GET['formline_status'] = 'success';
		$_GET['formline_form']   = (string) $form_id;

		$html = do_shortcode( '[formline id="' . $form_id . '"]' );

		unset( $_GET['formline_status'], $_GET['formline_form'] );
		$this->assertStringContainsString( 'formline-confirmation', $html );
		$this->assertStringNotContainsString( '<form', $html );
	}
}
