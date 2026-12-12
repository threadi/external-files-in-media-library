<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\ExternalFiles\Rest.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use WP_REST_Request;
use WP_REST_Server;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\ExternalFiles\Rest.
 */
class Rest extends externalFilesTests {

	/**
	 * The REST server object.
	 *
	 * @var ?WP_REST_Server
	 */
	private ?WP_REST_Server $server = null;

	/**
	 * Set up the preparations for the tests.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		// Initiating the REST API.
		global $wp_rest_server;
		$this->server = $wp_rest_server = new \WP_REST_Server;
		do_action( 'rest_api_init' );
	}

	/**
	 * Set the authorization.
	 *
	 * @return void
	 */
	private function set_authorization(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Test response for a not authorized request to our endpoint to add a URL.
	 *
	 * @return void
	 */
	public function test_add_url_unauthorized(): void {
		$request = new WP_REST_Request( 'POST', '/efml/v1/file' );
		$request->set_body_params(
			array(
				'url'   => self::get_test_file( 'pdf', 'http' ),
			)
		);
		$response = $this->server->dispatch( $request );
		$this->assertEquals( 401, $response->get_status() );
	}

	/**
	 * Test response for an authorized request to our endpoint to add a URL but without a URL.
	 *
	 * @return void
	 */
	public function test_add_url_authorized_with_missing_url(): void {
		$this->set_authorization();
		$request = new WP_REST_Request( 'POST', '/efml/v1/file' );
		$request->set_body_params(
			array(
				'url'   => '',
			)
		);
		$response = $this->server->dispatch( $request );
		$this->assertEquals( 400, $response->get_status() );
		$this->assertEquals( 'No file URL given!', $response->get_data() );
	}

	/**
	 * Test response for an authorized request to our endpoint to add a URL with a list instead of a URL.
	 *
	 * @return void
	 */
	public function test_add_url_authorized_with_url_as_list(): void {
		$this->set_authorization();
		$request = new WP_REST_Request( 'POST', '/efml/v1/file' );
		$request->set_body_params(
			array(
				'url'    => array( self::get_test_file( 'pdf', 'http' ) ),
				'fields' => 'no list',
			)
		);
		$response = $this->server->dispatch( $request );
		$this->assertEquals( 400, $response->get_status() );
		$this->assertEquals( 'No file URL given!', $response->get_data() );
	}

	/**
	 * Test response for an authorized request to our endpoint to add a URL.
	 *
	 * @return void
	 */
	public function test_add_url_authorized_with_url(): void {
		$this->set_authorization();
		$request = new WP_REST_Request( 'POST', '/efml/v1/file' );
		$request->set_body_params(
			array(
				'url'   => self::get_test_file( 'pdf', 'http' ),
			)
		);
		$response = $this->server->dispatch( $request );
		$this->assertEquals( 200, $response->get_status() );
	}

	/**
	 * Test response for a not authorized request to get info about a file.
	 *
	 * @return void
	 */
	public function test_get_url_unauthorized(): void {
		$request = new WP_REST_Request( 'GET', '/efml/v1/file' );
		$request->set_query_params(
			array(
				'url'   => '',
			)
		);
		$response = $this->server->dispatch( $request );
		$this->assertEquals( 401, $response->get_status() );
	}

	/**
	 * Test response for a not authorized request to get info about a file.
	 *
	 * @return void
	 */
	public function test_get_url_authorized_but_without_url(): void {
		$this->set_authorization();
		$request = new WP_REST_Request( 'GET', '/efml/v1/file' );
		$request->set_query_params(
			array(
				'url'   => '',
			)
		);
		$response = $this->server->dispatch( $request );
		$this->assertEquals( 400, $response->get_status() );
	}

	/**
	 * Test response for a not authorized request to get info about a file.
	 *
	 * @return void
	 */
	public function test_get_url_authorized_with_url(): void {
		// set the authorization.
		$this->set_authorization();

		// first upload the file.
		$request = new WP_REST_Request( 'POST', '/efml/v1/file' );
		$request->set_body_params(
			array(
				'url'   => self::get_test_file( 'pdf', 'http' ),
			)
		);
		$this->server->dispatch( $request );

		// then get the file.
		$request = new WP_REST_Request( 'GET', '/efml/v1/file' );
		$request->set_query_params(
			array(
				'url'   => self::get_test_file( 'pdf', 'http' ),
			)
		);
		$response = $this->server->dispatch( $request );
		$this->assertEquals( 200, $response->get_status() );
		$this->assertIsArray( $response->get_data() );
	}

	/**
	 * Test response for a not authorized request to get info about a file.
	 *
	 * @return void
	 */
	public function test_delete_url_authorized_with_url(): void {
		// set the authorization.
		$this->set_authorization();

		// first upload the file.
		$request = new WP_REST_Request( 'POST', '/efml/v1/file' );
		$request->set_body_params(
			array(
				'url'   => self::get_test_file( 'pdf', 'http' ),
			)
		);
		$this->server->dispatch( $request );

		// then delete the file.
		$request = new WP_REST_Request( 'DELETE', '/efml/v1/file' );
		$request->set_query_params(
			array(
				'url'   => self::get_test_file( 'pdf', 'http' ),
			)
		);
		$response = $this->server->dispatch( $request );
		$this->assertEquals( 200, $response->get_status() );
	}
}
