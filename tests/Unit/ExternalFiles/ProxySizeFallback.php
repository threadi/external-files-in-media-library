<?php
/**
 * Tests for the sizes, which the proxy creates from the original image.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Sizes;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Services\Local;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the creation of sizes from the original image, if their exported files could not be loaded.
 */
class ProxySizeFallback extends externalFilesTests {

	/**
	 * The base directory.
	 *
	 * @var string
	 */
	private string $base = '';

	/**
	 * The directory of the export source.
	 *
	 * @var string
	 */
	private string $target = '';

	/**
	 * Prepare a local external source with enabled export and the proxy for images.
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

		// create the directory.
		$this->base   = trailingslashit( get_temp_dir() ) . 'efml-proxy-sizes-' . uniqid() . '/';
		$this->target = $this->base . 'target/';
		wp_mkdir_p( $this->target );
		add_filter( 'efml_file_base', array( $this, 'get_base' ) );

		// use the export object of the local service.
		if ( false === has_filter( 'efml_export_object', array( Local::get_instance(), 'change_export_object' ) ) ) {
			add_filter( 'efml_export_object', array( Local::get_instance(), 'change_export_object' ) );
		}

		// set the options for the export and the proxy.
		update_option( 'efml_directory_listing_used', 1 );
		update_option( 'eml_export', 1 );
		update_option( 'eml_export_local_files', 0 );
		update_option( 'eml_export_do_not_delete_local_files', 0 );
		update_option( 'eml_export_folders', 0 );
		update_option( 'eml_export_in_background', 0 );
		update_option( 'eml_export_main_source', 0 );
		update_option( 'eml_images_mode', 'external' );
		update_option( 'eml_images_proxy', 1 );

		// create the external source.
		$term_id = Taxonomy::get_instance()->add( 'local', 'file://' . $this->target, array( 'path' => array( 'value' => $this->target ) ) );
		update_term_meta( $term_id, 'path', 'file://' . $this->target );
		update_term_meta( $term_id, 'efml_export_url', 'https://example.com/target/' );
		Export::get_instance()->set_state_for_term( $term_id, 1 );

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
	 * Export an image and return its external file object, whose original image is in the cache of the proxy.
	 *
	 * @return File
	 */
	private function get_exported_image(): File {
		$source = $this->base . 'image-' . uniqid() . '.jpg';
		$image  = imagecreatetruecolor( 1200, 900 );
		imagefill( $image, 0, 0, imagecolorallocate( $image, 200, 50, 50 ) );
		imagejpeg( $image, $source );
		$attachment_id = self::factory()->attachment->create_upload_object( $source );
		$this->assertTrue( Export::get_instance()->export_file( $attachment_id ) );

		// cache the original image.
		$external_file_obj = Files::get_instance()->get_file( $attachment_id );
		$external_file_obj->add_to_proxy();
		$this->assertFileExists( $external_file_obj->get_cache_file() );
		return $external_file_obj;
	}

	/**
	 * Test an exported size, which could not be loaded from the external source: it is created from the original
	 * image with its dimensions (also cropped).
	 *
	 * @return void
	 */
	public function test_size_is_created_if_exported_size_could_not_be_loaded(): void {
		$external_file_obj = $this->get_exported_image();

		// remove the exported thumbnail on the external source, so it could not be loaded.
		$thumbnail = Sizes::get_instance()->find_size( $external_file_obj->get_id(), 'thumbnail' );
		$this->assertNotEmpty( $thumbnail );
		wp_delete_file( $this->target . $thumbnail['file'] );
		$dimensions = array( absint( $thumbnail['width'] ), absint( $thumbnail['height'] ) );
		$this->assertFalse( Sizes::get_instance()->cache_size( $external_file_obj, $dimensions ) );

		// the size is created from the original image.
		$this->assertTrue( Sizes::get_instance()->create_size_from_original( $external_file_obj, $dimensions ) );
		$cache_file = $external_file_obj->get_cache_file( $dimensions );
		$this->assertFileExists( $cache_file );
		$image_size = getimagesize( $cache_file );
		$this->assertIsArray( $image_size );
		$this->assertEquals( $dimensions, array( $image_size[0], $image_size[1] ) );
		wp_delete_file( $cache_file );
	}

	/**
	 * Test a size with the aspect ratio of the original image: it is scaled, not cropped.
	 *
	 * @return void
	 */
	public function test_scaled_size_is_created(): void {
		$external_file_obj = $this->get_exported_image();
		$medium            = Sizes::get_instance()->find_size( $external_file_obj->get_id(), 'medium' );
		$this->assertNotEmpty( $medium );
		$dimensions = array( absint( $medium['width'] ), absint( $medium['height'] ) );

		$this->assertTrue( Sizes::get_instance()->create_size_from_original( $external_file_obj, $dimensions ) );
		$cache_file = $external_file_obj->get_cache_file( $dimensions );
		$image_size = getimagesize( $cache_file );
		$this->assertIsArray( $image_size );
		$this->assertEquals( $dimensions, array( $image_size[0], $image_size[1] ) );
		wp_delete_file( $cache_file );
	}

	/**
	 * Test unknown dimensions (e.g. from a URL, which a visitor has changed): no size is created.
	 *
	 * @return void
	 */
	public function test_unknown_size_is_not_created(): void {
		$external_file_obj = $this->get_exported_image();

		$this->assertFalse( Sizes::get_instance()->create_size_from_original( $external_file_obj, array( 123, 77 ) ) );
		$this->assertFileDoesNotExist( $external_file_obj->get_cache_file( array( 123, 77 ) ) );
	}

	/**
	 * Test a request of the proxy with unknown dimensions: it answers with "not found" and creates no size.
	 *
	 * @return void
	 */
	public function test_proxy_does_not_create_unknown_size(): void {
		$external_file_obj = $this->get_exported_image();
		$title             = (string) get_the_title( $external_file_obj->get_id() );
		$this->assertNotEmpty( $title );

		// request the image with unknown dimensions.
		set_query_var( \ExternalFilesInMediaLibrary\ExternalFiles\Proxy::get_instance()->get_slug(), pathinfo( $title, PATHINFO_FILENAME ) . '-123x77.' . pathinfo( $title, PATHINFO_EXTENSION ) );
		$template = \ExternalFilesInMediaLibrary\ExternalFiles\Proxy::get_instance()->run( 'my-template.php' );
		set_query_var( \ExternalFilesInMediaLibrary\ExternalFiles\Proxy::get_instance()->get_slug(), '' );

		$this->assertTrue( is_404() );
		$this->assertContains( $template, array( 'my-template.php', get_404_template() ) );
		$GLOBALS['wp_query']->is_404 = false;
		$this->assertFileDoesNotExist( $external_file_obj->get_cache_file( array( 123, 77 ) ) );
	}

	/**
	 * Test a size in the metadata (e.g. created by the proxy before): it is created again.
	 *
	 * @return void
	 */
	public function test_size_of_metadata_is_created(): void {
		$external_file_obj = $this->get_exported_image();
		$metadata          = wp_get_attachment_metadata( $external_file_obj->get_id(), true );
		$metadata          = is_array( $metadata ) ? $metadata : array();
		$metadata['sizes'] = array(
			'80x80' => array(
				'file'   => 'image-80x80.jpg',
				'width'  => 80,
				'height' => 80,
			),
		);
		update_post_meta( $external_file_obj->get_id(), '_wp_attachment_metadata', $metadata );

		$this->assertTrue( Sizes::get_instance()->create_size_from_original( $external_file_obj, array( 80, 80 ) ) );
		$this->assertFileExists( $external_file_obj->get_cache_file( array( 80, 80 ) ) );
		wp_delete_file( $external_file_obj->get_cache_file( array( 80, 80 ) ) );
	}
}
