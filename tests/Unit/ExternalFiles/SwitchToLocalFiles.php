<?php
/**
 * Tests for the files of an external file, which is switched to local hosting.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the files of an external file, which is switched to local hosting.
 */
class SwitchToLocalFiles extends externalFilesTests {

	/**
	 * Directories, which have been created by a test.
	 *
	 * @var array<int,string>
	 */
	private array $directories = array();

	/**
	 * The callbacks of hooks, which have been added by a test.
	 *
	 * @var array<int,array{0:string,1:callable}>
	 */
	private array $hooks = array();

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		foreach ( $this->directories as $directory ) {
			Helper::delete_directory_recursively( $directory );
		}
		$this->directories = array();
		foreach ( $this->hooks as $hook ) {
			remove_filter( $hook[0], $hook[1] );
		}
		$this->hooks = array();
		parent::tear_down();
	}

	/**
	 * Return the ID of an external file.
	 *
	 * @return int
	 */
	private function add_external_file(): int {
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
		update_post_meta( $attachment_id, '_wp_attached_file', $url );
		return $attachment_id;
	}

	/**
	 * Test that the switch does not depend on copies of the files in the temporary directory: an entry with the same
	 * name there must not affect the local file.
	 *
	 * @return void
	 */
	public function test_switch_does_not_use_the_temporary_directory(): void {
		$attachment_id = $this->add_external_file();

		// block the name of the saved file in the temporary directory.
		$callback = function ( array $upload ): array {
			if ( ! empty( $upload['file'] ) ) {
				$directory = trailingslashit( get_temp_dir() ) . basename( $upload['file'] );
				wp_mkdir_p( $directory );
				$this->directories[] = $directory;
			}
			return $upload;
		};
		add_filter( 'wp_handle_upload', $callback );
		$this->hooks[] = array( 'wp_handle_upload', $callback );

		$this->assertTrue( Files::get_instance()->get_file( $attachment_id )->switch_to_local() );

		// the file is saved locally with its content.
		$local_file = (string) get_attached_file( $attachment_id, true );
		$this->assertTrue( Files::get_instance()->get_file( $attachment_id )->is_locally_saved() );
		$this->assertTrue( is_file( $local_file ), 'The local file is missing.' );
		$this->assertFileEquals( Helper::get_plugin_path() . 'tests/Data/example.pdf', $local_file );
		wp_delete_attachment( $attachment_id, true );
	}

	/**
	 * Test that the temporary attachment is deleted without the files, which the switched file uses.
	 *
	 * @return void
	 */
	public function test_temporary_attachment_is_deleted(): void {
		$attachment_id = $this->add_external_file();
		$attachments   = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'fields'      => 'ids',
				'numberposts' => -1,
			)
		);

		$this->assertTrue( Files::get_instance()->get_file( $attachment_id )->switch_to_local() );

		// no further attachment is left and the local file exists.
		$this->assertSame(
			$attachments,
			get_posts(
				array(
					'post_type'   => 'attachment',
					'post_status' => 'any',
					'fields'      => 'ids',
					'numberposts' => -1,
				)
			)
		);
		$this->assertFileExists( (string) get_attached_file( $attachment_id, true ) );
		wp_delete_attachment( $attachment_id, true );
	}

	/**
	 * Test that the switch fails, if the local file is missing at its end (e.g. another plugin has deleted it together
	 * with the temporary attachment): the file stays an external file.
	 *
	 * @return void
	 */
	public function test_switch_fails_if_local_file_is_missing(): void {
		$attachment_id = $this->add_external_file();

		// delete the local file together with the temporary attachment, like another plugin could do it.
		$callback = static function ( int $post_id ) use ( $attachment_id ): void {
			if ( $post_id === $attachment_id ) {
				return;
			}
			$file = get_attached_file( $attachment_id, true );
			if ( is_string( $file ) && is_file( $file ) ) {
				wp_delete_file( $file );
			}
		};
		add_action( 'delete_attachment', $callback );
		$this->hooks[] = array( 'delete_attachment', $callback );
		$failed        = 0;
		$count         = static function () use ( &$failed ): void {
			++$failed;
		};
		add_action( 'efml_switch_to_local_failed', $count );
		$this->hooks[] = array( 'efml_switch_to_local_failed', $count );

		$this->assertFalse( Files::get_instance()->get_file( $attachment_id )->switch_to_local() );

		// the file is still an external file with its URL.
		$this->assertSame( 1, $failed );
		$this->assertTrue( Files::get_instance()->get_file( $attachment_id )->is_valid() );
		$this->assertFalse( Files::get_instance()->get_file( $attachment_id )->is_locally_saved() );
		$this->assertSame( self::get_test_file( 'pdf', 'http' ), get_post_meta( $attachment_id, '_wp_attached_file', true ) );
		wp_delete_attachment( $attachment_id, true );
	}
}
