<?php
/**
 * Tests for the switch of external files to local hosting outside the backend (REST API, abilities, cron, WP CLI).
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the switch to local hosting in requests, in which WordPress does not load its media functions.
 *
 * WordPress loads media_handle_sideload() (wp-admin/includes/media.php) only in the backend. The switch to local
 * hosting is also used via the REST API, the abilities, cron and WP CLI, where these files are not loaded. Each test
 * runs in its own process, as other tests (and the test library) load these files for the whole process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class SwitchToLocalContexts extends externalFilesTests {
	/**
	 * Return the ID of an external file, which is added without the import (which loads the media functions itself).
	 *
	 * @return int
	 */
	private function add_external_file_without_import(): int {
		$url           = self::get_test_file( 'pdf', 'http' );
		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => 'example.pdf',
				'post_mime_type' => 'application/pdf',
				'guid'           => $url,
			)
		);
		$this->assertIsInt( $attachment_id );
		update_post_meta( $attachment_id, EFML_POST_META_URL, $url );
		update_post_meta( $attachment_id, EFML_POST_META_AVAILABILITY, 1 );
		return $attachment_id;
	}

	/**
	 * Skip the test, if the media functions are loaded in this process already: then it could not show the problem.
	 *
	 * @return void
	 */
	private function require_missing_media_functions(): void {
		if ( function_exists( 'media_handle_sideload' ) ) {
			$this->markTestSkipped( 'The media functions of WordPress are already loaded in this process.' );
		}
	}

	/**
	 * Test that an external file could be switched to local hosting via cron, without the media functions.
	 *
	 * @return void
	 */
	public function test_switch_to_local_via_cron(): void {
		$attachment_id = $this->add_external_file_without_import();
		$this->require_missing_media_functions();
		add_filter( 'wp_doing_cron', '__return_true' );

		$external_file_obj = Files::get_instance()->get_file( $attachment_id );
		$this->assertTrue( $external_file_obj->is_valid() );
		$this->assertTrue( $external_file_obj->switch_to_local() );
		$this->assertTrue( Files::get_instance()->get_file( $attachment_id )->is_locally_saved() );

		remove_filter( 'wp_doing_cron', '__return_true' );
	}

	/**
	 * Test that the ability "switch-to-local" works via the REST API, without the media functions.
	 *
	 * @return void
	 */
	public function test_switch_to_local_via_ability(): void {
		$attachment_id = $this->add_external_file_without_import();
		$this->require_missing_media_functions();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$result = \ExternalFilesInMediaLibrary\ExternalFiles\Abilities::get_instance()->switch_to_local( array( 'attachment_id' => $attachment_id ) );
		$this->assertIsArray( $result );
		$this->assertSame( 'local', $result['hosting'] );
	}

	/**
	 * Test that a failed switch keeps the file usable as external file and removes the temporary file.
	 *
	 * @return void
	 */
	public function test_failed_switch_keeps_the_external_file(): void {
		$attachment_id = $this->add_external_file_without_import();
		update_post_meta( $attachment_id, '_wp_attached_file', self::get_test_file( 'pdf', 'http' ) );

		// let the saving of the file fail.
		$callback = static function ( array $file ): array {
			$file['error'] = 'Simulated error.';
			return $file;
		};
		add_filter( 'wp_handle_sideload_prefilter', $callback );
		$temp_files = glob( trailingslashit( get_temp_dir() ) . '*.pdf' );

		$external_file_obj = Files::get_instance()->get_file( $attachment_id );
		$this->assertFalse( $external_file_obj->switch_to_local() );

		// the file is still an external file with its URL.
		$this->assertTrue( Files::get_instance()->get_file( $attachment_id )->is_valid() );
		$this->assertFalse( Files::get_instance()->get_file( $attachment_id )->is_locally_saved() );
		$this->assertSame( self::get_test_file( 'pdf', 'http' ), get_post_meta( $attachment_id, '_wp_attached_file', true ) );

		// no temporary file is left.
		$this->assertSame( $temp_files, glob( trailingslashit( get_temp_dir() ) . '*.pdf' ) );

		remove_filter( 'wp_handle_sideload_prefilter', $callback );
	}
}
