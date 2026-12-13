<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\ExternalFiles\File_Types.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\ExternalFiles\File_Types.
 */
class File_Types extends externalFilesTests {

	/**
	 * Test if value is an array and is not empty.
	 *
	 * @return void
	 */
	public function test_get_file_types_as_objects(): void {
		$file_types_as_objects = \ExternalFilesInMediaLibrary\ExternalFiles\File_Types::get_instance()->get_file_types_as_objects();
		$this->assertIsArray( $file_types_as_objects );
		$this->assertNotEmpty( $file_types_as_objects );
	}

	/**
	 * Return the list of file types as list of objects for an image as test file.
	 *
	 * @return iterable
	 */
	public function get_file_types_for_image(): iterable {
		$file_types_as_objects = \ExternalFilesInMediaLibrary\ExternalFiles\File_Types::get_instance()->get_file_types_as_objects( self::get_test_file( 'jpg', 'http' ) );
		foreach ( $file_types_as_objects as $file_type_as_objects ) {
			yield array( $file_type_as_objects );
		}
	}

	/**
	 * Test a single extension given by the data provider.
	 *
	 * @param \ExternalFilesInMediaLibrary\ExternalFiles\File_Types_Base $obj Object of the extension.
	 *
	 * @dataProvider get_file_types_for_image
	 * @return void
	 */
	public function test_img_on_every_file_type( \ExternalFilesInMediaLibrary\ExternalFiles\File_Types_Base $obj ): void {
		$this->assertInstanceOf( '\ExternalFilesInMediaLibrary\ExternalFiles\File_Types_Base', $obj );
		$this->assertIsString( $obj->get_name() );
		$this->assertIsString( $obj->get_title() );
		$this->assertIsBool( $obj->is_proxy_default_enabled() );
		$this->assertIsBool( $obj->is_local() );
		$this->assertIsBool( $obj->is_cache_expired() );
		$this->assertIsBool( $obj->is_file_compatible() );
		$this->assertIsBool( $obj->has_thumbs() );
	}

	/**
	 * Return the list of file types as list of objects for a PDF as test file.
	 *
	 * @return iterable
	 */
	public function get_file_types_for_pdf(): iterable {
		$file_types_as_objects = \ExternalFilesInMediaLibrary\ExternalFiles\File_Types::get_instance()->get_file_types_as_objects( self::get_test_file( 'pdf', 'http' ) );
		foreach ( $file_types_as_objects as $file_type_as_objects ) {
			yield array( $file_type_as_objects );
		}
	}

	/**
	 * Test a single extension given by the data provider.
	 *
	 * @param \ExternalFilesInMediaLibrary\ExternalFiles\File_Types_Base $obj Object of the extension.
	 *
	 * @dataProvider get_file_types_for_pdf
	 * @return void
	 */
	public function test_pdf_on_every_file_type( \ExternalFilesInMediaLibrary\ExternalFiles\File_Types_Base $obj ): void {
		$this->assertInstanceOf( '\ExternalFilesInMediaLibrary\ExternalFiles\File_Types_Base', $obj );
		$this->assertIsString( $obj->get_name() );
		$this->assertIsString( $obj->get_title() );
		$this->assertIsBool( $obj->is_proxy_default_enabled() );
		$this->assertIsBool( $obj->is_local() );
		$this->assertIsBool( $obj->is_cache_expired() );
		$this->assertIsBool( $obj->is_file_compatible() );
		$this->assertIsBool( $obj->has_thumbs() );
	}

	/**
	 * Return the file object of the test PDF.
	 *
	 * @return \ExternalFilesInMediaLibrary\ExternalFiles\File
	 */
	private function get_pdf_file_object(): \ExternalFilesInMediaLibrary\ExternalFiles\File {
		\ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( self::get_test_file( 'pdf', 'http' ) );
		$external_file_obj = \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_file_by_url( self::get_test_file( 'pdf', 'http' ) );
		$this->assertInstanceOf( \ExternalFilesInMediaLibrary\ExternalFiles\File::class, $external_file_obj );
		return $external_file_obj;
	}

	/**
	 * Test that the cached file type object is only used, while the MIME type of the file is unchanged (e.g. it is
	 * replaced by an image in the same request).
	 *
	 * @return void
	 */
	public function test_cache_follows_mime_type(): void {
		$external_file_obj = $this->get_pdf_file_object();
		$attachment_id     = $external_file_obj->get_id();

		// the same object for the unchanged file.
		$pdf = $external_file_obj->get_file_type_obj();
		$this->assertSame( $pdf, \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_file( $attachment_id )->get_file_type_obj() );

		// the file becomes an image.
		wp_update_post(
			array(
				'ID'             => $attachment_id,
				'post_mime_type' => 'image/jpeg',
			)
		);

		// its file type is detected again.
		$image = \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_file( $attachment_id )->get_file_type_obj();
		$this->assertNotSame( $pdf->get_name(), $image->get_name() );
		$this->assertTrue( $image->has_thumbs() );
	}

	/**
	 * Test that the cached file type object is removed with its attachment.
	 *
	 * @return void
	 */
	public function test_cache_forgets_deleted_attachment(): void {
		$external_file_obj = $this->get_pdf_file_object();
		$attachment_id     = $external_file_obj->get_id();
		\ExternalFilesInMediaLibrary\ExternalFiles\File_Types::get_instance()->get_type_object_by_mime_type( 'application/pdf', $external_file_obj );

		$property = new \ReflectionProperty( \ExternalFilesInMediaLibrary\ExternalFiles\File_Types::class, 'files' );
		$this->assertArrayHasKey( $attachment_id, $property->getValue( \ExternalFilesInMediaLibrary\ExternalFiles\File_Types::get_instance() ) );

		wp_delete_attachment( $attachment_id, true );
		$this->assertArrayNotHasKey( $attachment_id, $property->getValue( \ExternalFilesInMediaLibrary\ExternalFiles\File_Types::get_instance() ) );
	}
}
