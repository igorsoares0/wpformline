<?php
/**
 * Conditional logic.
 *
 * @package Formline
 */

namespace Formline\Tests\Pro;

use Formline\Entries\Repository;
use Formline\Forms\FormRepository;
use Formline\Pro\Conditions;

/**
 * @covers \Formline\Pro\Conditions
 */
class ConditionsTest extends ProTestCase {

	private function schema() {
		$schema                            = $this->contact_schema();
		$schema['fields'][3]['required']   = true; // f_msg
		$schema['fields'][3]['conditions'] = array(
			'action' => 'show',
			'match'  => 'all',
			'rules'  => array(
				array(
					'field' => 'f_topic',
					'op'    => 'is',
					'value' => 'support',
				),
			),
		);
		return $schema;
	}

	public function test_operators() {
		$this->assertTrue(
			Conditions::rule_matches(
				array(
					'op'    => 'is',
					'value' => 'a',
				),
				array( 'a', 'b' )
			)
		);
		$this->assertTrue(
			Conditions::rule_matches(
				array(
					'op'    => 'is_not',
					'value' => 'c',
				),
				'a'
			)
		);
		$this->assertTrue(
			Conditions::rule_matches(
				array(
					'op'    => 'contains',
					'value' => 'ACME',
				),
				'acme inc'
			)
		);
		$this->assertTrue(
			Conditions::rule_matches(
				array(
					'op'    => 'gt',
					'value' => '10',
				),
				'11'
			)
		);
		$this->assertFalse(
			Conditions::rule_matches(
				array(
					'op'    => 'lt',
					'value' => '10',
				),
				'x'
			)
		);
		$this->assertTrue(
			Conditions::rule_matches(
				array(
					'op'    => 'empty',
					'value' => '',
				),
				array()
			)
		);
		$this->assertTrue(
			Conditions::rule_matches(
				array(
					'op'    => 'not_empty',
					'value' => '',
				),
				'0'
			)
		);
	}

	public function test_hidden_required_field_is_skipped_and_not_stored() {
		$form_id  = $this->create_form( $this->schema() );
		$values   = array(
			'f_name'  => 'Ana',
			'f_email' => 'ana@example.com',
			'f_topic' => 'sales',
			'f_msg'   => 'sneaky value for a hidden field',
		);
		$response = $this->submit( $form_id, $this->valid_params( $form_id, $values ) );
		$this->assertSame( 200, $response->get_status() );

		global $wpdb;
		$entry_id = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}formline_entries" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertArrayNotHasKey( 'f_msg', ( new Repository() )->find( $entry_id )['values'] );
	}

	public function test_visible_required_field_is_validated() {
		$form_id  = $this->create_form( $this->schema() );
		$values   = array(
			'f_name'  => 'Ana',
			'f_email' => 'ana@example.com',
			'f_topic' => 'support',
		);
		$response = $this->submit( $form_id, $this->valid_params( $form_id, $values ) );
		$this->assertSame( 422, $response->get_status() );
		$this->assertArrayHasKey( 'f_msg', (array) $response->get_data()['errors'] );
	}

	public function test_conditions_are_saved_pruned_and_rendered() {
		$schema                            = $this->schema();
		$schema['fields'][2]['conditions'] = array(
			'rules' => array(
				array(
					'field' => 'f_topic',
					'op'    => 'is',
					'value' => 'x',
				), // Self reference: dropped.
				array(
					'field' => 'f_ghost',
					'op'    => 'is',
					'value' => 'x',
				), // Missing field: dropped.
			),
		);
		$form_id                           = $this->create_form( $schema );
		$saved                             = ( new FormRepository() )->get( $form_id )['schema']['fields'];

		$this->assertArrayNotHasKey( 'conditions', $saved[2] );
		$this->assertSame( 'f_topic', $saved[3]['conditions']['rules'][0]['field'] );

		$html = do_shortcode( '[formline id="' . $form_id . '"]' );
		$this->assertStringContainsString( 'data-formline-conditions=', $html );
		$this->assertTrue( wp_script_is( 'formline-form-pro', 'enqueued' ) );
	}

	public function test_free_plan_drops_conditions() {
		\Formline\Plan::set_override( false );
		// Pro hooks are still attached in this test, so check the gate the free build relies on:
		// without Pro code the core sanitizer has no conditions key at all.
		remove_all_filters( 'formline_sanitize_field' );
		$form = ( new FormRepository() )->get( $this->create_form( $this->schema() ) );
		$this->assertArrayNotHasKey( 'conditions', $form['schema']['fields'][3] );
	}
}
