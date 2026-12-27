<?php
/**
 * Tests for the abilities to use external sources, the export, the queue and the log.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Import;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\LocalExportTrait;
use WP_Error;

/**
 * Object to test these abilities.
 */
class AbilitiesSources extends externalFilesTests {
	use LocalExportTrait;

	/**
	 * Whether the external files are available.
	 *
	 * @var bool
	 */
	private bool $available = true;

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API is not available in this WordPress version.' );
		}
		wp_set_current_user( 1 );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_http_mock( array( $this, 'answer_request' ) );
		$this->disable_local_export();
		parent::tear_down();
	}

	/**
	 * Run an ability of this plugin.
	 *
	 * @param string $name  The name without the plugin prefix.
	 * @param mixed  $input The input.
	 *
	 * @return mixed
	 */
	private function run_ability( string $name, mixed $input = null ): mixed {
		$ability = wp_get_ability( \ExternalFilesInMediaLibrary\ExternalFiles\Abilities::PREFIX . $name );
		$this->assertInstanceOf( \WP_Ability::class, $ability, $name );
		return $ability->execute( $input );
	}

	/**
	 * Check that an ability results in an error.
	 *
	 * @param string $code  The expected code.
	 * @param string $name  The name of the ability.
	 * @param mixed  $input The input.
	 *
	 * @return void
	 */
	private function assert_error( string $code, string $name, mixed $input = null ): void {
		$result = $this->run_ability( $name, $input );
		$this->assertInstanceOf( WP_Error::class, $result, $name );
		$this->assertSame( $code, $result->get_error_code(), $result->get_error_message() );
	}

	/**
	 * Answer the requests for the availability.
	 *
	 * @param mixed               $response The response.
	 * @param array<string,mixed> $args     The arguments.
	 * @param string              $url      The URL.
	 *
	 * @return array<string,mixed>
	 */
	public function answer_request( mixed $response, array $args, string $url ): array {
		return self::get_http_response( $url, $this->available ? 200 : 404, array( 'content-type' => 'application/pdf' ) );
	}

	/**
	 * Import a test file and return its attachment ID.
	 *
	 * @param string $type The type.
	 *
	 * @return int
	 */
	private function import( string $type = 'pdf' ): int {
		$url = self::get_test_file( $type, 'http' );
		if ( 'zip' === $type ) {
			update_option( 'eml_allowed_mime_types', array_merge( (array) get_option( 'eml_allowed_mime_types' ), array( 'application/zip' ) ) );
		}
		Import::get_instance()->add_url( $url );
		$file_obj = Files::get_instance()->get_file_by_url( $url );
		$this->assertNotFalse( $file_obj );
		return $file_obj->get_id();
	}

	/**
	 * Only directories of the external source are listed.
	 *
	 * @return void
	 */
	public function test_list_directory(): void {
		$term_id = $this->add_local_export_source();
		wp_mkdir_p( $this->export_directory . 'sub' );
		copy( UNIT_TESTS_DATA_PLUGIN_DIR . 'example.pdf', $this->export_directory . 'example.pdf' );
		copy( UNIT_TESTS_DATA_PLUGIN_DIR . 'live-example.jpg', $this->export_directory . 'sub/image.jpg' );

		// the main directory.
		$result = $this->run_ability( 'list-directory', array( 'source_id' => $term_id ) );
		$this->assertIsArray( $result );
		$this->assertSame( array( 'example.pdf' ), array_column( $result['files'], 'name' ) );
		$this->assertSame( array( 'sub' ), array_column( $result['directories'], 'name' ) );
		$this->assertFalse( $result['truncated'] );
		$this->assertGreaterThan( 0, $result['files'][0]['filesize'] );

		// its subdirectory with the returned value.
		$result = $this->run_ability( 'list-directory', array( 'source_id' => $term_id, 'directory' => $result['directories'][0]['directory'] ) );
		$this->assertIsArray( $result );
		$this->assertSame( array( 'image.jpg' ), array_column( $result['files'], 'name' ) );

		// other directories.
		$directory = 'file://' . $this->export_directory;
		foreach ( array( 'file:///etc/', $directory . '../', $directory . 'sub/../../', $directory . '%2e%2e/', untrailingslashit( $directory ) . '-other/', 'https://example.com/' ) as $other ) {
			$this->assert_error( 'efml_directory_not_allowed', 'list-directory', array( 'source_id' => $term_id, 'directory' => $other ) );
		}
	}

	/**
	 * The export of an external source is only enabled, if it could be used.
	 *
	 * @return void
	 */
	public function test_set_export_state(): void {
		$term_id = $this->add_local_export_source();
		update_option( 'eml_export', 0 );
		$this->assert_error( 'efml_export_disabled', 'set-export-state', array( 'source_id' => $term_id, 'enabled' => true ) );
		update_option( 'eml_export', 1 );
		$this->assert_error( 'efml_export_not_configured', 'set-export-state', array( 'source_id' => $term_id, 'enabled' => true ) );
		$youtube = Taxonomy::get_instance()->add( 'youtube', 'https://www.youtube.com/@example', array() );
		$this->assert_error( 'efml_export_not_supported', 'set-export-state', array( 'source_id' => $youtube, 'enabled' => true ) );
		$this->assertWPError( $this->run_ability( 'set-export-state', array( 'source_id' => 999999, 'enabled' => true ) ) );

		// enable it twice and disable it.
		update_term_meta( $term_id, 'efml_export_url', 'https://example.com/export/' );
		foreach ( array( true, true, false, false ) as $state ) {
			$result = $this->run_ability( 'set-export-state', array( 'source_id' => $term_id, 'enabled' => $state ) );
			$this->assertIsArray( $result );
			$this->assertSame( $term_id, $result['id'] );
			$this->assertCount( $state ? 1 : 0, get_term_meta( $term_id, 'efml_export' ) );
		}
	}

	/**
	 * A local file is exported.
	 *
	 * @return void
	 */
	public function test_export_file(): void {
		$attachment_id = self::factory()->attachment->create_upload_object( UNIT_TESTS_DATA_PLUGIN_DIR . 'example.pdf' );
		$input         = array( 'attachment_id' => $attachment_id );
		update_option( 'eml_export', 0 );
		$this->assert_error( 'efml_export_disabled', 'export-file', $input );
		update_option( 'eml_export', 1 );
		update_option( 'eml_export_local_files', 0 );
		$this->assert_error( 'efml_export_disabled', 'export-file', $input );
		update_option( 'eml_export_local_files', 1 );
		$this->assert_error( 'efml_no_export_source', 'export-file', $input );

		// with an external source.
		$this->enable_local_export();
		Export::get_instance()->init();
		$this->assert_error( 'efml_file_not_found', 'export-file', array( 'attachment_id' => self::factory()->post->create() ) );
		$this->replace_http_mock( array( $this, 'answer_request' ) );
		$result = $this->run_ability( 'export-file', $input );
		$this->assertIsArray( $result );
		$this->assertStringStartsWith( 'https://example.com/export/', $result['public_url'] );
		$this->assertCount( 1, (array) glob( $this->export_directory . '*.pdf' ) );
		$this->assert_error( 'efml_already_external', 'export-file', $input );
	}

	/**
	 * The availability is checked for one file or for all.
	 *
	 * @return void
	 */
	public function test_check_availability(): void {
		$ids = array( $this->import(), $this->import( 'zip' ) );
		$this->replace_http_mock( array( $this, 'answer_request' ) );
		$this->available = false;
		$result          = $this->run_ability( 'check-availability', array( 'attachment_id' => $ids[0] ) );
		$this->assertIsArray( $result );
		$this->assertSame( array( 1, 0, 1 ), array( $result['checked'], $result['available'], $result['unavailable'] ) );
		$this->assertSame( $ids[0], $result['unavailable_files'][0]['attachment_id'] );
		$this->assertFalse( Files::get_instance()->get_file( $ids[0] )->is_available() );
		$this->assertCount( 1, $this->run_ability( 'list-files', array( 'availability' => 'unavailable' ) )['files'] );

		// all files in steps.
		$this->available = true;
		$result          = $this->run_ability( 'check-availability', array( 'limit' => 1 ) );
		$this->assertSame( array( 1, 2, 1 ), array( $result['checked'], $result['total'], $result['next_offset'] ) );
		$result = $this->run_ability( 'check-availability', array( 'limit' => 1, 'offset' => 1 ) );
		$this->assertSame( array( 1, 0 ), array( $result['checked'], $result['next_offset'] ) );
		$this->assertTrue( Files::get_instance()->get_file( $ids[0] )->is_available() );
		$this->assertWPError( $this->run_ability( 'check-availability', array( 'attachment_id' => 999999 ) ) );
	}

	/**
	 * The queue is processed.
	 *
	 * @return void
	 */
	public function test_queue_process(): void {
		$url = self::get_test_file( 'pdf', 'http' );
		$this->run_ability( 'queue-add', array( 'urls' => array( $url ) ) );
		$result = $this->run_ability( 'queue-process' );
		$this->assertIsArray( $result );
		$this->assertSame( array( 1, 1, 0, 0 ), array( $result['processed'], $result['imported_count'], $result['failed'], $result['remaining'] ) );
		$this->assertNotFalse( Files::get_instance()->get_file_by_url( $url ) );
		$this->assertSame( 0, $this->run_ability( 'queue-process' )['processed'] );
	}

	/**
	 * The log is filtered.
	 *
	 * @return void
	 */
	public function test_get_log(): void {
		Log::get_instance()->create( 'First', 'https://example.com/log/one.pdf', 'error' );
		Log::get_instance()->create( 'Second', 'https://example.com/log/two.pdf', 'success' );
		$this->assertSame( 1, $this->run_ability( 'get-log', array( 'url' => 'https://example.com/log/one.pdf' ) )['total'] );
		$this->assertSame( 2, $this->run_ability( 'get-log', array( 'search' => 'example.com/log' ) )['total'] );
		$result = $this->run_ability( 'get-log', array( 'search' => 'example.com/log', 'state' => 'error' ) );
		$this->assertSame( 1, $result['total'] );
		$this->assertStringContainsString( 'First', (string) wp_json_encode( $result['entries'] ) );
		$result = $this->run_ability( 'get-log', array( 'search' => 'example.com/log', 'limit' => 1 ) );
		$this->assertCount( 1, $result['entries'] );
		$this->assertSame( 2, $result['total'] );
	}

	/**
	 * Only the synchronized files of the external source are deleted.
	 *
	 * @return void
	 */
	public function test_delete_synced_files(): void {
		$term_id = Taxonomy::get_instance()->add( 'ftp', 'ftp://example.com/synced/', array() );
		$other   = $this->import( 'zip' );
		$synced  = $this->import();
		update_post_meta( $synced, 'eml_synced_time', time() );
		update_post_meta( $synced, 'eml_synced', 1 );
		wp_set_object_terms( $synced, $term_id, Taxonomy::get_instance()->get_name() );
		$this->assertCount( 2, $this->run_ability( 'list-files' )['files'] );
		$result = $this->run_ability( 'delete-synced-files', array( 'source_id' => $term_id ) );
		$this->assertSame( array( 'deleted' => 1 ), $result );
		$this->assertSame( array( $other ), array_column( $this->run_ability( 'list-files' )['files'], 'attachment_id' ) );
		$this->assertWPError( $this->run_ability( 'delete-synced-files', array( 'source_id' => 999999 ) ) );
	}

	/**
	 * The hosting of a file is switched to local and back.
	 *
	 * @return void
	 */
	public function test_switch_hosting(): void {
		$id = $this->import();
		foreach ( array( 'switch-to-external' => false, 'switch-to-local' => true ) as $ability => $is_local ) {
			$this->assertIsArray( $this->run_ability( $ability, array( 'attachment_id' => $id ) ), $ability );
			$this->assertSame( $is_local, Files::get_instance()->get_file( $id )->is_locally_saved(), $ability );
			$this->assertCount( 1, $this->run_ability( 'list-files', array( 'hosting' => $is_local ? 'local' : 'external' ) )['files'] );
			$this->assertCount( 0, $this->run_ability( 'list-files', array( 'hosting' => $is_local ? 'external' : 'local' ) )['files'] );
		}
		$this->assertIsArray( $this->run_ability( 'switch-to-external', array( 'attachment_id' => $id ) ) );
		$this->assertFalse( Files::get_instance()->get_file( $id )->is_locally_saved() );
		$this->assertWPError( $this->run_ability( 'switch-to-local', array( 'attachment_id' => 999999 ) ) );
	}

	/**
	 * The list of files is filtered.
	 *
	 * @return void
	 */
	public function test_list_files(): void {
		$pdf   = $this->import();
		$zip   = $this->import( 'zip' );
		$files = fn( array $input ): array => array_column( $this->run_ability( 'list-files', $input )['files'], 'attachment_id' );
		$this->assertEqualsCanonicalizing( array( $pdf, $zip ), $files( array() ) );
		$this->assertSame( array( $zip ), $files( array( 'url_contains' => '.zip' ) ) );
		$this->assertSame( array( $pdf ), $files( array( 'mime_type' => 'application/pdf' ) ) );
		$this->assertSame( array(), $files( array( 'search' => 'not-existing' ) ) );
		$this->assertSame( array(), $files( array( 'source_id' => 999999 ) ) );
		$result = $this->run_ability( 'list-files', array( 'per_page' => 1, 'page' => 2 ) );
		$this->assertSame( array( 2, 2, 2 ), array( $result['total'], $result['total_pages'], $result['page'] ) );
		$this->assertCount( 1, $result['files'] );
	}

	/**
	 * The status in the settings.
	 *
	 * @return void
	 */
	public function test_status(): void {
		$status = static function (): string {
			ob_start();
			\ExternalFilesInMediaLibrary\ExternalFiles\Abilities::get_instance()->show_status();
			return (string) ob_get_clean();
		};
		$this->assertStringContainsString( 'external-files-in-media-library/list-files', $status() );
	}
}
