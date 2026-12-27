<?php
/**
 * Tests for the upload of files to Dropbox with a simulated API.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Services;

use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Services\DropBox;
use ExternalFilesInMediaLibrary\Services\DropBox\Curl_Mock;
use ExternalFilesInMediaLibrary\Services\DropBox\Export;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use Spatie\Dropbox\Client;

// answer the requests of the upload.
require_once dirname( __DIR__, 2 ) . '/Fakes/DropboxCurl.php';

/**
 * Simulated Dropbox client for the shared links and the deletion.
 */
class DropboxUploadClient extends Client {
	/**
	 * Whether shared links could be created.
	 *
	 * @var bool
	 */
	public bool $sharing = true;

	/**
	 * The deleted paths.
	 *
	 * @var array<int,string>
	 */
	public array $deleted = array();

	/**
	 * Create a shared link.
	 *
	 * @param string              $path     The path.
	 * @param array<string,mixed> $settings The settings.
	 *
	 * @return array<string,mixed>
	 */
	public function createSharedLinkWithSettings( string $path, array $settings = array() ): array {
		return $this->sharing ? array( 'url' => 'https://www.dropbox.com/scl/fi/abc' . $path . '?rlkey=xyz&dl=0' ) : array();
	}

	/**
	 * Delete a file.
	 *
	 * @param string $path The path.
	 *
	 * @return array<string,mixed>
	 */
	public function delete( string $path ): array {
		$this->deleted[] = $path;
		return array();
	}
}

/**
 * Object to test the upload of files to Dropbox.
 */
class DropboxUpload extends externalFilesTests {
	/**
	 * The size of the parts, in which files are sent (Export::CHUNK_SIZE).
	 *
	 * @var int
	 */
	private const CHUNK_SIZE = 8 * 1024 * 1024;

	/**
	 * The simulated client.
	 *
	 * @var DropboxUploadClient|null
	 */
	private ?DropboxUploadClient $client = null;

	/**
	 * The requests of the upload: the endpoint, the argument of the API, the token and the body.
	 *
	 * @var array<int,array{endpoint: string, arg: array<string,mixed>, token: string, body: string}>
	 */
	private array $requests = array();

	/**
	 * The answers by endpoint, which replace the successful ones.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $answers = array();

	/**
	 * The uploaded file.
	 *
	 * @var string
	 */
	private string $file = '';

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// Dropbox is connected for the website.
		update_option( 'eml_dropbox_credentials_vault', 'global' );
		$this->save_token( array( 'access_token' => 'test-token', 'expires' => time() + HOUR_IN_SECONDS ) );
		$this->client = new DropboxUploadClient( 'test-token' );
		add_filter( 'efml_dropbox_client', array( $this, 'get_client' ) );

		// the file to upload.
		$this->file = trailingslashit( get_temp_dir() ) . 'efml-dropbox-' . wp_generate_password( 6, false ) . '.pdf';
		file_put_contents( $this->file, 'content of the file' ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		// answer the requests of the upload.
		$this->requests    = array();
		$this->answers     = array();
		Curl_Mock::$answer = array( $this, 'answer_upload' );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		Curl_Mock::$answer = null;
		remove_filter( 'efml_dropbox_client', array( $this, 'get_client' ) );
		if ( file_exists( $this->file ) ) {
			wp_delete_file( $this->file );
		}
		parent::tear_down();
	}

	/**
	 * Save the token for the website.
	 *
	 * @param array<string,mixed> $token The data of the token.
	 *
	 * @return void
	 */
	private function save_token( array $token ): void {
		update_option( 'efml_dropbox_access_tokens', \easyDirectoryListingForWordPress\Crypt::get_instance()->encrypt( (string) wp_json_encode( $token ), DropBox::ACCESS_TOKENS_OPTION_CONTEXT ) );
	}

	/**
	 * Return the simulated client.
	 *
	 * @return DropboxUploadClient|null
	 */
	public function get_client(): ?DropboxUploadClient {
		return $this->client;
	}

	/**
	 * Answer a request of the upload like Dropbox.
	 *
	 * @param string               $url     The URL.
	 * @param array<string,string> $headers The headers.
	 * @param string               $body    The body.
	 *
	 * @return array<string,mixed>
	 */
	public function answer_upload( string $url, array $headers, string $body ): array {
		$this->assertStringStartsWith( 'https://content.dropboxapi.com/2/files/upload_session/', $url );
		$endpoint         = basename( $url );
		$arg              = json_decode( $headers['Dropbox-API-Arg'], true );
		$this->requests[] = array(
			'endpoint' => $endpoint,
			'arg'      => $arg,
			'token'    => $headers['Authorization'],
			'body'     => $body,
		);
		if ( isset( $this->answers[ $endpoint ] ) ) {
			return $this->answers[ $endpoint ];
		}
		$answers = array(
			'start'     => array( 'session_id' => 'session-1' ),
			'append_v2' => null, // DropBox answers with "null" here.
			'finish'    => array(
				'path_display' => $arg['commit']['path'] ?? '',
				'path_lower'   => strtolower( $arg['commit']['path'] ?? '' ),
			),
		);
		return array( 'body' => (string) wp_json_encode( $answers[ $endpoint ] ) );
	}

	/**
	 * Return an attachment with the test file.
	 *
	 * @return int
	 */
	private function add_attachment(): int {
		$attachment_id = self::factory()->attachment->create();
		update_post_meta( $attachment_id, '_wp_attached_file', $this->file );
		return $attachment_id;
	}

	/**
	 * Return whether the log contains the given text in its errors.
	 *
	 * @param string $text The text.
	 *
	 * @return bool
	 */
	private function is_logged( string $text ): bool {
		return str_contains( implode( ' ', array_column( Log::get_instance()->get_logs( '', 'error' ), 'log' ) ), $text );
	}

	/**
	 * A file is uploaded and used with its shared link.
	 *
	 * @return void
	 */
	public function test_export_file(): void {
		$attachment_id = $this->add_attachment();
		$url           = Export::get_instance()->export_file( $attachment_id, 'DropBox/Photos/Ümlaut file.pdf', array() );
		$this->assertIsString( $url );
		$this->assertStringStartsWith( 'https://www.dropbox.com/scl/fi/', $url );
		$this->assertStringContainsString( 'raw=1', $url );
		$this->assertSame( '/photos/Ümlaut file.pdf', str_replace( 'ü', 'Ü', (string) get_post_meta( $attachment_id, 'efml_dropbox_path', true ) ) );

		// the complete file has been sent with the token.
		$this->assertSame( array( 'start', 'finish' ), array_column( $this->requests, 'endpoint' ) );
		$this->assertSame( array( 'Bearer test-token' ), array_unique( array_column( $this->requests, 'token' ) ) );
		$this->assertSame( 'content of the file', implode( '', array_column( $this->requests, 'body' ) ) );

		// an existing file is not overwritten.
		$arg = $this->requests[1]['arg'];
		$this->assertSame( array( 'session_id' => 'session-1', 'offset' => 19 ), $arg['cursor'] );
		$this->assertSame( '/Photos/Ümlaut file.pdf', $arg['commit']['path'] );
		$this->assertSame( 'add', $arg['commit']['mode'] );
		$this->assertTrue( $arg['commit']['autorename'] );
		$this->assertSame( array(), $this->client->deleted );
	}

	/**
	 * Large files are sent in parts with the correct offsets.
	 *
	 * @return void
	 */
	public function test_large_file_in_parts(): void {
		$size    = 2 * self::CHUNK_SIZE + 5;
		$content = str_repeat( 'a', self::CHUNK_SIZE ) . str_repeat( 'b', self::CHUNK_SIZE ) . 'ccccc';
		file_put_contents( $this->file, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertIsString( Export::get_instance()->export_file( $this->add_attachment(), 'DropBox/large.pdf', array() ) );
		$this->assertSame( array( 'start', 'append_v2', 'append_v2', 'finish' ), array_column( $this->requests, 'endpoint' ) );
		$this->assertSame( self::CHUNK_SIZE, $this->requests[1]['arg']['cursor']['offset'] );
		$this->assertSame( 2 * self::CHUNK_SIZE, $this->requests[2]['arg']['cursor']['offset'] );
		$this->assertSame( $size, $this->requests[3]['arg']['cursor']['offset'] );
		$this->assertTrue( implode( '', array_column( $this->requests, 'body' ) ) === $content );
	}

	/**
	 * Private files get no shared link.
	 *
	 * @return void
	 */
	public function test_private_file(): void {
		$this->client->sharing = false;
		$this->assertSame( 'dropbox/Private.pdf', Export::get_instance()->export_file( $this->add_attachment(), 'DropBox/Private.pdf', array( 'private' => 1 ) ) );
		$this->assertSame( array(), $this->client->deleted );
	}

	/**
	 * A folder, whose name contains the name of the service, is used unchanged.
	 *
	 * @return void
	 */
	public function test_folder_with_name_of_service(): void {
		$this->assertIsString( Export::get_instance()->export_file( $this->add_attachment(), 'DropBox/My DropBox files/red.pdf', array() ) );
		$this->assertSame( '/My DropBox files/red.pdf', $this->requests[1]['arg']['commit']['path'] );

		// also for the deletion of a size.
		$this->assertTrue( Export::get_instance()->delete_size( 0, '', 'DropBox/My DropBox files/red-150x150.jpg', array() ) );
		$this->assertSame( array( '/My DropBox files/red-150x150.jpg' ), $this->client->deleted );
	}

	/**
	 * Without a shared link the uploaded file is removed again.
	 *
	 * @return void
	 */
	public function test_without_shared_link(): void {
		$this->client->sharing = false;
		$attachment_id         = $this->add_attachment();
		$this->assertFalse( Export::get_instance()->export_file( $attachment_id, 'DropBox/Photos/red.pdf', array() ) );
		$this->assertSame( array( '/photos/red.pdf' ), $this->client->deleted );
		$this->assertSame( '', get_post_meta( $attachment_id, 'efml_dropbox_path', true ) );
	}

	/**
	 * Return the errors during an upload.
	 *
	 * @return array<string,array{0:string,1:array<string,mixed>,2:string}>
	 */
	public function get_errors(): array {
		return array(
			'expired token'          => array( 'start', array( 'status' => 401, 'body' => '{"error_summary": "expired_access_token/"}' ), 'expired_access_token' ),
			'timeout at the start'   => array( 'start', array( 'error' => 'Operation timed out' ), 'Operation timed out' ),
			'interrupted connection' => array( 'append_v2', array( 'error' => 'Connection reset' ), 'Connection reset' ),
			'no space'               => array( 'finish', array( 'status' => 409, 'body' => '{"error_summary": "path/insufficient_space/"}' ), 'insufficient_space' ),
			'no JSON'                => array( 'finish', array( 'body' => '<b>Bad gateway</b>' ), 'Bad gateway' ),
			'no session'             => array( 'start', array( 'body' => 'null' ), '' ),
			'no file'                => array( 'finish', array( 'body' => '{}' ), '' ),
		);
	}

	/**
	 * Errors during the upload are logged and never result in an exported file.
	 *
	 * @dataProvider get_errors
	 *
	 * @param string              $endpoint The endpoint with the error.
	 * @param array<string,mixed> $answer   The answer.
	 * @param string              $log      The expected text in the log.
	 *
	 * @return void
	 */
	public function test_errors( string $endpoint, array $answer, string $log ): void {
		file_put_contents( $this->file, str_repeat( 'a', self::CHUNK_SIZE + 5 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->answers[ $endpoint ] = $answer;
		$attachment_id              = $this->add_attachment();
		$this->assertFalse( Export::get_instance()->export_file( $attachment_id, 'DropBox/error.pdf', array() ) );
		$this->assertSame( $endpoint, end( $this->requests )['endpoint'] );
		$this->assertSame( '', get_post_meta( $attachment_id, 'efml_dropbox_path', true ) );
		if ( '' !== $log ) {
			$this->assertTrue( $this->is_logged( $log ) );
		}
	}

	/**
	 * Nothing is sent without file, without connection or to another target.
	 *
	 * @return void
	 */
	public function test_nothing_to_send(): void {
		$attachment_id = $this->add_attachment();
		$this->assertFalse( Export::get_instance()->export_file( $attachment_id, 'https://example.com/file.pdf', array() ) );
		$this->assertTrue( $this->is_logged( 'not a DropBox-URL' ) );

		// an empty and a missing file.
		file_put_contents( $this->file, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertFalse( Export::get_instance()->export_file( $attachment_id, 'DropBox/file.pdf', array() ) );
		wp_delete_file( $this->file );
		$this->assertFalse( Export::get_instance()->export_file( $attachment_id, 'DropBox/file.pdf', array() ) );

		// without connection.
		update_option( 'efml_dropbox_access_tokens', '' );
		$this->assertFalse( Export::get_instance()->export_file( $attachment_id, 'DropBox/file.pdf', array() ) );
		$this->assertTrue( $this->is_logged( 'check your DropBox connection' ) );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Sizes of images overwrite their former file.
	 *
	 * @return void
	 */
	public function test_export_size(): void {
		$attachment_id = $this->add_attachment();
		$url           = Export::get_instance()->export_size( $attachment_id, $this->file, 'DropBox/red-150x150.jpg', array() );
		$this->assertStringContainsString( '/red-150x150.jpg', (string) $url );
		$commit = $this->requests[1]['arg']['commit'];
		$this->assertSame( 'overwrite', $commit['mode'] );
		$this->assertFalse( $commit['autorename'] );

		// private and with an error.
		$this->assertSame( 'dropbox/red-150x150.jpg', Export::get_instance()->export_size( $attachment_id, $this->file, 'DropBox/red-150x150.jpg', array( 'private' => 1 ) ) );
		$this->answers['finish'] = array( 'status' => 500 );
		$this->assertFalse( Export::get_instance()->export_size( $attachment_id, $this->file, 'DropBox/red-150x150.jpg', array() ) );
	}
}
