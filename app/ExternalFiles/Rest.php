<?php
/**
 * This file contains a controller-object to handle REST API support.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Object to handle the REST API support.
 */
class Rest {
	/**
	 * Instance of actual object.
	 *
	 * @var Rest|null
	 */
	private static ?Rest $instance = null;

	/**
	 * Constructor, not used as this a Singleton object.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning of this object.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Return instance of this object as singleton.
	 *
	 * @return Rest
	 */
	public static function get_instance(): Rest {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'rest_api_init', array( $this, 'register_endpoints' ) );
	}

	/**
	 * Register REST API endpoints.
	 *
	 * @return void
	 */
	public function register_endpoints(): void {
		register_rest_route(
			'efml/v1',
			'/file/',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'add_file' ),
				'permission_callback' => function () {
					return current_user_can( EFML_CAP_NAME );
				},
			)
		);
		register_rest_route(
			'efml/v1',
			'/file/',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_file' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
		register_rest_route(
			'efml/v1',
			'/file/',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_file' ),
				'permission_callback' => function () {
					return current_user_can( EFML_CAP_NAME );
				},
			)
		);
	}

	/**
	 * Add an external file via REST API request.
	 *
	 * Hint: "url" must be submitted as body parameter.
	 *
	 * @param WP_REST_Request $request The request object.
	 *
	 * @return WP_REST_Response
	 */
	public function add_file( WP_REST_Request $request ): WP_REST_Response {
		// get the params from request.
		$params = $request->get_params();

		// bail if params does not contain "url" as string.
		if ( empty( $params['url'] ) || ! is_string( $params['url'] ) ) {
			return new WP_REST_Response( __( 'No file URL given!', 'external-files-in-media-library' ), 400 );
		}

		// get the import object.
		$import_obj = Import::get_instance();

		// add fields.
		$import_obj->set_fields( $this->get_fields_from_params( $params ) );

		// add the given URL and return success if it was successfully.
		if ( $import_obj->add_url( $params['url'] ) ) {
			// return success.
			return new WP_REST_Response(
				null,
				200
			);
		}

		// return error.
		return new WP_REST_Response( __( 'External URL could not be saved!', 'external-files-in-media-library' ), 400 );
	}

	/**
	 * Return the fields for the connection from the given parameters of a request.
	 *
	 * Supports "fields" (like the import dialog) and, as documented, "login" and "password" (like WP CLI).
	 *
	 * @since 6.1.1 Available since 6.1.1 (before only "fields" has been used).
	 *
	 * @param array<string,mixed> $params The parameters of the request.
	 *
	 * @return array<string,mixed>
	 */
	private function get_fields_from_params( array $params ): array {
		// use the given fields.
		if ( ! empty( $params['fields'] ) && is_array( $params['fields'] ) ) {
			return $params['fields'];
		}

		// bail if no login is given.
		if ( empty( $params['login'] ) || ! is_string( $params['login'] ) ) {
			return array();
		}

		// return the fields with login and password: unchanged, as they are only used as credentials (like the given
		// "fields") and could contain any character.
		return array(
			'login'    => array(
				'value' => $params['login'],
			),
			'password' => array(
				'value' => ! empty( $params['password'] ) && is_string( $params['password'] ) ? $params['password'] : '',
			),
		);
	}

	/**
	 * Return info if an external file is known via REST API.
	 *
	 * Hint: "url" must be submitted as GET-param.
	 *
	 * @param WP_REST_Request $request The request object.
	 *
	 * @return WP_REST_Response
	 */
	public function get_file( WP_REST_Request $request ): WP_REST_Response {
		// get the params from request.
		$params = $request->get_params();

		// bail if params does not contain "url" as string.
		if ( empty( $params['url'] ) || ! is_string( $params['url'] ) ) {
			return new WP_REST_Response( __( 'No file URL given!', 'external-files-in-media-library' ), 400 );
		}

		// get the external file object of the given URL.
		$external_file_obj = Files::get_instance()->get_file_by_url( $params['url'] );

		// bail if no external file could be found for the given URL.
		if ( ! $external_file_obj instanceof File ) {
			return new WP_REST_Response( __( 'Given file does not exist or is not an external file!', 'external-files-in-media-library' ), 404 );
		}

		// return success.
		return new WP_REST_Response(
			$external_file_obj->get_debug(),
			200
		);
	}

	/**
	 * Delete an external file via REST API.
	 *
	 * Hint: "url" must be submitted as GET-param.
	 *
	 * @param WP_REST_Request $request The request object.
	 *
	 * @return WP_REST_Response
	 */
	public function delete_file( WP_REST_Request $request ): WP_REST_Response {
		// get the params from request.
		$params = $request->get_params();

		// bail if params does not contain "url" as string.
		if ( empty( $params['url'] ) || ! is_string( $params['url'] ) ) {
			return new WP_REST_Response( __( 'No file URL given!', 'external-files-in-media-library' ), 400 );
		}

		// get the external file object of the given URL.
		$external_file_obj = Files::get_instance()->get_file_by_url( $params['url'] );

		// bail if no external file could be found for the given URL.
		if ( ! $external_file_obj instanceof File ) {
			return new WP_REST_Response( __( 'Given file does not exist or is not an external file!', 'external-files-in-media-library' ), 404 );
		}

		// bail if the actual user is not allowed to delete this file.
		if ( ! current_user_can( 'delete_post', $external_file_obj->get_id() ) ) {
			return new WP_REST_Response( __( 'You are not allowed to delete this file.', 'external-files-in-media-library' ), 403 );
		}

		// delete it.
		$external_file_obj->delete();

		// return success.
		return new WP_REST_Response(
			null,
			200
		);
	}
}
