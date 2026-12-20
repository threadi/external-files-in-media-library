<?php
/**
 * Tests for the metadata of files from their source: caption, description and alternative text.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Import;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\SynchronizationTrait;
use ExternalFilesInMediaLibrary\Tests\TestServers;

/**
 * Object to test the metadata of files from their source.
 */
class SourceMetadata extends externalFilesTests {
	use SynchronizationTrait;

	/**
	 * The directory of the local external source.
	 *
	 * @var string
	 */
	private string $directory = '';

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		if ( '' !== $this->directory ) {
			foreach ( (array) glob( $this->directory . '*' ) as $file ) {
				wp_delete_file( (string) $file );
			}
			rmdir( $this->directory ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		parent::tear_down();
	}

	/**
	 * Return a JPEG image with the given IPTC title and caption.
	 *
	 * @param string $title   The title.
	 * @param string $caption The caption.
	 *
	 * @return string The content of the image.
	 */
	private function get_image_with_iptc( string $title, string $caption ): string {
		$iptc = '';
		foreach ( array( '2#005' => $title, '2#120' => $caption ) as $tag => $value ) {
			$iptc .= chr( 0x1C ) . chr( 2 ) . chr( (int) substr( $tag, 2 ) ) . pack( 'n', strlen( $value ) ) . $value;
		}
		$image = iptcembed( $iptc, trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Data/live-example.jpg' );
		$this->assertIsString( $image );
		return $image;
	}

	/**
	 * Create a local external source with the given files and return its URL and ID.
	 *
	 * @param array<string,string> $files The files: name and content.
	 *
	 * @return array{url: string, term_id: int}
	 */
	private function create_source( array $files ): array {
		$this->directory = trailingslashit( (string) realpath( get_temp_dir() ) ) . 'efml-source-metadata-' . uniqid() . '/';
		wp_mkdir_p( $this->directory );
		foreach ( $files as $name => $content ) {
			file_put_contents( $this->directory . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		$term_id = Taxonomy::get_instance()->add( 'local', 'file://' . $this->directory, array( 'path' => array( 'value' => $this->directory ) ) );
		$this->assertGreaterThan( 0, $term_id );
		return array(
			'url'     => 'file://' . $this->directory,
			'term_id' => $term_id,
		);
	}

	/**
	 * Return the file with the given URL.
	 *
	 * @param string $url The URL.
	 *
	 * @return File
	 */
	private function get_file( string $url ): File {
		$external_file_obj = Files::get_instance()->get_file_by_url( $url );
		$this->assertInstanceOf( File::class, $external_file_obj );
		return $external_file_obj;
	}

	/**
	 * Import an image with IPTC data from the HTTP test server.
	 *
	 * @return File
	 */
	private function import_image_with_iptc(): File {
		$server    = TestServers::get( 'http', $this );
		$directory = TestServers::create_directory( $server );
		file_put_contents( $server['root'] . $directory . 'efml-iptc.jpg', $this->get_image_with_iptc( 'Flooded houses', 'Houses in the water' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$url = TestServers::get_url( $server, '/files' . $directory . 'efml-iptc.jpg' );
		$this->assertTrue( @Import::get_instance()->add_url( $url ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return $this->get_file( $url );
	}

	/**
	 * Return whether the proxy is used for images in the tests.
	 *
	 * @return array<string,array<int,int>>
	 */
	public function provide_proxy_settings(): array {
		return array(
			'with proxy'    => array( 1 ),
			'without proxy' => array( 0 ),
		);
	}

	/**
	 * Test that the caption of the IPTC data of an image is used (with and without proxy), but not its title: the
	 * title stays the file name, which the proxy uses in its URL.
	 *
	 * @dataProvider provide_proxy_settings
	 *
	 * @param int $proxy Whether the proxy is used.
	 *
	 * @return void
	 */
	public function test_caption_of_iptc_is_used( int $proxy ): void {
		update_option( 'eml_images_mode', 'external' );
		update_option( 'eml_images_proxy', $proxy );

		$external_file_obj = $this->import_image_with_iptc();

		$post = get_post( $external_file_obj->get_id() );
		$this->assertInstanceOf( \WP_Post::class, $post );
		$this->assertSame( 'Houses in the water', $post->post_excerpt );
		$this->assertSame( 'efml-iptc.jpg', $post->post_title );
	}

	/**
	 * Test that the caption of the IPTC data does not replace a caption, which has been changed in the media library,
	 * when the metadata is saved again (e.g. during a synchronization).
	 *
	 * @return void
	 */
	public function test_caption_of_iptc_keeps_own_caption(): void {
		update_option( 'eml_images_mode', 'external' );
		update_option( 'eml_images_proxy', 1 );
		$external_file_obj = $this->import_image_with_iptc();
		wp_update_post(
			array(
				'ID'           => $external_file_obj->get_id(),
				'post_excerpt' => 'My caption',
			)
		);

		$external_file_obj->set_metadata();

		$post = get_post( $external_file_obj->get_id() );
		$this->assertInstanceOf( \WP_Post::class, $post );
		$this->assertSame( 'My caption', $post->post_excerpt );
	}

	/**
	 * Test the use of the values of the source: empty or unchanged values follow the source, changed values are kept.
	 *
	 * @return void
	 */
	public function test_values_of_source(): void {
		$attachment_id = self::factory()->attachment->create_upload_object( TESTS_PLUGIN_DIR . '/tests/Data/example.pdf' );
		$metadata      = \ExternalFilesInMediaLibrary\ExternalFiles\Source_Metadata::get_instance();

		// the first values.
		$metadata->apply( $attachment_id, array( 'alt' => 'Alt 1', 'caption' => 'Caption 1', 'description' => 'Description 1' ) );
		$this->assertSame( array( 'alt' => 'Alt 1', 'caption' => 'Caption 1', 'description' => 'Description 1' ), $metadata->get_values( $attachment_id ) );

		// change the caption in the media library.
		wp_update_post(
			array(
				'ID'           => $attachment_id,
				'post_excerpt' => 'My caption',
			)
		);

		// new values of the source: the own caption is kept, the others follow (also an empty value).
		$metadata->apply( $attachment_id, array( 'alt' => 'Alt 2', 'caption' => 'Caption 2', 'description' => '' ) );
		$this->assertSame( array( 'alt' => 'Alt 2', 'caption' => 'My caption', 'description' => '' ), $metadata->get_values( $attachment_id ) );

		// values, which the source does not have, are not changed.
		$metadata->apply( $attachment_id, array( 'alt' => 'Alt 3' ) );
		$this->assertSame( array( 'alt' => 'Alt 3', 'caption' => 'My caption', 'description' => '' ), $metadata->get_values( $attachment_id ) );
	}

	/**
	 * Test that copies of a file (e.g. its translations of Polylang or WPML, which copy its post meta) keep their
	 * values: the values of the source are only used for the file, which has been imported.
	 *
	 * @return void
	 */
	public function test_copies_keep_their_values(): void {
		$original_id = self::factory()->attachment->create_upload_object( TESTS_PLUGIN_DIR . '/tests/Data/example.pdf' );
		$copy_id     = self::factory()->attachment->create_upload_object( TESTS_PLUGIN_DIR . '/tests/Data/example.pdf' );
		$metadata    = \ExternalFilesInMediaLibrary\ExternalFiles\Source_Metadata::get_instance();
		$metadata->apply( $original_id, array( 'alt' => 'Alt', 'caption' => 'Caption', 'description' => 'Description' ) );

		// the copy in another language with its own values and the copied post meta.
		foreach ( get_post_custom( $original_id ) as $key => $values ) {
			if ( str_starts_with( (string) $key, '_efml_source' ) ) {
				foreach ( $values as $value ) {
					add_post_meta( $copy_id, (string) $key, wp_slash( maybe_unserialize( $value ) ) );
				}
			}
		}
		wp_update_post(
			array(
				'ID'           => $copy_id,
				'post_excerpt' => 'Beschriftung',
			)
		);
		update_post_meta( $copy_id, '_wp_attachment_image_alt', 'Alternativtext' );

		$metadata->apply( $copy_id, array( 'alt' => 'Alt 2', 'caption' => 'Caption 2', 'description' => 'Description 2' ) );
		$this->assertSame( array( 'alt' => 'Alternativtext', 'caption' => 'Beschriftung', 'description' => '' ), $metadata->get_values( $copy_id ) );
	}

	/**
	 * Test that a synchronization keeps the caption, the description and the alternative text, which have been changed
	 * in the media library.
	 *
	 * @return void
	 */
	public function test_synchronization_keeps_own_values(): void {
		$source = $this->create_source( array( 'efml-keep.jpg' => (string) file_get_contents( trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Data/live-example.jpg' ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->enable_synchronization();
		$this->run_sync( 'cron', $source['url'], $source['term_id'] );
		$attachment_id = $this->get_file( $source['url'] . 'efml-keep.jpg' )->get_id();

		// change the values in the media library.
		wp_update_post(
			array(
				'ID'           => $attachment_id,
				'post_excerpt' => 'My caption',
				'post_content' => 'My description',
			)
		);
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', 'My alternative text' );

		$this->run_sync( 'cron', $source['url'], $source['term_id'] );

		$post = get_post( $attachment_id );
		$this->assertInstanceOf( \WP_Post::class, $post );
		$this->assertSame( 'My caption', $post->post_excerpt );
		$this->assertSame( 'My description', $post->post_content );
		$this->assertSame( 'My alternative text', get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
	}
}
