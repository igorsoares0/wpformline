<?php
/**
 * File uploads.
 *
 * @package Formline
 */

namespace Formline\Tests\Pro;

use Formline\Entries\Repository;
use Formline\Pro\Uploads;
use WP_REST_Request;

/**
 * @covers \Formline\Pro\Uploads
 * @covers \Formline\Pro\Fields\File
 */
class UploadsTest extends ProTestCase {

	private function form() {
		$schema             = $this->contact_schema();
		$schema['fields'][] = array(
			'id'           => 'f_cv',
			'type'         => 'file',
			'label'        => 'CV',
			'allowedTypes' => array( 'pdf', 'jpg' ),
			'maxSizeMb'    => 1,
			'maxFiles'     => 2,
		);
		return $this->create_form( $schema );
	}

	/**
	 * Copies a fixture to a temp file and returns a $_FILES-style request structure.
	 *
	 * @param string $source Fixture path.
	 * @param string $name   Client file name.
	 * @return array<string, mixed>
	 */
	private function upload( $source, $name ) {
		$tmp = wp_tempnam( $name );
		copy( $source, $tmp );
		Uploads::allow_test_upload( $tmp ); // Stands in for PHP's upload handling.
		return array(
			'formline' => array(
				'name'     => array( 'f_cv' => array( $name ) ),
				'type'     => array( 'f_cv' => array( 'application/octet-stream' ) ),
				'tmp_name' => array( 'f_cv' => array( $tmp ) ),
				'error'    => array( 'f_cv' => array( UPLOAD_ERR_OK ) ),
				'size'     => array( 'f_cv' => array( filesize( $tmp ) ) ),
			),
		);
	}

	private function submit_with( $form_id, array $files ) {
		$request = new WP_REST_Request( 'POST', '/formline/v1/submit/' . $form_id );
		$request->set_body_params(
			$this->valid_params(
				$form_id,
				array(
					'f_name'  => 'Ana',
					'f_email' => 'ana@example.com',
				)
			)
		);
		$request->set_file_params( $files );
		return rest_do_request( $request );
	}

	public function test_upload_is_stored_protected_downloadable_and_deleted_with_the_entry() {
		$form_id  = $this->form();
		$response = $this->submit_with( $form_id, $this->upload( DIR_TESTDATA . '/images/canola.jpg', 'my photo.jpg' ) );
		$this->assertSame( 200, $response->get_status() );

		global $wpdb;
		$entry_id = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}formline_entries" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$stored   = ( new Repository() )->find( $entry_id )['values']['f_cv'][0];

		$this->assertSame( 'my-photo.jpg', $stored['name'], 'Original name, sanitized' );
		$this->assertStringStartsWith( 'formline-uploads/', $stored['path'] );
		$this->assertStringNotContainsString( 'photo', $stored['path'], 'Stored under a random name' );
		$path = Uploads::absolute_path( $stored );
		$this->assertFileExists( $path );
		$this->assertFileExists( wp_upload_dir()['basedir'] . '/formline-uploads/.htaccess' );

		// Authenticated download.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'formline_export_exit', '__return_false' );
		ob_start();
		rest_do_request( new WP_REST_Request( 'GET', '/formline/v1/files/' . $entry_id . '/f_cv' ) );
		$this->assertSame( file_get_contents( $path ), ob_get_clean() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( new WP_REST_Request( 'GET', '/formline/v1/files/' . $entry_id . '/f_cv' ) )->get_status() );

		( new Repository() )->delete( array( $entry_id ) );
		$this->assertFileDoesNotExist( $path );
	}

	/**
	 * A file of the site that an attacker points to, e.g. an image in the media library.
	 *
	 * @return string Path.
	 */
	private function victim() {
		$dir = wp_upload_dir()['path'];
		wp_mkdir_p( $dir );
		$path = $dir . '/victim-' . wp_generate_password( 6, false ) . '.jpg';
		copy( DIR_TESTDATA . '/images/canola.jpg', $path );
		return $path;
	}

	private function forged( $path ) {
		return array(
			array(
				'name'     => 'innocent.jpg',
				'type'     => 'image/jpeg',
				'tmp_name' => $path,
				'error'    => 0,
				'size'     => filesize( $path ),
			),
		);
	}

	private function last_entry_value( $field_id ) {
		global $wpdb;
		$entry_id = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}formline_entries" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$values   = ( new Repository() )->find( $entry_id )['values'];
		return isset( $values[ $field_id ] ) ? $values[ $field_id ] : null;
	}

	public function test_a_forged_tmp_name_in_form_data_cannot_move_site_files() {
		$form_id = $this->form();
		$victim  = $this->victim();

		$request = new WP_REST_Request( 'POST', '/formline/v1/submit/' . $form_id );
		$params  = $this->valid_params(
			$form_id,
			array(
				'f_name'  => 'Ana',
				'f_email' => 'ana@example.com',
			)
		);

		$params['formline']['f_cv'] = $this->forged( $victim );

		$request->set_body_params( $params );
		rest_do_request( $request );

		$this->assertFileExists( $victim, 'The original file must stay where it is' );
		$this->assertEmpty( $this->last_entry_value( 'f_cv' ) );
	}

	public function test_a_forged_tmp_name_in_json_cannot_move_site_files() {
		$form_id = $this->form();
		$victim  = $this->victim();

		$params = $this->valid_params(
			$form_id,
			array(
				'f_name'  => 'Ana',
				'f_email' => 'ana@example.com',
			)
		);

		$params['formline']['f_cv'] = $this->forged( $victim );

		$request = new WP_REST_Request( 'POST', '/formline/v1/submit/' . $form_id );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $params ) );
		rest_do_request( $request );

		$this->assertFileExists( $victim );
		$this->assertEmpty( $this->last_entry_value( 'f_cv' ) );
	}

	public function test_a_forged_field_next_to_a_real_upload_is_ignored() {
		$schema             = $this->contact_schema();
		$schema['fields'][] = array(
			'id'           => 'f_cv',
			'type'         => 'file',
			'label'        => 'CV',
			'allowedTypes' => array( 'jpg' ),
		);
		$schema['fields'][] = array(
			'id'           => 'f_doc',
			'type'         => 'file',
			'label'        => 'Document',
			'allowedTypes' => array( 'jpg' ),
		);
		$form_id            = $this->create_form( $schema );
		$victim             = $this->victim();

		$params = $this->valid_params(
			$form_id,
			array(
				'f_name'  => 'Ana',
				'f_email' => 'ana@example.com',
			)
		);

		$params['formline']['f_doc'] = $this->forged( $victim );

		$request = new WP_REST_Request( 'POST', '/formline/v1/submit/' . $form_id );
		$request->set_body_params( $params );
		$request->set_file_params( $this->upload( DIR_TESTDATA . '/images/canola.jpg', 'real.jpg' ) );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );

		$this->assertFileExists( $victim );
		$this->assertEmpty( $this->last_entry_value( 'f_doc' ) );
		$this->assertSame( 'real.jpg', $this->last_entry_value( 'f_cv' )[0]['name'], 'The real upload still works' );
	}

	public function test_files_that_were_not_uploaded_are_rejected() {
		$field = array(
			'allowedTypes' => array( 'jpg' ),
			'maxSizeMb'    => 5,
			'maxFiles'     => 1,
		);
		$error = ( new \Formline\Pro\Fields\File() )->validate_value( $this->forged( $this->victim() ), $field );
		$this->assertNotNull( $error, 'Second layer: only files PHP received in this request' );
	}

	public function test_a_file_that_cannot_be_stored_fails_the_submission() {
		$form_id = $this->form();
		$filter  = static function ( $file ) {
			$file['error'] = 'Disk full';
			return $file;
		};
		add_filter( 'wp_handle_sideload_prefilter', $filter );
		$response = $this->submit_with( $form_id, $this->upload( DIR_TESTDATA . '/images/canola.jpg', 'cv.jpg' ) );
		remove_filter( 'wp_handle_sideload_prefilter', $filter );

		$this->assertSame( 500, $response->get_status(), 'Not a success without the file' );
		$this->assertNotEmpty( $response->get_data()['message'] );

		global $wpdb;
		$this->assertSame( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}formline_entries WHERE form_id = %d", $form_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_disallowed_and_disguised_files_are_rejected() {
		$form_id = $this->form();

		$response = $this->submit_with( $form_id, $this->upload( DIR_TESTDATA . '/images/canola.jpg', 'shell.php' ) );
		$this->assertSame( 422, $response->get_status() );
		$this->assertArrayHasKey( 'f_cv', (array) $response->get_data()['errors'] );

		// A text file pretending to be a JPEG.
		$fake = wp_tempnam( 'fake' );
		file_put_contents( $fake, '<?php echo 1;' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$response = $this->submit_with( $form_id, $this->upload( $fake, 'photo.jpg' ) );
		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( 0, $this->count_entries( $form_id ) );
	}

	public function test_executable_extensions_cannot_be_allowed() {
		$form = ( new \Formline\Forms\FormRepository() )->get( $this->form() );
		$this->assertSame( array( 'pdf', 'jpg' ), $form['schema']['fields'][4]['allowedTypes'] );

		$schema             = $this->contact_schema();
		$schema['fields'][] = array(
			'id'           => 'f_x',
			'type'         => 'file',
			'allowedTypes' => array( 'php', 'svg', 'exe' ),
		);
		$this->assertWPError( ( new \Formline\Schema\Sanitizer() )->sanitize( $schema ), 'Only blocked types: nothing left to allow' );
	}
}
