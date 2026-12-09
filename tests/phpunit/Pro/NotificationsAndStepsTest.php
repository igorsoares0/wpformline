<?php
/**
 * Multiple/conditional notifications and multi-step forms.
 *
 * @package Formline
 */

namespace Formline\Tests\Pro;

use Formline\Forms\FormRepository;

/**
 * @covers \Formline\Pro\Notifications
 * @covers \Formline\Pro\MultiStep
 * @covers \Formline\Pro\Fields\PageBreak
 */
class NotificationsAndStepsTest extends ProTestCase {

	/**
	 * Captured mails.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $mails = array();

	public function set_up() {
		parent::set_up();
		$this->mails = array();
		add_filter(
			'pre_wp_mail',
			function ( $short, $atts ) {
				$this->mails[] = $atts;
				return true;
			},
			10,
			2
		);
	}

	public function test_conditional_notifications() {
		$schema                  = $this->contact_schema();
		$schema['notifications'] = array(
			array(
				'name' => 'Everyone',
				'to'   => 'all@example.com',
			),
			array(
				'name'       => 'Sales',
				'to'         => 'sales@example.com',
				'conditions' => array(
					'rules' => array(
						array(
							'field' => 'f_topic',
							'op'    => 'is',
							'value' => 'sales',
						),
					),
				),
			),
		);
		$form_id                 = $this->create_form( $schema );
		$saved                   = ( new FormRepository() )->get( $form_id )['schema']['notifications'];
		$this->assertCount( 2, $saved );
		$this->assertSame( 'Sales', $saved[1]['name'] );

		$values = array(
			'f_name'  => 'Ana',
			'f_email' => 'ana@example.com',
			'f_topic' => 'support',
		);
		$this->submit( $form_id, $this->valid_params( $form_id, $values ) );
		$this->assertSame( array( array( 'all@example.com' ) ), wp_list_pluck( $this->mails, 'to' ) );

		$this->mails       = array();
		$values['f_topic'] = 'sales';
		$this->submit( $form_id, $this->valid_params( $form_id, $values ) );
		$this->assertSame( array( array( 'all@example.com' ), array( 'sales@example.com' ) ), wp_list_pluck( $this->mails, 'to' ) );
	}

	public function test_page_breaks_and_progress() {
		$schema                         = $this->contact_schema();
		$schema['settings']['progress'] = 'steps';
		array_splice(
			$schema['fields'],
			2,
			0,
			array(
				array(
					'id'        => 'f_brk',
					'type'      => 'page_break',
					'stepTitle' => 'About your project',
				),
			)
		);
		$form_id = $this->create_form( $schema );
		$html    = do_shortcode( '[formline id="' . $form_id . '"]' );

		$this->assertStringContainsString( 'data-formline-break', $html );
		$this->assertStringContainsString( 'data-step-title="About your project"', $html );
		$this->assertStringContainsString( 'data-formline-progress="steps"', $html );

		// The server validates every step at once.
		$response = $this->submit(
			$form_id,
			$this->valid_params(
				$form_id,
				array(
					'f_name'  => 'Ana',
					'f_email' => 'ana@example.com',
				)
			)
		);
		$this->assertSame( 200, $response->get_status() );
	}
}
