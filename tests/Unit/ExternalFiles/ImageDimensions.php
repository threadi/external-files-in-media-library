<?php
/**
 * Tests for the dimensions of external images without proxy.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Import;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\TestServers;
use WP_Error;

/**
 * Object to test the dimensions of external images, which are delivered without proxy from their external source.
 */
class ImageDimensions extends externalFilesTests {
	/**
	 * The URL of the test image (800 x 600 pixel).
	 */
	private const URL = 'https://example.com/efml-dimensions.jpg';

	/**
	 * The requests of the test image: the method and the requested range.
	 *
	 * @var array<int,string>
	 */
	private array $requests = array();

	/**
	 * The content of the test image (the content of the file, if empty).
	 *
	 * @var string
	 */
	private string $content = '';

	/**
	 * Whether the server ignores requested ranges and sends always the complete file.
	 *
	 * @var bool
	 */
	private bool $ignore_ranges = false;

	/**
	 * Prepare each test: images remain external and are delivered without proxy.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		update_option( 'eml_images_mode', 'external' );
		update_option( 'eml_images_proxy', 0 );
		$this->replace_http_mock( array( $this, 'answer_image_requests' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_http_mock( array( $this, 'answer_image_requests' ) );
		parent::tear_down();
	}

	/**
	 * Return the path of the test image.
	 *
	 * @return string
	 */
	private function get_image_path(): string {
		return trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Data/live-example.jpg';
	}

	/**
	 * Answer the requests of the test image like a web server with support of ranges.
	 *
	 * @param false|array<string,mixed>|WP_Error $response    The response.
	 * @param array<string,mixed>                $parsed_args The arguments of the request.
	 * @param string                             $url         The URL.
	 *
	 * @return false|array<string,mixed>|WP_Error
	 */
	public function answer_image_requests( false|array|WP_Error $response, array $parsed_args, string $url ): false|array|WP_Error {
		// let other requests use the default answers.
		if ( self::URL !== $url ) {
			return self::filter_http_requests( $response, $parsed_args, $url );
		}

		// get the requested range.
		$range   = (string) ( $parsed_args['headers']['Range'] ?? $parsed_args['headers']['range'] ?? '' );
		$content = '' !== $this->content ? $this->content : (string) file_get_contents( $this->get_image_path() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$headers = array(
			'content-type'   => 'image/jpeg',
			'content-length' => (string) strlen( $content ),
		);
		$this->requests[] = $parsed_args['method'] . ( '' !== $range ? ' ' . $range : '' );

		// the header.
		if ( 'HEAD' === $parsed_args['method'] ) {
			return self::get_http_response( $url, 200, $headers );
		}

		// a part of the file.
		$status = 200;
		if ( ! $this->ignore_ranges && 1 === preg_match( '/^bytes=(\d+)-(\d+)$/', $range, $matches ) ) {
			$content                   = substr( $content, (int) $matches[1], (int) $matches[2] - (int) $matches[1] + 1 );
			$headers['content-length'] = (string) strlen( $content );
			$status                    = 206;
		}

		// a download saves the file.
		if ( ! empty( $parsed_args['filename'] ) ) {
			file_put_contents( $parsed_args['filename'], $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return self::get_http_response( $url, $status, $headers );
		}

		// return the content.
		return self::get_http_response( $url, $status, $headers, $content );
	}

	/**
	 * Import the test image and return it.
	 *
	 * @return File
	 */
	private function import_image(): File {
		$this->assertTrue( Import::get_instance()->add_url( self::URL ) );
		$external_file_obj = Files::get_instance()->get_file_by_url( self::URL );
		$this->assertInstanceOf( File::class, $external_file_obj );
		$this->assertFalse( $external_file_obj->get_file_type_obj()->is_proxy_enabled() );
		$this->assertFalse( $external_file_obj->is_locally_saved() );
		return $external_file_obj;
	}

	/**
	 * Test that the import of an image without proxy saves its dimensions and its file size, loading only the start of
	 * the file.
	 *
	 * @return void
	 */
	public function test_import_saves_dimensions(): void {
		$external_file_obj = $this->import_image();

		$metadata = wp_get_attachment_metadata( $external_file_obj->get_id() );
		$this->assertIsArray( $metadata );
		$this->assertSame( 800, $metadata['width'] ?? null );
		$this->assertSame( 600, $metadata['height'] ?? null );
		$this->assertSame( (int) filesize( $this->get_image_path() ), $metadata['filesize'] ?? null );

		// the file has not been downloaded completely.
		$this->assertNotContains( 'GET', $this->requests );
	}

	/**
	 * Test the size "full" of an image without proxy: the URL with the dimensions of the original.
	 *
	 * @return void
	 */
	public function test_full_size(): void {
		$external_file_obj = $this->import_image();

		$this->assertSame( array( self::URL, 800, 600, false ), wp_get_attachment_image_src( $external_file_obj->get_id(), 'full' ) );
	}

	/**
	 * Return the registered sizes with their expected dimensions for the image of 800 x 600 pixel.
	 *
	 * @return array<string,array<int,mixed>>
	 */
	public function provide_sizes(): array {
		return array(
			'thumbnail (cropped)'           => array( 'thumbnail', 150, 150 ),
			'medium (proportional)'         => array( 'medium', 300, 225 ),
			'own size (cropped)'            => array( 'efml-wide', 400, 100 ),
			'own size only with width'      => array( 'efml-width', 200, 150 ),
			'own size larger than original' => array( 'efml-large', 800, 600 ),
			'size as array'                 => array( array( 200, 200 ), 200, 150 ),
		);
	}

	/**
	 * Test the registered sizes of an image without proxy: the URL of the original with the dimensions of the size.
	 *
	 * @dataProvider provide_sizes
	 *
	 * @param string|array<int,int> $size   The requested size.
	 * @param int                   $width  The expected width.
	 * @param int                   $height The expected height.
	 *
	 * @return void
	 */
	public function test_sizes( string|array $size, int $width, int $height ): void {
		add_image_size( 'efml-wide', 400, 100, true );
		add_image_size( 'efml-width', 200, 0 );
		add_image_size( 'efml-large', 2000, 2000 );
		$external_file_obj = $this->import_image();

		$image = wp_get_attachment_image_src( $external_file_obj->get_id(), $size );
		$this->assertIsArray( $image );
		$this->assertSame( self::URL, $image[0] );
		$this->assertSame( $width, $image[1] );
		$this->assertSame( $height, $image[2] );

		remove_image_size( 'efml-wide' );
		remove_image_size( 'efml-width' );
		remove_image_size( 'efml-large' );
	}

	/**
	 * Test that the HTML of the image contains the dimensions.
	 *
	 * @return void
	 */
	public function test_html_contains_dimensions(): void {
		$external_file_obj = $this->import_image();

		$html = wp_get_attachment_image( $external_file_obj->get_id(), 'medium' );
		$this->assertStringContainsString( 'width="300"', $html );
		$this->assertStringContainsString( 'height="225"', $html );
	}

	/**
	 * Test the import of an image without proxy from an FTP server: its dimensions are read from the temporary file of
	 * the import, which is deleted afterwards.
	 *
	 * @return void
	 */
	public function test_import_via_ftp_uses_temporary_file(): void {
		$server = TestServers::get( 'ftp', $this );
		$url    = TestServers::get_url( $server, TestServers::create_directory( $server ) . 'example-red.jpg' );

		// remember the temporary file of the import.
		$temp_files = array();
		add_filter(
			'efml_external_file_infos',
			function ( array $results ) use ( &$temp_files ): array {
				if ( ! empty( $results['tmp-file'] ) ) {
					$temp_files[] = $results['tmp-file'];
				}
				return $results;
			}
		);

		$import = Import::get_instance();
		$import->set_fields( TestServers::get_fields( $server ) );
		$this->assertTrue( @$import->add_url( $url ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$import->set_fields( array() );

		// the dimensions of the image (120 x 80 pixel).
		$external_file_obj = Files::get_instance()->get_file_by_url( $url );
		$this->assertInstanceOf( File::class, $external_file_obj );
		$metadata = wp_get_attachment_metadata( $external_file_obj->get_id() );
		$this->assertIsArray( $metadata );
		$this->assertSame( 120, $metadata['width'] ?? null );
		$this->assertSame( 80, $metadata['height'] ?? null );
		$this->assertIsArray( $metadata['image_meta'] ?? null );

		// the temporary file has been deleted.
		$this->assertNotEmpty( $temp_files );
		foreach ( $temp_files as $temp_file ) {
			$this->assertFileDoesNotExist( $temp_file );
		}
	}

	/**
	 * Return the test image with metadata of the given size before its dimensions.
	 *
	 * @param int $size The size of the metadata in bytes.
	 *
	 * @return string
	 */
	private function get_image_with_large_metadata( int $size ): string {
		$content  = (string) file_get_contents( $this->get_image_path() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$segments = '';
		while ( $size > 0 ) {
			$length    = min( $size, 65000 );
			$segments .= "\xFF\xEF" . pack( 'n', $length + 2 ) . str_repeat( 'x', $length );
			$size     -= $length;
		}
		// insert the segments (APP15) after the start of the image.
		return substr( $content, 0, 2 ) . $segments . substr( $content, 2 );
	}

	/**
	 * Test an image with large metadata before its dimensions: a larger part of the file is loaded.
	 *
	 * @return void
	 */
	public function test_large_metadata_loads_larger_part(): void {
		$this->content = $this->get_image_with_large_metadata( 200000 );

		$metadata = wp_get_attachment_metadata( $this->import_image()->get_id() );
		$this->assertIsArray( $metadata );
		$this->assertSame( 800, $metadata['width'] ?? null );
		$this->assertSame( 600, $metadata['height'] ?? null );
		$this->assertContains( 'GET bytes=0-65535', $this->requests );
		$this->assertContains( 'GET bytes=0-1048575', $this->requests );
	}

	/**
	 * Test a server, which ignores ranges and sends the complete file.
	 *
	 * @return void
	 */
	public function test_server_without_ranges(): void {
		$this->ignore_ranges = true;

		$metadata = wp_get_attachment_metadata( $this->import_image()->get_id() );
		$this->assertIsArray( $metadata );
		$this->assertSame( 800, $metadata['width'] ?? null );
		$this->assertSame( 600, $metadata['height'] ?? null );
	}

	/**
	 * Test a file, whose dimensions could not be detected: it is imported without them, the sizes use the dimensions of
	 * the settings like before.
	 *
	 * @return void
	 */
	public function test_undetectable_dimensions(): void {
		$this->content = str_repeat( 'no image ', 100 );

		$external_file_obj = $this->import_image();

		$metadata = wp_get_attachment_metadata( $external_file_obj->get_id() );
		$this->assertArrayNotHasKey( 'width', (array) $metadata );
		$this->assertSame( array( self::URL, 0, 0, false ), wp_get_attachment_image_src( $external_file_obj->get_id(), 'full' ) );
		$this->assertSame( array( self::URL, 300, 300, false ), wp_get_attachment_image_src( $external_file_obj->get_id(), 'medium' ) );
	}

	/**
	 * Test that the temporary file of an import is used for the dimensions and the image metadata, without loading the
	 * file again, and that it is deleted afterwards.
	 *
	 * @return void
	 */
	public function test_temporary_file_of_import_is_used(): void {
		// simulate a protocol, which loads the file during the import.
		$temp_file = wp_tempnam( 'efml-dimensions.jpg' );
		copy( $this->get_image_path(), $temp_file );
		add_filter(
			'efml_external_file_infos',
			function ( array $results ) use ( $temp_file ): array {
				$results['tmp-file'] = $temp_file;
				return $results;
			}
		);

		$metadata = wp_get_attachment_metadata( $this->import_image()->get_id() );
		$this->assertIsArray( $metadata );
		$this->assertSame( 800, $metadata['width'] ?? null );
		$this->assertSame( 600, $metadata['height'] ?? null );
		$this->assertIsArray( $metadata['image_meta'] ?? null );
		$this->assertSame( array( 'HEAD' ), array_values( array_unique( $this->requests ) ) );
		$this->assertFileDoesNotExist( $temp_file );
	}

	/**
	 * Test files of former versions without dimensions: the sizes use the dimensions of the registered sizes.
	 *
	 * @return void
	 */
	public function test_files_without_dimensions(): void {
		add_image_size( 'efml-wide', 400, 100, true );
		$external_file_obj = $this->import_image();
		$metadata          = (array) wp_get_attachment_metadata( $external_file_obj->get_id() );
		unset( $metadata['width'], $metadata['height'] );
		wp_update_attachment_metadata( $external_file_obj->get_id(), $metadata );

		$this->assertSame( array( self::URL, 0, 0, false ), wp_get_attachment_image_src( $external_file_obj->get_id(), 'full' ) );
		$this->assertSame( array( self::URL, 300, 300, false ), wp_get_attachment_image_src( $external_file_obj->get_id(), 'medium' ) );
		$this->assertSame( array( self::URL, 400, 100, false ), wp_get_attachment_image_src( $external_file_obj->get_id(), 'efml-wide' ) );
		remove_image_size( 'efml-wide' );
	}
}
