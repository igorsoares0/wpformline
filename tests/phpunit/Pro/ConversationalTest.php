<?php
/**
 * Conversational mode.
 *
 * @package Formline
 */

namespace Formline\Tests\Pro;

use Formline\Entries\Repository;
use Formline\Forms\FormRepository;

/**
 * @covers \Formline\Pro\Conversational
 */
class ConversationalTest extends ProTestCase {

	private function schema() {
		return array(
			'settings' => array(
				'mode'        => 'conversational',
				'submitLabel' => 'Finish',
			),
			'welcome'  => array(
				'enabled' => true,
				'title'   => 'Let’s get started',
				'button'  => 'Start',
			),
			'endings'  => array(
				array(
					'id'    => 'ending_default',
					'title' => 'Thanks, {field:full_name}!',
				),
				array(
					'id'    => 'ending_sales',
					'title' => 'Our team will call you',
					'text'  => 'Talk soon.',
				),
				array(
					'id'          => 'ending_out',
					'title'       => 'Bye',
					'redirectUrl' => 'https://example.com/bye?who={field:full_name}',
				),
			),
			'fields'   => array(
				array(
					'id'       => 'f_name',
					'type'     => 'text',
					'name'     => 'full_name',
					'label'    => 'What’s your name?',
					'required' => true,
				),
				array(
					'id'       => 'f_topic',
					'type'     => 'radio',
					'name'     => 'topic',
					'label'    => 'Hi {field:full_name}, what brings you here?',
					'required' => true,
					'options'  => array( 'Sales', 'Support', 'Leaving' ),
					'logic'    => array(
						array(
							'if'   => array(
								'rules' => array(
									array(
										'field' => 'f_topic',
										'op'    => 'is',
										'value' => 'Sales',
									),
								),
							),
							'goTo' => 'ending_sales',
						),
						array(
							'if'   => array(
								'rules' => array(
									array(
										'field' => 'f_topic',
										'op'    => 'is',
										'value' => 'Leaving',
									),
								),
							),
							'goTo' => 'ending_out',
						),
						array(
							'if'   => array(
								'rules' => array(
									array(
										'field' => 'f_topic',
										'op'    => 'is',
										'value' => 'Support',
									),
								),
							),
							'goTo' => 'f_issue',
						),
						array(
							'if'   => array(
								'rules' => array(
									array(
										'field' => 'f_topic',
										'op'    => 'is',
										'value' => 'Support',
									),
								),
							),
							'goTo' => 'f_name',
						), // Backwards: dropped.
					),
				),
				array(
					'id'       => 'f_budget',
					'type'     => 'number',
					'name'     => 'budget',
					'label'    => 'Budget?',
					'required' => true,
				),
				array(
					'id'       => 'f_issue',
					'type'     => 'textarea',
					'name'     => 'issue',
					'label'    => 'What went wrong?',
					'required' => true,
				),
			),
		);
	}

	private function send( $form_id, array $values ) {
		$response = $this->submit( $form_id, $this->valid_params( $form_id, $values ) );
		global $wpdb;
		$entry_id = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}formline_entries" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array( $response, $entry_id );
	}

	public function test_schema_keeps_screens_and_drops_backward_jumps() {
		$schema = ( new FormRepository() )->get( $this->create_form( $this->schema() ) )['schema'];
		$this->assertSame( 'conversational', $schema['settings']['mode'] );
		$this->assertTrue( $schema['welcome']['enabled'] );
		$this->assertCount( 3, $schema['endings'] );
		$this->assertCount( 3, $schema['fields'][1]['logic'], 'The backwards jump is removed' );
	}

	public function test_jump_skips_questions_and_server_ignores_off_path_answers() {
		$form_id = $this->create_form( $this->schema() );
		// Support jumps over the required budget question straight to the issue.
		list( $response, $entry_id ) = $this->send(
			$form_id,
			array(
				'f_name'   => 'Ana',
				'f_topic'  => 'Support',
				'f_budget' => '999', // Off the path: never stored.
				'f_issue'  => 'Login fails',
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$values = ( new Repository() )->find( $entry_id )['values'];
		$this->assertArrayNotHasKey( 'f_budget', $values );
		$this->assertSame( 'Login fails', $values['f_issue'] );
		$this->assertStringContainsString( 'Thanks, Ana!', $response->get_data()['html'], 'Default ending with recall' );
	}

	public function test_jump_to_an_ending_and_to_a_redirect() {
		$form_id = $this->create_form( $this->schema() );

		list( $sales ) = $this->send(
			$form_id,
			array(
				'f_name'  => 'Bo',
				'f_topic' => 'Sales',
			)
		);
		$this->assertSame( 200, $sales->get_status(), 'Required questions after the jump are not on the path' );
		$this->assertStringContainsString( 'Our team will call you', $sales->get_data()['html'] );

		list( $out ) = $this->send(
			$form_id,
			array(
				'f_name'  => 'Cy Ro',
				'f_topic' => 'Leaving',
			)
		);
		$this->assertSame( 'redirect', $out->get_data()['type'] );
		$this->assertSame( 'https://example.com/bye?who=Cy%20Ro', $out->get_data()['url'] );
	}

	public function test_without_a_jump_every_question_is_required() {
		$schema                       = $this->schema();
		$schema['fields'][1]['logic'] = array();
		$form_id                      = $this->create_form( $schema );
		list( $response )             = $this->send(
			$form_id,
			array(
				'f_name'  => 'Ana',
				'f_topic' => 'Support',
			)
		);
		$this->assertSame( 422, $response->get_status() );
		$this->assertArrayHasKey( 'f_budget', (array) $response->get_data()['errors'] );
	}

	public function test_render_adds_the_conversation_config_and_keeps_the_classic_form() {
		$html = do_shortcode( '[formline id="' . $this->create_form( $this->schema() ) . '"]' );
		$this->assertStringContainsString( 'data-formline-mode="conversational"', $html );
		$this->assertStringContainsString( 'class="formline-conv-config"', $html );
		$this->assertStringContainsString( 'name="formline[f_issue]"', $html, 'Classic form underneath for visitors without JS' );
		$this->assertStringNotContainsString( '</script><', str_replace( '</script></div>', '', $html ), 'Config cannot break out of its script tag' );
		$this->assertTrue( wp_script_is( 'formline-conversational', 'enqueued' ) );
	}

	public function test_conversational_templates_keep_their_screens_jumps_and_media() {
		$templates = \Formline\Templates\Templates::all();
		$expected  = array(
			'client-onboarding' => array( 2, 'f_budg01' ),
			'nps-feedback'      => array( 1, 'f_scor01' ),
			'event-rsvp'        => array( 1, 'f_goin01' ),
			'plan-finder'       => array( 2, 'f_team01' ),
		);
		foreach ( $expected as $id => $check ) {
			$this->assertSame( 'conversational', $templates[ $id ]['category'], $id );
			$schema = ( new FormRepository() )->get( $this->create_form( $templates[ $id ]['schema'] ) )['schema'];
			$this->assertSame( 'conversational', $schema['settings']['mode'], $id );
			$this->assertTrue( $schema['welcome']['enabled'], $id );
			$field = null;
			foreach ( $schema['fields'] as $candidate ) {
				if ( $candidate['id'] === $check[1] ) {
					$field = $candidate;
				}
			}
			$this->assertCount( $check[0], $field['logic'], "$id: no jump rule is dropped" );
			$this->assertSame( 'image', $field['media']['type'], $id );
		}
	}

	public function test_nps_template_picks_the_ending_from_the_score() {
		$form_id = $this->create_form( \Formline\Templates\Templates::all()['nps-feedback']['schema'] );

		list( $low ) = $this->send(
			$form_id,
			array(
				'f_scor01' => '3',
				'f_impr01' => 'Too slow',
			)
		);
		$this->assertSame( 200, $low->get_status() );
		$this->assertStringContainsString( 'Thanks for being honest', $low->get_data()['html'] );

		list( $high, $entry_id ) = $this->send( $form_id, array( 'f_scor01' => '9' ) );
		$this->assertSame( 200, $high->get_status(), 'High scores skip the required “what to improve” question' );
		$this->assertStringContainsString( 'Thank you!', $high->get_data()['html'] );
		$this->assertArrayNotHasKey( 'f_impr01', ( new Repository() )->find( $entry_id )['values'] );
	}
}
