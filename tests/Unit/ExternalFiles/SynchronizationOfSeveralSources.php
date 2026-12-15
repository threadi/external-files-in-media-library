<?php
/**
 * Tests for synchronizations of several external sources in one request.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\SynchronizationTrait;
use GuzzleHttp\Psr7\Response;
use Spatie\Dropbox\Client;
use Spatie\Dropbox\Exceptions\BadRequest;

/**
 * Object to simulate a DropBox with one image in each folder, whose folders could be missing.
 */
class SynchronizationOfSeveralSourcesClient extends Client {
	/**
	 * The paths of the missing folders.
	 *
	 * @var array<int,string>
	 */
	public array $missing = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct( 'test-token' );
	}

	/**
	 * Throw the error of DropBox for a missing path, if the path is in a missing folder.
	 *
	 * @param string $path The path.
	 *
	 * @return void
	 * @throws BadRequest The error.
	 */
	private function check( string $path ): void {
		foreach ( $this->missing as $folder ) {
			if ( str_starts_with( $path, $folder ) ) {
				throw new BadRequest( new Response( 409, array(), '{"error_summary":"path/not_found/","error":{".tag":"path"}}' ) );
			}
		}
	}

	/**
	 * Return the content of the image.
	 *
	 * @return string
	 */
	private function get_content(): string {
		return (string) file_get_contents( trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Data/ftp/example-red.jpg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * Return the entry of the image in the given folder like DropBox.
	 *
	 * @param string $folder The folder.
	 *
	 * @return array<string,mixed>
	 */
	private function get_file_entry( string $folder ): array {
		return array(
			'.tag'            => 'file',
			'name'            => 'Red.jpg',
			'path_display'    => $folder . '/Red.jpg',
			'path_lower'      => strtolower( $folder ) . '/red.jpg',
			'client_modified' => '2026-10-01T10:00:00Z',
			'size'            => strlen( $this->get_content() ),
		);
	}

	/**
	 * Return the metadata of a file or folder.
	 *
	 * @param string $path The path.
	 *
	 * @return array<string,mixed>
	 */
	public function getMetadata( string $path ): array {
		$this->check( $path );
		if ( str_ends_with( $path, '.jpg' ) ) {
			return $this->get_file_entry( dirname( $path ) );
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
		$this->check( $path );
		return array(
			'entries'  => array( $this->get_file_entry( $path ) ),
			'has_more' => false,
		);
	}

	/**
	 * Return the content of a file as stream.
	 *
	 * @param string $path The path (in lower case).
	 *
	 * @return resource
	 */
	public function download( string $path ) {
		$this->check( $path );
		$stream = fopen( 'php://memory', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $stream, $this->get_content() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		rewind( $stream );
		return $stream;
	}
}

/**
 * Object to test synchronizations of several external sources in one request (e.g. due events of WP-Cron).
 */
class SynchronizationOfSeveralSources extends externalFilesTests {
	use SynchronizationTrait;

	/**
	 * The simulated client.
	 *
	 * @var SynchronizationOfSeveralSourcesClient|null
	 */
	private ?SynchronizationOfSeveralSourcesClient $client = null;

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/image.php'; // @phpstan-ignore requireOnce.fileNotFound
		require_once ABSPATH . 'wp-admin/includes/file.php'; // @phpstan-ignore requireOnce.fileNotFound
		require_once ABSPATH . 'wp-admin/includes/media.php'; // @phpstan-ignore requireOnce.fileNotFound
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->client = new SynchronizationOfSeveralSourcesClient();
		add_filter( 'efml_dropbox_client', array( $this, 'get_client' ) );
		$this->enable_synchronization();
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
	 * Return the simulated client.
	 *
	 * @return SynchronizationOfSeveralSourcesClient|null
	 */
	public function get_client(): ?SynchronizationOfSeveralSourcesClient {
		return $this->client;
	}

	/**
	 * Test that a synchronization, which could not read its external source, does not use the run of the previous
	 * synchronization in the same request: its files must not be deleted.
	 *
	 * @dataProvider provide_sync_requests
	 *
	 * @param string $request The request, in which the synchronization runs.
	 *
	 * @return void
	 */
	public function test_unreadable_source_after_other_source( string $request ): void {
		$photos = Taxonomy::get_instance()->add( 'dropbox', 'DropBox/Photos', array() );
		$docs   = Taxonomy::get_instance()->add( 'dropbox', 'DropBox/Docs', array() );
		$this->run_sync( $request, 'DropBox/Docs', $docs );
		$this->assertNotFalse( Files::get_instance()->get_file_by_url( 'dropbox/Docs/Red.jpg' ) );

		// later the folder "Photos" is synchronized and then in the same request "Docs", which could not be read.
		$this->run_sync( $request, 'DropBox/Photos', $photos );
		$this->client->missing = array( '/Docs' );
		$this->run_sync( $request, 'DropBox/Docs', $docs );

		$this->assertNotFalse( Files::get_instance()->get_file_by_url( 'dropbox/Docs/Red.jpg' ) );
		$this->assertNotFalse( Files::get_instance()->get_file_by_url( 'dropbox/Photos/Red.jpg' ) );
	}
}
