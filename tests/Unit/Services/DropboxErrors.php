<?php
/**
 * Tests for the handling of errors of DropBox.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Services;

use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Services\DropBox;
use ExternalFilesInMediaLibrary\Services\DropBox\Export;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use ReflectionMethod;
use Spatie\Dropbox\Client;
use Spatie\Dropbox\Exceptions\BadRequest;

/**
 * Object to simulate a DropBox client, which answers each request with an error.
 */
class DropboxErrorsTestClient extends Client {
	/**
	 * The kind of error to throw: "unauthorized", "bad_request" or "network".
	 *
	 * @var string
	 */
	public string $error = 'unauthorized';

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct( 'test-token' );
	}

	/**
	 * Throw the configured error like the DropBox client does.
	 *
	 * @param string $method The called method.
	 *
	 * @return void
	 * @throws ClientException|BadRequest|ConnectException The error.
	 */
	private function fail( string $method ): void {
		$request = new Request( 'POST', 'https://api.dropboxapi.com/2/' . $method );
		if ( 'bad_request' === $this->error ) {
			throw new BadRequest( new Response( 409, array(), '{"error_summary":"path/not_found/","error":{".tag":"path"}}' ) );
		}
		if ( 'network' === $this->error ) {
			throw new ConnectException( 'Could not resolve host', $request );
		}
		throw new ClientException( 'invalid_access_token', $request, new Response( 401 ) );
	}

	/**
	 * Return the content of a folder.
	 *
	 * @param string $path The path.
	 * @param bool   $recursive Whether to list recursive.
	 *
	 * @return array<string,mixed>
	 */
	public function listFolder( string $path = '', bool $recursive = false ): array {
		$this->fail( 'files/list_folder' );
		return array();
	}

	/**
	 * Return the account infos.
	 *
	 * @return array<string,mixed>
	 */
	public function getAccountInfo(): array {
		$this->fail( 'users/get_current_account' );
		return array();
	}
}

/**
 * Object to test the handling of errors of DropBox.
 */
class DropboxErrors extends externalFilesTests {
	/**
	 * The simulated client.
	 *
	 * @var DropboxErrorsTestClient|null
	 */
	private ?DropboxErrorsTestClient $client = null;

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->client = new DropboxErrorsTestClient();
		add_filter( 'efml_dropbox_client', array( $this, 'get_client' ) );

		// errors must be logged without the debug mode.
		update_option( 'efml_debug', 0 );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_filter( 'efml_dropbox_client', array( $this, 'get_client' ) );
		parent::tear_down();
	}

	/**
	 * Return the simulated client.
	 *
	 * @return DropboxErrorsTestClient|null
	 */
	public function get_client(): ?DropboxErrorsTestClient {
		return $this->client;
	}

	/**
	 * Return the messages of the error entries in the log, which contain the given text.
	 *
	 * @param string $text The text.
	 *
	 * @return array<int,string>
	 */
	private function get_error_messages( string $text ): array {
		$messages = array();
		foreach ( Log::get_instance()->get_entries() as $entry ) {
			if ( 'error' !== $entry['state'] || ! str_contains( (string) $entry['log'], $text ) ) {
				continue;
			}
			$messages[] = (string) $entry['log'];
		}
		return $messages;
	}

	/**
	 * Test if an error during the listing of a directory is logged without the debug mode.
	 *
	 * @return void
	 */
	public function test_listing_error_is_logged(): void {
		$listing = DropBox::get_instance()->get_directory_listing( 'DropBox' );

		$this->assertEmpty( $listing['files'] );
		$this->assertCount( 1, $this->get_error_messages( 'Error during request of DropBox entries' ) );
	}

	/**
	 * Test if an answer like "path not found" during the listing of a directory does not break the request.
	 *
	 * @return void
	 */
	public function test_listing_with_bad_request(): void {
		$this->client->error = 'bad_request';

		$listing = DropBox::get_instance()->get_directory_listing( 'DropBox/missing' );

		$this->assertEmpty( $listing['files'] );
		$this->assertCount( 1, $this->get_error_messages( 'Error during request of DropBox entries' ) );
	}

	/**
	 * Test if a network error during the listing of a directory does not break the request.
	 *
	 * @return void
	 */
	public function test_listing_with_network_error(): void {
		$this->client->error = 'network';

		$listing = DropBox::get_instance()->get_directory_listing( 'DropBox' );

		$this->assertEmpty( $listing['files'] );
		$this->assertCount( 1, $this->get_error_messages( 'Could not resolve host' ) );
	}

	/**
	 * Test if an invalid access token is logged without the debug mode.
	 *
	 * @return void
	 */
	public function test_invalid_access_token_is_logged(): void {
		$this->assertFalse( DropBox::get_instance()->do_login( 'DropBox' ) );
		$this->assertCount( 1, $this->get_error_messages( 'Error during check of DropBox access token' ) );
	}

	/**
	 * Test if a network error during the check of the access token does not break the request.
	 *
	 * @return void
	 */
	public function test_access_token_check_with_network_error(): void {
		$this->client->error = 'network';

		$this->assertFalse( DropBox::get_instance()->do_login( 'DropBox' ) );
		$this->assertCount( 1, $this->get_error_messages( 'Error during check of DropBox access token' ) );
	}

	/**
	 * Test if the requests for the export to DropBox have time limits.
	 *
	 * @return void
	 */
	public function test_export_requests_have_time_limits(): void {
		$method  = new ReflectionMethod( Export::class, 'get_curl_options' );
		$options = $method->invoke( Export::get_instance(), array( 'Content-Type: application/octet-stream' ), 'content' );

		$this->assertGreaterThan( 0, $options[ CURLOPT_CONNECTTIMEOUT ] );
		$this->assertGreaterThan( $options[ CURLOPT_CONNECTTIMEOUT ], $options[ CURLOPT_TIMEOUT ] );
		$this->assertGreaterThan( 0, $options[ CURLOPT_LOW_SPEED_LIMIT ] );
		$this->assertGreaterThan( 0, $options[ CURLOPT_LOW_SPEED_TIME ] );
		$this->assertSame( 'content', $options[ CURLOPT_POSTFIELDS ] );
		$this->assertTrue( $options[ CURLOPT_RETURNTRANSFER ] );
	}
}
