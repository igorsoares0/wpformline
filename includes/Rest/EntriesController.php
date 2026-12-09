<?php
/**
 * Admin REST endpoints for entries.
 *
 * @package Formline
 */

namespace Formline\Rest;

use Formline\Entries\CsvExporter;
use Formline\Entries\Repository;
use Formline\Install\Installer;
use Formline\Schema\Schema;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `/formline/v1/entries`: list, read, update, delete, bulk actions and CSV export.
 */
final class EntriesController {

	const VIEWS        = array( 'all', 'unread', 'starred', 'spam', 'trash' );
	const BULK_ACTIONS = array( 'read', 'unread', 'star', 'unstar', 'spam', 'not_spam', 'trash', 'restore', 'delete' );

	/**
	 * Entry storage.
	 *
	 * @var Repository
	 */
	private $entries;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->entries = new Repository();
	}

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$ns   = SubmitController::NAMESPACE_V1;
		$auth = array( $this, 'can_manage' );
		$list = array(
			'form_id' => array(
				'type'     => 'integer',
				'required' => true,
			),
			'view'    => array(
				'type'    => 'string',
				'enum'    => self::VIEWS,
				'default' => 'all',
			),
			'search'  => array(
				'type'    => 'string',
				'default' => '',
			),
		);

		register_rest_route(
			$ns,
			'/entries',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'index' ),
				'permission_callback' => $auth,
				'args'                => array_merge(
					$list,
					array(
						'page'     => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'default' => 25,
							'minimum' => 1,
							'maximum' => 200,
						),
					)
				),
			)
		);

		register_rest_route(
			$ns,
			'/entries/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => $auth,
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update' ),
					'permission_callback' => $auth,
					'args'                => array(
						'status'  => array(
							'type' => 'string',
							'enum' => Repository::STATUSES,
						),
						'starred' => array( 'type' => 'boolean' ),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'destroy' ),
					'permission_callback' => $auth,
				),
			)
		);

		register_rest_route(
			$ns,
			'/entries/bulk',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'bulk' ),
				'permission_callback' => $auth,
				'args'                => array(
					'ids'    => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'integer' ),
						'required' => true,
					),
					'action' => array(
						'type'     => 'string',
						'enum'     => self::BULK_ACTIONS,
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			$ns,
			'/entries/export',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'export' ),
				'permission_callback' => $auth,
				'args'                => array_merge(
					$list,
					array(
						'ids' => array(
							'type'    => 'array',
							'items'   => array( 'type' => 'integer' ),
							'default' => array(),
						),
					)
				),
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( Installer::CAPABILITY );
	}

	/**
	 * `GET /entries`: `{ items, total, pages, counts }`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function index( WP_REST_Request $request ) {
		$form_id = (int) $request['form_id'];
		if ( ! Schema::load( $form_id ) ) {
			return self::form_not_found();
		}
		$result = $this->entries->query(
			array(
				'form_id'  => $form_id,
				'view'     => $request['view'],
				'search'   => $request['search'],
				'page'     => $request['page'],
				'per_page' => $request['per_page'],
			)
		);

		return new WP_REST_Response(
			array(
				'items'  => array_map( array( __CLASS__, 'prepare' ), $result['items'] ),
				'total'  => $result['total'],
				'pages'  => $result['pages'],
				'counts' => $this->entries->counts( $form_id ),
			)
		);
	}

	/**
	 * `GET /entries/{id}`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function show( WP_REST_Request $request ) {
		$entry = $this->entries->find( (int) $request['id'] );
		return $entry ? new WP_REST_Response( self::prepare( $entry ) ) : self::not_found();
	}

	/**
	 * `PATCH /entries/{id}`: status and/or starred.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! $this->entries->find( $id ) ) {
			return self::not_found();
		}
		$changes = array();
		if ( null !== $request->get_param( 'status' ) ) {
			$changes['status'] = $request->get_param( 'status' );
		}
		if ( null !== $request->get_param( 'starred' ) ) {
			$changes['starred'] = (bool) $request->get_param( 'starred' );
		}
		$this->entries->update( $id, $changes );
		return new WP_REST_Response( self::prepare( $this->entries->find( $id ) ) );
	}

	/**
	 * `DELETE /entries/{id}`: permanent.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function destroy( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! $this->entries->find( $id ) ) {
			return self::not_found();
		}
		$this->entries->delete( array( $id ) );
		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => $id,
			)
		);
	}

	/**
	 * `POST /entries/bulk`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function bulk( WP_REST_Request $request ) {
		$ids     = array_map( 'intval', (array) $request['ids'] );
		$changes = array(
			'read'     => array( 'status' => 'read' ),
			'unread'   => array( 'status' => 'new' ),
			'star'     => array( 'starred' => true ),
			'unstar'   => array( 'starred' => false ),
			'spam'     => array( 'status' => 'spam' ),
			'not_spam' => array( 'status' => 'read' ),
			'trash'    => array( 'status' => 'trash' ),
			'restore'  => array( 'status' => 'read' ),
		);
		$action  = $request['action'];

		$count = 'delete' === $action
			? $this->entries->delete( $ids )
			: $this->entries->update_many( $ids, $changes[ $action ] );

		return new WP_REST_Response(
			array(
				'action'   => $action,
				'affected' => $count,
			)
		);
	}

	/**
	 * `GET /entries/export`: streams a CSV download and exits.
	 * Browsers can't send the X-WP-Nonce header on a link, so the app passes `_wpnonce`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_Error|void
	 */
	public function export( WP_REST_Request $request ) {
		$schema = Schema::load( (int) $request['form_id'] );
		if ( ! $schema ) {
			return self::form_not_found();
		}

		$filename = sanitize_file_name( sanitize_title( get_the_title( $schema->form_id() ) ) . '-entries-' . gmdate( 'Y-m-d' ) . '.csv' );

		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
			header( 'X-Content-Type-Options: nosniff' );
		}

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming to the response.
		CsvExporter::write(
			$out,
			$schema,
			array(
				'view'   => $request['view'],
				'search' => $request['search'],
				'ids'    => $request['ids'],
			)
		);
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		/**
		 * Filters whether the export ends the request after streaming. Tests turn this off.
		 *
		 * @param bool $exit Exit after output.
		 */
		if ( apply_filters( 'formline_export_exit', true ) ) {
			exit;
		}
	}

	/**
	 * API shape of an entry (the IP hash never leaves the server).
	 *
	 * @param array<string, mixed> $entry Entry with values.
	 * @return array<string, mixed>
	 */
	public static function prepare( array $entry ) {
		$data = array(
			'id'                 => (int) $entry['id'],
			'formId'             => (int) $entry['form_id'],
			'status'             => $entry['status'],
			'starred'            => (bool) (int) $entry['starred'],
			'userId'             => $entry['user_id'] ? (int) $entry['user_id'] : null,
			'userAgent'          => (string) $entry['user_agent'],
			'sourceUrl'          => (string) $entry['source_url'],
			'notificationStatus' => isset( $entry['notification_status'] ) ? $entry['notification_status'] : null,
			'createdAt'          => mysql_to_rfc3339( $entry['created_at'] ),
			'values'             => (object) $entry['values'],
		);

		/**
		 * Filters an entry as returned by the REST API (extensions add their data, e.g. payment status).
		 *
		 * @param array<string, mixed> $data  API data.
		 * @param array<string, mixed> $entry Entry row with values.
		 */
		return (array) apply_filters( 'formline_entry_response', $data, $entry );
	}

	/**
	 * Entry not found.
	 *
	 * @return WP_Error
	 */
	private static function not_found() {
		return new WP_Error( 'formline_entry_not_found', __( 'Entry not found.', 'formline' ), array( 'status' => 404 ) );
	}

	/**
	 * Form not found.
	 *
	 * @return WP_Error
	 */
	private static function form_not_found() {
		return new WP_Error( 'formline_form_not_found', __( 'Form not found.', 'formline' ), array( 'status' => 404 ) );
	}
}
