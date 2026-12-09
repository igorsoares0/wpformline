<?php
/**
 * Entries API and CSV export.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Entries\CsvExporter;
use Formline\Entries\Repository;
use WP_REST_Request;

/**
 * @covers \Formline\Rest\EntriesController
 * @covers \Formline\Entries\Repository
 * @covers \Formline\Entries\CsvExporter
 */
class EntriesControllerTest extends TestCase {

	/**
	 * Form ID.
	 *
	 * @var int
	 */
	private $form_id;

	/**
	 * Entry IDs created in set_up, oldest first.
	 *
	 * @var int[]
	 */
	private $ids = array();

	public function set_up() {
		parent::set_up();
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );

		$this->form_id = $this->create_form();
		$repo          = new Repository();
		$this->ids     = array(
			$repo->create(
				$this->form_id,
				array(
					'f_name'  => 'Ana',
					'f_email' => 'ana@example.com',
					'f_topic' => 'sales',
				)
			),
			$repo->create(
				$this->form_id,
				array(
					'f_name'  => 'Bruno',
					'f_email' => 'bruno@example.com',
					'f_msg'   => '=HYPERLINK("http://x")',
				)
			),
			$repo->create( $this->form_id, array( 'f_name' => 'Spammy' ), array( 'status' => 'spam' ) ),
		);
	}

	private function request( $method, $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, $route );
		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} elseif ( $params ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $params ) );
		}
		return rest_do_request( $request );
	}

	public function test_list_counts_and_views() {
		$data = $this->request( 'GET', '/formline/v1/entries', array( 'form_id' => $this->form_id ) )->get_data();

		$this->assertSame( 2, $data['total'] );
		$this->assertSame( array( 'Bruno', 'Ana' ), wp_list_pluck( wp_list_pluck( $data['items'], 'values' ), 'f_name' ), 'Newest first' );
		$this->assertSame( 2, $data['counts']['all'] );
		$this->assertSame( 2, $data['counts']['unread'] );
		$this->assertSame( 1, $data['counts']['spam'] );
		$this->assertArrayNotHasKey( 'ip_hash', $data['items'][0] );

		$spam = $this->request(
			'GET',
			'/formline/v1/entries',
			array(
				'form_id' => $this->form_id,
				'view'    => 'spam',
			)
		)->get_data();
		$this->assertSame( 'Spammy', $spam['items'][0]['values']->f_name );
	}

	public function test_search_in_any_answer() {
		$data = $this->request(
			'GET',
			'/formline/v1/entries',
			array(
				'form_id' => $this->form_id,
				'search'  => 'ana@',
			)
		)->get_data();
		$this->assertSame( 1, $data['total'] );
		$this->assertSame( $this->ids[0], $data['items'][0]['id'] );
	}

	public function test_patch_status_and_star() {
		$data = $this->request(
			'PATCH',
			'/formline/v1/entries/' . $this->ids[0],
			array(
				'status'  => 'read',
				'starred' => true,
			)
		)->get_data();
		$this->assertSame( 'read', $data['status'] );
		$this->assertTrue( $data['starred'] );

		$counts = ( new Repository() )->counts( $this->form_id );
		$this->assertSame( 1, $counts['unread'] );
		$this->assertSame( 1, $counts['starred'] );
	}

	public function test_bulk_actions_and_delete() {
		$this->request(
			'POST',
			'/formline/v1/entries/bulk',
			array(
				'ids'    => array( $this->ids[0], $this->ids[1] ),
				'action' => 'trash',
			)
		);
		$counts = ( new Repository() )->counts( $this->form_id );
		$this->assertSame( 0, $counts['all'] );
		$this->assertSame( 2, $counts['trash'] );

		$this->request(
			'POST',
			'/formline/v1/entries/bulk',
			array(
				'ids'    => array( $this->ids[0] ),
				'action' => 'restore',
			)
		);
		$this->assertSame( 1, ( new Repository() )->counts( $this->form_id )['all'] );

		$this->assertSame( 200, $this->request( 'DELETE', '/formline/v1/entries/' . $this->ids[1] )->get_status() );
		$this->assertNull( ( new Repository() )->find( $this->ids[1] ) );
		$this->assertSame( 404, $this->request( 'GET', '/formline/v1/entries/' . $this->ids[1] )->get_status() );
	}

	public function test_requires_capability() {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->request( 'GET', '/formline/v1/entries', array( 'form_id' => $this->form_id ) )->get_status() );
	}

	public function test_csv_export_has_labels_and_neutralizes_formulas() {
		add_filter( 'formline_export_exit', '__return_false' );
		ob_start();
		$this->request( 'GET', '/formline/v1/entries/export', array( 'form_id' => $this->form_id ) );
		$csv = ob_get_clean();

		$this->assertStringStartsWith( "\xEF\xBB\xBF", $csv );
		$lines = array_map( 'str_getcsv', array_filter( explode( "\n", substr( $csv, 3 ) ) ) );
		$this->assertSame( array( 'Entry ID', 'Received', 'Status', 'Name', 'Email', 'Topic', 'Message', 'Page' ), $lines[0] );
		$this->assertCount( 3, $lines, 'Header plus two entries (spam excluded)' );
		$this->assertSame( 'Sales', $lines[1][5], 'Choice labels, not values' );
		$this->assertSame( '\'=HYPERLINK("http://x")', $lines[2][6] );
	}

	public function test_neutralize() {
		foreach ( array( '=1+1', '+1', '-1', '@SUM(A1)', "\tx" ) as $cell ) {
			$this->assertSame( "'" . $cell, CsvExporter::neutralize( $cell ) );
		}
		$this->assertSame( 'hello', CsvExporter::neutralize( 'hello' ) );
	}
}
