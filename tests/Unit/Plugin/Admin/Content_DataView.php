<?php
/**
 * Tests for the overview of the files in contents.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin\Admin;

use ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing;
use ExternalFilesInMediaLibrary\Tests\ContentFilesTrait;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ReflectionMethod;

/**
 * Object to test the overview of the files in contents.
 */
class Content_DataView extends externalFilesTests {
	use ContentFilesTrait;

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		if ( ! $this->get_view()->is_usable() ) {
			$this->markTestSkipped( 'The overview requires WordPress 7.0.' );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$_GET = array();
		wp_dequeue_script( 'efml-content-files' );
		parent::tear_down();
	}

	/**
	 * Return the tested object.
	 *
	 * @return \ExternalFilesInMediaLibrary\Plugin\Admin\Content_DataView
	 */
	private function get_view(): \ExternalFilesInMediaLibrary\Plugin\Admin\Content_DataView {
		return \ExternalFilesInMediaLibrary\Plugin\Admin\Content_DataView::get_instance();
	}

	/**
	 * Test who could see the overview and when.
	 *
	 * @return void
	 */
	public function test_request(): void {
		$this->assertFalse( $this->get_view()->is_requested() );
		wp_parse_str( (string) wp_parse_url( $this->get_view()->get_url(), PHP_URL_QUERY ), $parameters );
		$_GET = $parameters;
		$this->assertTrue( $this->get_view()->is_requested() );
		$this->assertStringStartsWith( Directory_Listing::get_instance()->get_view_directory_url( false ), $this->get_view()->get_url() );

		// not without the permission.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertFalse( $this->get_view()->is_available() );
		$this->assertFalse( $this->get_view()->is_requested() );
	}

	/**
	 * Test the configuration for the script: the filters contain only used editors and post types.
	 *
	 * @return void
	 */
	public function test_configuration(): void {
		$configuration = $this->get_view()->get_configuration();
		$this->assertFalse( $configuration['hasResult'] );
		$this->assertSame( array(), $configuration['builders'] );
		$this->assertNotSame( '', $configuration['exportHint'] );

		$post_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_post_meta( $post_id, 'dslc_code', '<img src="https://a.example/1.jpg">' );
		$this->scan_contents();
		$configuration = $this->get_view()->get_configuration();
		$this->assertTrue( $configuration['hasResult'] );
		$this->assertSame( array( array( 'value' => 'live-composer', 'label' => 'Live Composer' ) ), $configuration['builders'] );
		$this->assertSame( array( array( 'value' => 'page', 'label' => 'Pages' ) ), $configuration['postTypes'] );
		$this->assertCount( 5, $configuration['cases'] );
		$this->assertCount( 5, $configuration['statuses'] );
		$this->assertCount( 6, $configuration['actions'] );

		// each text, which the script uses, is available.
		preg_match_all( '#\btexts\.([a-z_]+)#', (string) file_get_contents( TESTS_PLUGIN_DIR . '/src/content-files.js' ), $matches );
		$this->assertNotEmpty( $matches[1] );
		foreach ( array_unique( $matches[1] ) as $name ) {
			$this->assertNotEmpty( $configuration['texts'][ $name ] ?? '', $name );
		}
	}

	/**
	 * Test the output and the scripts.
	 *
	 * @return void
	 */
	public function test_output(): void {
		$this->get_view()->add_scripts();
		$this->assertTrue( wp_script_is( 'efml-content-files' ) );
		$this->assertTrue( wp_style_is( 'efml-content-files' ) );
		$this->assertStringContainsString( 'window.efmlContentFiles = {', implode( '', wp_scripts()->get_data( 'efml-content-files', 'before' ) ) );
		ob_start();
		$this->get_view()->render();
		$this->assertStringContainsString( '<div id="efml-content-files"></div>', (string) ob_get_clean() );

		// the link to it on the page with the services.
		$method = new ReflectionMethod( \ExternalFilesInMediaLibrary\Plugin\Admin\Services_DataView::class, 'get_actions' );
		$this->assertStringContainsString( (string) wp_json_encode( $this->get_view()->get_url() ), (string) wp_json_encode( $method->invoke( \ExternalFilesInMediaLibrary\Plugin\Admin\Services_DataView::get_instance() ) ) );
	}
}
