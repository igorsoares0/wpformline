<?php
/**
 * Admin forms endpoints tests.
 *
 * @package Formline
 */

namespace Formline\Tests;

use WP_REST_Request;

/**
 * @covers \Formline\Rest\FormsController
 * @covers \Formline\Forms\FormRepository
 */
class FormsControllerTest extends TestCase {

	/**
	 * Sends a REST request.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route.
	 * @param array<string, mixed> $body   JSON body.
	 * @return \WP_REST_Response
	 */
	private function request( $method, $route, array $body = array() ) {
		$request = new WP_REST_Request( $method, $route );
		if ( $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
		}
		return rest_do_request( $request );
	}

	/**
	 * Logs in as an administrator.
	 *
	 * @return void
	 */
	private function login_admin() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		get_user_by( 'id', $user )->add_cap( 'formline_manage_forms' );
		wp_set_current_user( $user );
	}

	public function test_requires_capability() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, $this->request( 'GET', '/formline/v1/forms' )->get_status() );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->request( 'GET', '/formline/v1/forms' )->get_status() );
	}

	public function test_crud() {
		$this->login_admin();

		// Create.
		$response = $this->request(
			'POST',
			'/formline/v1/forms',
			array(
				'title'  => 'Contact',
				'schema' => $this->contact_schema(),
			)
		);
		$this->assertSame( 201, $response->get_status() );
		$form = $response->get_data();
		$this->assertSame( 'draft', $form['status'] );
		$this->assertCount( 4, $form['schema']['fields'] );

		// Read.
		$read = $this->request( 'GET', '/formline/v1/forms/' . $form['id'] )->get_data();
		$this->assertSame( 'Contact', $read['title'] );

		// Update schema and status.
		$schema                         = $form['schema'];
		$schema['fields'][0]['label']   = 'Your name';
		$schema['fields'][3]['content'] = 'ignored';
		$response                       = $this->request(
			'PUT',
			'/formline/v1/forms/' . $form['id'],
			array(
				'schema' => $schema,
				'status' => 'publish',
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Your name', $response->get_data()['schema']['fields'][0]['label'] );
		$this->assertSame( 'publish', $response->get_data()['status'] );

		// List.
		$list = $this->request( 'GET', '/formline/v1/forms' );
		$this->assertSame( '1', (string) $list->get_headers()['X-WP-Total'] );

		// Delete (trash), then it is gone from reads.
		$this->assertSame( 200, $this->request( 'DELETE', '/formline/v1/forms/' . $form['id'] )->get_status() );
		$this->assertSame( 404, $this->request( 'GET', '/formline/v1/forms/' . $form['id'] )->get_status() );
	}

	public function test_list_includes_field_and_entry_counts_and_valid_dates() {
		$this->login_admin();
		$form_id = $this->create_form( null, 'draft' );

		( new \Formline\Entries\Repository() )->create( $form_id, array( 'f_name' => 'A' ) );
		( new \Formline\Entries\Repository() )->create( $form_id, array( 'f_name' => 'B' ), array( 'status' => 'spam' ) );

		$item = $this->request( 'GET', '/formline/v1/forms' )->get_data()[0];

		$this->assertSame( 4, $item['fieldCount'] );
		$this->assertSame( 1, $item['entries'], 'Spam is not counted' );
		$this->assertNotFalse( strtotime( $item['modified'] ), 'Drafts have a GMT date of 0000-00-00; the API must still return a real date' );
		$this->assertStringStartsNotWith( '0000', $item['modified'] );
	}

	public function test_invalid_schema_returns_400_with_details() {
		$this->login_admin();
		$schema                      = $this->contact_schema();
		$schema['fields'][0]['type'] = 'rocket';

		$response = $this->request(
			'POST',
			'/formline/v1/forms',
			array(
				'title'  => 'Broken',
				'schema' => $schema,
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'formline_invalid_schema', $response->get_data()['code'] );
		$this->assertSame( 'fields.0.type', $response->get_data()['data']['errors'][0]['path'] );
	}

	public function test_duplicate_creates_inactive_copy() {
		$this->login_admin();
		$form_id = $this->create_form();

		$response = $this->request( 'POST', '/formline/v1/forms/' . $form_id . '/duplicate' );
		$copy     = $response->get_data();

		$this->assertSame( 201, $response->get_status() );
		$this->assertNotSame( $form_id, $copy['id'] );
		$this->assertSame( 'draft', $copy['status'] );
		$this->assertSame( 'Contact (copy)', $copy['title'] );
		$this->assertSame( 'f_name', $copy['schema']['fields'][0]['id'] );
	}

	public function test_html_survives_storage_for_users_without_unfiltered_html() {
		$this->login_admin();
		// Simulate a multisite-like admin without unfiltered_html, so kses filters post_content.
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap ) {
				return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
			},
			10,
			2
		);
		kses_init();

		$schema             = $this->contact_schema();
		$schema['fields'][] = array(
			'id'      => 'f_note',
			'type'    => 'html',
			'content' => '<p class="note">Fields marked with <strong>*</strong> are required &amp; "important".</p>',
		);

		$form = $this->request(
			'POST',
			'/formline/v1/forms',
			array(
				'title'  => 'With HTML',
				'schema' => $schema,
			)
		)->get_data();

		$this->assertSame( $schema['fields'][4]['content'], $form['schema']['fields'][4]['content'] );
	}
}
