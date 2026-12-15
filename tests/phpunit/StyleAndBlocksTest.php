<?php
/**
 * Style presets, heading/image blocks and templates.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Schema\Sanitizer;
use Formline\Style\Style;
use Formline\Templates\Templates;

/**
 * @covers \Formline\Style\Style
 * @covers \Formline\Fields\Heading
 * @covers \Formline\Fields\Image
 * @covers \Formline\Templates\Templates
 */
class StyleAndBlocksTest extends TestCase {

	public function test_style_sanitize_drops_unsafe_values() {
		$clean = Style::sanitize(
			array(
				'preset' => 'nope',
				'colors' => array(
					'primary' => 'red;}body{display:none',
					'text'    => '#abc',
				),
				'radius' => 99,
				'font'   => array( 'family' => 'Inter"); url(evil' ),
			)
		);

		$this->assertSame( Style::DEFAULT_PRESET, $clean['preset'] );
		$this->assertArrayNotHasKey( 'primary', $clean['colors'] );
		$this->assertSame( '#ABC', $clean['colors']['text'] );
		$this->assertSame( 32, $clean['radius'] );
		$this->assertDoesNotMatchRegularExpression( '/["();]/', $clean['font']['family'], 'No CSS can escape the font name' );
	}

	public function test_resolve_merges_preset_and_overrides() {
		$resolved = Style::resolve(
			array(
				'preset' => 'minimal',
				'radius' => 12,
			)
		);

		$this->assertSame( 'outline', $resolved['fieldStyle'], 'From the preset' );
		$this->assertSame( 12, $resolved['radius'], 'User override wins' );
		$this->assertSame( '12px', Style::css_vars( $resolved )['--formline-radius'] );
		$this->assertContains( 'formline-preset-minimal', Style::classes( $resolved ) );
	}

	public function test_contrast_color() {
		$this->assertSame( '#FFFFFF', Style::contrast( '#2F5D50' ) );
		$this->assertSame( '#1C1B19', Style::contrast( '#FFEE88' ) );
	}

	public function test_renderer_outputs_style_variables() {
		$schema          = $this->contact_schema();
		$schema['style'] = array(
			'preset' => 'outline',
			'colors' => array( 'primary' => '#FF0000' ),
		);
		$html            = do_shortcode( '[formline id="' . $this->create_form( $schema ) . '"]' );

		$this->assertStringContainsString( '--formline-primary:#FF0000', $html );
		$this->assertStringContainsString( 'formline-preset-outline', $html );
		$this->assertStringContainsString( 'formline-button-outline', $html );
	}

	public function test_heading_and_image_blocks() {
		$attachment = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$schema     = $this->contact_schema();
		array_unshift(
			$schema['fields'],
			array(
				'id'       => 'f_head',
				'type'     => 'heading',
				'title'    => 'Talk to us <script>',
				'subtitle' => 'Line one',
				'level'    => 'h3',
			),
			array(
				'id'      => 'f_img',
				'type'    => 'image',
				'image'   => array(
					'attachmentId' => $attachment,
					'alt'          => 'Canola field',
				),
				'caption' => 'Our office',
				'align'   => 'right',
			)
		);
		$html = do_shortcode( '[formline id="' . $this->create_form( $schema ) . '"]' );

		$this->assertStringContainsString( '<h3 class="formline-heading__title">Talk to us</h3>', $html );
		$this->assertStringContainsString( 'srcset=', $html, 'Library images use wp_get_attachment_image()' );
		$this->assertStringContainsString( 'alt="Canola field"', $html );
		$this->assertStringContainsString( 'formline-align-right', $html );
		$this->assertStringContainsString( 'Our office', $html );
	}

	public function test_empty_heading_is_rejected() {
		$result = ( new Sanitizer() )->sanitize(
			array(
				'fields' => array(
					array(
						'id'   => 'f_head',
						'type' => 'heading',
					),
				),
			)
		);
		$this->assertWPError( $result );
	}

	public function test_bundled_templates_are_valid_schemas() {
		$templates = Templates::all();
		$this->assertArrayHasKey( 'contact', $templates );
		$this->assertArrayHasKey( 'newsletter', $templates );
		$this->assertArrayHasKey( 'feedback', $templates );

		foreach ( $templates as $id => $template ) {
			$this->assertArrayHasKey( $template['category'], Templates::categories(), $id );
			if ( ! empty( $template['pro'] ) ) {
				continue; // Pro templates may use Pro field types; tests/phpunit/Pro covers them.
			}
			$clean = ( new Sanitizer() )->sanitize( $template['schema'] );
			$this->assertIsArray( $clean, $id . ': ' . ( is_wp_error( $clean ) ? $clean->get_error_message() : '' ) );
		}
	}
}
