<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\ExternalFiles\Import.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\ExternalFiles\Import.
 */
class Import extends externalFilesTests {
	/**
	 * Test for adding a file by URL.
	 *
	 * @return void
	 */
	public function test_add_without_url(): void {
		$add_url_result = \ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( '' );
		$this->assertIsBool( $add_url_result );
		$this->assertFalse( $add_url_result );
		$this->assertEquals( 0, $this->get_media_file_count() );
	}

	/**
	 * Test for adding a file by URL.
	 *
	 * @return void
	 */
	public function test_add_with_invalid_url(): void {
		$add_url_result = \ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( 'example.com' );
		$this->assertIsBool( $add_url_result );
		$this->assertFalse( $add_url_result );
		$this->assertEquals( 0, $this->get_media_file_count() );
	}

	/**
	 * Test for adding a file by URL.
	 *
	 * @return void
	 */
	public function test_add_valid_url(): void {
		$add_url_result = \ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( self::get_test_file( 'pdf', 'http' ) );
		$this->assertIsBool( $add_url_result );
		$this->assertTrue( $add_url_result );
		$this->assertEquals( 1, $this->get_media_file_count() );
	}

	/**
	 * Test optimization of file titles.
	 *
	 * @return void
	 */
	public function test_optimize_file_title(): void {
		$file_title = \ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->optimize_file_title( 'example_en.pdf', self::get_test_file( 'pdf', 'http' ), array( 'mime-type' => 'application/pdf' ) );
		$this->assertIsString( $file_title );
		$this->assertEquals( 'example_en.pdf', $file_title );
	}

	/**
	 * The temporary file of the file, whose import has been prevented.
	 *
	 * @var string
	 */
	private string $prevented_temp_file = '';

	/**
	 * Prevent the import of each file and remember its temporary file.
	 *
	 * @param bool                $prevent   True to prevent the import.
	 * @param array<string,mixed> $file_data The file data.
	 *
	 * @return bool
	 */
	public function prevent_import_and_remember_temp_file( bool $prevent, array $file_data ): bool {
		$this->prevented_temp_file = is_string( $file_data['tmp-file'] ?? null ) ? $file_data['tmp-file'] : '';
		return true;
	}

	/**
	 * Test that the temporary file of a file, whose import is prevented via the hook "efml_prevent_file_import", is
	 * deleted.
	 *
	 * @return void
	 */
	public function test_temp_file_is_deleted_if_import_is_prevented(): void {
		// import the file as real file, so it is loaded into a temporary file.
		$_POST['real_import'] = 1;
		add_filter( 'efml_prevent_file_import', array( $this, 'prevent_import_and_remember_temp_file' ), 10, 2 );
		try {
			\ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( self::get_test_file( 'pdf', 'http' ) );
		} finally {
			remove_filter( 'efml_prevent_file_import', array( $this, 'prevent_import_and_remember_temp_file' ) );
			unset( $_POST['real_import'] );
		}

		// the temporary file has existed and is deleted.
		$this->assertNotSame( '', $this->prevented_temp_file );
		$this->assertFileDoesNotExist( $this->prevented_temp_file );

		// the file has not been imported.
		$this->assertFalse( \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_file_by_url( self::get_test_file( 'pdf', 'http' ) ) );
	}
}
