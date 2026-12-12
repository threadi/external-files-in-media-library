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
}
