<?php
/**
 * Tests for the import of existing external files as real files.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles\Extensions;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Access_Rules;
use ExternalFilesInMediaLibrary\ExternalFiles\Delayed_Uploads;
use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Real_Import;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Import;
use ExternalFilesInMediaLibrary\ExternalFiles\Migrations;
use ExternalFilesInMediaLibrary\ExternalFiles\New_Uploads;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\LocalExportTrait;

/**
 * Object to test the import of existing external files as real files with enabled export.
 *
 * Runs in separate processes, as other tests define constants like "EFML_URL_IMPORT_RUNNING", which prevent the export.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class RealImportOfFiles extends externalFilesTests {
	use LocalExportTrait;

	/**
	 * Prepare the test environment for each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$user = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$user->add_cap( EFML_CAP_NAME );
		$user->add_cap( 'efml_cap_tools_real_import' );
		wp_set_current_user( $user->ID );
		$this->enable_local_export( array(), 'efml-real-import-' );
		Export::get_instance()->init();
	}

	/**
	 * Clean up after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->disable_local_export();
		parent::tear_down();
	}

	/**
	 * Create an image, which is not exported.
	 *
	 * @param int $width The width.
	 *
	 * @return int
	 */
	private function create_image( int $width = 800 ): int {
		$file = trailingslashit( get_temp_dir() ) . 'efml-real-' . strtolower( wp_generate_password( 6, false ) ) . '.jpg';
		imagejpeg( imagecreatetruecolor( $width, 600 ), $file );
		update_option( 'eml_export', 0 );
		$attachment_id = self::factory()->attachment->create_upload_object( $file );
		update_option( 'eml_export', 1 );
		wp_delete_file( $file );
		$this->assertIsInt( $attachment_id );
		New_Uploads::get_instance()->finish();
		delete_post_meta( $attachment_id, Delayed_Uploads::METADATA_META );
		return $attachment_id;
	}

	/**
	 * Create an image, which has been imported from Dropbox: it is always saved locally.
	 *
	 * @return int
	 */
	private function create_dropbox_image(): int {
		$attachment_id     = $this->create_image();
		$external_file_obj = Files::get_instance()->get_file( $attachment_id );
		$external_file_obj->set_url( 'DropBox/' . wp_basename( (string) get_attached_file( $attachment_id, true ) ) );
		$external_file_obj->set_service_name( 'dropbox' );
		$external_file_obj->set_is_local_saved( true );
		return $attachment_id;
	}

	/**
	 * Return the action in the media library for the given file or an empty string.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return string
	 */
	private function get_action( int $attachment_id ): string {
		return Real_Import::get_instance()->change_media_row_actions( array(), get_post( $attachment_id ) )['eml-real-import-file'] ?? '';
	}

	/**
	 * Import the given files via the bulk action and return the shown message.
	 *
	 * @param array<int,int> $attachment_ids The attachment IDs.
	 *
	 * @return string
	 */
	private function import( array $attachment_ids ): string {
		Real_Import::get_instance()->run_bulk_action( '', 'eml-real-import', $attachment_ids );
		return \ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients::get_instance()->get_transient_by_name( 'eml_real_import' )->get_message();
	}

	/**
	 * Check that the given file is a normal local file, which is not exported again.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return void
	 */
	private function assert_real_file( int $attachment_id ): void {
		New_Uploads::get_instance()->finish();
		$this->assertFalse( Files::get_instance()->get_file( $attachment_id )->is_valid() );
		$file = (string) get_attached_file( $attachment_id );
		$this->assertFileExists( $file );
		foreach ( (array) ( wp_get_attachment_metadata( $attachment_id )['sizes'] ?? array() ) as $size ) {
			$this->assertFileExists( trailingslashit( dirname( $file ) ) . $size['file'] );
		}
		foreach ( Files::get_instance()->get_meta_keys() as $meta_key ) {
			$this->assertEmpty( get_post_meta( $attachment_id, $meta_key, true ), $meta_key );
		}
		$this->assertEmpty( wp_get_object_terms( $attachment_id, Taxonomy::get_instance()->get_name() ) );
		$this->assertFalse( Delayed_Uploads::get_instance()->is_waiting( $attachment_id ) );
		$this->assertStringContainsString( '/wp-content/uploads/', (string) wp_get_attachment_url( $attachment_id ) );
	}

	/**
	 * Test a file from Dropbox: it loses only its connection, its local file is used further on.
	 *
	 * @return void
	 */
	public function test_locally_saved_file(): void {
		$attachment_id = $this->create_dropbox_image();
		$file          = get_attached_file( $attachment_id, true );
		$hash          = md5_file( $file );

		// it has been synchronized.
		wp_set_object_terms( $attachment_id, $this->export_term_id, Taxonomy::get_instance()->get_name() );
		update_post_meta( $attachment_id, 'eml_synced', '1.000000' );
		update_post_meta( $attachment_id, 'eml_synced_time', time() );

		// its hosting could not be changed, but it could be imported.
		$this->assertFalse( Files::get_instance()->get_file( $attachment_id )->get_protocol_handler_obj()->can_change_hosting() );
		$action = $this->get_action( $attachment_id );
		$this->assertNotEmpty( $action );
		$this->assertStringNotContainsString( 'copy on the external source', $action );
		$this->assertFalse( Files::get_instance()->get_file( $attachment_id )->switch_to_external() );

		// import it.
		$this->assertStringContainsString( '1 file has been imported', $this->import( array( $attachment_id ) ) );
		$this->assert_real_file( $attachment_id );
		$this->assertSame( $file, get_attached_file( $attachment_id ) );
		$this->assertSame( $hash, md5_file( $file ) );
		$this->assertEmpty( $this->get_action( $attachment_id ) );
	}

	/**
	 * Test an exported image: it is restored at its original path, its copies on the external source are deleted.
	 *
	 * @return void
	 */
	public function test_exported_file(): void {
		$attachment_id = $this->create_image( 3000 );
		$path          = get_post_meta( $attachment_id, '_wp_attached_file', true );
		$sizes         = wp_list_pluck( wp_get_attachment_metadata( $attachment_id )['sizes'], 'file' );
		$this->assertTrue( Export::get_instance()->export_file( $attachment_id ) );
		New_Uploads::get_instance()->finish();
		$this->assertFileDoesNotExist( trailingslashit( wp_get_upload_dir()['basedir'] ) . $path );
		$this->assertNotEmpty( glob( $this->export_directory . '*' ) );

		// the dialog shows that the copy is deleted.
		$this->assertStringContainsString( 'copy on the external source', $this->get_action( $attachment_id ) );

		// import it.
		$this->import( array( $attachment_id ) );
		$this->assert_real_file( $attachment_id );
		$this->assertSame( $path, get_post_meta( $attachment_id, '_wp_attached_file', true ) );
		$this->assertEqualsCanonicalizing( $sizes, wp_list_pluck( wp_get_attachment_metadata( $attachment_id )['sizes'], 'file' ) );
		$this->assertEmpty( glob( $this->export_directory . '*' ) );
	}

	/**
	 * Test an exported file, which could not be downloaded: it stays an exported file, nothing is deleted.
	 *
	 * @return void
	 */
	public function test_exported_file_without_download(): void {
		$attachment_id = $this->create_image();
		$this->assertTrue( Export::get_instance()->export_file( $attachment_id ) );
		$files = glob( $this->export_directory . '*' );
		$url   = Files::get_instance()->get_file( $attachment_id )->get_url( true );
		add_filter( 'efml_restore_download_urls', static fn() => array( 'file:///not/existing.jpg' ) );

		$this->assertStringContainsString( '1 file could not be imported', $this->import( array( $attachment_id ) ) );
		$this->assertSame( $url, Files::get_instance()->get_file( $attachment_id )->get_url( true ) );
		$this->assertTrue( Files::get_instance()->get_file( $attachment_id )->is_exported() );
		$this->assertSame( $files, glob( $this->export_directory . '*' ) );
	}

	/**
	 * Test exported files, whose original path is used by another file in the meantime: they get another name. The
	 * service does not return infos about the exported file (e.g. as it expects an ID instead of its URL).
	 *
	 * @return void
	 */
	public function test_exported_file_with_used_path(): void {
		foreach ( array( 800, 3000 ) as $width ) {
			$attachment_id = $this->create_image( $width );
			$path          = get_post_meta( $attachment_id, '_wp_attached_file', true );
			$directory     = trailingslashit( dirname( trailingslashit( wp_get_upload_dir()['basedir'] ) . $path ) );
			$metadata      = wp_get_attachment_metadata( $attachment_id );
			$names         = array_merge( array( wp_basename( $path ), $metadata['original_image'] ?? wp_basename( $path ) ), array_values( wp_list_pluck( $metadata['sizes'], 'file' ) ) );
			$this->assertTrue( Export::get_instance()->export_file( $attachment_id ) );
			New_Uploads::get_instance()->finish();

			// another file uses the path and the names of the sizes now.
			foreach ( $names as $name ) {
				file_put_contents( $directory . $name, 'other file' );
			}
			$other_id = self::factory()->attachment->create();
			update_post_meta( $other_id, '_wp_attached_file', $path );

			// a normal restore does not use another path.
			$this->assertFalse( \ExternalFilesInMediaLibrary\ExternalFiles\Restore::get_instance()->restore_file( $attachment_id ) );

			// import it.
			add_filter( 'efml_external_file_infos', '__return_empty_array', 999 );
			add_filter( 'efml_external_files_infos', '__return_empty_array', 999 );
			$this->assertStringContainsString( '1 file has been imported', $this->import( array( $attachment_id ) ) );
			$this->assert_real_file( $attachment_id );

			// it has another path in the same directory.
			$new_path = get_post_meta( $attachment_id, '_wp_attached_file', true );
			$this->assertNotSame( $path, $new_path );
			$this->assertSame( dirname( $path ), dirname( $new_path ) );
			$this->assertSame( 'image/jpeg', wp_get_image_mime( get_attached_file( $attachment_id ) ) );
			$new_metadata = wp_get_attachment_metadata( $attachment_id );
			$this->assertSame( $new_path, $new_metadata['file'] );
			$this->assertSame( $metadata['width'], $new_metadata['width'] );
			$this->assertNotEmpty( $new_metadata['sizes'] );
			$this->assertSame( isset( $metadata['original_image'] ), isset( $new_metadata['original_image'] ) );
			if ( isset( $new_metadata['original_image'] ) ) {
				$this->assertStringEndsWith( '-scaled.jpg', $new_path );
				$this->assertSame( 'image/jpeg', wp_get_image_mime( (string) wp_get_original_image_path( $attachment_id ) ) );
			}

			// the files of the other file are unchanged, the copies on the external source are deleted.
			foreach ( $names as $name ) {
				$this->assertSame( 'other file', file_get_contents( $directory . $name ), $name );
			}
			$this->assertEmpty( glob( $this->export_directory . '*' ) );
		}
	}

	/**
	 * Test an exported file, whose original path is unknown: it is saved in the actual directory.
	 *
	 * @return void
	 */
	public function test_exported_file_with_unknown_path(): void {
		$attachment_id = $this->create_image();
		$this->assertTrue( Export::get_instance()->export_file( $attachment_id ) );
		New_Uploads::get_instance()->finish();
		delete_post_meta( $attachment_id, \ExternalFilesInMediaLibrary\ExternalFiles\Local_Urls::META );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'guid' => 'https://example.net/1' ), array( 'ID' => $attachment_id ) );
		clean_post_cache( $attachment_id );
		$this->assertSame( '', \ExternalFilesInMediaLibrary\ExternalFiles\Restore::get_instance()->get_original_paths( $attachment_id )['file'] );

		$this->assertStringContainsString( '1 file has been imported', $this->import( array( $attachment_id ) ) );
		$this->assert_real_file( $attachment_id );
		$this->assertStringStartsWith( ltrim( wp_upload_dir()['subdir'], '/' ) . '/efml-real-', get_post_meta( $attachment_id, '_wp_attached_file', true ) );
	}

	/**
	 * Test external files via HTTP, without and with credentials: they are downloaded and not exported afterward.
	 *
	 * @return void
	 */
	public function test_externally_hosted_files(): void {
		foreach ( array( false, true ) as $with_credentials ) {
			// use the export settings after the import, as it is a request of its own.
			$this->assertTrue( Import::get_instance()->add_url( self::get_test_file( 'pdf', 'http' ) ) );
			$external_file_obj = Files::get_instance()->get_file_by_url( self::get_test_file( 'pdf', 'http' ) );
			$this->assertInstanceOf( \ExternalFilesInMediaLibrary\ExternalFiles\File::class, $external_file_obj );
			$attachment_id = $external_file_obj->get_id();
			$external_file_obj->set_is_local_saved( false );
			if ( $with_credentials ) {
				$external_file_obj->set_fields(
					array(
						'login'    => array( 'value' => 'user' ),
						'password' => array( 'value' => 'secret' ),
					)
				);
				$this->assertFalse( $external_file_obj->get_protocol_handler_obj()->can_change_hosting() );
				$this->assertFalse( $external_file_obj->switch_to_local() );
			}
			New_Uploads::get_instance()->finish();

			// import it.
			$this->assertNotEmpty( $this->get_action( $attachment_id ) );
			$this->import( array( $attachment_id ) );
			$this->assert_real_file( $attachment_id );
			wp_delete_attachment( $attachment_id, true );
		}
	}

	/**
	 * Test a file, which not everyone could load: the dialog shows, that everyone could load it afterward.
	 *
	 * @return void
	 */
	public function test_restricted_file(): void {
		$attachment_id = $this->create_dropbox_image();
		$this->assertStringNotContainsString( 'everyone can load it', $this->get_action( $attachment_id ) );
		update_option( Access_Rules::OPTION, Access_Rules::MODE_USERS );
		$this->assertTrue( Access_Rules::get_instance()->is_restricted( $attachment_id ) );
		$this->assertStringContainsString( 'everyone can load it', $this->get_action( $attachment_id ) );
	}

	/**
	 * Test the message of the bulk action for files, which could not be imported.
	 *
	 * @return void
	 */
	public function test_bulk_action_with_skipped_files(): void {
		$message = $this->import( array( $this->create_image(), $this->create_dropbox_image(), $this->create_image() ) );
		$this->assertStringContainsString( '1 file has been imported', $message );
		$this->assertStringContainsString( '2 files have been skipped', $message );
	}

	/**
	 * Test files, which could not be imported as real files.
	 *
	 * @return void
	 */
	public function test_not_supported_files(): void {
		// files taken over from another offload plugin.
		$attachment_id = $this->create_dropbox_image();
		update_post_meta( $attachment_id, Migrations::BACKUP_META, array( 'attached_file' => 'image.jpg' ) );
		$this->assertEmpty( $this->get_action( $attachment_id ) );

		// files of the central media library and lists of URLs.
		$this->assertFalse( ( new \ExternalFilesInMediaLibrary\Services\Multisite\Protocol( 'https://example.com/image.jpg' ) )->can_be_real_file() );
		$this->assertFalse( ( new \ExternalFilesInMediaLibrary\Services\Url_List\Protocol( 'https://example.com/list.csv' ) )->can_be_real_file() );
	}
}
