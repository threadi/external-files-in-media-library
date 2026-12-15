<?php
/**
 * Tests for the sources of plugins, which are installed by this plugin.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use ExternalFilesInMediaLibrary\Plugin\Admin\Plugin_Sources\WordPressRepository;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the sources of plugins.
 */
class PluginSources extends externalFilesTests {
	/**
	 * Return the answer of the plugin API of WordPress for the test.
	 *
	 * @param false|object|array<string,mixed> $result The result.
	 * @param string                           $action The requested action.
	 *
	 * @return false|object|array<string,mixed>
	 */
	public function get_plugin_information( false|object|array $result, string $action ): false|object|array {
		// bail if this is not the request for the plugin information.
		if ( 'plugin_information' !== $action ) {
			return $result;
		}

		// return the answer like the plugin repository of WordPress does it.
		return (object) array(
			'slug'          => 'hello-dolly',
			'download_link' => 'https://downloads.wordpress.org/plugin/hello-dolly.zip',
		);
	}

	/**
	 * Test that the download link of a plugin from the repository of WordPress is returned.
	 *
	 * @return void
	 */
	public function test_wordpress_repository_returns_the_download_link(): void {
		add_filter( 'plugins_api', array( $this, 'get_plugin_information' ), 10, 2 );

		$obj = new WordPressRepository();
		$this->assertSame( 'https://downloads.wordpress.org/plugin/hello-dolly.zip', $obj->get_file( array( 'plugin_slug' => 'hello-dolly' ) ) );

		remove_filter( 'plugins_api', array( $this, 'get_plugin_information' ) );
	}
}
