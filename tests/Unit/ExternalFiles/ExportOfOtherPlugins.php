<?php
/**
 * Tests for the export of files, which other plugins upload or import (e.g. forms in the frontend, mass imports).
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\ExternalFiles\Access_Rules;
use ExternalFilesInMediaLibrary\ExternalFiles\Attachment_Tasks;
use ExternalFilesInMediaLibrary\ExternalFiles\Delayed_Uploads;
use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Local_Copies;
use ExternalFilesInMediaLibrary\ExternalFiles\New_Uploads;
use ExternalFilesInMediaLibrary\ExternalFiles\Upload_Directories;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\LocalExportTrait;

/**
 * Object to test the export of files of other plugins.
 *
 * Runs in separate processes, as other tests define constants like "EFML_URL_IMPORT_RUNNING", which prevent the export.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class ExportOfOtherPlugins extends externalFilesTests {
	use LocalExportTrait;

	/**
	 * The directory in the uploads directory, which another plugin uses at the moment.
	 *
	 * @var string
	 */
	private string $directory = '';

	/**
	 * Prepare the test environment for each test: an external source with enabled export.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$this->enable_export();

		// delete the local files at the end of the request, like on a website.
		remove_filter( 'efml_export_delete_local_files_later', '__return_false' );
	}

	/**
	 * Clean up after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_filter( 'upload_dir', array( $this, 'change_upload_dir' ) );
		foreach ( array( 'form-plugin', 'protected-plugin' ) as $directory ) {
			Helper::delete_directory_recursively( wp_get_upload_dir()['basedir'] . '/' . $directory );
		}
		$this->disable_local_export();
		parent::tear_down();
	}

	/**
	 * Enable the export with the given settings.
	 *
	 * @param array<string,mixed> $options The settings.
	 *
	 * @return void
	 */
	private function enable_export( array $options = array() ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->enable_local_export( $options );
		Export::get_instance()->init();
		wp_set_current_user( 0 );
	}

	/**
	 * Change the uploads directory like other plugins do it during their uploads.
	 *
	 * @param array<string,mixed> $upload_dir The uploads directory.
	 *
	 * @return array<string,mixed>
	 */
	public function change_upload_dir( array $upload_dir ): array {
		$upload_dir['subdir'] = '/' . $this->directory;
		$upload_dir['path']   = $upload_dir['basedir'] . $upload_dir['subdir'];
		$upload_dir['url']    = $upload_dir['baseurl'] . $upload_dir['subdir'];
		return $upload_dir;
	}

	/**
	 * Upload a file like another plugin does it.
	 *
	 * @param string $name      The name of the file.
	 * @param string $directory The own directory of the plugin in the uploads directory (empty for the normal one).
	 *
	 * @return array{file: string, url: string, type: string}
	 */
	private function upload( string $name, string $directory = '' ): array {
		// create the file.
		$tmp_file = get_temp_dir() . uniqid( 'efml' );
		if ( str_ends_with( $name, '.jpg' ) ) {
			imagejpeg( imagecreatetruecolor( 1200, 900 ), $tmp_file );
		} else {
			copy( UNIT_TESTS_DATA_PLUGIN_DIR . 'example.pdf', $tmp_file );
		}

		// upload it.
		$this->directory = $directory;
		if ( '' !== $directory ) {
			add_filter( 'upload_dir', array( $this, 'change_upload_dir' ) );
		}
		$file   = array(
			'name'     => $name,
			'tmp_name' => $tmp_file,
			'error'    => 0,
			'size'     => filesize( $tmp_file ),
			'type'     => '',
		);
		$upload = wp_handle_sideload( $file, array( 'test_form' => false ) );
		remove_filter( 'upload_dir', array( $this, 'change_upload_dir' ) );
		$this->assertArrayNotHasKey( 'error', $upload );
		return $upload;
	}

	/**
	 * Add an uploaded file to the media library.
	 *
	 * @param array<string,string> $upload        The uploaded file.
	 * @param bool                 $with_metadata True to create its metadata.
	 * @param array<string,string> $post          Additional data of the attachment.
	 *
	 * @return int
	 */
	private function add( array $upload, bool $with_metadata = true, array $post = array() ): int {
		$attachment_id = wp_insert_attachment( array_merge( array( 'post_mime_type' => $upload['type'], 'post_title' => 'test', 'post_status' => 'inherit' ), $post ), $upload['file'] );
		$this->assertIsInt( $attachment_id );
		if ( $with_metadata ) {
			wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );
		}
		return $attachment_id;
	}

	/**
	 * Return whether the given file has been exported.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return bool
	 */
	private function is_exported( int $attachment_id ): bool {
		return Files::get_instance()->get_file( $attachment_id )->is_valid();
	}

	/**
	 * Simulate the end of the request.
	 *
	 * @return void
	 */
	private function end_request(): void {
		New_Uploads::get_instance()->finish();
		( new \ReflectionProperty( Export::class, 'uploads' ) )->setValue( Export::get_instance(), array() );
	}

	/**
	 * Test that the local files of an upload are available until the end of the request.
	 *
	 * @return void
	 */
	public function test_local_files_are_deleted_at_the_end_of_the_request(): void {
		foreach ( array( 'request.pdf', 'request.jpg' ) as $name ) {
			$upload        = $this->upload( $name );
			$attachment_id = $this->add( $upload );

			// test 1: it is exported right away, but other plugins could still work with the local file.
			$this->assertTrue( $this->is_exported( $attachment_id ) );
			$this->assertNotSame( $upload['url'], wp_get_attachment_url( $attachment_id ) );
			$this->assertFileExists( $upload['file'] );
			$this->assertSame( $upload['file'], get_attached_file( $attachment_id ) );
			$files = glob( dirname( $upload['file'] ) . '/request*' );
			$this->assertNotEmpty( $files );

			// test 2: all local files are deleted at the end of the request.
			$this->end_request();
			foreach ( $files as $file ) {
				$this->assertFileDoesNotExist( $file );
			}
			$this->assertNotSame( $upload['file'], get_attached_file( $attachment_id ) );
			$this->assertTrue( $this->is_exported( $attachment_id ) );
		}
	}

	/**
	 * Test that new sizes, which another plugin creates in the request of the upload, are exported and deleted, too.
	 *
	 * @return void
	 */
	public function test_sizes_created_again_in_the_same_request(): void {
		add_filter( 'efml_local_work_allowed', '__return_true' );
		$upload        = $this->upload( 'again.jpg' );
		$attachment_id = $this->add( $upload );
		$this->assertTrue( $this->is_exported( $attachment_id ) );

		// create the sizes again with an additional one.
		add_image_size( 'efml-test', 500, 500, true );
		$file = wp_get_original_image_path( $attachment_id );
		$this->assertIsString( $file );
		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $file ) );
		\ExternalFilesInMediaLibrary\ExternalFiles\Local_Work::get_instance()->close_all();
		$this->end_request();
		remove_image_size( 'efml-test' );

		$this->assertFileExists( $this->export_directory . 'again-500x500.jpg' );
		$this->assertArrayHasKey( 'efml-test', \ExternalFilesInMediaLibrary\ExternalFiles\Sizes::get_instance()->get_sizes( $attachment_id ) );
		$this->assertEmpty( glob( dirname( $upload['file'] ) . '/again*' ) );
	}

	/**
	 * Test that the local files could be deleted right after the export via hook.
	 *
	 * @return void
	 */
	public function test_local_files_could_be_deleted_right_away(): void {
		add_filter( 'efml_export_delete_local_files_later', '__return_false' );
		$upload = $this->upload( 'now.pdf' );
		$this->assertTrue( $this->is_exported( $this->add( $upload ) ) );
		$this->assertFileDoesNotExist( $upload['file'] );
	}

	/**
	 * Test that the number of kept local files is limited during mass imports.
	 *
	 * @return void
	 */
	public function test_number_of_kept_files_is_limited(): void {
		$upload        = $this->upload( 'mass.pdf' );
		$attachment_id = $this->add( $upload );
		$this->assertFileExists( $upload['file'] );
		for ( $i = 1; $i <= 100; $i++ ) {
			New_Uploads::get_instance()->add( 900000 + $i );
			$this->assertTrue( New_Uploads::get_instance()->delete_later( 900000 + $i, array(), array(), 'not-existing.pdf' ) );
		}
		$this->assertFileDoesNotExist( $upload['file'] );
		$this->assertFalse( New_Uploads::get_instance()->is_waiting_for_deletion( $attachment_id ) );
	}

	/**
	 * Test that nothing is deleted, if the file is not an exported file anymore at the end of the request.
	 *
	 * @return void
	 */
	public function test_local_files_of_changed_attachments_are_kept(): void {
		$upload        = $this->upload( 'changed.pdf' );
		$attachment_id = $this->add( $upload );
		delete_post_meta( $attachment_id, 'eml_exported_file' );
		$this->end_request();
		$this->assertFileExists( $upload['file'] );
		wp_delete_file( $upload['file'] );
	}

	/**
	 * Test that files in the own directories of other plugins are exported, but keep their local files.
	 *
	 * @return void
	 */
	public function test_files_in_own_directories_keep_their_local_files(): void {
		// test 1: right after the upload.
		$upload        = $this->upload( 'form.jpg', 'form-plugin/123' );
		$attachment_id = $this->add( $upload );
		$this->end_request();
		$this->assertTrue( $this->is_exported( $attachment_id ) );
		$this->assertFileExists( $upload['file'] );
		$this->assertGreaterThan( 1, count( (array) glob( dirname( $upload['file'] ) . '/form*.jpg' ) ) );

		// test 2: they are not offered as local copies, which could be deleted.
		$this->assertFalse( Local_Copies::get_instance()->has_local_copy( $attachment_id ) );

		// test 3: during a later export.
		$upload = $this->upload( 'later.pdf', 'form-plugin/123' );
		update_option( 'eml_export', 0 );
		$attachment_id = $this->add( $upload );
		$this->end_request();
		update_option( 'eml_export', 1 );
		$this->assertTrue( Export::get_instance()->export_file( $attachment_id ) );
		$this->assertFileExists( $upload['file'] );

		// test 4: they are deleted with their attachment.
		wp_delete_attachment( $attachment_id, true );
		$this->assertFileDoesNotExist( $upload['file'] );

		// test 5: it could be changed via hook.
		add_filter( 'efml_export_keep_local_files', '__return_false' );
		$upload = $this->upload( 'hook.pdf', 'form-plugin/123' );
		$this->add( $upload );
		$this->end_request();
		$this->assertFileDoesNotExist( $upload['file'] );
	}

	/**
	 * Test which directories are used for the media library.
	 *
	 * @return void
	 */
	public function test_media_directories(): void {
		$directories = Upload_Directories::get_instance();
		$base        = wp_get_upload_dir()['basedir'];
		foreach ( array( '', '/', '/2026/12', '/2026/12/25' ) as $directory ) {
			$this->assertTrue( $directories->is_media_directory( $base . $directory ), $directory );
		}
		foreach ( array( '/forminator/1', '/2026', '/form/2026/12', '/2026/12/form', '-other', '/../2026/12' ) as $directory ) {
			$this->assertFalse( $directories->is_media_directory( $base . $directory ), $directory );
		}
		$this->assertFalse( $directories->is_media_directory( get_temp_dir() ) );

		// a directory, which is used for all uploads of the website.
		$this->directory = 'media/2026/12';
		add_filter( 'upload_dir', array( $this, 'change_upload_dir' ) );
		wp_upload_dir( null, false, true );
		$directories->save_default();
		remove_filter( 'upload_dir', array( $this, 'change_upload_dir' ) );
		$this->assertTrue( $directories->is_media_directory( $base . '/media/2025/01' ) );
		$this->assertTrue( $directories->is_media_directory( $base . '/media' ) );
		$this->assertTrue( $directories->is_media_directory( $base . '/2025/01' ) );
		$this->assertFalse( $directories->is_media_directory( $base . '/media-forms' ) );
	}

	/**
	 * Test that the names of files in other directories are not changed and not checked on the external source.
	 *
	 * @return void
	 */
	public function test_names_in_other_directories_are_not_changed(): void {
		// count the requests of the external sources.
		$count = 0;
		add_filter(
			'efml_export_check_filename_on_target',
			static function ( $result ) use ( &$count ) {
				++$count;
				return $result;
			}
		);
		copy( UNIT_TESTS_DATA_PLUGIN_DIR . 'example.pdf', $this->export_directory . 'offer.pdf' );
		$directory = wp_get_upload_dir()['basedir'] . '/form-plugin';
		wp_mkdir_p( $directory );

		// test 1: other directories and temporary files.
		$this->assertSame( 'offer.pdf', wp_unique_filename( $directory, 'offer.pdf' ) );
		wp_delete_file( wp_tempnam( 'offer.pdf' ) );
		$this->assertSame( 0, $count );

		// test 2: the media library still uses unique names.
		$this->assertSame( 'offer-1.pdf', wp_unique_filename( wp_upload_dir()['path'], 'offer.pdf' ) );
		$this->assertGreaterThan( 0, $count );
	}

	/**
	 * Test that files with the same name do not replace each other on the external source.
	 *
	 * @return void
	 */
	public function test_same_names_in_own_directories(): void {
		$first  = $this->add( $this->upload( 'photo.jpg', 'form-plugin/1' ) );
		$second = $this->add( $this->upload( 'photo.jpg', 'form-plugin/2' ) );
		$this->end_request();
		$this->assertTrue( $this->is_exported( $first ) );
		$this->assertTrue( $this->is_exported( $second ) );
		$this->assertFileExists( $this->export_directory . 'photo.jpg' );
		$this->assertFileExists( $this->export_directory . $second . '/photo.jpg' );
		$this->assertFileExists( $this->export_directory . $second . '/photo-300x225.jpg' );

		// the second one is deleted there without the first one.
		wp_delete_attachment( $second, true );
		$this->assertFileDoesNotExist( $this->export_directory . $second . '/photo.jpg' );
		$this->assertFileExists( $this->export_directory . 'photo.jpg' );
	}

	/**
	 * Return rules of directories and whether they protect a PDF.
	 *
	 * @return array<string,array{0: string, 1: bool}>
	 */
	public static function get_rules(): array {
		return array(
			'deny from all'          => array( 'deny from all', true ),
			'require all denied'     => array( "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>", true ),
			'password'               => array( "AuthType Basic\nRequire valid-user", true ),
			'forbidden'              => array( "RewriteEngine On\nRewriteRule .* - [F,L]", true ),
			'script'                 => array( "RewriteEngine On\nRewriteCond %{REQUEST_FILENAME} -s\nRewriteRule ^(.*)$ /index.php?download=$1 [QSA,L]", true ),
			'files pdf'              => array( "<FilesMatch \"\\.(pdf|zip)$\">\nDeny from all\n</FilesMatch>", true ),
			'only php'               => array( "<Files *.php>\ndeny from all\n</Files>", false ),
			'only php as expression' => array( "<Files ~ \"\\.(php|phtml)$\">\nRequire all denied\n</Files>\n<FilesMatch \"\\.ph(p|ar)$\">\ndeny from all\n</FilesMatch>", false ),
			'images via script'      => array( "RewriteEngine On\nRewriteRule (?i).*(\\.jpe?g|\\.png)$ /webp.php [L]", false ),
			'without index'          => array( "Options -Indexes\n# deny from all", false ),
			'empty'                  => array( '', false ),
		);
	}

	/**
	 * Test the detection of protected directories.
	 *
	 * @dataProvider get_rules
	 *
	 * @param string $rules     The content of the .htaccess.
	 * @param bool   $protected True, if the file is protected.
	 *
	 * @return void
	 */
	public function test_protected_directories_are_detected( string $rules, bool $protected ): void {
		$directory = wp_get_upload_dir()['basedir'] . '/protected-plugin';
		wp_mkdir_p( $directory );
		file_put_contents( $directory . '/.htaccess', $rules ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$attachment_id = $this->add( $this->upload( 'ebook.pdf', 'protected-plugin/2026/12' ) );
		$this->assertSame( $protected, Upload_Directories::get_instance()->is_protected( $attachment_id ) );
		$this->assertSame( ! $protected, $this->is_exported( $attachment_id ) );
		$this->assertSame( ! $protected, file_exists( $this->export_directory . 'ebook.pdf' ) );
	}

	/**
	 * Test that protected files are exported to external sources, which protect them, too.
	 *
	 * @return void
	 */
	public function test_protected_files_need_protected_source(): void {
		$directory = wp_get_upload_dir()['basedir'] . '/protected-plugin';
		wp_mkdir_p( $directory );
		file_put_contents( $directory . '/.htaccess', 'deny from all' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$attachment_id = $this->add( $this->upload( 'ebook.pdf', 'protected-plugin' ) );
		$file          = Files::get_instance()->get_file( $attachment_id );
		$directories   = Upload_Directories::get_instance();

		// test 1: public external source.
		$this->assertFalse( Export::get_instance()->is_exportable( $attachment_id ) );
		$this->assertNotEmpty( Export::get_instance()->get_prevent_reason( $file ) );
		ob_start();
		do_action( 'efml_table_column_local_file', $attachment_id );
		$this->assertStringContainsString( 'dashicons-lock', (string) ob_get_clean() );

		// test 2: only the access via the website is restricted.
		Access_Rules::get_instance()->set_source_rule( $this->export_term_id, Access_Rules::MODE_USERS );
		$this->assertTrue( $directories->prevent_export_on_service( false, $file, $this->export_term_id ) );

		// test 3: the direct access is prevented, too (the local service does not support it, so change the result).
		$allow = new class( $this->export_term_id ) {
			public function __construct( private int $term_id ) {}
			public function get_object( mixed $listing_obj ): object {
				return new class() extends \ExternalFilesInMediaLibrary\Services\Service_Base {
					public function get_export_object(): \ExternalFilesInMediaLibrary\ExternalFiles\Export_Base|false {
						return new class() extends \ExternalFilesInMediaLibrary\ExternalFiles\Export_Base {
							public static function get_instance(): self {
								return new self();
							}
							public function __construct() {}
							public function export_file( int $attachment_id, string $target, array $credentials ): string|bool {
								return false;
							}
							public function delete_exported_file( string $url, array $credentials, int $attachment_id ): bool {
								return false;
							}
							public function supports_private_files(): bool {
								return true;
							}
						};
					}
				};
			}
		};
		update_term_meta( $this->export_term_id, 'efml_export_private', 1 );
		add_filter( 'efml_export_object', array( $allow, 'get_object' ) );
		$this->assertFalse( $directories->prevent_export_on_service( false, $file, $this->export_term_id ) );
		$this->assertFalse( $directories->prevent_export( false, $file ) );

		// test 4: everyone could load it via the website.
		Access_Rules::get_instance()->set_source_rule( $this->export_term_id, Access_Rules::MODE_PUBLIC );
		$this->assertTrue( $directories->prevent_export_on_service( false, $file, $this->export_term_id ) );
	}

	/**
	 * Test that metadata, which are no array, do not result in an error and are not changed.
	 *
	 * @return void
	 */
	public function test_invalid_metadata(): void {
		$attachment_id = $this->add( $this->upload( 'invalid.pdf' ) );
		foreach ( array( false, '', null ) as $value ) {
			wp_update_attachment_metadata( $attachment_id, $value );
			$this->assertSame( $value, apply_filters( 'wp_update_attachment_metadata', $value, $attachment_id ) );
		}

		// the metadata of files, which are not exported, are not changed.
		update_option( 'eml_export', 0 );
		$this->assertFalse( Export::get_instance()->export_file_by_upload( false, $attachment_id ) );
	}

	/**
	 * Test that uploads are exported, if an import removes all actions for new attachments (like WP All Import).
	 *
	 * @return void
	 */
	public function test_import_without_actions_for_attachments(): void {
		remove_all_actions( 'add_attachment' );
		$this->assertTrue( $this->is_exported( $this->add( $this->upload( 'import.jpg' ) ) ) );
	}

	/**
	 * Test that files, whose metadata are created in a later request, are exported then.
	 *
	 * @return void
	 */
	public function test_metadata_in_later_request(): void {
		$upload        = $this->upload( 'later.jpg' );
		$attachment_id = $this->add( $upload, false );
		$this->end_request();
		$this->assertFalse( $this->is_exported( $attachment_id ) );
		$this->assertTrue( Delayed_Uploads::get_instance()->is_waiting_for_metadata( $attachment_id ) );

		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );
		$this->assertTrue( $this->is_exported( $attachment_id ) );
		$this->assertFalse( Delayed_Uploads::get_instance()->is_waiting( $attachment_id ) );
		$this->assertFalse( Delayed_Uploads::get_instance()->is_waiting_for_metadata( $attachment_id ) );
		$this->assertFileExists( $this->export_directory . 'later-300x225.jpg' );
	}

	/**
	 * Test that files, whose metadata are never created, are exported without them.
	 *
	 * @return void
	 */
	public function test_missing_metadata(): void {
		$attachment_id = $this->add( $this->upload( 'without.pdf' ), false );
		$this->end_request();

		// test 1: it waits 15 minutes.
		$this->assertGreaterThan( time() + 14 * MINUTE_IN_SECONDS, wp_next_scheduled( Attachment_Tasks::DELAYED_UPLOADS_HOOK ) );
		update_post_meta( $attachment_id, Delayed_Uploads::META, time() - 10 * MINUTE_IN_SECONDS );
		Attachment_Tasks::get_instance()->process_delayed_uploads();
		$this->assertFalse( $this->is_exported( $attachment_id ) );

		// test 2: afterward it is exported.
		update_post_meta( $attachment_id, Delayed_Uploads::META, time() - 16 * MINUTE_IN_SECONDS );
		Attachment_Tasks::get_instance()->process_delayed_uploads();
		$this->assertTrue( $this->is_exported( $attachment_id ) );
		$this->assertFalse( Delayed_Uploads::get_instance()->is_waiting_for_metadata( $attachment_id ) );
	}

	/**
	 * Test that files without metadata do not wait, if they should not be exported.
	 *
	 * @return void
	 */
	public function test_files_which_do_not_wait_for_metadata(): void {
		$delayed_uploads = Delayed_Uploads::get_instance();

		// files of importers and updates, which WordPress deletes later.
		$import  = $this->add( $this->upload( 'import.pdf' ), false, array( 'context' => 'import' ) );
		$private = $this->add( $this->upload( 'private.pdf' ), false, array( 'post_status' => 'private' ) );

		// attachments with the same file (e.g. translations).
		$upload    = $this->upload( 'same.pdf' );
		$original  = $this->add( $upload, false );
		$duplicate = $this->add( $upload, false );

		// a deleted attachment.
		$deleted = $this->add( $this->upload( 'deleted.pdf' ), false );
		wp_delete_attachment( $deleted, true );

		$this->end_request();
		foreach ( array( $import, $private, $original, $duplicate, $deleted ) as $attachment_id ) {
			$this->assertFalse( $delayed_uploads->is_waiting( $attachment_id ) );
		}

		// nothing waits, if the export is not enabled.
		update_option( 'eml_export', 0 );
		$attachment_id = $this->add( $this->upload( 'disabled.pdf' ), false );
		$this->end_request();
		$this->assertFalse( $delayed_uploads->is_waiting( $attachment_id ) );
	}
}
