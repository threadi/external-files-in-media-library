<?php
/**
 * Tests for the complete connection test of DropBox.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Services;

use ExternalFilesInMediaLibrary\Plugin\Connection_Test;
use ExternalFilesInMediaLibrary\Services\DropBox;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Spatie\Dropbox\Client;

/**
 * Object to simulate the DropBox client for the connection test.
 */
class DropboxConnectionTestClient extends Client {
	/**
	 * The files with their path and content.
	 *
	 * @var array<string,string>
	 */
	public array $files = array();

	/**
	 * List of called methods with their path.
	 *
	 * @var array<int,string>
	 */
	public array $calls = array();

	/**
	 * The methods, which should fail.
	 *
	 * @var array<int,string>
	 */
	public array $failing = array();

	/**
	 * The HTTP status of the errors, 0 if DropBox should not be reachable.
	 *
	 * @var int
	 */
	public int $status = 409;

	/**
	 * The text of the errors.
	 *
	 * @var string
	 */
	public string $error = 'missing_scope';

	/**
	 * The files in the listed folder.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public array $entries = array();

	/**
	 * The used storage space of 2 GB.
	 *
	 * @var int
	 */
	public int $used = GB_IN_BYTES;

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct( 'test-token' );
	}

	/**
	 * Throw an error like DropBox, if the given method should fail.
	 *
	 * @param string $method The method.
	 *
	 * @return void
	 * @throws ClientException The error.
	 */
	private function maybe_fail( string $method ): void {
		if ( in_array( $method, $this->failing, true ) ) {
			if ( 0 === $this->status ) {
				throw new ConnectException( 'Could not resolve host', new Request( 'POST', 'https://api.dropboxapi.com/2/' . $method ) );
			}
			// DropBox accepts the connection, but does not answer.
			if ( -1 === $this->status ) {
				throw new NetworkTimeoutException( 'Operation timed out', new Request( 'POST', 'https://api.dropboxapi.com/2/' . $method ) );
			}
			throw new ClientException( $this->error, new Request( 'POST', 'https://api.dropboxapi.com/2/' . $method ), new Response( $this->status ) );
		}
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
		$this->calls[] = 'listFolder ' . $path;
		$this->maybe_fail( 'listFolder' );
		return array(
			'entries'  => $this->entries,
			'has_more' => false,
		);
	}

	/**
	 * Save a file.
	 *
	 * @param string $path The path.
	 * @param mixed  $contents The content.
	 * @param string $mode The mode.
	 * @param bool   $autorename Whether to rename the file.
	 *
	 * @return array<string,mixed>
	 */
	public function upload( string $path, mixed $contents, string $mode = 'add', bool $autorename = false ): array {
		$this->calls[] = 'upload ' . $path;
		$this->maybe_fail( 'upload' );
		$this->files[ $path ] = (string) $contents;
		return array( 'path_display' => $path );
	}

	/**
	 * Return a file.
	 *
	 * @param string $path The path.
	 *
	 * @return resource
	 */
	public function download( string $path ) {
		$this->calls[] = 'download ' . $path;
		$this->maybe_fail( 'download' );
		$stream = fopen( 'php://memory', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fwrite( $stream, $this->files[ $path ] ?? 'content' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		rewind( $stream );
		return $stream;
	}

	/**
	 * Return the used storage space.
	 *
	 * @param string                   $endpoint    The endpoint.
	 * @param array<string,mixed>|null $parameters  The parameters.
	 * @param bool                     $isRefreshed Whether the token has been refreshed.
	 *
	 * @return array<string,mixed>
	 */
	public function rpcEndpointRequest( string $endpoint, ?array $parameters = null, bool $isRefreshed = false ): array {
		$this->calls[] = $endpoint;
		$this->maybe_fail( $endpoint );
		return array(
			'used'       => $this->used,
			'allocation' => array(
				'.tag'      => 'individual',
				'allocated' => 2 * GB_IN_BYTES,
			),
		);
	}

	/**
	 * Create a shared link.
	 *
	 * @param string              $path The path.
	 * @param array<string,mixed> $settings The settings.
	 *
	 * @return array<string,mixed>
	 */
	public function createSharedLinkWithSettings( string $path, array $settings = array() ): array {
		$this->calls[] = 'createSharedLinkWithSettings ' . $path;
		$this->maybe_fail( 'createSharedLinkWithSettings' );
		return array( 'url' => 'https://www.dropbox.com/scl/fi/test' . $path );
	}

	/**
	 * Delete a file.
	 *
	 * @param string $path The path.
	 *
	 * @return array<string,mixed>
	 */
	public function delete( string $path ): array {
		$this->calls[] = 'delete ' . $path;
		$this->maybe_fail( 'delete' );
		unset( $this->files[ $path ] );
		return array();
	}
}

/**
 * Object to test the connection test of DropBox.
 */
class DropboxConnectionTest extends externalFilesTests {
	/**
	 * The simulated client.
	 *
	 * @var DropboxConnectionTestClient|null
	 */
	private ?DropboxConnectionTestClient $client = null;

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->client = new DropboxConnectionTestClient();
		add_filter( 'efml_dropbox_client', array( $this, 'get_client' ) );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_filter( 'efml_dropbox_client', array( $this, 'get_client' ) );
		DropBox::get_instance()->set_connection_test_directory( '' );
		parent::tear_down();
	}

	/**
	 * Return the simulated client.
	 *
	 * @return DropboxConnectionTestClient|null
	 */
	public function get_client(): ?DropboxConnectionTestClient {
		return $this->client;
	}

	/**
	 * Run the connection test and return its steps with their names as key.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function run_test(): array {
		return array_column( DropBox::get_instance()->run_connection_test(), null, 'name' );
	}

	/**
	 * Test the connection test with different reasons, why the folder could not be read.
	 *
	 * @return void
	 */
	public function test_connection_test_names_the_reason(): void {
		$this->client->failing = array( 'listFolder' );

		// the folder is missing.
		$steps = $this->run_test();
		$this->assertTrue( $steps['login']['success'] );
		$this->assertFalse( $steps['list']['success'] );
		$this->assertSame( 'missing_scope', $steps['list']['details'] );
		$this->assertStringContainsString( 'files.metadata.read', $steps['list']['hint'] );

		// the app has not the permission: its token is valid.
		$this->client->status = 401;
		$steps                = $this->run_test();
		$this->assertTrue( $steps['login']['success'] );
		$this->assertFalse( $steps['list']['success'] );

		// the token is not valid anymore.
		$this->client->error = 'expired_access_token';
		$steps               = $this->run_test();
		$this->assertTrue( $steps['connect']['success'] );
		$this->assertFalse( $steps['login']['success'] );
		$this->assertTrue( $steps['list']['skipped'] );

		// DropBox is not reachable.
		$this->client->status = 0;
		$steps                = $this->run_test();
		$this->assertFalse( $steps['connect']['success'] );

		// DropBox does not answer.
		$this->client->status = -1;
		$steps                = $this->run_test();
		$this->assertFalse( $steps['connect']['success'] );
		$this->assertStringContainsString( 'could not be reached', $steps['connect']['message'] );
	}

	/**
	 * Test the connection test without the permission to upload: the smallest existing file is downloaded.
	 *
	 * @return void
	 */
	public function test_connection_test_reads_existing_file(): void {
		$this->client->failing = array( 'upload' );
		$this->client->entries = array(
			array(
				'.tag' => 'folder',
				'name' => 'Folder',
			),
			array(
				'.tag' => 'file',
				'name' => 'large.jpg',
				'size' => 5000,
			),
			array(
				'.tag' => 'file',
				'name' => 'empty.txt',
				'size' => 0,
			),
			array(
				'.tag' => 'file',
				'name' => 'small.jpg',
				'size' => 50,
			),
		);

		$steps = $this->run_test();

		$this->assertTrue( $steps['download']['success'] );
		$this->assertStringContainsString( 'small.jpg', $steps['download']['message'] );
		$this->assertSame( 'warning', Connection_Test::get_instance()->get_report( array_values( $steps ) )['state'] );
	}

	/**
	 * Test the check of the storage space.
	 *
	 * @return void
	 */
	public function test_connection_test_checks_space(): void {
		$steps = $this->run_test();
		$this->assertStringContainsString( '1 GB', $steps['space']['message'] );
		$this->assertArrayNotHasKey( 'warning', $steps['space'] );

		// there is not much space left.
		$this->client->used = 2 * GB_IN_BYTES - 5 * MB_IN_BYTES;
		$steps              = $this->run_test();
		$this->assertTrue( $steps['space']['warning'] );
		$this->assertSame( 'warning', Connection_Test::get_instance()->get_report( array_values( $steps ) )['state'] );

		// the app is not allowed to read it: this is no problem.
		$this->client->failing = array( 'users/get_space_usage' );
		$steps                 = $this->run_test();
		$this->assertArrayNotHasKey( 'space', $steps );
		$this->assertSame( 'success', Connection_Test::get_instance()->get_report( array_values( $steps ) )['state'] );
	}

	/**
	 * Test the connection test in a folder: all steps are run in this folder.
	 *
	 * @return void
	 */
	public function test_connection_test(): void {
		$this->assertTrue( DropBox::get_instance()->supports_connection_test() );
		DropBox::get_instance()->set_connection_test_directory( 'DropBox/Photos/' );

		$steps = $this->run_test();

		foreach ( $steps as $step ) {
			$this->assertTrue( $step['success'], $step['title'] . ': ' . $step['message'] );
		}
		$this->assertSame( array( 'connect', 'login', 'list', 'upload', 'download', 'public', 'delete', 'space' ), array_keys( $steps ) );

		// the folder is only requested once.
		$this->assertCount( 6, $this->client->calls );
		$this->assertEquals( 'listFolder /Photos/', $this->client->calls[0] );
		$this->assertStringStartsWith( 'upload /Photos/efml-connection-test-', $this->client->calls[1] );
		$this->assertStringStartsWith( 'download /Photos/efml-connection-test-', $this->client->calls[2] );
		$this->assertStringStartsWith( 'createSharedLinkWithSettings /Photos/efml-connection-test-', $this->client->calls[3] );
		$this->assertStringStartsWith( 'delete /Photos/efml-connection-test-', $this->client->calls[4] );
		$this->assertEmpty( $this->client->files );
	}

	/**
	 * Test the connection test in the main folder.
	 *
	 * @return void
	 */
	public function test_connection_test_in_main_folder(): void {
		DropBox::get_instance()->set_connection_test_directory( 'DropBox' );

		DropBox::get_instance()->run_connection_test();

		$this->assertEquals( 'listFolder ', $this->client->calls[0] );
		$this->assertStringStartsWith( 'upload /efml-connection-test-', $this->client->calls[1] );
	}

	/**
	 * Test the connection test, if no public link could be created: the file is still deleted.
	 *
	 * @return void
	 */
	public function test_connection_test_without_public_link(): void {
		$this->client->failing = array( 'createSharedLinkWithSettings' );

		$steps = $this->run_test();

		$this->assertTrue( $steps['upload']['success'] );
		$this->assertFalse( $steps['public']['success'] );
		$this->assertStringContainsString( 'Prevent direct access at the source', $steps['public']['message'] );
		$this->assertTrue( $steps['delete']['success'] );
	}

	/**
	 * Test the connection test with errors during the upload and the deletion.
	 *
	 * @return void
	 */
	public function test_connection_test_with_errors(): void {
		$this->client->failing = array( 'upload' );
		$steps                 = $this->run_test();
		$this->assertFalse( $steps['upload']['success'] );
		$this->assertTrue( $steps['public']['skipped'] );
		$this->assertTrue( $steps['delete']['skipped'] );

		$this->client->failing = array( 'delete' );
		$steps                 = $this->run_test();
		$this->assertFalse( $steps['delete']['success'] );
		$this->assertStringContainsString( 'manually', $steps['delete']['message'] );
	}

	/**
	 * Test the connection test without connection to DropBox.
	 *
	 * @return void
	 */
	public function test_connection_test_without_client(): void {
		$this->client = null;
		$steps        = $this->run_test();
		$this->assertFalse( $steps['login']['success'] );
		$this->assertStringContainsString( 'not connected', $steps['login']['message'] );
	}
}
