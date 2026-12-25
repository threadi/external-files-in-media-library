<?php
/**
 * Tests that the services for lists and archives respect the uploads of other plugins.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Services;

use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Services\Csv;
use ExternalFilesInMediaLibrary\Services\Xml;
use ExternalFilesInMediaLibrary\Services\Zip;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test uploads like other plugins run them via the functions of WordPress.
 */
class UploadsOfOtherPlugins extends externalFilesTests {
	/**
	 * The files of a test.
	 *
	 * @var array<int,string>
	 */
	private array $files = array();

	/**
	 * Prepare the test environment for each test: a user who could use the services.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/file.php';

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( array( 'csv', 'xml', 'zip' ) as $service ) {
			wp_get_current_user()->add_cap( 'efml_cap_' . $service );
		}
		update_option( 'eml_zip_allow_gz', 1 );
		Csv::get_instance()->init();
		Xml::get_instance()->init();
		Zip::get_instance()->init();
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		foreach ( $this->files as $file ) {
			wp_delete_file( $file );
		}
		$this->files = array();
		parent::tear_down();
	}

	/**
	 * Upload a file and return whether it has been accepted.
	 *
	 * @param string              $filename  The name of the file.
	 * @param string              $content   The content of the file.
	 * @param array<string,mixed> $overrides The settings of the plugin for this upload.
	 *
	 * @return bool
	 */
	private function upload( string $filename, string $content, array $overrides = array() ): bool {
		// create the file.
		$tmp_file      = wp_tempnam( $filename );
		$this->files[] = $tmp_file;
		file_put_contents( $tmp_file, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		// upload it.
		$file   = array(
			'name'     => $filename,
			'type'     => '',
			'tmp_name' => $tmp_file,
			'error'    => 0,
			'size'     => strlen( $content ),
		);
		$result = wp_handle_sideload( $file, array_merge( array( 'test_form' => false ), $overrides ) );
		if ( isset( $result['file'] ) ) {
			$this->files[] = $result['file'];
		}
		return empty( $result['error'] );
	}

	/**
	 * Return the files of the services.
	 *
	 * @return array<string,array<int,string>>
	 */
	public static function provide_files(): array {
		return array(
			'csv'       => array( 'list.csv', "url;title\nhttps://example.com/a.jpg;A\n" ),
			'upper csv' => array( 'LIST.CSV', "url;title\nhttps://example.com/a.jpg;A\n" ),
			'xml'       => array( 'list.xml', '<?xml version="1.0"?><list><url>https://example.com/a.jpg</url></list>' ),
			'gz'        => array( 'archive.gz', (string) gzencode( 'content' ) ),
			'tar.gz'    => array( 'archive.tar.gz', (string) gzencode( 'content' ) ),
		);
	}

	/**
	 * Test that the files are accepted without restrictions, e.g. in the media library.
	 *
	 * @dataProvider provide_files
	 *
	 * @param string $filename The name of the file.
	 * @param string $content  The content of the file.
	 *
	 * @return void
	 */
	public function test_upload_without_own_file_types( string $filename, string $content ): void {
		$this->assertTrue( $this->upload( $filename, $content ) );
		$this->assertTrue( $this->upload( $filename, $content, array( 'mimes' => false ) ) );
		$this->assertTrue( $this->upload( $filename, $content, array( 'mimes' => get_allowed_mime_types() ) ) );
	}

	/**
	 * Test that the files are not accepted, if the plugin allows only images (e.g. for avatars).
	 *
	 * @dataProvider provide_files
	 *
	 * @param string $filename The name of the file.
	 * @param string $content  The content of the file.
	 *
	 * @return void
	 */
	public function test_upload_of_other_file_types_only( string $filename, string $content ): void {
		$this->assertFalse( $this->upload( $filename, $content, array( 'mimes' => array( 'jpg|jpeg|jpe' => 'image/jpeg' ) ) ) );
	}

	/**
	 * Test that the files are accepted, if the plugin allows them for its upload.
	 *
	 * @return void
	 */
	public function test_upload_with_matching_own_file_types(): void {
		$files = self::provide_files();
		$this->assertTrue( $this->upload( $files['csv'][0], $files['csv'][1], array( 'mimes' => array( 'csv' => 'text/csv' ) ) ) );
		$this->assertTrue( $this->upload( $files['xml'][0], $files['xml'][1], array( 'mimes' => array( 'xml' => 'application/xml' ) ) ) );
		$this->assertTrue( $this->upload( $files['tar.gz'][0], $files['tar.gz'][1], array( 'mimes' => array( 'gz|gzip' => 'application/x-gzip' ) ) ) );
	}

	/**
	 * Test that only gzip files are accepted with the extension .gz.
	 *
	 * @return void
	 */
	public function test_fake_gz_is_not_allowed_by_us(): void {
		$file          = wp_tempnam( 'fake.gz' );
		$this->files[] = $file;
		file_put_contents( $file, 'no gzip' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$data = array(
			'ext'             => false,
			'type'            => false,
			'proper_filename' => false,
		);
		$this->assertSame( $data, Zip::get_instance()->allow_tar_gz_uploads( $data, $file, 'fake.gz' ) );
	}

	/**
	 * Return XML files, which are not accepted as list of URLs.
	 *
	 * @return array<string,array<int,string>>
	 */
	public static function provide_unsafe_xml(): array {
		return array(
			'doctype'           => array( '<?xml version="1.0"?><!DOCTYPE products SYSTEM "products.dtd"><products/>' ),
			'xhtml in feed'     => array( '<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom"><entry><div xmlns="http://www.w3.org/1999/xhtml">text</div></entry></feed>' ),
			'stylesheet'        => array( '<?xml version="1.0"?><?xml-stylesheet type="text/xsl" href="a.xsl"?><products/>' ),
			'control character' => array( '<?xml version="1.0"?><rss><title>a' . chr( 11 ) . 'b</title></rss>' ),
		);
	}

	/**
	 * Test that importers of other plugins could use any XML file, but it is not accepted in the media library.
	 *
	 * @dataProvider provide_unsafe_xml
	 *
	 * @param string $content The content of the file.
	 *
	 * @return void
	 */
	public function test_xml_for_importers_of_other_plugins( string $content ): void {
		// without check of the file type, like the importers of WordPress.
		$this->assertTrue( $this->upload( 'import.xml', $content, array( 'test_type' => false ) ) );

		// with own file types.
		$this->assertTrue( $this->upload( 'import.xml', $content, array( 'mimes' => array( 'xml' => 'text/xml' ) ) ) );

		// in the media library.
		$this->assertFalse( $this->upload( 'import.xml', $content ) );

		// with the list of WordPress, also if it has been extended.
		$this->assertFalse( $this->upload( 'import.xml', $content, array( 'mimes' => get_allowed_mime_types() ) ) );
		$this->assertFalse( $this->upload( 'import.xml', $content, array( 'mimes' => array_merge( get_allowed_mime_types(), array( 'abc' => 'text/abc' ) ) ) ) );
	}

	/**
	 * Test that the services show the reason, if they could not save a list.
	 *
	 * @return void
	 */
	public function test_reason_for_rejected_list(): void {
		$file          = wp_tempnam( 'list.xml' );
		$this->files[] = $file;
		file_put_contents( $file, self::provide_unsafe_xml()['doctype'][0] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$method = new \ReflectionMethod( \ExternalFilesInMediaLibrary\Services\Url_List_Base::class, 'save_in_media_library' );
		$result = $method->invoke( Xml::get_instance(), $file, 'list.xml' );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertStringContainsString( 'DOCTYPE', $result->get_error_message() );
	}

	/**
	 * Test the search for file extensions in lists of mime types.
	 *
	 * @return void
	 */
	public function test_get_mime_type_of_extension(): void {
		$mime_types = array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'XML'          => 'text/xml',
		);
		$this->assertSame( 'image/jpeg', Helper::get_mime_type_of_extension( 'jpeg', $mime_types ) );
		$this->assertSame( 'text/xml', Helper::get_mime_type_of_extension( 'xml', $mime_types ) );
		$this->assertSame( '', Helper::get_mime_type_of_extension( 'jp', $mime_types ) );
	}
}
