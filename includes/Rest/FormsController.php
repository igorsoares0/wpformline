<?php
/**
 * Admin REST endpoints for forms.
 *
 * @package Formline
 */

namespace Formline\Rest;

use Formline\Forms\FormRepository;
use Formline\Install\Installer;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `/formline/v1/forms` CRUD. Requires the `formline_manage_forms` capability (cookie auth + `wp_rest` nonce).
 */
final class FormsController {

	/**
	 * Form storage.
	 *
	 * @var FormRepository
	 */
	private $forms;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->forms = new FormRepository();
	}

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$ns   = SubmitController::NAMESPACE_V1;
		$auth = array( $this, 'can_manage' );
		$id   = array(
			'id' => array(
				'type'     => 'integer',
				'required' => true,
			),
		);

		register_rest_route(
			$ns,
			'/forms',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => $auth,
					'args'                => array(
						'status'   => array(
							'type' => 'string',
							'enum' => FormRepository::STATUSES,
						),
						'search'   => array( 'type' => 'string' ),
						'page'     => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'default' => 20,
							'minimum' => 1,
							'maximum' => 100,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => $auth,
					'args'                => array(
						'title'  => array(
							'type'     => 'string',
							'required' => true,
						),
						'schema' => array( 'type' => 'object' ),
						'status' => array(
							'type'    => 'string',
							'enum'    => FormRepository::STATUSES,
							'default' => 'draft',
						),
					),
				),
			)
		);

		register_rest_route(
			$ns,
			'/forms/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => $auth,
					'args'                => $id,
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => $auth,
					'args'                => array_merge(
						$id,
						array(
							'title'  => array( 'type' => 'string' ),
							'schema' => array( 'type' => 'object' ),
							'status' => array(
								'type' => 'string',
								'enum' => FormRepository::STATUSES,
							),
						)
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'destroy' ),
					'permission_callback' => $auth,
					'args'                => array_merge(
						$id,
						array(
							'force' => array(
								'type'    => 'boolean',
								'default' => false,
							),
						)
					),
				),
			)
		);

		register_rest_route(
			$ns,
			'/forms/(?P<id>\d+)/duplicate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'duplicate' ),
				'permission_callback' => $auth,
				'args'                => $id,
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
	 * `GET /forms`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function index( WP_REST_Request $request ) {
		$result = $this->forms->query(
			array(
				'status'   => $request['status'],
				'search'   => $request['search'],
				'page'     => $request['page'],
				'per_page' => $request['per_page'],
			)
		);

		$response = new WP_REST_Response( $result['items'] );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) $result['pages'] );
		return $response;
	}

	/**
	 * `POST /forms`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create( WP_REST_Request $request ) {
		$id = $this->forms->create( $request['title'], $request['schema'], $request['status'] );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return new WP_REST_Response( $this->forms->get( $id ), 201 );
	}

	/**
	 * `GET /forms/{id}`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function show( WP_REST_Request $request ) {
		$form = $this->forms->get( (int) $request['id'] );
		if ( ! $form ) {
			return new WP_Error( 'formline_form_not_found', __( 'Form not found.', 'formline' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response( $form );
	}

	/**
	 * `PUT/PATCH /forms/{id}`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update( WP_REST_Request $request ) {
		$changes = array();
		foreach ( array( 'title', 'schema', 'status' ) as $key ) {
			if ( null !== $request->get_param( $key ) ) {
				$changes[ $key ] = $request->get_param( $key );
			}
		}

		$id = $this->forms->update( (int) $request['id'], $changes );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return new WP_REST_Response( $this->forms->get( $id ) );
	}

	/**
	 * `DELETE /forms/{id}`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function destroy( WP_REST_Request $request ) {
		$result = $this->forms->delete( (int) $request['id'], (bool) $request['force'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => (int) $request['id'],
			)
		);
	}

	/**
	 * `POST /forms/{id}/duplicate`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function duplicate( WP_REST_Request $request ) {
		$id = $this->forms->duplicate( (int) $request['id'] );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return new WP_REST_Response( $this->forms->get( $id ), 201 );
	}
}
