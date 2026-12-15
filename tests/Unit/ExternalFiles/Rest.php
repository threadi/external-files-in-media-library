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

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		\ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->set_fields( array() );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Return the data of the external file for the given request parameters of a POST request.
	 *
	 * @param array<string,mixed> $params The parameters.
	 *
	 * @return \ExternalFilesInMediaLibrary\ExternalFiles\File
	 */
	private function add_file_with_params( array $params ): \ExternalFilesInMediaLibrary\ExternalFiles\File {
		$this->set_authorization();
		$request = new WP_REST_Request( 'POST', '/efml/v1/file' );
		$request->set_body_params( array_merge( array( 'url' => self::get_test_file( 'pdf', 'http' ) ), $params ) );
		$this->assertEquals( 200, $this->server->dispatch( $request )->get_status() );

		$external_file_obj = \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_file_by_url( self::get_test_file( 'pdf', 'http' ) );
		$this->assertInstanceOf( \ExternalFilesInMediaLibrary\ExternalFiles\File::class, $external_file_obj );
		return $external_file_obj;
	}

	/**
	 * Test that the documented parameters "login" and "password" are used for the connection.
	 *
	 * @return void
	 */
	public function test_add_url_with_login_and_password(): void {
		$fields = $this->add_file_with_params(
			array(
				'login'    => 'user',
				'password' => 'se<cr>et%20',
			)
		)->get_fields();

		$this->assertSame( 'user', $fields['login']['value'] );
		$this->assertSame( 'se<cr>et%20', $fields['password']['value'] );
	}

	/**
	 * Test that the parameter "fields" is still used for the connection, also with "login".
	 *
	 * @return void
	 */
	public function test_add_url_with_fields(): void {
		$fields = $this->add_file_with_params(
			array(
				'login'  => 'ignored',
				'fields' => array(
					'login'    => array( 'value' => 'user' ),
					'password' => array( 'value' => 'secret' ),
				),
			)
		)->get_fields();

		$this->assertSame( 'user', $fields['login']['value'] );
		$this->assertSame( 'secret', $fields['password']['value'] );
	}

	/**
	 * Test that the data of a file contains no credentials in its URL, also if the proxy is not used for it.
	 *
	 * @return void
	 */
	public function test_get_url_without_credentials(): void {
		// do not use the proxy for PDF files.
		update_option( 'eml_pdf_proxy', 0 );

		// add the file and save its URL with credentials (as a user could enter it).
		$external_file_obj = $this->add_file_with_params( array() );
		$url               = 'https://user:secret@example.com/example.pdf';
		update_post_meta( $external_file_obj->get_id(), EFML_POST_META_URL, $url );

		// get its data.
		$request = new WP_REST_Request( 'GET', '/efml/v1/file' );
		$request->set_query_params( array( 'url' => $url ) );
		$response = $this->server->dispatch( $request );
		$this->assertEquals( 200, $response->get_status() );

		// the URL contains no credentials.
		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertSame( 'https://example.com/example.pdf', $data['url'] );
		$this->assertStringNotContainsString( 'secret', (string) wp_json_encode( $data ) );
	}
}
