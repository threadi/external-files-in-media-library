<?php
/**
 * Trait with helpers for the tests of files in contents.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests;

use ExternalFilesInMediaLibrary\ExternalFiles\Content_Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Index;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Scan;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Urls;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;

/**
 * Helpers for the tests of files in contents.
 */
trait ContentFilesTrait {
	/**
	 * Search in all contents.
	 *
	 * @return void
	 */
	protected function scan_contents(): void {
		Content_Scan::get_instance()->start();
		Content_Scan::get_instance()->process( microtime( true ) + 60 );
		$this->assertFalse( Content_Scan::get_instance()->is_running() );
	}

	/**
	 * Return the entry for a URL.
	 *
	 * @param string $url The URL.
	 *
	 * @return array<string,string>|null
	 */
	protected function get_entry( string $url ): ?array {
		foreach ( Content_Index::get_instance()->query( array( 'per_page' => 100 ) )['items'] as $row ) {
			if ( $row['url'] === $url ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Return the URLs in the index.
	 *
	 * @return array<int,string>
	 */
	protected function get_urls(): array {
		$urls = array_column( Content_Index::get_instance()->query( array( 'per_page' => 100 ) )['items'], 'url' );
		sort( $urls );
		return $urls;
	}

	/**
	 * Create an external image without loading it.
	 *
	 * @param string $url The URL.
	 *
	 * @return int
	 */
	protected function create_external_image( string $url ): int {
		// deliver images via the proxy, independent of the settings of other tests.
		update_option( 'eml_images_mode', 'external' );
		update_option( 'eml_images_proxy', 1 );

		// create it.
		$name          = wp_basename( explode( '?', $url )[0] );
		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => $name,
				'post_mime_type' => 'image/jpeg',
			),
			$url
		);
		$file          = Files::get_instance()->get_file( $attachment_id );
		$file->set_url( $url );
		$file->set_title( $name );
		$file->set_mime_type( 'image/jpeg' );
		$file->set_availability( true );
		$this->assertTrue( $file->is_valid() );
		return $attachment_id;
	}

	/**
	 * Deliver a URL via the media library: search for it in a new post and run the action.
	 *
	 * @param string $url The URL of an image.
	 *
	 * @return int The attachment.
	 */
	protected function deliver( string $url ): int {
		$attachment_id = $this->create_external_image( $url );
		self::factory()->post->create( array( 'post_content' => '<img src="' . $url . '" alt="">' ) );
		$this->scan_contents();
		$row = $this->get_entry( $url );
		$this->assertIsArray( $row );
		$this->assertTrue( Content_Files::get_instance()->run_action( absint( $row['id'] ), Content_Files::ACTION_DELIVER ) );
		$this->assertNotSame( '', Content_Urls::get_instance()->get_target( $attachment_id ) );
		return $attachment_id;
	}
}
