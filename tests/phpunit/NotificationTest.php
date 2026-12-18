<?php
/**
 * Notification emails.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Entries\Repository;

/**
 * @covers \Formline\Notifications\NotificationRunner
 * @covers \Formline\Notifications\Mailer
 */
class NotificationTest extends TestCase {

	/**
	 * Captured wp_mail() calls.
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

	private function schema_with( array $notification ) {
		$schema                  = $this->contact_schema();
		$schema['notifications'] = array( $notification );
		return $schema;
	}

	private function values() {
		return array(
			'f_name'  => 'Jane <b>Doe</b>',
			'f_email' => 'jane@example.com',
			'f_topic' => 'support',
			'f_msg'   => "Hi\nthere",
		);
	}

	public function test_sends_with_smart_tags_resolved_per_destination() {
		$form_id = $this->create_form(
			$this->schema_with(
				array(
					'to'      => '{admin_email}, team@example.com',
					'replyTo' => '{field:email}',
					'subject' => 'New lead: {field:full_name}',
					'body'    => '{all_fields}',
				)
			)
		);

		$response = $this->submit( $form_id, $this->valid_params( $form_id, $this->values() ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 1, $this->mails );

		$mail = $this->mails[0];
		$this->assertSame( array( get_option( 'admin_email' ), 'team@example.com' ), $mail['to'] );
		$this->assertSame( 'New lead: Jane Doe', $mail['subject'], 'Tags in the subject are plain text' );
		$this->assertContains( 'Reply-To: jane@example.com', $mail['headers'] );
		$this->assertStringContainsString( '<th', $mail['message'] );
		$this->assertStringContainsString( 'Support', $mail['message'], 'Choice values are shown with their labels' );
		$this->assertStringNotContainsString( '<b>Doe', $mail['message'] );

		global $wpdb;
		$status = $wpdb->get_var( "SELECT notification_status FROM {$wpdb->prefix}formline_entries ORDER BY id DESC LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( 'sent', $status );
	}

	public function test_subject_cannot_inject_headers() {
		$form_id = $this->create_form(
			$this->schema_with(
				array(
					'to'      => 'a@example.com',
					'subject' => '{field:full_name}',
				)
			)
		);
		$values  = $this->values();

		$values['f_name'] = "Eve\r\nBcc: victim@example.com";
		$this->submit( $form_id, $this->valid_params( $form_id, $values ) );

		$this->assertStringNotContainsString( "\n", $this->mails[0]['subject'] );
	}

	public function test_disabled_and_invalid_recipients() {
		$disabled = $this->create_form(
			$this->schema_with(
				array(
					'enabled' => false,
					'to'      => 'a@example.com',
				)
			)
		);
		$this->submit( $disabled, $this->valid_params( $disabled, $this->values() ) );
		$this->assertCount( 0, $this->mails );

		$invalid = $this->create_form( $this->schema_with( array( 'to' => 'not-an-email' ) ) );
		$this->submit( $invalid, $this->valid_params( $invalid, $this->values() ) );
		$this->assertCount( 0, $this->mails );

		global $wpdb;
		$this->assertSame( 'failed', $wpdb->get_var( $wpdb->prepare( "SELECT notification_status FROM {$wpdb->prefix}formline_entries WHERE form_id = %d", $invalid ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_spam_sends_nothing() {
		$form_id = $this->create_form( $this->schema_with( array( 'to' => 'a@example.com' ) ) );
		$params  = $this->valid_params( $form_id, $this->values() );

		$params[ \Formline\Submission\Antispam::honeypot_name( $form_id ) ] = 'x';
		$this->submit( $form_id, $params );

		$this->assertCount( 0, $this->mails );
	}

	public function test_free_plugin_keeps_two_notifications() {
		$schema                  = $this->contact_schema();
		$schema['notifications'] = array(
			array( 'to' => 'a@example.com' ),
			array( 'to' => 'b@example.com' ),
			array( 'to' => 'c@example.com' ),
		);
		$form                    = ( new \Formline\Forms\FormRepository() )->get( $this->create_form( $schema ) );

		$this->assertCount( 2, $form['schema']['notifications'], 'A team alert and a copy to the respondent' );
	}

	public function test_copy_to_the_respondent_goes_to_their_answer() {
		$schema                  = $this->contact_schema();
		$schema['notifications'] = array(
			array(
				'to'      => '{admin_email}',
				'subject' => 'New entry',
			),
			array(
				'to'      => '{field:email}',
				'subject' => 'We got your message',
				'body'    => 'Thanks! {all_fields}',
			),
		);
		$form_id                 = $this->create_form( $schema );

		$response = $this->submit( $form_id, $this->valid_params( $form_id, $this->values() ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 2, $this->mails );
		$this->assertSame( 'New entry', $this->mails[0]['subject'], 'The team alert keeps its own text' );
		$this->assertNotContains( 'jane@example.com', (array) $this->mails[0]['to'] );
		$this->assertSame( array( 'jane@example.com' ), $this->mails[1]['to'] );
		$this->assertSame( 'We got your message', $this->mails[1]['subject'] );
		$this->assertStringContainsString( 'Thanks!', $this->mails[1]['message'] );
	}

	public function test_copy_without_an_answered_email_is_skipped_not_failed() {
		$schema                          = $this->contact_schema();
		$schema['fields'][1]['required'] = false; // The email field.
		$schema['notifications']         = array(
			array( 'to' => '{admin_email}' ),
			array( 'to' => '{field:email}' ),
		);
		$form_id                         = $this->create_form( $schema );
		$values                          = $this->values();
		unset( $values['f_email'] );

		$response = $this->submit( $form_id, $this->valid_params( $form_id, $values ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 1, $this->mails, 'Only the team alert' );

		global $wpdb;
		$status = $wpdb->get_var( "SELECT notification_status FROM {$wpdb->prefix}formline_entries ORDER BY id DESC LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( 'sent', $status );
	}

	public function test_notification_args_filter() {
		add_filter(
			'formline_notification_args',
			static function ( $args ) {
				$args['subject'] = 'Filtered';
				return $args;
			}
		);
		$form_id = $this->create_form( $this->schema_with( array( 'to' => 'a@example.com' ) ) );
		$this->submit( $form_id, $this->valid_params( $form_id, $this->values() ) );

		$this->assertSame( 'Filtered', $this->mails[0]['subject'] );
	}

	public function test_test_email_endpoint_uses_draft_settings() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new \WP_REST_Request( 'POST', '/formline/v1/notifications/test' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'schema'       => $this->contact_schema(),
					'notification' => array(
						'to'      => 'qa@example.com',
						'subject' => 'Lead {field:full_name}',
					),
				)
			)
		);
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'qa@example.com' ), $this->mails[0]['to'] );
		$this->assertSame( '[Test] Lead Sample name', $this->mails[0]['subject'] );
	}
}
