<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\Services\Local.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Services;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\Services\Local.
 */
class Local extends externalFilesTests {
	/**
	 * Test if the returning variable is a string.
	 *
	 * @return void
	 */
	public function test_get_name(): void {
		$name = \ExternalFilesInMediaLibrary\Services\Local::get_instance()->get_name();
		$this->assertIsString( $name );
		$this->assertNotEmpty( $name );
	}

	/**
	 * Test if the returning variable is a string.
	 *
	 * @return void
	 */
	public function test_get_directory(): void {
		$directory = \ExternalFilesInMediaLibrary\Services\Local::get_instance()->get_directory();
		$this->assertIsString( $directory );
		$this->assertEmpty( $directory );
	}

	/**
	 * Test if generic directories (like "vendor") are hidden in the listing and other directories are not.
	 *
	 * @return void
	 */
	public function test_hide_generic_directories(): void {
		// create the directories.
		$base = trailingslashit( get_temp_dir() ) . 'efml-local-' . wp_generate_password( 8, false ) . '/';
		wp_mkdir_p( $base . 'node_modules' );
		wp_mkdir_p( $base . 'vendor' );
		wp_mkdir_p( $base . 'images' );
		wp_mkdir_p( $base . 'vendor/package' );
		file_put_contents( $base . 'vendor.pdf', 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$obj = \ExternalFilesInMediaLibrary\Services\Local::get_instance();

		// generic directories are hidden.
		$this->assertTrue( $obj->hide_generic_directories( false, $base . 'node_modules', $base ) );
		$this->assertTrue( $obj->hide_generic_directories( false, $base . 'vendor', $base ) );

		// other directories are not hidden, also inside a generic directory.
		$this->assertFalse( $obj->hide_generic_directories( false, $base . 'images', $base ) );
		$this->assertFalse( $obj->hide_generic_directories( false, $base . 'vendor/package', $base . 'vendor/' ) );

		// files are not changed.
		$this->assertFalse( $obj->hide_generic_directories( false, $base . 'vendor.pdf', $base ) );

		// the result of other filters is kept.
		$this->assertTrue( $obj->hide_generic_directories( true, $base . 'images', $base ) );
	}

	/**
	 * Test that files and directories outside the allowed base directory are hidden in the listing of local
	 * directories, also for users with the capability of the service.
	 *
	 * @return void
	 */
	public function test_hide_files_outside_base_directory(): void {
		// create a base directory with a file and a directory outside of it.
		$root    = trailingslashit( get_temp_dir() ) . 'efml-local-base-' . wp_generate_password( 8, false ) . '/';
		$base    = $root . 'base/';
		$outside = $root . 'outside/';
		wp_mkdir_p( $base . 'images' );
		wp_mkdir_p( $outside );
		file_put_contents( $base . 'images/example.jpg', 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $outside . 'secret.jpg', 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		add_filter( 'efml_file_base', static fn() => $base );

		$obj = \ExternalFilesInMediaLibrary\Services\Local::get_instance();

		// the filter is registered for every request.
		$obj->init();
		$this->assertEquals( 5, has_filter( 'efml_service_local_hide_file', array( $obj, 'hide_files_outside_base_directory' ) ) );

		// entries inside the base directory are shown.
		$this->assertFalse( $obj->hide_files_outside_base_directory( false, 'file://' . $base . 'images' ) );
		$this->assertFalse( $obj->hide_files_outside_base_directory( false, 'file://' . $base . 'images/example.jpg' ) );

		// entries outside of it are hidden.
		$this->assertTrue( $obj->hide_files_outside_base_directory( false, 'file://' . $outside ) );
		$this->assertTrue( $obj->hide_files_outside_base_directory( false, 'file://' . $outside . 'secret.jpg' ) );
		$this->assertTrue( $obj->hide_files_outside_base_directory( false, 'file:///etc/' ) );

		// entries hidden by others stay hidden.
		$this->assertTrue( $obj->hide_files_outside_base_directory( true, 'file://' . $base . 'images' ) );

		// cleanup.
		\ExternalFilesInMediaLibrary\Plugin\Helper::get_wp_filesystem()->delete( $root, true );
	}
}
