<?php
/**
 * Tests for errors of DropBox and of the network during imports and synchronizations from DropBox.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Services;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Import;
use ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs;
use ExternalFilesInMediaLibrary\ExternalFiles\Results;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Services\DropBox\Protocol;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\SynchronizationTrait;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Spatie\Dropbox\Client;

/**
 * Object to simulate a DropBox with one file, which could be unreachable.
 */
class DropboxNetworkErrorsClient extends Client {
	/**
	 * Whether DropBox is unreachable.
	 *
	 * @var bool
	 */
	public bool $unreachable = false;

	/**
	 * The path of the file.
	 *
	 * @var string
	 */
	private string $path = '/Photos/Red.jpg';

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct( 'test-token' );
	}

	/**
	 * Throw a network error, if DropBox is unreachable.
	 *
	 * @return void
	 * @throws ConnectException The error.
	 */
	private function maybe_fail(): void {
		if ( $this->unreachable ) {
			throw new ConnectException( 'cURL error 6: Could not resolve host', new Request( 'POST', 'https://api.dropboxapi.com/2/files' ) );
		}
	}

	/**
	 * Return the entry of the file like DropBox.
	 *
	 * @return array<string,mixed>
	 */
	private function get_file_entry(): array {
		return array(
			'.tag'            => 'file',
			'name'            => basename( $this->path ),
			'path_display'    => $this->path,
			'path_lower'      => strtolower( $this->path ),
			'client_modified' => '2026-10-01T10:00:00Z',
			'size'            => strlen( $this->get_content() ),
		);
	}

	/**
	 * Return the content of the file: a real image, as WordPress checks it.
	 *
	 * @return string
	 */
	private function get_content(): string {
		return (string) file_get_contents( trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Data/ftp/example-red.jpg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * Return the metadata of a file or folder.
	 *
	 * @param string $path The path.
	 *
	 * @return array<string,mixed>
	 */
	public function getMetadata( string $path ): array {
		$this->maybe_fail();
		if ( $this->path === $path ) {
			return $this->get_file_entry();
		}
		return array(
			'.tag'         => 'folder',
			'name'         => basename( $path ),
			'path_display' => $path,
			'path_lower'   => strtolower( $path ),
		);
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
		$this->maybe_fail();
		return array(
			'entries'  => array( $this->get_file_entry() ),
			'has_more' => false,
		);
	}

	/**
	 * Return the content of the file as stream.
	 *
	 * @param string $path The path (in lower case).
	 *
	 * @return resource
	 */
	public function download( string $path ) {
		$this->maybe_fail();
		$stream = fopen( 'php://memory', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $stream, $this->get_content() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		rewind( $stream );
		return $stream;
	}
}

/**
 * Object to test errors of DropBox and of the network during imports and synchronizations from DropBox.
 *
 * The cases with single answers use the real client of DropBox with simulated answers, so the errors are the same
 * as with DropBox (e.g. "BadRequest" for a missing file, "ServerException" for an answer with status 503).
 */
class DropboxNetworkErrors extends externalFilesTests {
	use SynchronizationTrait;

	/**
	 * The client to use.
	 *
	 * @var Client|null
	 */
	private ?Client $client = null;

	/**
	 * The simulated answers of DropBox.
	 *
	 * @var MockHandler|null
	 */
	private ?MockHandler $answers = null;

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'efml_dropbox_client', array( $this, 'get_client' ) );
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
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
	 * Return the client to use.
	 *
	 * @return Client|null
	 */
	public function get_client(): ?Client {
		return $this->client;
	}

	/**
	 * Use the real client of DropBox with the given answers.
	 *
	 * @param array<int,mixed> $answers The answers (responses or callables, which throw an error).
	 *
	 * @return void
	 */
	private function use_answers( array $answers ): void {
		$this->answers = new MockHandler( $answers );
		$this->client  = new Client( 'test-token', new GuzzleClient( array( 'handler' => HandlerStack::create( $this->answers ) ) ) );
	}

	/**
	 * Return an answer, which simulates a network error.
	 *
	 * @return callable
	 */
	private function network_error(): callable {
		return function ( RequestInterface $request ) {
			throw new ConnectException( 'cURL error 6: Could not resolve host', $request );
		};
	}

	/**
	 * Return an answer with a server error of DropBox.
	 *
	 * @return Response
	 */
	private function server_error(): Response {
		return new Response( 503, array(), 'Service Unavailable' );
	}

	/**
	 * Return the answer of DropBox for a missing path.
	 *
	 * @return Response
	 */
	private function not_found(): Response {
		return new Response( 409, array(), '{"error_summary":"path/not_found/","error":{".tag":"path"}}' );
	}

	/**
	 * Return the metadata of a file.
	 *
	 * @return Response
	 */
	private function file_metadata(): Response {
		return new Response( 200, array(), (string) wp_json_encode( array( '.tag' => 'file', 'name' => 'Red.jpg', 'path_display' => '/Photos/Red.jpg', 'path_lower' => '/photos/red.jpg', 'client_modified' => '2026-10-01T10:00:00Z', 'size' => 100 ) ) );
	}

	/**
	 * Return the metadata of a folder.
	 *
	 * @return Response
	 */
	private function folder_metadata(): Response {
		return new Response( 200, array(), (string) wp_json_encode( array( '.tag' => 'folder', 'name' => 'Photos', 'path_display' => '/Photos', 'path_lower' => '/photos' ) ) );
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
			if ( 'error' === $entry['state'] && str_contains( (string) $entry['log'], $text ) ) {
				$messages[] = (string) $entry['log'];
			}
		}
		return $messages;
	}

	/**
	 * Return whether an error has been added to the results of the actual request.
	 *
	 * @return bool
	 */
	private function has_error_result(): bool {
		foreach ( Results::get_instance()->get_results() as $result_obj ) {
			if ( $result_obj->is_error() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Return the import runs.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function get_runs(): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $wpdb->prefix . 'efml_import_runs' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Data provider: the errors of the network and of DropBox, which must not break a request.
	 *
	 * @return array<string,array<int,string>>
	 */
	public function provide_errors(): array {
		return array(
			'network error'           => array( 'network' ),
			'server error (HTTP 503)' => array( 'server' ),
		);
	}

	/**
	 * Return the answer for the given error.
	 *
	 * @param string $error The error.
	 *
	 * @return callable|Response
	 */
	private function get_error( string $error ): callable|Response {
		return 'network' === $error ? $this->network_error() : $this->server_error();
	}

	/**
	 * Test that an error during the request of the metadata of a file is logged and does not break the import.
	 *
	 * @dataProvider provide_errors
	 *
	 * @param string $error The error.
	 *
	 * @return void
	 */
	public function test_import_of_file_with_error( string $error ): void {
		$this->use_answers( array( $this->get_error( $error ), $this->get_error( $error ) ) );

		$this->assertFalse( Import::get_instance()->add_url( 'DropBox/Photos/Red.jpg' ) );
		$this->assertTrue( $this->has_error_result() );
		$this->assertNotEmpty( $this->get_error_messages( 'Error during request of DropBox file' ) );

		// the log entry belongs to the URL, so the link of the error result shows it.
		$this->assertNotEmpty( Log::get_instance()->get_entries( array( 'url' => 'DropBox/Photos/Red.jpg' ) ) );
	}

	/**
	 * Test that a network error during the download of a file is logged and leaves no temporary file.
	 *
	 * @return void
	 */
	public function test_import_of_file_with_error_during_download(): void {
		$files_before = glob( trailingslashit( get_temp_dir() ) . '*' );
		$this->use_answers( array( $this->file_metadata(), $this->file_metadata(), $this->network_error() ) );

		$this->assertFalse( Import::get_instance()->add_url( 'DropBox/Photos/Red.jpg' ) );
		$this->assertTrue( $this->has_error_result() );
		$this->assertNotEmpty( $this->get_error_messages( 'Could not resolve host' ) );
		$this->assertSame( array(), array_values( array_diff( (array) glob( trailingslashit( get_temp_dir() ) . '*' ), (array) $files_before ) ) );
	}

	/**
	 * Test that an error during the listing of a folder is logged and marks the run as not completely listed.
	 *
	 * @dataProvider provide_errors
	 *
	 * @param string $error The error.
	 *
	 * @return void
	 */
	public function test_import_of_folder_with_error( string $error ): void {
		$this->use_answers( array( $this->folder_metadata(), $this->get_error( $error ) ) );

		Import::get_instance()->add_url( 'DropBox/Photos' );

		$runs = $this->get_runs();
		$this->assertCount( 1, $runs );
		$this->assertSame( 1, absint( $runs[0]['listing_failed'] ) );
		$this->assertNotEmpty( $this->get_error_messages( 'Error during request of DropBox file' ) );
	}

	/**
	 * Test that a network error during the listing of a folder in the background does not stop the processing.
	 *
	 * @return void
	 */
	public function test_listing_in_background_with_network_error(): void {
		// start the run without time to list the files, so the listing is done in the background.
		$this->use_answers( array( $this->folder_metadata() ) );
		add_filter( 'efml_import_run_time_limit', '__return_zero' );
		Import::get_instance()->add_url( 'DropBox/Photos' );
		remove_filter( 'efml_import_run_time_limit', '__return_zero' );
		$runs = $this->get_runs();
		$this->assertSame( 'listing', $runs[0]['state'] );

		// process it like WP-Cron, which removes the event before it runs it.
		wp_clear_scheduled_hook( Import_Runs::CRON_HOOK );
		$this->use_answers( array( $this->network_error() ) );
		Import_Runs::get_instance()->process();

		$runs = $this->get_runs();
		$this->assertNotSame( 'listing', $runs[0]['state'] ?? '' );
		$this->assertSame( 1, absint( $runs[0]['listing_failed'] ?? 1 ) );
		$this->assertNotEmpty( $this->get_error_messages( 'Could not resolve host' ) );
	}

	/**
	 * Test that a missing file or an error during the download of a single file returns no temporary file.
	 *
	 * This download is used e.g. for the proxy and for the restore.
	 *
	 * @return void
	 */
	public function test_get_temp_file_with_errors(): void {
		foreach ( array( $this->not_found(), $this->server_error(), $this->network_error() ) as $answer ) {
			$this->use_answers( array( $answer ) );
			$this->assertFalse( ( new Protocol( 'DropBox/Photos/Red.jpg' ) )->get_temp_file( 'DropBox/Photos/Red.jpg', Helper::get_wp_filesystem() ) );
		}
		$this->assertCount( 3, $this->get_error_messages( 'Error during download of DropBox file' ) );
	}

	/**
	 * Test that a synchronization keeps the files, if DropBox is not reachable.
	 *
	 * @dataProvider provide_sync_requests
	 *
	 * @param string $request The request, in which the synchronization runs.
	 *
	 * @return void
	 */
	public function test_synchronization_keeps_files_if_dropbox_is_unreachable( string $request ): void {
		require_once ABSPATH . 'wp-admin/includes/image.php'; // @phpstan-ignore requireOnce.fileNotFound
		require_once ABSPATH . 'wp-admin/includes/file.php'; // @phpstan-ignore requireOnce.fileNotFound
		require_once ABSPATH . 'wp-admin/includes/media.php'; // @phpstan-ignore requireOnce.fileNotFound
		$this->enable_synchronization();
		$client       = new DropboxNetworkErrorsClient();
		$this->client = $client;

		// synchronize the folder.
		$term_id = Taxonomy::get_instance()->add( 'dropbox', 'DropBox/Photos', array() );
		$this->run_sync( $request, 'DropBox/Photos', $term_id );
		$this->assertNotFalse( Files::get_instance()->get_file_by_url( 'dropbox/Photos/Red.jpg' ) );

		// synchronize it again, while DropBox is not reachable.
		$client->unreachable = true;
		$this->run_sync( $request, 'DropBox/Photos', $term_id );
		$this->assertNotFalse( Files::get_instance()->get_file_by_url( 'dropbox/Photos/Red.jpg' ) );
	}
}
