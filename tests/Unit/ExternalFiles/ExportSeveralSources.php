<?php
/**
 * Tests for the export of files to several external sources.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Sizes;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Services\Local;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the export of files to several external sources.
 */
class ExportSeveralSources extends externalFilesTests {

	/**
	 * The base directory of the export targets.
	 *
	 * @var string
	 */
	private string $base = '';

	/**
	 * The directory of the main export source.
	 *
	 * @var string
	 */
	private string $main_dir = '';

	/**
	 * The directory of the further export source.
	 *
	 * @var string
	 */
	private string $further_dir = '';

	/**
	 * The term ID of the main export source.
	 *
	 * @var int
	 */
	private int $main_term = 0;

	/**
	 * The term ID of the further export source.
	 *
	 * @var int
	 */
	private int $further_term = 0;

	/**
	 * Prepare two local external sources with enabled export.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		// use an administrator.
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user    = get_user_by( 'id', $user_id );
		$user->add_cap( 'efml_cap_tools_export' );
		$user->add_cap( EFML_CAP_NAME );
		wp_set_current_user( $user_id );

		// create the directories.
		$this->base        = trailingslashit( get_temp_dir() ) . 'efml-several-' . uniqid() . '/';
		$this->main_dir    = $this->base . 'main/';
		$this->further_dir = $this->base . 'further/';
		wp_mkdir_p( $this->main_dir );
		wp_mkdir_p( $this->further_dir );
		add_filter( 'efml_file_base', array( $this, 'get_base' ) );

		// use the export object of the local service.
		if ( false === has_filter( 'efml_export_object', array( Local::get_instance(), 'change_export_object' ) ) ) {
			add_filter( 'efml_export_object', array( Local::get_instance(), 'change_export_object' ) );
		}

		// set the options for the export.
		update_option( 'efml_directory_listing_used', 1 );
		update_option( 'eml_export', 1 );
		update_option( 'eml_export_local_files', 0 );
		update_option( 'eml_export_do_not_delete_local_files', 0 );
		update_option( 'eml_export_folders', 0 );
		update_option( 'eml_export_in_background', 0 );
		update_option( 'eml_export_main_source', 0 );

		// create the external sources: the first one with enabled export is the main export source.
		$this->main_term    = $this->add_source( $this->main_dir, 'Main' );
		$this->further_term = $this->add_source( $this->further_dir, 'Further' );
		Export::get_instance()->set_state_for_term( $this->main_term, 1 );
		Export::get_instance()->set_state_for_term( $this->further_term, 1 );

		// remove the local files after the export, like the request does it.
		if ( false === has_filter( 'wp_update_attachment_metadata', array( Export::get_instance(), 'update_attachment_metadata' ) ) ) {
			add_filter( 'wp_update_attachment_metadata', array( Export::get_instance(), 'update_attachment_metadata' ), 10, 2 );
		}
	}

	/**
	 * Remove the directories.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_filter( 'efml_file_base', array( $this, 'get_base' ) );
		Helper::delete_directory_recursively( $this->base );
		parent::tear_down();
	}

	/**
	 * Return the base directory for local files.
	 *
	 * @return string
	 */
	public function get_base(): string {
		return $this->base;
	}

	/**
	 * Add a local external source with the given directory.
	 *
	 * @param string $directory The directory.
	 * @param string $name      The name.
	 *
	 * @return int
	 */
	private function add_source( string $directory, string $name ): int {
		$term_id = Taxonomy::get_instance()->add( 'local', 'file://' . $directory, array( 'path' => array( 'value' => $directory ) ) );
		wp_update_term( $term_id, Taxonomy::get_instance()->get_name(), array( 'name' => $name ) );
		update_term_meta( $term_id, 'path', 'file://' . $directory );
		update_term_meta( $term_id, 'efml_export_url', 'https://example.com/' . strtolower( $name ) . '/' );
		return $term_id;
	}

	/**
	 * Create an image with the given dimensions and add it to the media library.
	 *
	 * @param int $width  The width.
	 * @param int $height The height.
	 *
	 * @return int
	 */
	private function add_image( int $width, int $height ): int {
		$source = $this->base . 'image-' . uniqid() . '.jpg';
		$image  = imagecreatetruecolor( $width, $height );
		imagefill( $image, 0, 0, imagecolorallocate( $image, 200, 50, 50 ) );
		imagejpeg( $image, $source );
		return self::factory()->attachment->create_upload_object( $source );
	}

	/**
	 * Test the main export source as first source in the order of the usable export sources.
	 *
	 * @return void
	 */
	public function test_main_source_is_set(): void {
		$this->assertEquals( $this->main_term, Export::get_instance()->get_main_export_source() );
		$this->assertCount( 2, Export::get_instance()->get_usable_export_terms() );
	}

	/**
	 * Test the export of a file to two external sources: it exists on both and is assigned to the main export source.
	 *
	 * @return void
	 */
	public function test_export_to_two_sources(): void {
		$attachment_id = self::factory()->attachment->create_upload_object( Helper::get_plugin_path() . 'tests/Data/example.pdf' );
		$name          = basename( (string) get_attached_file( $attachment_id, true ) );

		$this->assertTrue( Export::get_instance()->export_file( $attachment_id ) );

		// the file exists on both external sources.
		$this->assertFileExists( $this->main_dir . $name );
		$this->assertFileExists( $this->further_dir . $name );

		// both are saved as external sources of the file.
		$sources = array_map( 'absint', (array) get_post_meta( $attachment_id, 'efml_export_sources', true ) );
		sort( $sources );
		$expected = array( $this->main_term, $this->further_term );
		sort( $expected );
		$this->assertEquals( $expected, $sources );

		// the file is assigned to the main export source and uses its URL.
		$terms = wp_get_object_terms( $attachment_id, Taxonomy::get_instance()->get_name(), array( 'fields' => 'ids' ) );
		$this->assertEquals( array( $this->main_term ), array_map( 'absint', (array) $terms ) );
		$this->assertStringContainsString( $this->main_dir, Files::get_instance()->get_file( $attachment_id )->get_url( true ) );
	}

	/**
	 * Test the export to two external sources, if the local files are kept.
	 *
	 * @return void
	 */
	public function test_export_to_two_sources_with_local_files_kept(): void {
		update_option( 'eml_export_do_not_delete_local_files', 1 );
		$attachment_id = self::factory()->attachment->create_upload_object( Helper::get_plugin_path() . 'tests/Data/example.pdf' );
		$local         = (string) get_attached_file( $attachment_id, true );

		$this->assertTrue( Export::get_instance()->export_file( $attachment_id ) );
		$this->assertFileExists( $this->main_dir . basename( $local ) );
		$this->assertFileExists( $this->further_dir . basename( $local ) );
		$this->assertFileExists( $local );
	}

	/**
	 * Test the export of the sizes of an image to two external sources.
	 *
	 * @return void
	 */
	public function test_export_sizes_to_two_sources(): void {
		$attachment_id = $this->add_image( 1200, 900 );

		$this->assertTrue( Export::get_instance()->export_file( $attachment_id ) );

		// the sizes are saved for both external sources.
		$data = Sizes::get_instance()->get_data( $attachment_id );
		$this->assertNotEmpty( $data['terms'][ $this->main_term ] ?? array() );
		$this->assertNotEmpty( $data['terms'][ $this->further_term ] ?? array() );

		// their files exist on both external sources.
		foreach ( array( $this->main_dir, $this->further_dir ) as $directory ) {
			$this->assertNotEmpty( glob( $directory . '*-150x150.jpg' ), 'The thumbnail is missing in ' . $directory );
		}
	}

	/**
	 * Test the sizes of an image exported to two external sources: the sizes of the main export source are used, as
	 * the image is delivered from it (e.g. by the proxy).
	 *
	 * @return void
	 */
	public function test_sizes_of_main_source_are_used(): void {
		$attachment_id = $this->add_image( 1200, 900 );

		$this->assertTrue( Export::get_instance()->export_file( $attachment_id ) );

		// the main external source of the sizes is the one of the file.
		$data = Sizes::get_instance()->get_data( $attachment_id );
		$this->assertEquals( $this->main_term, $data['main'] );

		// the URLs of the used sizes point to the main export source.
		$sizes = Sizes::get_instance()->get_sizes( $attachment_id );
		$this->assertNotEmpty( $sizes );
		foreach ( $sizes as $size ) {
			$this->assertStringContainsString( $this->main_dir, (string) $size['url'] );
		}

		// the proxy loads an exported size with the protocol of the file into its cache.
		$external_file_obj = Files::get_instance()->get_file( $attachment_id );
		$thumbnail         = Sizes::get_instance()->find_size( $attachment_id, 'thumbnail' );
		$this->assertNotEmpty( $thumbnail );
		$dimensions = array( absint( $thumbnail['width'] ), absint( $thumbnail['height'] ) );
		$this->assertTrue( Sizes::get_instance()->cache_size( $external_file_obj, $dimensions ) );
		$this->assertFileExists( $external_file_obj->get_cache_file( $dimensions ) );
	}

	/**
	 * Test the export, if it fails on the main export source: nothing is exported and the file stays local.
	 *
	 * @return void
	 */
	public function test_export_fails_on_main_source(): void {
		$attachment_id = self::factory()->attachment->create_upload_object( Helper::get_plugin_path() . 'tests/Data/example.pdf' );
		$local         = (string) get_attached_file( $attachment_id, true );

		// let the copy to the main export source fail: a directory uses the name of the file there.
		wp_mkdir_p( $this->main_dir . basename( $local ) );

		$this->assertFalse( Export::get_instance()->export_file( $attachment_id ) );
		$this->assertFalse( Files::get_instance()->get_file( $attachment_id )->is_valid() );
		$this->assertFileExists( $local );
		$this->assertFileDoesNotExist( $this->further_dir . basename( $local ) );
	}

	/**
	 * Test the export, if it fails on the further export source: the file is exported to the main export source.
	 *
	 * @return void
	 */
	public function test_export_fails_on_further_source(): void {
		$attachment_id = self::factory()->attachment->create_upload_object( Helper::get_plugin_path() . 'tests/Data/example.pdf' );
		$name          = basename( (string) get_attached_file( $attachment_id, true ) );

		// let the copy to the further export source fail.
		wp_mkdir_p( $this->further_dir . $name );

		$this->assertTrue( Export::get_instance()->export_file( $attachment_id ) );
		$this->assertFileExists( $this->main_dir . $name );
		$this->assertEquals( array( $this->main_term ), array_map( 'absint', (array) get_post_meta( $attachment_id, 'efml_export_sources', true ) ) );
	}

	/**
	 * Test the export, if it is prevented for the main export source (e.g. by its file size limit): the file is
	 * exported to the further export source and assigned to it.
	 *
	 * @return void
	 */
	public function test_export_prevented_on_main_source(): void {
		$main_term = $this->main_term;
		$prevent   = static function ( bool $prevent, $external_file_obj, int $term_id ) use ( $main_term ): bool {
			return $prevent || $main_term === $term_id;
		};
		add_filter( 'efml_prevent_export_on_service', $prevent, 10, 3 );

		$attachment_id = self::factory()->attachment->create_upload_object( Helper::get_plugin_path() . 'tests/Data/example.pdf' );
		$name          = basename( (string) get_attached_file( $attachment_id, true ) );
		$result        = Export::get_instance()->export_file( $attachment_id );
		remove_filter( 'efml_prevent_export_on_service', $prevent );

		$this->assertTrue( $result );
		$this->assertFileDoesNotExist( $this->main_dir . $name );
		$this->assertFileExists( $this->further_dir . $name );
		$terms = wp_get_object_terms( $attachment_id, Taxonomy::get_instance()->get_name(), array( 'fields' => 'ids' ) );
		$this->assertEquals( array( $this->further_term ), array_map( 'absint', (array) $terms ) );
	}
}
