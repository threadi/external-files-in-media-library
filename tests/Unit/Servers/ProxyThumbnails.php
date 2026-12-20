<?php
/**
 * Tests for the sizes of external images, which are delivered via the proxy.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Servers;

use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Import;
use ExternalFilesInMediaLibrary\ExternalFiles\Proxy;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\TestServers;

/**
 * Object to test the sizes of external images via the proxy, with an image of 800 x 600 pixel from the HTTP test
 * server.
 */
class ProxyThumbnails extends externalFilesTests {
	/**
	 * The files in the temporary directory before the test.
	 *
	 * @var array<int,string>
	 */
	private array $temp_files = array();

	/**
	 * Prepare each test: images remain external and are delivered via the proxy.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		update_option( 'eml_images_mode', 'external' );
		update_option( 'eml_images_proxy', 1 );
		add_image_size( 'efml-wide', 400, 100, true );
		add_image_size( 'efml-width', 200, 0 );
		$this->temp_files = $this->get_temp_files();
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_image_size( 'efml-wide' );
		remove_image_size( 'efml-width' );
		parent::tear_down();
	}

	/**
	 * Return the files in the temporary directory.
	 *
	 * @return array<int,string>
	 */
	private function get_temp_files(): array {
		return (array) glob( trailingslashit( get_temp_dir() ) . '*.{jpg,jpeg,png,webp,tmp}', GLOB_BRACE );
	}

	/**
	 * Import the image of 800 x 600 pixel (or the given image) from the HTTP test server.
	 *
	 * @param string $source The absolute path of another image (optional).
	 *
	 * @return File
	 */
	private function import_image( string $source = '' ): File {
		$server    = TestServers::get( 'http', $this );
		$directory = TestServers::create_directory( $server );
		copy( '' !== $source ? $source : trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Data/live-example.jpg', $server['root'] . $directory . 'efml-large.jpg' );
		$url = TestServers::get_url( $server, '/files' . $directory . 'efml-large.jpg' );
		$this->assertTrue( @Import::get_instance()->add_url( $url ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		$external_file_obj = Files::get_instance()->get_file_by_url( $url );
		$this->assertInstanceOf( File::class, $external_file_obj );
		$this->assertTrue( $external_file_obj->get_file_type_obj()->is_proxy_enabled() );
		$this->assertTrue( $external_file_obj->is_cached() );
		return $external_file_obj;
	}

	/**
	 * Return the dimensions of the file in the cache of the given image, which the given proxy URL delivers.
	 *
	 * @param File   $external_file_obj The external file.
	 * @param string $url               The URL.
	 *
	 * @return array<int,int>
	 */
	private function get_dimensions_of_cached_file( File $external_file_obj, string $url ): array {
		// get the dimensions in the name of the URL, which the proxy uses to find the file.
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$name = is_string( $query['emlproxy'] ?? null ) ? $query['emlproxy'] : basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$this->assertSame( 1, preg_match( '/-(\d+)x(\d+)\.\w+$/', $name, $matches ), 'dimensions in the URL' );

		// get the dimensions of the cache file.
		$file = $external_file_obj->get_cache_file( array( (int) $matches[1], (int) $matches[2] ) );
		$this->assertFileExists( $file );
		$size = wp_getimagesize( $file );
		$this->assertIsArray( $size );
		return array( (int) $size[0], (int) $size[1] );
	}

	/**
	 * Return the sizes with their expected dimensions for the image of 800 x 600 pixel.
	 *
	 * @return array<string,array<int,mixed>>
	 */
	public function provide_sizes(): array {
		return array(
			'thumbnail (cropped)'      => array( 'thumbnail', 150, 150 ),
			'medium (proportional)'    => array( 'medium', 300, 225 ),
			'own size (cropped)'       => array( 'efml-wide', 400, 100 ),
			'own size only with width' => array( 'efml-width', 200, 150 ),
		);
	}

	/**
	 * Test the sizes via the proxy: the delivered image and the returned dimensions have the dimensions of the size,
	 * also when the size is loaded from the cache.
	 *
	 * @dataProvider provide_sizes
	 *
	 * @param string $size   The requested size.
	 * @param int    $width  The expected width.
	 * @param int    $height The expected height.
	 *
	 * @return void
	 */
	public function test_sizes( string $size, int $width, int $height ): void {
		$external_file_obj = $this->import_image();

		// the new size.
		$image = @wp_get_attachment_image_src( $external_file_obj->get_id(), $size ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$this->assertIsArray( $image );
		$this->assertStringContainsString( Proxy::get_instance()->get_slug(), $image[0] );
		$this->assertSame( array( $width, $height ), array( $image[1], $image[2] ), 'returned dimensions' );
		$this->assertSame( array( $width, $height ), $this->get_dimensions_of_cached_file( $external_file_obj, $image[0] ), 'dimensions of the file' );

		// the size from the cache.
		$cached = @wp_get_attachment_image_src( $external_file_obj->get_id(), $size ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$this->assertIsArray( $cached );
		$this->assertSame( $image[0], $cached[0] );
		$this->assertSame( array( $width, $height ), array( $cached[1], $cached[2] ), 'returned dimensions from the cache' );
	}

	/**
	 * Test that the import with proxy leaves no files in the temporary directory.
	 *
	 * @return void
	 */
	public function test_import_leaves_no_temporary_files(): void {
		$this->import_image();

		$this->assertSame( array(), array_values( array_diff( $this->get_temp_files(), $this->temp_files ) ) );
	}

	/**
	 * Test sizes with another output format of the image editor (e.g. set by plugins for WebP): the size is created
	 * only once in the format of the original, which the proxy delivers with the mime type of the image.
	 *
	 * @return void
	 */
	public function test_other_output_format(): void {
		if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
			$this->markTestSkipped( 'The image editor does not support WebP.' );
		}
		$external_file_obj = $this->import_image();
		add_filter(
			'image_editor_output_format',
			function ( array $formats ): array {
				$formats['image/jpeg'] = 'image/webp';
				return $formats;
			}
		);

		// count the use of the image editor.
		$created = 0;
		add_filter(
			'wp_image_editors',
			function ( array $editors ) use ( &$created ): array {
				++$created;
				return $editors;
			}
		);

		$image  = @wp_get_attachment_image_src( $external_file_obj->get_id(), 'medium' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$cached = @wp_get_attachment_image_src( $external_file_obj->get_id(), 'medium' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$this->assertIsArray( $image );
		$this->assertIsArray( $cached );
		$this->assertSame( 1, $created, 'number of creations' );

		// the size has the format of the original.
		$this->assertFileExists( $external_file_obj->get_cache_file( array( 300, 225 ) ) );
		$this->assertSame( 'image/jpeg', wp_get_image_mime( $external_file_obj->get_cache_file( array( 300, 225 ) ) ) );
		$metadata = (array) wp_get_attachment_metadata( $external_file_obj->get_id() );
		$this->assertSame( 'image/jpeg', $metadata['sizes']['300x225']['mime-type'] ?? '' );
	}

	/**
	 * Test that the sizes are saved without the hooks of the metadata (e.g. for a visitor), but the other metadata is
	 * kept.
	 *
	 * @return void
	 */
	public function test_sizes_are_saved_without_hooks_of_metadata(): void {
		$external_file_obj = $this->import_image();
		$before            = (array) wp_get_attachment_metadata( $external_file_obj->get_id() );
		$calls             = 0;
		add_filter(
			'wp_update_attachment_metadata',
			function ( $data ) use ( &$calls ) {
				++$calls;
				return $data;
			}
		);

		$this->assertIsArray( @wp_get_attachment_image_src( $external_file_obj->get_id(), 'thumbnail' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		$this->assertSame( 0, $calls );
		$after = (array) wp_get_attachment_metadata( $external_file_obj->get_id() );
		$this->assertSame( $before['width'] ?? null, $after['width'] ?? null );
		$this->assertArrayHasKey( '150x150', $after['sizes'] );
	}

	/**
	 * Test that a size is not created, while another request creates a size of this image: the original is used (with
	 * its dimensions constrained to the size like WordPress does it).
	 *
	 * @return void
	 */
	public function test_locked_creation_uses_original(): void {
		$external_file_obj = $this->import_image();
		add_option( \ExternalFilesInMediaLibrary\ExternalFiles\Files::SIZES_LOCK_OPTION . $external_file_obj->get_id(), (string) time(), '', false );

		$image = @wp_get_attachment_image_src( $external_file_obj->get_id(), 'thumbnail' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$this->assertIsArray( $image );
		$this->assertStringNotContainsString( '150x', $image[0] );
		$this->assertSame( array( 150, 113, false ), array( $image[1], $image[2], $image[3] ) );
		$this->assertFileDoesNotExist( $external_file_obj->get_cache_file( array( 150, 150 ) ) );

		// an expired lock is taken over.
		update_option( \ExternalFilesInMediaLibrary\ExternalFiles\Files::SIZES_LOCK_OPTION . $external_file_obj->get_id(), (string) ( time() - 120 ), false );
		$image = @wp_get_attachment_image_src( $external_file_obj->get_id(), 'thumbnail' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$this->assertIsArray( $image );
		$this->assertSame( array( 150, 150 ), array( $image[1], $image[2] ) );
		global $wpdb;
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SELECT `option_value` FROM %i WHERE `option_name` = %s', $wpdb->options, \ExternalFilesInMediaLibrary\ExternalFiles\Files::SIZES_LOCK_OPTION . $external_file_obj->get_id() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Test that the original is used for the size "full" and for sizes, which are not smaller.
	 *
	 * @return void
	 */
	public function test_original_for_full_and_larger_sizes(): void {
		add_image_size( 'efml-large', 2000, 2000 );
		$external_file_obj = $this->import_image();

		foreach ( array( 'full', 'efml-large', array( 1000, 1000 ) ) as $size ) {
			$image = @wp_get_attachment_image_src( $external_file_obj->get_id(), $size ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$this->assertIsArray( $image );
			$this->assertSame( array( 800, 600 ), array( $image[1], $image[2] ) );
		}
		remove_image_size( 'efml-large' );
	}

	/**
	 * Create a JPEG image with the given dimensions and return its path.
	 *
	 * @param int $width  The width.
	 * @param int $height The height.
	 *
	 * @return string
	 */
	private function create_image( int $width, int $height ): string {
		$file  = trailingslashit( get_temp_dir() ) . 'efml-banner-' . uniqid() . '.jpg';
		$image = imagecreatetruecolor( $width, $height );
		imagefilledrectangle( $image, 0, 0, (int) ( $width / 2 ), $height, (int) imagecolorallocate( $image, 200, 0, 0 ) );
		imagejpeg( $image, $file );
		return $file;
	}

	/**
	 * Return the sizes, which the media library uses for the given attachment, with their dimensions (without URLs).
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return array<string,array<int,int>>
	 */
	private function get_sizes_of_media_library( int $attachment_id ): array {
		$response = wp_prepare_attachment_for_js( $attachment_id );
		$this->assertIsArray( $response );
		$sizes = array();
		foreach ( (array) $response['sizes'] as $name => $size ) {
			$sizes[ $name ] = array( (int) $size['width'], (int) $size['height'] );
		}
		ksort( $sizes );
		return $sizes;
	}

	/**
	 * Test that an external image via the proxy has the same sizes in the media library as a local image: the sizes
	 * of the grid and the details and the image of the list (60 x 60, a section of the cropped thumbnail).
	 *
	 * @return void
	 */
	public function test_media_library_like_local_image(): void {
		set_current_screen( 'upload' );
		$file = $this->create_image( 900, 300 );

		// the local image.
		$local_file = trailingslashit( get_temp_dir() ) . 'efml-local-' . uniqid() . '.jpg';
		copy( $file, $local_file );
		$local_id = absint( self::factory()->attachment->create_upload_object( $local_file ) );
		$this->assertGreaterThan( 0, $local_id );

		// the external image.
		$external_file_obj = $this->import_image( $file );

		// the sizes of the grid and the details.
		$this->assertSame( $this->get_sizes_of_media_library( $local_id ), $this->get_sizes_of_media_library( $external_file_obj->get_id() ) );

		// the image of the list view.
		$local    = wp_get_attachment_image_src( $local_id, array( 60, 60 ) );
		$external = @wp_get_attachment_image_src( $external_file_obj->get_id(), array( 60, 60 ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$this->assertIsArray( $local );
		$this->assertIsArray( $external );
		$this->assertSame( array( $local[1], $local[2], $local[3] ), array( $external[1], $external[2], $external[3] ) );
		$this->assertSame( array( 150, 150 ), $this->get_dimensions_of_cached_file( $external_file_obj, $external[0] ), 'the cropped thumbnail' );

		wp_delete_file( $file );
	}
}
