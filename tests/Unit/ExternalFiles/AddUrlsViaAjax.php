<?php
/**
 * Tests for the addition of URLs via the AJAX request of the import dialog.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Forms;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the addition of URLs via the AJAX request of the import dialog.
 *
 * Each test runs in its own process, as the request defines EFML_URL_IMPORT_RUNNING for the rest of the process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class AddUrlsViaAjax extends externalFilesTests {
	/**
	 * Return the request of the import dialog for the given URLs.
	 *
	 * @param string              $urls  The URLs, one per line.
	 * @param array<string,mixed> $extra Further values of the request.
	 *
	 * @return array<string,mixed>
	 */
	private function get_request( string $urls, array $extra = array() ): array {
		return array_merge(
			array(
				'nonce' => wp_create_nonce( 'eml-urls-upload-nonce' ),
				'urls'  => $urls,
			),
			$extra
		);
	}

	/**
	 * Test that the URLs of the request are imported, like via the import dialog.
	 *
	 * @return void
	 */
	public function test_urls_are_imported(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$url = self::get_test_file( 'pdf', 'http' );

		$result = $this->call_ajax( array( Forms::get_instance(), 'add_urls_by_ajax' ), $this->get_request( $url ) );

		$this->assertNotNull( $result['die'], 'The handler has not ended.' );
		$this->assertInstanceOf( \ExternalFilesInMediaLibrary\ExternalFiles\File::class, Files::get_instance()->get_file_by_url( $url ) );
		$this->assertFalse( get_option( 'eml_import_running_' . get_current_user_id() ) );
	}

	/**
	 * Test that a request without URLs imports nothing.
	 *
	 * @return void
	 */
	public function test_request_without_urls(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$count = $this->get_media_file_count();

		$result = $this->call_ajax( array( Forms::get_instance(), 'add_urls_by_ajax' ), $this->get_request( '' ) );

		$this->assertSame( array(), $result['json'] );
		$this->assertSame( $count, $this->get_media_file_count() );
	}

	/**
	 * Test that the URLs are not assigned to the external source of another user, which the actual user could not use.
	 *
	 * @return void
	 */
	public function test_external_source_of_another_user_is_not_used(): void {
		// the external source of an administrator.
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );
		$term_id = Taxonomy::get_instance()->add( 'local', 'file://' . get_temp_dir(), array() );
		$this->assertGreaterThan( 0, $term_id );
		update_term_meta( $term_id, 'user_id', $admin_id );

		// an editor imports a URL with this external source in the request.
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor_id );
		if ( ! current_user_can( EFML_CAP_NAME ) ) {
			$this->markTestSkipped( 'Editors are not allowed to add external files with the default settings.' );
		}
		$url = self::get_test_file( 'pdf', 'http' );
		$this->call_ajax( array( Forms::get_instance(), 'add_urls_by_ajax' ), $this->get_request( $url, array( 'term' => $term_id ) ) );

		// the file is imported without the external source.
		$external_file_obj = Files::get_instance()->get_file_by_url( $url );
		$this->assertInstanceOf( \ExternalFilesInMediaLibrary\ExternalFiles\File::class, $external_file_obj );
		$this->assertFalse( has_term( $term_id, Taxonomy::get_instance()->get_name(), $external_file_obj->get_id() ) );
	}
}
