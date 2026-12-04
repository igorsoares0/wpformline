<?php
/**
 * Shared helpers for the plugin's integration tests.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Forms\FormRepository;
use Formline\Submission\Antispam;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Base test case.
 */
abstract class TestCase extends \WP_UnitTestCase {

	/**
	 * Resets per-test state.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		delete_option( 'formline_settings' );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.' . wp_rand( 1, 254 );
		\Formline\Render\FormRenderer::reset();
	}

	/**
	 * The sample contact form schema used across tests.
	 *
	 * @return array<string, mixed>
	 */
	protected function contact_schema() {
		return array(
			'version'      => 1,
			'fields'       => array(
				array(
					'id'       => 'f_name',
					'type'     => 'text',
					'name'     => 'full_name',
					'label'    => 'Name',
					'required' => true,
					'width'    => '1/2',
				),
				array(
					'id'       => 'f_email',
					'type'     => 'email',
					'name'     => 'email',
					'label'    => 'Email',
					'required' => true,
					'width'    => '1/2',
				),
				array(
					'id'      => 'f_topic',
					'type'    => 'select',
					'name'    => 'topic',
					'label'   => 'Topic',
					'options' => array(
						array(
							'label' => 'Sales',
							'value' => 'sales',
						),
						array(
							'label' => 'Support',
							'value' => 'support',
						),
					),
				),
				array(
					'id'    => 'f_msg',
					'type'  => 'textarea',
					'name'  => 'message',
					'label' => 'Message',
				),
			),
			'confirmation' => array(
				'type'    => 'message',
				'message' => 'Thanks, {field:full_name}!',
			),
		);
	}

	/**
	 * Creates a form through the repository.
	 *
	 * @param array<string, mixed>|null $schema Schema (defaults to the contact form).
	 * @param string                    $status Status.
	 * @return int
	 */
	protected function create_form( $schema = null, $status = 'publish' ) {
		$id = ( new FormRepository() )->create( 'Contact', null === $schema ? $this->contact_schema() : $schema, $status );
		$this->assertIsInt( $id, is_wp_error( $id ) ? $id->get_error_message() : '' );
		return $id;
	}

	/**
	 * Body params of a legit submission (time token old enough, honeypot empty).
	 *
	 * @param int                  $form_id Form ID.
	 * @param array<string, mixed> $values  Values keyed by field id.
	 * @return array<string, mixed>
	 */
	protected function valid_params( $form_id, array $values ) {
		return array(
			'formline'                              => $values,
			Antispam::TIME_KEY                => Antispam::time_token( $form_id, time() - 10 ),
			Antispam::honeypot_name( $form_id ) => '',
			'_formline_source'                      => home_url( '/contact/' ),
			'_formline_nojs'                        => '0',
		);
	}

	/**
	 * POSTs to the submit endpoint.
	 *
	 * @param int                  $form_id Form ID.
	 * @param array<string, mixed> $params  Body params.
	 * @return WP_REST_Response
	 */
	protected function submit( $form_id, array $params ) {
		$request = new WP_REST_Request( 'POST', '/formline/v1/submit/' . $form_id );
		$request->set_body_params( $params );
		return rest_do_request( $request );
	}

	/**
	 * Number of stored entries for a form, optionally by status.
	 *
	 * @param int         $form_id Form ID.
	 * @param string|null $status  Status filter.
	 * @return int
	 */
	protected function count_entries( $form_id, $status = null ) {
		global $wpdb;
		$table = \Formline\Install\Installer::entries_table();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( null === $status ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE form_id = %d", $form_id ) );
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE form_id = %d AND status = %s", $form_id, $status ) );
		// phpcs:enable
	}
}
