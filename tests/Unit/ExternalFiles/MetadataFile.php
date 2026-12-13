<?php
/**
 * Tests for the entry "file" in the metadata of external files.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test that the URL on the external source is not part of the metadata of external files.
 */
class MetadataFile extends externalFilesTests {
	/**
	 * The HTTP mock of this test class.
	 *
	 * @var callable
	 */
	private $http_mock;

	/**
	 * Prepare each test: import the test image with enabled proxy.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		// answer the requests for the test image with a real image.
		$this->http_mock = array( $this, 'get_image_response' );
		$this->replace_http_mock( $this->http_mock );

		// use the proxy for images.
		update_option( 'eml_images_proxy', 1 );

		// import the test image.
		$this->assertTrue( \ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( self::get_test_file( 'jpg', 'http' ) ) );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_http_mock( $this->http_mock );
		delete_option( \ExternalFilesInMediaLibrary\Plugin\Update::OPTION_METADATA_FILE );
		wp_clear_scheduled_hook( \ExternalFilesInMediaLibrary\Plugin\Update::CRON_METADATA_FILE );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Answer the requests for the test image with the image of the test data.
	 *
	 * @param false|array<string,mixed>|\WP_Error $response    The response.
	 * @param array<string,mixed>                 $parsed_args The arguments of the request.
	 * @param string                              $url         The URL.
	 *
	 * @return false|array<string,mixed>|\WP_Error
	 */
	public function get_image_response( false|array|\WP_Error $response, array $parsed_args, string $url ): false|array|\WP_Error {
		// bail if this is not the test image.
		if ( self::get_test_file( 'jpg', 'http' ) !== $url ) {
			return new \WP_Error( 'efml_test', 'Unexpected request: ' . $url );
		}

		// get the image and its headers.
		$body    = (string) file_get_contents( UNIT_TESTS_DATA_PLUGIN_DIR . 'live-example.jpg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$headers = array(
			'Content-Type'   => 'image/jpeg',
			'Content-Length' => (string) strlen( $body ),
		);

		// answer a HEAD request without body.
		if ( 'HEAD' === $parsed_args['method'] ) {
			return self::get_http_response( $url, 200, $headers );
		}

		// write the body into the file of a streamed request (e.g. download_url()).
		if ( ! empty( $parsed_args['stream'] ) && ! empty( $parsed_args['filename'] ) ) {
			file_put_contents( $parsed_args['filename'], $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		// return the response.
		return self::get_http_response( $url, 200, $headers, $body );
	}

	/**
	 * Return the file object of the test image.
	 *
	 * @return \ExternalFilesInMediaLibrary\ExternalFiles\File
	 */
	private function get_file_object(): \ExternalFilesInMediaLibrary\ExternalFiles\File {
		$external_file_obj = \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_file_by_url( self::get_test_file( 'jpg', 'http' ) );
		$this->assertInstanceOf( \ExternalFilesInMediaLibrary\ExternalFiles\File::class, $external_file_obj );
		$this->assertTrue( $external_file_obj->get_file_type_obj()->is_proxy_enabled() );
		$this->assertNotSame( $external_file_obj->get_url( true ), $external_file_obj->get_url() );
		return $external_file_obj;
	}

	/**
	 * Save the metadata of the given file as versions before 6.2.0 have done it: with the URL on the external
	 * source as file.
	 *
	 * @param \ExternalFilesInMediaLibrary\ExternalFiles\File $external_file_obj The file.
	 *
	 * @return void
	 */
	private function save_metadata_of_older_version( \ExternalFilesInMediaLibrary\ExternalFiles\File $external_file_obj ): void {
		$metadata = get_post_meta( $external_file_obj->get_id(), '_wp_attachment_metadata', true );
		if ( ! is_array( $metadata ) ) {
			$metadata = array();
		}
		$metadata['file'] = $external_file_obj->get_url( true );
		update_post_meta( $external_file_obj->get_id(), '_wp_attachment_metadata', $metadata );
	}

	/**
	 * Test that the import saves the URL of this website as file in the metadata, not the URL on the external source.
	 *
	 * @return void
	 */
	public function test_import_saves_url_of_website(): void {
		$external_file_obj = $this->get_file_object();

		$metadata = get_post_meta( $external_file_obj->get_id(), '_wp_attachment_metadata', true );
		$this->assertIsArray( $metadata );
		$this->assertSame( $external_file_obj->get_url(), $metadata['file'] );
	}

	/**
	 * Test that the REST API does not return the URL on the external source to visitors.
	 *
	 * @return void
	 */
	public function test_rest_api_does_not_contain_external_url(): void {
		$external_file_obj = $this->get_file_object();

		// also for metadata of older versions.
		$this->save_metadata_of_older_version( $external_file_obj );

		// request the file as visitor.
		wp_set_current_user( 0 );
		$response = rest_do_request( new \WP_REST_Request( 'GET', '/wp/v2/media/' . $external_file_obj->get_id() ) );
		$this->assertSame( 200, $response->get_status() );

		// the response does not contain the URL on the external source.
		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertSame( $external_file_obj->get_url(), $data['media_details']['file'] );
		$this->assertStringNotContainsString( self::get_test_file( 'jpg', 'http' ), (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Test that metadata of older versions is changed during its output.
	 *
	 * @return void
	 */
	public function test_metadata_of_older_version_is_changed_on_output(): void {
		$external_file_obj = $this->get_file_object();
		$this->save_metadata_of_older_version( $external_file_obj );

		$metadata = wp_get_attachment_metadata( $external_file_obj->get_id() );
		$this->assertIsArray( $metadata );
		$this->assertSame( $external_file_obj->get_url(), $metadata['file'] );

		// the saved metadata is unchanged until the migration.
		$this->assertSame( $external_file_obj->get_url( true ), wp_get_attachment_metadata( $external_file_obj->get_id(), true )['file'] );
	}

	/**
	 * Test that other values of the entry are not changed: relative paths and other URLs.
	 *
	 * @return void
	 */
	public function test_other_values_are_not_changed(): void {
		$external_file_obj = $this->get_file_object();
		$files_obj         = \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance();

		$metadata = array( 'file' => '2026/12/example.jpg' );
		$this->assertSame( $metadata, $files_obj->replace_external_url_in_metadata( $metadata, $external_file_obj->get_id() ) );

		$metadata = array( 'file' => 'https://example.org/other.jpg' );
		$this->assertSame( $metadata, $files_obj->replace_external_url_in_metadata( $metadata, $external_file_obj->get_id() ) );

		// not for a local file.
		$attachment_id = self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) );
		$metadata      = array( 'file' => self::get_test_file( 'jpg', 'http' ) );
		$this->assertSame( $metadata, $files_obj->replace_external_url_in_metadata( $metadata, $attachment_id ) );
	}

	/**
	 * Test that the update to 6.2.0 changes the saved metadata of older versions.
	 *
	 * @return void
	 */
	public function test_update_migrates_metadata(): void {
		$external_file_obj = $this->get_file_object();
		$this->save_metadata_of_older_version( $external_file_obj );

		// run the migration.
		$this->assertTrue( \ExternalFilesInMediaLibrary\Plugin\Update::get_instance()->migrate_metadata_file( 10 ) );

		// the saved metadata contains the URL of this website, the other entries are kept.
		$metadata = wp_get_attachment_metadata( $external_file_obj->get_id(), true );
		$this->assertIsArray( $metadata );
		$this->assertSame( $external_file_obj->get_url(), $metadata['file'] );
		$this->assertArrayHasKey( 'width', $metadata );
		$this->assertFalse( get_option( \ExternalFilesInMediaLibrary\Plugin\Update::OPTION_METADATA_FILE, false ) );

		// a second run changes nothing.
		$this->assertTrue( \ExternalFilesInMediaLibrary\Plugin\Update::get_instance()->migrate_metadata_file( 10 ) );
		$this->assertSame( $metadata, wp_get_attachment_metadata( $external_file_obj->get_id(), true ) );
	}

	/**
	 * Test that the migration is continued via WP-Cron, if the time is not sufficient.
	 *
	 * @return void
	 */
	public function test_update_migration_is_continued_via_cron(): void {
		$external_file_obj = $this->get_file_object();
		$this->save_metadata_of_older_version( $external_file_obj );
		$update_obj = \ExternalFilesInMediaLibrary\Plugin\Update::get_instance();

		// no time: the migration is planned for later.
		$this->assertFalse( $update_obj->migrate_metadata_file( 0 ) );
		$this->assertNotFalse( wp_next_scheduled( \ExternalFilesInMediaLibrary\Plugin\Update::CRON_METADATA_FILE ) );
		$this->assertSame( $external_file_obj->get_url( true ), wp_get_attachment_metadata( $external_file_obj->get_id(), true )['file'] );

		// the event is known as event of this plugin (e.g. for its removal during the deactivation).
		$this->assertContains( \ExternalFilesInMediaLibrary\Plugin\Update::CRON_METADATA_FILE, \ExternalFilesInMediaLibrary\Plugin\Background_Events::get_instance()->get_hooks() );
		$this->assertSame( 10, has_action( \ExternalFilesInMediaLibrary\Plugin\Update::CRON_METADATA_FILE, array( $update_obj, 'continue_metadata_file_migration' ) ) );

		// the event completes it.
		$update_obj->continue_metadata_file_migration();
		$this->assertSame( $external_file_obj->get_url(), wp_get_attachment_metadata( $external_file_obj->get_id(), true )['file'] );
		$this->assertFalse( wp_next_scheduled( \ExternalFilesInMediaLibrary\Plugin\Update::CRON_METADATA_FILE ) );
	}
}
