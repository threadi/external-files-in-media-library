<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\Services\Rest.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Services;

use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Request;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use WP_Error;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\Services\Rest.
 */
class Rest extends externalFilesTests {
	/**
	 * The URL of the external REST API used in the tests.
	 *
	 * @var string
	 */
	private string $api_url = 'https://api.example.com/wp-json/wp/v2/media?per_page=10&page=1';

	/**
	 * The response the HTTP mock should return.
	 *
	 * @var array
	 */
	private array $response = array();

	/**
	 * List of requested URLs.
	 *
	 * @var array<int,string>
	 */
	private array $requested_urls = array();

	/**
	 * Reset the environment after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_http_mock( array( $this, 'mock_http' ) );
		$this->requested_urls = array();
		parent::tear_down();
	}

	/**
	 * Return the configured response for every request.
	 *
	 * @param false|array|WP_Error $false The return value.
	 * @param array                $parsed_args The used parameters.
	 * @param string               $url The requested URL.
	 *
	 * @return array|WP_Error
	 */
	public function mock_http( false|array|WP_Error $false, array $parsed_args, string $url ): array|WP_Error {
		$this->requested_urls[] = $url;
		if ( empty( $this->response ) ) {
			return new WP_Error( 'test', 'No response configured.' );
		}
		return $this->response;
	}

	/**
	 * Return whether the filters for the requests of the REST API service are still active.
	 *
	 * @return bool
	 */
	private function has_request_filters(): bool {
		$obj = \ExternalFilesInMediaLibrary\Services\Rest::get_instance();
		return false !== has_filter( 'efml_http_header_args', array( $obj, 'disable_check_for_unsafe_urls' ) ) || false !== has_filter( 'http_headers_useragent', array( $obj, 'add_user_agent' ) );
	}

	/**
	 * Return the test cases for the check of own URLs.
	 *
	 * @return array<string,array<int,string|bool>>
	 */
	public function provide_own_urls(): array {
		return array(
			'same URL'                   => array( 'http://example.org', true ),
			'path on own website'        => array( 'http://example.org/wp-json/wp/v2/media', true ),
			'other protocol'             => array( 'https://example.org/', true ),
			'upper case'                 => array( 'HTTPS://EXAMPLE.ORG/wp-json', true ),
			'without protocol'           => array( 'example.org', true ),
			'without protocol with path' => array( 'example.org/wp-json', true ),
			'other domain'               => array( 'https://example.com', false ),
			'domain with same start'     => array( 'https://example.org.example.com', false ),
			'subdomain'                  => array( 'https://www.example.org', false ),
		);
	}

	/**
	 * Test the check for URLs of the own website.
	 *
	 * @dataProvider provide_own_urls
	 *
	 * @param string $url The URL.
	 * @param bool   $expected The expected result.
	 *
	 * @return void
	 */
	public function test_is_own_url( string $url, bool $expected ): void {
		$this->assertEquals( 'http://example.org', get_option( 'home' ) );
		$this->assertSame( $expected, \ExternalFilesInMediaLibrary\Services\Rest::get_instance()->is_own_url( $url ) );
	}

	/**
	 * Test if the own website could not be requested, also if the URL is given without protocol.
	 *
	 * @return void
	 */
	public function test_own_website_is_not_requested(): void {
		$this->replace_http_mock( array( $this, 'mock_http' ) );
		$this->assertSame( array(), \ExternalFilesInMediaLibrary\Services\Rest::get_instance()->get_directory_listing( 'example.org' ) );
		$this->assertSame( array(), \ExternalFilesInMediaLibrary\Services\Rest::get_instance()->get_directory_listing( 'HTTPS://example.org/wp-json/' ) );
		$this->assertEmpty( $this->requested_urls );
	}

	/**
	 * Return the test cases for responses, which ends the listing early.
	 *
	 * @return array<string,array<int,int|array|string>>
	 */
	public function provide_early_exits(): array {
		return array(
			'unexpected status'        => array( 500, array( 'content-type' => 'application/json' ), '[]' ),
			'no more files'            => array( 400, array( 'content-type' => 'application/json' ), '[]' ),
			'missing content type'     => array( 200, array(), '[]' ),
			'not JSON content type'    => array( 200, array( 'content-type' => 'text/html' ), '<html></html>' ),
			'JSON which is no list'    => array( 200, array( 'content-type' => 'application/json' ), '1' ),
		);
	}

	/**
	 * Test if the filters for the requests (which disable the check for unsafe URLs) are removed on each exit.
	 *
	 * @dataProvider provide_early_exits
	 *
	 * @param int    $status_code The HTTP status code.
	 * @param array  $headers The headers.
	 * @param string $body The body.
	 *
	 * @return void
	 */
	public function test_request_filters_are_removed( int $status_code, array $headers, string $body ): void {
		$this->response = self::get_http_response( $this->api_url, $status_code, $headers, $body );
		$this->replace_http_mock( array( $this, 'mock_http' ) );

		$listing = \ExternalFilesInMediaLibrary\Services\Rest::get_instance()->get_directory_listing( $this->api_url );
		$this->assertIsArray( $listing );
		$this->assertNotEmpty( $this->requested_urls );
		$this->assertFalse( $this->has_request_filters() );
	}

	/**
	 * Test if the credentials of the external source are only used for files on the same host.
	 *
	 * @return void
	 */
	public function test_credentials_are_only_used_for_same_host(): void {
		$http_obj = new \ExternalFilesInMediaLibrary\ExternalFiles\Protocols\Http( 'https://api.example.com/wp-json/wp/v2/media' );
		$http_obj->set_fields(
			array(
				'login'    => array( 'value' => 'my-login' ),
				'password' => array( 'value' => 'my-password' ),
			)
		);
		$this->assertArrayHasKey( 'Authorization', $http_obj->get_header_args()['headers'] );

		$obj = \ExternalFilesInMediaLibrary\Services\Rest::get_instance();

		// a file on the same host uses the object with the credentials.
		$this->assertSame( $http_obj, $obj->get_http_object_for_file( 'https://API.example.com/wp-content/uploads/a.pdf', 'https://api.example.com/', $http_obj ) );

		// a file on another host must not get the credentials.
		$other_obj = $obj->get_http_object_for_file( 'https://cdn.example.net/a.pdf', 'https://api.example.com/', $http_obj );
		$this->assertNotSame( $http_obj, $other_obj );
		$this->assertArrayNotHasKey( 'headers', $other_obj->get_header_args() );
	}

	/**
	 * Return the test cases for the answers of the REST API, if the data of a file are requested for its import.
	 *
	 * @return array<string,array<int,mixed>>
	 */
	public function provide_file_responses(): array {
		return array(
			'not reachable'      => array( 'error', array( 'kept' => true ), false ),
			'server error'       => array( array( 500, array( 'content-type' => 'application/json' ), '[]' ), array(), false ),
			'no JSON'            => array( array( 200, array( 'content-type' => 'text/html' ), '<html></html>' ), array(), true ),
			'invalid JSON'       => array( array( 200, array( 'content-type' => 'application/json' ), '[{' ), array(), false ),
			'JSON without list'  => array( array( 200, array( 'content-type' => 'application/json' ), '1' ), array( 'kept' => true ), false ),
			'list of files'      => array( array( 200, array( 'content-type' => 'application/json' ), '[{"id":1}]' ), array( 'kept' => true, 'filtered' => 1 ), false ),
		);
	}

	/**
	 * Test the request of the data of a file for its import via the REST API service with the answers of a server.
	 *
	 * @dataProvider provide_file_responses
	 *
	 * @param string|array<int,mixed> $answer   The answer for the request of the file ("error" for a failed request).
	 * @param array<string,mixed>     $expected The expected result.
	 * @param bool                    $error    Whether an error is expected.
	 *
	 * @return void
	 */
	public function test_get_file_with_answers( string|array $answer, array $expected, bool $error ): void {
		$service = \ExternalFilesInMediaLibrary\Services\Rest::get_instance();

		// start without the errors of former requests.
		$property = new \ReflectionProperty( \easyDirectoryListingForWordPress\Directory_Listing_Base::class, 'errors' );
		$property->setValue( $service, array() );

		// the request of the import dialog uses this service.
		\ExternalFilesInMediaLibrary\Plugin\Request::set_test_values( INPUT_POST, array( 'service' => 'rest' ) );

		// the API is found, the request of the file gets the given answer.
		$callback = static function ( $response, array $parsed_args, string $url ) use ( $answer ) {
			if ( 'HEAD' === $parsed_args['method'] ) {
				return self::get_http_response( $url, 200, array( 'content-type' => 'application/json' ), '' );
			}
			if ( 'error' === $answer ) {
				return new WP_Error( 'efml_test', 'Not reachable' );
			}
			return self::get_http_response( $url, $answer[0], $answer[1], $answer[2] );
		};
		add_filter( 'pre_http_request', $callback, 1, 3 );
		$filter = static function ( array $results ): array {
			$results['filtered'] = ( $results['filtered'] ?? 0 ) + 1;
			return $results;
		};
		add_filter( 'efml_service_rest_file_data', $filter );

		$result = $service->get_file( array( 'kept' => true ), 'https://api.example.com/wp-content/uploads/efml-rest.pdf' );

		remove_filter( 'pre_http_request', $callback, 1 );
		remove_filter( 'efml_service_rest_file_data', $filter );
		$this->assertSame( $expected, $result );
		$this->assertSame( $error, ! empty( $service->get_errors() ) );
	}

	/**
	 * Test the settings of the service.
	 *
	 * @return void
	 */
	public function test_settings(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		\ExternalFilesInMediaLibrary\Services\Rest::get_instance()->init_rest();

		$settings_obj = Settings::get_instance()->get_settings_obj();
		foreach ( array( 'eml_rest_limit' => 5, 'eml_rest_max_requests' => 100, 'eml_rest_search' => '', 'eml_rest_import_limit' => 10 ) as $name => $default ) {
			$setting = $settings_obj->get_setting( $name );
			$this->assertInstanceOf( \easySettingsForWordPress\Setting::class, $setting, $name );
			$this->assertSame( $default, $setting->get_default(), $name );
		}
	}

	/**
	 * Test the actions of the directory listing.
	 *
	 * @return void
	 */
	public function test_actions(): void {
		$service = \ExternalFilesInMediaLibrary\Services\Rest::get_instance();

		// the import of a file is only shown for allowed file types.
		$actions = $service->get_actions();
		$this->assertCount( 1, $actions );
		$this->assertStringContainsString( '"service": "rest"', $actions[0]['action'] );
		$this->assertStringContainsString( implode( ',', Helper::get_allowed_mime_types() ), $actions[0]['show'] );

		// the global actions link the settings and import or save the active directory.
		$method         = new \ReflectionMethod( $service, 'get_global_actions' );
		$global_actions = (string) wp_json_encode( $method->invoke( $service ) );
		$this->assertStringContainsString( 'efml_save_as_directory', $global_actions );
		$this->assertStringContainsString( 'Import active directory', $global_actions );
	}

	/**
	 * Test the translations of the directory listing: only the listing of this service gets them.
	 *
	 * @return void
	 */
	public function test_translations(): void {
		$service = \ExternalFilesInMediaLibrary\Services\Rest::get_instance();

		// without method.
		$this->assertSame( array( 'test' => 1 ), $service->get_translations( array( 'test' => 1 ) ) );

		// another method.
		Request::set_test_values( INPUT_GET, array( 'method' => 'ftp' ) );
		$this->assertSame( array( 'test' => 1 ), $service->get_translations( array( 'test' => 1 ) ) );

		// this service.
		Request::set_test_values( INPUT_GET, array( 'method' => 'rest' ) );
		$translations = $service->get_translations( array( 'test' => 1 ) );
		$this->assertSame( 1, $translations['test'] );
		$this->assertArrayHasKey( 'form_file', $translations );
		$this->assertArrayHasKey( 'loading_directories', $translations );
	}

	/**
	 * Test that JSON is allowed only as answer of REST APIs.
	 *
	 * @return void
	 */
	public function test_allow_json_response(): void {
		$service = \ExternalFilesInMediaLibrary\Services\Rest::get_instance();

		// other URLs keep the result.
		$this->assertFalse( $service->allow_json_response( false, 'application/json', 'https://example.com/file.json' ) );
		$this->assertTrue( $service->allow_json_response( true, 'application/json', 'https://example.com/file.json' ) );

		// URLs of REST APIs allow only JSON.
		$this->assertTrue( $service->allow_json_response( false, 'application/json', 'https://example.com/wp-json/wp/v2/media' ) );
		$this->assertTrue( $service->allow_json_response( false, 'application/json', 'https://example.com/?rest_route=/wp/v2/media' ) );
		$this->assertFalse( $service->allow_json_response( true, 'text/html', 'https://example.com/wp-json/wp/v2/media' ) );
	}

	/**
	 * Test the hiding of files with not allowed types in the listing, if this is enabled.
	 *
	 * @return void
	 */
	public function test_prevent_not_allowed_files(): void {
		$service = \ExternalFilesInMediaLibrary\Services\Rest::get_instance();
		$allowed = Helper::get_allowed_mime_types()[0];

		// disabled.
		update_option( 'eml_directory_listing_hide_not_supported_file_types', 0 );
		$this->assertFalse( $service->prevent_not_allowed_files( false, 'application/x-unknown' ) );

		// enabled.
		update_option( 'eml_directory_listing_hide_not_supported_file_types', 1 );
		$this->assertTrue( $service->prevent_not_allowed_files( false, 'application/x-unknown' ) );
		$this->assertFalse( $service->prevent_not_allowed_files( true, $allowed ) );
	}

	/**
	 * Test that the files of all pages of the REST API are shown as one directory.
	 *
	 * @return void
	 */
	public function test_prepare_tree_building(): void {
		$service = \ExternalFilesInMediaLibrary\Services\Rest::get_instance();
		$url     = 'https://example.com/wp-json/wp/v2/media';
		$listing = array(
			$url                => array( 'files' => array( array( 'title' => 'main' ) ) ),
			$url . '?page=1'    => array( 'files' => array( array( 'title' => 'first' ) ) ),
			$url . '?page=2'    => array( 'files' => array() ),
			$url . '?page=3'    => array( 'files' => array( array( 'title' => 'third' ) ) ),
		);

		// another service keeps the listing.
		$this->assertSame( $listing, $service->prepare_tree_building( $listing, $url, 'ftp' ) );

		// this service.
		$tree = $service->prepare_tree_building( $listing, $url, 'rest' );
		$this->assertSame( array( $url ), array_keys( $tree ) );
		$this->assertSame( array( array( 'title' => 'first' ), array( 'title' => 'third' ) ), $tree[ $url ]['files'] );
		$this->assertSame( array(), $tree[ $url ]['dirs'] );
	}

	/**
	 * Return the listing of the given URL of a REST API, whose requests get the given answers.
	 *
	 * @param string                  $url  The URL.
	 * @param string|array<int,mixed> $head The answer for the request of the pages ("error" for a failed request).
	 * @param string|array<int,mixed> $get  The answer for the request of the files ("error" for a failed request).
	 *
	 * @return array<string,mixed>
	 */
	private function get_listing_with_answers( string $url, string|array $head, string|array $get ): array {
		$service = \ExternalFilesInMediaLibrary\Services\Rest::get_instance();

		// start without the errors of former requests.
		$property = new \ReflectionProperty( \easyDirectoryListingForWordPress\Directory_Listing_Base::class, 'errors' );
		$property->setValue( $service, array() );

		$callback = function ( $response, array $parsed_args, string $request_url ) use ( $head, $get ) {
			$this->requested_urls[] = $parsed_args['method'] . ' ' . $request_url;
			$answer                 = 'HEAD' === $parsed_args['method'] ? $head : $get;
			if ( 'error' === $answer ) {
				return new WP_Error( 'efml_test', 'Not reachable' );
			}
			return self::get_http_response( $request_url, $answer[0], $answer[1], $answer[2] );
		};
		add_filter( 'pre_http_request', $callback, 1, 3 );
		$listing = $service->get_directory_listing( $url );
		remove_filter( 'pre_http_request', $callback, 1 );

		return $listing;
	}

	/**
	 * Test the listing of the files of a REST API with several pages.
	 *
	 * @return void
	 */
	public function test_listing_of_files(): void {
		update_option( 'eml_rest_max_requests', 2 );
		update_option( 'eml_rest_search', 'example' );
		$files = array(
			array(
				'source_url'    => 'https://api.example.com/wp-content/uploads/efml-rest.pdf',
				'mime_type'     => 'application/pdf',
				'type'          => 'attachment',
				'date'          => '2026-01-02T03:04:05',
				'media_details' => array( 'filesize' => 1234 ),
			),
			array( 'id' => 2 ),
		);

		$listing = $this->get_listing_with_answers(
			'https://api.example.com/?orderby=date&page=7',
			array( 200, array( 'content-type' => 'application/json', 'x-wp-totalpages' => '5' ), '' ),
			array( 200, array( 'content-type' => 'application/json; charset=UTF-8' ), (string) wp_json_encode( $files ) )
		);

		// the pages are limited by the setting and use the query of the URL and the search, not its page.
		$this->assertCount( 2, $listing['dirs'] );
		$first_page = (string) array_key_first( $listing['dirs'] );
		$this->assertStringContainsString( 'orderby=date', $first_page );
		$this->assertStringContainsString( 'search=example', $first_page );
		$this->assertStringContainsString( 'page=1', $first_page );
		$this->assertStringNotContainsString( 'page=7', $first_page );

		// only the entry with URL is listed.
		$this->assertCount( 1, $listing['files'] );
		$this->assertSame( 'efml-rest.pdf', $listing['files'][0]['title'] );
		$this->assertSame( 1234, $listing['files'][0]['filesize'] );
		$this->assertSame( 'application/pdf', $listing['files'][0]['mime-type'] );
		$this->assertEmpty( \ExternalFilesInMediaLibrary\Services\Rest::get_instance()->get_errors() );
	}

	/**
	 * Return the answers, which end the listing with an error.
	 *
	 * @return array<string,array<int,mixed>>
	 */
	public function provide_listing_errors(): array {
		$head = array( 200, array( 'content-type' => 'application/json', 'x-wp-totalpages' => '1' ), '' );
		return array(
			'pages not reachable' => array( 'error', array( 200, array( 'content-type' => 'application/json' ), '[]' ) ),
			'files not reachable' => array( $head, 'error' ),
			'server error'        => array( $head, array( 500, array( 'content-type' => 'application/json' ), '[]' ) ),
			'no JSON'             => array( $head, array( 200, array( 'content-type' => 'text/html' ), '<html></html>' ) ),
			'invalid JSON'        => array( $head, array( 200, array( 'content-type' => 'application/json' ), '[{' ) ),
		);
	}

	/**
	 * Test that answers, which could not be used, end the listing with an error.
	 *
	 * @dataProvider provide_listing_errors
	 *
	 * @param string|array<int,mixed> $head The answer for the request of the pages.
	 * @param string|array<int,mixed> $get  The answer for the request of the files.
	 *
	 * @return void
	 */
	public function test_listing_errors( string|array $head, string|array $get ): void {
		$listing = $this->get_listing_with_answers( 'https://api.example.com/', $head, $get );

		$this->assertSame( array(), $listing );
		$this->assertNotEmpty( \ExternalFilesInMediaLibrary\Services\Rest::get_instance()->get_errors() );
		$this->assertFalse( $this->has_request_filters() );
	}
}
