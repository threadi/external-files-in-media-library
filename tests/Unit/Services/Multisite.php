<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\Services\Multisite.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Services;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\Services\Multisite.
 */
class Multisite extends externalFilesTests {
	/**
	 * Test if the returning variable is a string.
	 *
	 * @return void
	 */
	public function test_get_name(): void {
		$name = \ExternalFilesInMediaLibrary\Services\Multisite::get_instance()->get_name();
		$this->assertIsString( $name );
		$this->assertNotEmpty( $name );
	}

	/**
	 * Test if the returning variable is a string.
	 *
	 * @return void
	 */
	public function test_get_directory(): void {
		$directory = \ExternalFilesInMediaLibrary\Services\Multisite::get_instance()->get_directory();
		$this->assertIsString( $directory );
		$this->assertEmpty( $directory );
	}

	/**
	 * Test if the access to a blog is not allowed without a blog ID or without a user.
	 *
	 * @return void
	 */
	public function test_is_blog_allowed_without_blog_or_user(): void {
		$multisite_obj = \ExternalFilesInMediaLibrary\Services\Multisite::get_instance();

		// without a blog ID, also as administrator.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertFalse( $multisite_obj->is_blog_allowed( 0 ) );

		// without a user.
		wp_set_current_user( 0 );
		$this->assertFalse( $multisite_obj->is_blog_allowed( get_current_blog_id() ) );
	}

	/**
	 * Test if the access to a blog depends on the capability of the user to upload files in it.
	 *
	 * @return void
	 */
	public function test_is_blog_allowed_depends_on_capability(): void {
		$multisite_obj = \ExternalFilesInMediaLibrary\Services\Multisite::get_instance();

		// a user who is not allowed to upload files.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertFalse( $multisite_obj->is_blog_allowed( get_current_blog_id() ) );

		// a user who is allowed to upload files.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertTrue( $multisite_obj->is_blog_allowed( get_current_blog_id() ) );
	}

	/**
	 * Test if the access to a blog is changeable via hook.
	 *
	 * @return void
	 */
	public function test_is_blog_allowed_is_filterable(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		add_filter( 'efml_multisite_blog_allowed', '__return_true' );
		$this->assertTrue( \ExternalFilesInMediaLibrary\Services\Multisite::get_instance()->is_blog_allowed( get_current_blog_id() ) );
		remove_filter( 'efml_multisite_blog_allowed', '__return_true' );
	}

	/**
	 * Test if the listing of a blog is empty for a user without access to it.
	 *
	 * @return void
	 */
	public function test_get_directory_listing_without_access(): void {
		$multisite_obj = \ExternalFilesInMediaLibrary\Services\Multisite::get_instance();
		$blog_id       = get_current_blog_id();

		// add an attachment.
		self::factory()->attachment->create();

		// request the listing as user without access.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$multisite_obj->set_fields( array( 'website' => array( 'value' => $blog_id ) ) );
		$this->assertEmpty( $multisite_obj->get_directory_listing( '' ) );

		// the actual blog must not be changed.
		$this->assertEquals( $blog_id, get_current_blog_id() );
	}

	/**
	 * Test that files with a not supported type are hidden in the listing, if this is enabled in the settings.
	 *
	 * @return void
	 */
	public function test_listing_hides_not_supported_file_types(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs only in a multisite (WP_MULTISITE=1).' );
		}
		$multisite_obj = \ExternalFilesInMediaLibrary\Services\Multisite::get_instance();
		$blog_id       = get_current_blog_id();

		// add an image and a text file.
		self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg', 'file' => 'image.jpg' ) );
		self::factory()->attachment->create( array( 'post_mime_type' => 'text/plain', 'file' => 'notes.txt' ) );

		// request the listing as user with access.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$multisite_obj->set_fields( array( 'website' => array( 'value' => $blog_id ) ) );

		// with the default setting: the text file is hidden.
		update_option( 'eml_directory_listing_hide_not_supported_file_types', 1 );
		$listing    = $multisite_obj->get_directory_listing( '' );
		$mime_types = array_column( $listing['files'], 'mime-type' );
		$this->assertContains( 'image/jpeg', $mime_types );
		$this->assertNotContains( 'text/plain', $mime_types );

		// without the setting: all files are listed.
		update_option( 'eml_directory_listing_hide_not_supported_file_types', 0 );
		$listing    = $multisite_obj->get_directory_listing( '' );
		$mime_types = array_column( $listing['files'], 'mime-type' );
		$this->assertContains( 'text/plain', $mime_types );

		// reset.
		update_option( 'eml_directory_listing_hide_not_supported_file_types', 1 );
		$multisite_obj->set_fields( array() );
	}

	/**
	 * Test the preview of images in the listing: the smallest generated size is used, without sizes only small
	 * originals, and nothing for other files or if the previews are disabled.
	 *
	 * @return void
	 */
	public function test_listing_shows_preview_of_images(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs only in a multisite (WP_MULTISITE=1).' );
		}
		$multisite_obj = \ExternalFilesInMediaLibrary\Services\Multisite::get_instance();
		$blog_id       = get_current_blog_id();

		// an image with generated sizes.
		$with_sizes = self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg', 'file' => 'preview-large.jpg' ) );
		wp_update_attachment_metadata(
			$with_sizes,
			array(
				'width'  => 1200,
				'height' => 800,
				'file'   => 'preview-large.jpg',
				'sizes'  => array(
					'medium'    => array( 'file' => 'preview-large-300x200.jpg', 'width' => 300, 'height' => 200, 'mime-type' => 'image/jpeg' ),
					'thumbnail' => array( 'file' => 'preview-large-150x150.jpg', 'width' => 150, 'height' => 150, 'mime-type' => 'image/jpeg' ),
				),
			)
		);

		// a small image without generated sizes and a large one without sizes.
		$small = self::factory()->attachment->create( array( 'post_mime_type' => 'image/png', 'file' => 'preview-small.png' ) );
		wp_update_attachment_metadata( $small, array( 'width' => 64, 'height' => 16, 'file' => 'preview-small.png' ) );
		$large = self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg', 'file' => 'preview-nosizes.jpg' ) );
		wp_update_attachment_metadata( $large, array( 'width' => 2000, 'height' => 1000, 'file' => 'preview-nosizes.jpg' ) );

		// request the listing as user with access.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$multisite_obj->set_fields( array( 'website' => array( 'value' => $blog_id ) ) );
		$previews = array();
		foreach ( $multisite_obj->get_directory_listing( '' )['files'] as $file ) {
			$previews[ basename( $file['file'] ) ] = $file['preview'];
		}

		// test 1: the smallest generated size is used, fitted into 32x32 pixels.
		$this->assertStringContainsString( 'preview-large-150x150.jpg', $previews['preview-large.jpg'] );
		$this->assertStringContainsString( 'width="32" height="32"', $previews['preview-large.jpg'] );

		// test 2: small images without sizes use the original.
		$this->assertStringContainsString( 'preview-small.png', $previews['preview-small.png'] );
		$this->assertStringContainsString( 'width="32" height="8"', $previews['preview-small.png'] );

		// test 3: large images without sizes have no preview.
		$this->assertEquals( '', $previews['preview-nosizes.jpg'] );

		// test 4: no preview if the previews are disabled.
		\easyDirectoryListingForWordPress\Init::get_instance()->set_preview_state( false );
		foreach ( $multisite_obj->get_directory_listing( '' )['files'] as $file ) {
			$this->assertEquals( '', $file['preview'] );
		}

		// reset.
		\easyDirectoryListingForWordPress\Init::get_instance()->set_preview_state( true );
		$multisite_obj->set_fields( array() );
	}
}
