<?php
/**
 * Tests for the setting for requests to private networks in a multisite.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Install;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test that the websites of a multisite use the setting of the main website for requests to private
 * networks, when this plugin runs on them for the first time.
 */
class PrivateNetworksMultisite extends externalFilesTests {
	/**
	 * The ID of the website of this test class.
	 *
	 * @var int
	 */
	private static int $site_id = 0;

	/**
	 * Create the website once for this class (see tests/Unit/Services/MultisiteNetwork.php).
	 *
	 * @param \WP_UnitTest_Factory $factory The factory of the test framework.
	 *
	 * @return void
	 */
	public static function wpSetUpBeforeClass( \WP_UnitTest_Factory $factory ): void {
		if ( ! is_multisite() ) {
			return;
		}
		self::$site_id = absint( $factory->blog->create() );
	}

	/**
	 * Delete the website of this class.
	 *
	 * @return void
	 */
	public static function wpTearDownAfterClass(): void {
		if ( self::$site_id > 0 ) {
			wp_delete_site( self::$site_id );
		}
	}

	/**
	 * Skip the tests outside a multisite.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs only in a multisite (WP_MULTISITE=1).' );
		}
	}

	/**
	 * Return the setting, which the website of this class gets, when the plugin runs on it for the first time.
	 *
	 * @return int|null
	 */
	private function get_value_of_new_site(): ?int {
		switch_to_blog( self::$site_id );
		try {
			// the plugin has not run on this website yet.
			delete_option( 'efmlVersion' );
			delete_option( Helper::OPTION_PRIVATE_NETWORKS );

			// run the first step of the update routine for this website.
			Install::get_instance()->disable_private_networks_for_new_installation();

			// return the saved value.
			$value = get_option( Helper::OPTION_PRIVATE_NETWORKS, null );
			return null === $value ? null : absint( $value );
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Test that a website uses the saved setting of the main website.
	 *
	 * @return void
	 */
	public function test_website_uses_setting_of_main_website(): void {
		// a network, in which the main website has disabled them (e.g. a new installation).
		update_option( Helper::OPTION_PRIVATE_NETWORKS, 0 );
		$this->assertSame( 0, $this->get_value_of_new_site() );

		// a network, in which the main website allows them.
		update_option( Helper::OPTION_PRIVATE_NETWORKS, 1 );
		$this->assertSame( 1, $this->get_value_of_new_site() );
	}

	/**
	 * Test that a website of a network, whose main website has been installed before 6.2.0 without a saved setting,
	 * keeps the former behavior.
	 *
	 * @return void
	 */
	public function test_website_of_older_network_keeps_former_behavior(): void {
		$version = get_option( 'efmlVersion' );

		// main website of an older version without the setting.
		delete_option( Helper::OPTION_PRIVATE_NETWORKS );
		update_option( 'efmlVersion', '6.1.0' );
		$this->assertSame( 1, $this->get_value_of_new_site() );

		// main website without saved version and without setting: new installation.
		delete_option( 'efmlVersion' );
		$this->assertSame( 0, $this->get_value_of_new_site() );

		// restore the version.
		update_option( 'efmlVersion', $version );
	}

	/**
	 * Test that the main website itself is a new installation.
	 *
	 * @return void
	 */
	public function test_main_website_is_new_installation(): void {
		$this->assertSame( 0, Install::get_instance()->get_private_networks_default_for_new_site() );
	}
}
