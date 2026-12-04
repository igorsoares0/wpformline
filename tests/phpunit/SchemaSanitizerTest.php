<?php
/**
 * Schema sanitizer tests.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Schema\Sanitizer;

/**
 * @covers \Formline\Schema\Sanitizer
 */
class SchemaSanitizerTest extends TestCase {

	/**
	 * Error paths from a WP_Error.
	 *
	 * @param mixed $result Sanitizer result.
	 * @return string[]
	 */
	private function error_paths( $result ) {
		$this->assertWPError( $result );
		return wp_list_pluck( $result->get_error_data()['errors'], 'path' );
	}

	public function test_valid_schema_is_normalized() {
		$clean = ( new Sanitizer() )->sanitize( $this->contact_schema() );

		$this->assertIsArray( $clean );
		$this->assertSame( 1, $clean['version'] );
		$this->assertCount( 4, $clean['fields'] );
		$this->assertSame( 'Send', $clean['settings']['submitLabel'] );
		$this->assertTrue( $clean['fields'][0]['required'] );
		$this->assertFalse( $clean['fields'][2]['required'] );
		$this->assertSame( 'sales', $clean['fields'][2]['options'][0]['value'] );
	}

	public function test_duplicate_ids_and_names_are_rejected() {
		$schema                       = $this->contact_schema();
		$schema['fields'][1]['id']    = 'f_name';
		$schema['fields'][3]['name']  = 'full_name';

		$paths = $this->error_paths( ( new Sanitizer() )->sanitize( $schema ) );

		$this->assertContains( 'fields.1.id', $paths );
		$this->assertContains( 'fields.3.name', $paths );
	}

	public function test_unknown_type_and_bad_width_are_rejected() {
		$schema                       = $this->contact_schema();
		$schema['fields'][0]['type']  = 'rocket';
		$schema['fields'][1]['width'] = '1/4';

		$paths = $this->error_paths( ( new Sanitizer() )->sanitize( $schema ) );

		$this->assertContains( 'fields.0.type', $paths );
		$this->assertContains( 'fields.1.width', $paths );
	}

	public function test_invalid_id_and_name_formats_are_rejected() {
		$schema                      = $this->contact_schema();
		$schema['fields'][0]['id']   = 'name';
		$schema['fields'][1]['name'] = 'Email Address';

		$paths = $this->error_paths( ( new Sanitizer() )->sanitize( $schema ) );

		$this->assertContains( 'fields.0.id', $paths );
		$this->assertContains( 'fields.1.name', $paths );
	}

	public function test_missing_ids_and_names_are_generated() {
		$clean = ( new Sanitizer() )->sanitize(
			array(
				'fields' => array(
					array(
						'type'  => 'text',
						'label' => 'Full name',
					),
					array(
						'type'  => 'text',
						'label' => 'Full name',
					),
				),
			)
		);

		$this->assertIsArray( $clean );
		$this->assertMatchesRegularExpression( '/^f_[a-z0-9]+$/', $clean['fields'][0]['id'] );
		$this->assertNotSame( $clean['fields'][0]['id'], $clean['fields'][1]['id'] );
		$this->assertSame( 'full_name', $clean['fields'][0]['name'] );
		$this->assertSame( 'full_name_2', $clean['fields'][1]['name'] );
	}

	public function test_html_content_is_filtered_with_kses() {
		$clean = ( new Sanitizer() )->sanitize(
			array(
				'fields' => array(
					array(
						'id'      => 'f_html',
						'type'    => 'html',
						'content' => '<p>Hello</p><script>alert(1)</script>',
					),
				),
			)
		);

		$this->assertStringContainsString( '<p>Hello</p>', $clean['fields'][0]['content'] );
		$this->assertStringNotContainsString( '<script>', $clean['fields'][0]['content'] );
	}

	public function test_choice_fields_need_options() {
		$paths = $this->error_paths(
			( new Sanitizer() )->sanitize(
				array(
					'fields' => array(
						array(
							'id'   => 'f_sel',
							'type' => 'select',
						),
					),
				)
			)
		);
		$this->assertContains( 'fields.0', $paths );
	}

	public function test_redirect_confirmation_requires_url() {
		$paths = $this->error_paths(
			( new Sanitizer() )->sanitize(
				array(
					'fields'       => array(),
					'confirmation' => array(
						'type'        => 'redirect',
						'redirectUrl' => 'javascript:alert(1)',
					),
				)
			)
		);
		$this->assertContains( 'confirmation.redirectUrl', $paths );
	}

	public function test_unknown_keys_are_dropped() {
		$schema                         = $this->contact_schema();
		$schema['evil']                 = 'x';
		$schema['fields'][0]['onclick'] = 'x';

		$clean = ( new Sanitizer() )->sanitize( $schema );

		$this->assertArrayNotHasKey( 'evil', $clean );
		$this->assertArrayNotHasKey( 'onclick', $clean['fields'][0] );
	}
}
