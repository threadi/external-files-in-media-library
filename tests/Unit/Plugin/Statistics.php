<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\Plugin\Statistics.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\Plugin\Statistics.
 */
class Statistics extends externalFilesTests {

	/**
	 * Test if the list of sizes per service is cached, also if no external hosted file exist,
	 * to prevent the calculation on every request.
	 *
	 * @return void
	 */
	public function test_sizes_per_service_are_cached_if_empty(): void {
		$statistics_obj = \ExternalFilesInMediaLibrary\Plugin\Statistics::get_instance();

		// remove the cache.
		$statistics_obj->clear_sizes_per_service_cache();
		$this->assertFalse( get_transient( \ExternalFilesInMediaLibrary\Plugin\Statistics::CACHE_KEY ) );

		// get the list.
		$html = $statistics_obj->get_sizes_per_service_as_html();
		$this->assertIsString( $html );
		$this->assertNotEmpty( $html );

		// the result must be in the cache now.
		$this->assertEquals( $html, get_transient( \ExternalFilesInMediaLibrary\Plugin\Statistics::CACHE_KEY ) );
	}

	/**
	 * Test if the cache is cleared if a new external file has been added.
	 *
	 * @return void
	 */
	public function test_cache_is_cleared_after_adding_a_file(): void {
		// fill the cache.
		\ExternalFilesInMediaLibrary\Plugin\Statistics::get_instance()->get_sizes_per_service_as_html();
		$this->assertNotFalse( get_transient( \ExternalFilesInMediaLibrary\Plugin\Statistics::CACHE_KEY ) );

		// add a file.
		$this->assertTrue( \ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( self::get_test_file( 'pdf', 'http' ) ) );

		// the cache must be empty now.
		$this->assertFalse( get_transient( \ExternalFilesInMediaLibrary\Plugin\Statistics::CACHE_KEY ) );
	}

	/**
	 * Test if the sizes of multiple files of the same service are summed up.
	 *
	 * @return void
	 */
	public function test_sizes_per_service_are_summed(): void {
		// add two external files of the same service with a known size.
		foreach ( array( 1024, 2048 ) as $filesize ) {
			$attachment_id = wp_insert_attachment(
				array(
					'post_title'     => 'example-' . $filesize,
					'post_mime_type' => 'application/pdf',
					'post_status'    => 'inherit',
				)
			);
			$this->assertIsInt( $attachment_id );
			$this->assertGreaterThan( 0, $attachment_id );
			update_post_meta( $attachment_id, EFML_POST_META_URL, 'ftp://example.com/example-' . $filesize . '.pdf' );
			update_post_meta( $attachment_id, 'eml_service', 'ftp' );
			wp_update_attachment_metadata( $attachment_id, array( 'filesize' => $filesize ) );
		}

		// get the list without using the cache.
		$statistics_obj = \ExternalFilesInMediaLibrary\Plugin\Statistics::get_instance();
		$statistics_obj->clear_sizes_per_service_cache();
		$html = $statistics_obj->get_sizes_per_service_as_html();

		// the list must contain the sum of both files.
		$this->assertStringContainsString( '<td>' . size_format( 3072, 2 ) . '</td>', $html );

		// cleanup the cache.
		$statistics_obj->clear_sizes_per_service_cache();
	}

	/**
	 * Add an external file with the given size, without the hooks of an import.
	 *
	 * @param int $filesize The size in bytes.
	 *
	 * @return int
	 */
	private function add_external_file( int $filesize ): int {
		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => 'statistics-' . $filesize,
				'post_mime_type' => 'application/pdf',
				'post_status'    => 'inherit',
			)
		);
		$this->assertIsInt( $attachment_id );
		update_post_meta( $attachment_id, EFML_POST_META_URL, 'ftp://example.com/statistics-' . $filesize . '.pdf' );
		update_post_meta( $attachment_id, 'eml_service', 'ftp' );
		wp_update_attachment_metadata( $attachment_id, array( 'filesize' => $filesize ) );
		return $attachment_id;
	}

	/**
	 * Test if the number and the size of all files are calculated from the external files and cached.
	 *
	 * @return void
	 */
	public function test_totals_are_calculated_from_the_files(): void {
		$statistics_obj = \ExternalFilesInMediaLibrary\Plugin\Statistics::get_instance();
		$statistics_obj->clear_sizes_per_service_cache();
		$count = $statistics_obj->get_file_count();
		$sizes = $statistics_obj->get_file_sizes();

		$this->add_external_file( 1024 );
		$this->add_external_file( 2048 );
		$statistics_obj->clear_sizes_per_service_cache();

		$this->assertSame( $count + 2, $statistics_obj->get_file_count() );
		$this->assertSame( $sizes + 3072, $statistics_obj->get_file_sizes() );
		$this->assertIsArray( get_transient( \ExternalFilesInMediaLibrary\Plugin\Statistics::TOTALS_CACHE_KEY ) );
	}

	/**
	 * Test if the deletion of a file, which has not been counted (e.g. from before the statistics existed or missed
	 * by a parallel request), does not change the number of the other files.
	 *
	 * A saved counter got -1 and was shown as 1.
	 *
	 * @return void
	 */
	public function test_deletion_of_not_counted_file(): void {
		$statistics_obj = \ExternalFilesInMediaLibrary\Plugin\Statistics::get_instance();
		$statistics_obj->clear_sizes_per_service_cache();
		$count = $statistics_obj->get_file_count();

		$attachment_id = $this->add_external_file( 512 );
		wp_delete_attachment( $attachment_id, true );

		$this->assertFalse( get_transient( \ExternalFilesInMediaLibrary\Plugin\Statistics::TOTALS_CACHE_KEY ) );
		$this->assertSame( $count, $statistics_obj->get_file_count() );
	}

	/**
	 * Test if the settings show the calculated values instead of saved counters.
	 *
	 * @return void
	 */
	public function test_settings_show_calculated_values(): void {
		update_option( 'eml_file_count', 99 );
		update_option( 'eml_file_sizes', 99 );
		$statistics_obj = \ExternalFilesInMediaLibrary\Plugin\Statistics::get_instance();
		$statistics_obj->clear_sizes_per_service_cache();
		$this->add_external_file( 4096 );

		// load the settings like in the settings of the plugin.
		add_filter( 'efml_is_settings_request', '__return_true' );
		$statistics_obj->init_statistics();
		remove_filter( 'efml_is_settings_request', '__return_true' );

		$this->assertSame( $statistics_obj->get_file_count(), absint( get_option( 'eml_file_count' ) ) );
		$this->assertSame( $statistics_obj->get_file_sizes(), absint( get_option( 'eml_file_sizes' ) ) );
		$this->assertNotSame( 99, absint( get_option( 'eml_file_count' ) ) );

		remove_filter( 'pre_option_eml_file_count', array( $statistics_obj, 'get_file_count' ) );
		remove_filter( 'pre_option_eml_file_sizes', array( $statistics_obj, 'get_file_sizes' ) );
	}

	/**
	 * Test if the cache of the totals is cleared if a new external file has been added.
	 *
	 * @return void
	 */
	public function test_totals_cache_is_cleared_after_adding_a_file(): void {
		\ExternalFilesInMediaLibrary\Plugin\Statistics::get_instance()->get_file_count();
		$this->assertNotFalse( get_transient( \ExternalFilesInMediaLibrary\Plugin\Statistics::TOTALS_CACHE_KEY ) );

		$this->assertTrue( \ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( self::get_test_file( 'pdf', 'http' ) ) );

		$this->assertFalse( get_transient( \ExternalFilesInMediaLibrary\Plugin\Statistics::TOTALS_CACHE_KEY ) );
	}
}
