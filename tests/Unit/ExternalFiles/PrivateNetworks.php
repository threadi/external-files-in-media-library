<?php
/**
 * Tests for the requests to private networks.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Services\Rest;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the requests to private networks.
 */
class PrivateNetworks extends externalFilesTests {
	/**
	 * Test that the check of WordPress for unsafe URLs is only disabled, if private networks are allowed.
	 *
	 * @return void
	 */
	public function test_check_for_unsafe_urls_depends_on_the_option(): void {
		$file_obj = Files::get_instance()->get_file( 0 );
		$args     = array( 'reject_unsafe_urls' => true );

		// allowed (installations of older versions).
		update_option( Helper::OPTION_PRIVATE_NETWORKS, 1 );
		$this->assertTrue( Helper::is_private_network_allowed() );
		$this->assertFalse( $file_obj->disable_check_for_unsafe_urls( $args )['reject_unsafe_urls'] );
		$this->assertFalse( Rest::get_instance()->disable_check_for_unsafe_urls( $args )['reject_unsafe_urls'] );

		// not allowed (new installations).
		update_option( Helper::OPTION_PRIVATE_NETWORKS, 0 );
		$this->assertFalse( Helper::is_private_network_allowed() );
		$this->assertTrue( $file_obj->disable_check_for_unsafe_urls( $args )['reject_unsafe_urls'] );
		$this->assertTrue( Rest::get_instance()->disable_check_for_unsafe_urls( $args )['reject_unsafe_urls'] );

		// via hook.
		add_filter( 'efml_allow_private_networks', '__return_true' );
		$this->assertFalse( $file_obj->disable_check_for_unsafe_urls( $args )['reject_unsafe_urls'] );
		remove_filter( 'efml_allow_private_networks', '__return_true' );
	}

	/**
	 * Test that a missing option means "allowed", like before version 6.1.1 (e.g. directly after an update).
	 *
	 * @return void
	 */
	public function test_missing_option_keeps_the_former_behavior(): void {
		delete_option( Helper::OPTION_PRIVATE_NETWORKS );
		$this->assertTrue( Helper::is_private_network_allowed() );
	}

	/**
	 * Test that a new installation disables requests to private networks and an existing installation keeps them.
	 *
	 * @return void
	 */
	public function test_activation_sets_the_option_only_for_new_installations(): void {
		$version = get_option( 'efmlVersion' );

		// existing installation: the option stays missing (= allowed).
		delete_option( Helper::OPTION_PRIVATE_NETWORKS );
		update_option( 'efmlVersion', '6.1.0' );
		\ExternalFilesInMediaLibrary\Plugin\Install::get_instance()->disable_private_networks_for_new_installation();
		$this->assertNull( get_option( Helper::OPTION_PRIVATE_NETWORKS, null ) );
		$this->assertTrue( Helper::is_private_network_allowed() );

		// new installation.
		delete_option( Helper::OPTION_PRIVATE_NETWORKS );
		delete_option( 'efmlVersion' );
		\ExternalFilesInMediaLibrary\Plugin\Install::get_instance()->disable_private_networks_for_new_installation();
		$value = get_option( Helper::OPTION_PRIVATE_NETWORKS, null );
		$this->assertNotNull( $value );
		$this->assertSame( 0, absint( $value ) );
		$this->assertFalse( Helper::is_private_network_allowed() );

		// restore the version.
		update_option( 'efmlVersion', $version );
	}

	/**
	 * Test the value for a missing option: allowed for installations of older versions, disabled for new ones.
	 *
	 * @return void
	 */
	public function test_default_for_missing_option(): void {
		$version = get_option( 'efmlVersion' );
		$install = \ExternalFilesInMediaLibrary\Plugin\Install::get_instance();

		update_option( 'efmlVersion', '6.1.0' );
		$this->assertSame( 1, $install->get_private_networks_default() );

		delete_option( 'efmlVersion' );
		$this->assertSame( 0, $install->get_private_networks_default() );

		// restore the version.
		update_option( 'efmlVersion', $version );
	}

	/**
	 * Test that the missing option is saved with the value for the website, not with the default of the setting
	 * (e.g. for a website, on which the plugin runs without its activation).
	 *
	 * @return void
	 */
	public function test_save_missing_defaults_uses_value_for_website(): void {
		$version  = get_option( 'efmlVersion' );
		$settings = \ExternalFilesInMediaLibrary\Plugin\Settings::get_instance();

		// new installation: disabled.
		$this->save_missing_private_networks_option( '' );
		$this->assertSame( 0, absint( get_option( Helper::OPTION_PRIVATE_NETWORKS, null ) ) );
		$this->assertFalse( Helper::is_private_network_allowed() );

		// installation of an older version: allowed.
		$this->save_missing_private_networks_option( '6.1.0' );
		$this->assertSame( 1, absint( get_option( Helper::OPTION_PRIVATE_NETWORKS, null ) ) );

		// restore the version.
		update_option( 'efmlVersion', $version );
	}

	/**
	 * Delete the option for requests to private networks and let the settings save it again with the given version.
	 *
	 * @param string $version The saved version of the plugin (empty for none).
	 *
	 * @return void
	 */
	private function save_missing_private_networks_option( string $version ): void {
		// set the version.
		if ( '' === $version ) {
			delete_option( 'efmlVersion' );
		} else {
			update_option( 'efmlVersion', $version );
		}

		// delete the option and its mark as checked.
		delete_option( Helper::OPTION_PRIVATE_NETWORKS );
		$checked = get_option( \ExternalFilesInMediaLibrary\Plugin\Settings::DEFAULTS_OPTION, array() );
		if ( is_array( $checked ) ) {
			unset( $checked[ Helper::OPTION_PRIVATE_NETWORKS ] );
			update_option( \ExternalFilesInMediaLibrary\Plugin\Settings::DEFAULTS_OPTION, $checked, true );
		}

		// save the missing defaults.
		\ExternalFilesInMediaLibrary\Plugin\Settings::get_instance()->save_missing_defaults();
		$this->assertNotNull( get_option( Helper::OPTION_PRIVATE_NETWORKS, null ) );
	}
}
