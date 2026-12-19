<?php
/**
 * Tests for the export of the original image of a scaled image.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\ExternalFiles\Sizes;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Services\Local;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the export of the original image, if its export fails.
 */
class ExportOriginalImage extends externalFilesTests {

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
	 * Prepare a local external source with enabled export.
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
		$this->base   = trailingslashit( get_temp_dir() ) . 'efml-original-' . uniqid() . '/';
		$this->target = $this->base . 'target/';
		wp_mkdir_p( $this->target );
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

		// create the external source.
		$term_id = Taxonomy::get_instance()->add( 'local', 'file://' . $this->target, array( 'path' => array( 'value' => $this->target ) ) );
		update_term_meta( $term_id, 'path', 'file://' . $this->target );
		update_term_meta( $term_id, 'efml_export_url', 'https://example.com/target/' );
		Export::get_instance()->set_state_for_term( $term_id, 1 );

		// remove the local files after the export, like the request does it.
		if ( false === has_filter( 'wp_update_attachment_metadata', array( Export::get_instance(), 'update_attachment_metadata' ) ) ) {
			add_filter( 'wp_update_attachment_metadata', array( Export::get_instance(), 'update_attachment_metadata' ), 10, 2 );
		}

		// let WordPress scale large images already from 1000 pixels.
		add_filter( 'big_image_size_threshold', array( $this, 'get_threshold' ) );
	}

	/**
	 * Remove the directories and filters.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_filter( 'efml_file_base', array( $this, 'get_base' ) );
		remove_filter( 'big_image_size_threshold', array( $this, 'get_threshold' ) );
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
	 * Return the threshold for large images.
	 *
	 * @return int
	 */
	public function get_threshold(): int {
		return 1000;
	}

	/**
	 * Add a large image, which WordPress scales, and return its ID with the path of its local original image.
	 *
	 * @return array{int, string}
	 */
	private function add_large_image(): array {
		$source = $this->base . 'large-' . uniqid() . '.jpg';
		$image  = imagecreatetruecolor( 1600, 1200 );
		imagefill( $image, 0, 0, imagecolorallocate( $image, 10, 120, 200 ) );
		imagejpeg( $image, $source );
		$attachment_id = self::factory()->attachment->create_upload_object( $source );
		$metadata      = wp_get_attachment_metadata( $attachment_id );
		$this->assertNotEmpty( $metadata['original_image'] ?? '' );
		return array( $attachment_id, trailingslashit( dirname( (string) get_attached_file( $attachment_id, true ) ) ) . $metadata['original_image'] );
	}

	/**
	 * Test the export of a scaled image: its original image is exported and its local file is deleted.
	 *
	 * @return void
	 */
	public function test_original_is_exported(): void {
		list( $attachment_id, $original ) = $this->add_large_image();

		$this->assertTrue( Export::get_instance()->export_file( $attachment_id ) );
		$this->assertFileExists( $this->target . basename( $original ) );
		$this->assertFileDoesNotExist( $original );
		$this->assertEmpty( get_post_meta( $attachment_id, Sizes::KEPT_ORIGINAL_META, true ) );
	}

	/**
	 * Test the export of a scaled image, whose original image could not be exported: the local original image is
	 * kept and exported with the next attempt, which deletes it locally.
	 *
	 * @return void
	 */
	public function test_original_is_kept_if_its_export_fails(): void {
		list( $attachment_id, $original ) = $this->add_large_image();

		// let the copy of the original image fail: a directory uses its name on the external source.
		$blocker = $this->target . basename( $original );
		wp_mkdir_p( $blocker );

		// export the image: the warning of copy() is not converted to an exception, like on a website.
		set_error_handler( static fn() => true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
		$result = Export::get_instance()->export_file( $attachment_id );
		restore_error_handler();

		// the image is exported, its local original image is kept.
		$this->assertTrue( $result );
		$this->assertFileExists( $original );
		$this->assertEquals( 1, absint( get_post_meta( $attachment_id, Sizes::KEPT_ORIGINAL_META, true ) ) );
		$this->assertGreaterThan( 0, Sizes::get_instance()->get_retry_attempts( $attachment_id ) );

		// try it again without the blocker: the original image is exported and deleted locally.
		rmdir( $blocker );
		Sizes::get_instance()->retry_export( $attachment_id );
		$this->assertTrue( is_file( $this->target . basename( $original ) ) );
		$this->assertFileDoesNotExist( $original );
		$this->assertEmpty( get_post_meta( $attachment_id, Sizes::KEPT_ORIGINAL_META, true ) );
	}

	/**
	 * Test the next attempt, if the export of the original image fails again: it stays local.
	 *
	 * @return void
	 */
	public function test_original_is_kept_if_its_export_fails_again(): void {
		list( $attachment_id, $original ) = $this->add_large_image();
		$blocker                          = $this->target . basename( $original );
		wp_mkdir_p( $blocker );

		set_error_handler( static fn() => true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
		$this->assertTrue( Export::get_instance()->export_file( $attachment_id ) );
		Sizes::get_instance()->retry_export( $attachment_id );
		restore_error_handler();

		$this->assertFileExists( $original );
		$this->assertEquals( 1, absint( get_post_meta( $attachment_id, Sizes::KEPT_ORIGINAL_META, true ) ) );
	}
}
