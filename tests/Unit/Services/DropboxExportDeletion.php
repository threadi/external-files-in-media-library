<?php
/**
 * Tests for the deletion of exported files in DropBox with a simulated DropBox client.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Services;

use ExternalFilesInMediaLibrary\Services\DropBox\Export;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use GuzzleHttp\Psr7\Response;
use Spatie\Dropbox\Exceptions\BadRequest;

require_once __DIR__ . '/DropboxProtocol.php';

/**
 * Simulated DropBox client, which deletes files in memory and answers like DropBox for missing files.
 */
class DropboxDeletingFakeClient extends DropboxFakeClient {
	/**
	 * The existing files.
	 *
	 * @var array<int,string>
	 */
	public array $existing = array();

	/**
	 * The error summary to return for each request (e.g. for a connection problem), empty for none.
	 *
	 * @var string
	 */
	public string $error = '';

	/**
	 * Delete a file like DropBox.
	 *
	 * @param string $path The path.
	 *
	 * @return array<string,mixed>
	 * @throws BadRequest If the file does not exist or an error is simulated.
	 */
	public function delete( string $path ): array {
		if ( '' !== $this->error ) {
			throw $this->get_exception( $this->error );
		}
		if ( ! in_array( $path, $this->existing, true ) ) {
			throw $this->get_exception( 'path_lookup/not_found/..' );
		}
		$this->existing = array_values( array_diff( $this->existing, array( $path ) ) );
		return array( 'metadata' => array( 'path_display' => $path ) );
	}

	/**
	 * Return the exception of the DropBox API for the given error summary.
	 *
	 * @param string $summary The error summary.
	 *
	 * @return BadRequest
	 */
	private function get_exception( string $summary ): BadRequest {
		$tag = explode( '/', $summary )[0];
		return new BadRequest(
			new Response(
				409,
				array( 'Content-Type' => 'application/json' ),
				(string) wp_json_encode(
					array(
						'error_summary' => $summary,
						'error'         => array( '.tag' => $tag ),
					)
				)
			)
		);
	}
}

/**
 * Object to test the deletion of exported files in DropBox.
 */
class DropboxExportDeletion extends externalFilesTests {

	/**
	 * The simulated client.
	 *
	 * @var DropboxDeletingFakeClient|null
	 */
	private ?DropboxDeletingFakeClient $client = null;

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->client = new DropboxDeletingFakeClient( array() );
		add_filter( 'efml_dropbox_client', array( $this, 'get_client' ) );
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
	 * @return DropboxDeletingFakeClient|null
	 */
	public function get_client(): ?DropboxDeletingFakeClient {
		return $this->client;
	}

	/**
	 * Return the ID of an attachment, which has been exported to the given path in DropBox.
	 *
	 * @param string $path The path in DropBox.
	 *
	 * @return int
	 */
	private function add_exported_attachment( string $path ): int {
		$attachment_id = self::factory()->attachment->create();
		update_post_meta( $attachment_id, 'efml_dropbox_path', $path );
		return $attachment_id;
	}

	/**
	 * Return the credentials of an external source.
	 *
	 * @return array<string,mixed>
	 */
	private function get_credentials(): array {
		return array( 'fields' => array() );
	}

	/**
	 * Test that an existing file is deleted.
	 *
	 * @return void
	 */
	public function test_delete_existing_file(): void {
		$this->client->existing = array( '/Export/example.pdf' );
		$attachment_id          = $this->add_exported_attachment( '/Export/example.pdf' );

		$this->assertTrue( Export::get_instance()->delete_exported_file( 'https://example.com/example.pdf', $this->get_credentials(), $attachment_id ) );
		$this->assertEmpty( $this->client->existing );
	}

	/**
	 * Test that a file, which does not exist anymore in DropBox, is treated as deleted.
	 *
	 * @return void
	 */
	public function test_delete_missing_file(): void {
		$attachment_id = $this->add_exported_attachment( '/Export/example.pdf' );

		$this->assertTrue( Export::get_instance()->delete_exported_file( 'https://example.com/example.pdf', $this->get_credentials(), $attachment_id ) );
		$this->assertTrue( Export::get_instance()->delete_size( $attachment_id, 'https://example.com/example-150x150.jpg', 'DropBox/Export/example-150x150.jpg', $this->get_credentials() ) );
	}

	/**
	 * Test that other errors of DropBox let the deletion fail, so it is tried again later.
	 *
	 * @return void
	 */
	public function test_delete_with_other_error(): void {
		$this->client->existing = array( '/Export/example.pdf' );
		$this->client->error    = 'too_many_write_operations/..';
		$attachment_id          = $this->add_exported_attachment( '/Export/example.pdf' );

		$this->assertFalse( Export::get_instance()->delete_exported_file( 'https://example.com/example.pdf', $this->get_credentials(), $attachment_id ) );
		$this->assertFalse( Export::get_instance()->delete_size( $attachment_id, 'https://example.com/example-150x150.jpg', 'DropBox/Export/example-150x150.jpg', $this->get_credentials() ) );
		$this->assertSame( array( '/Export/example.pdf' ), $this->client->existing );
	}
}
