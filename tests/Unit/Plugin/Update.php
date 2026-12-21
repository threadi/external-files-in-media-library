<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\Plugin\Update.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use easyDirectoryListingForWordPress\Crypt;
use ExternalFilesInMediaLibrary\Services\DropBox;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\Plugin\Update.
 */
class Update extends externalFilesTests {
	/**
	 * Run the update step for version 5.2.3.
	 *
	 * @return void
	 */
	private function run_version523(): void {
		$method = new \ReflectionMethod( \ExternalFilesInMediaLibrary\Plugin\Update::class, 'version523' );
		$method->invoke( \ExternalFilesInMediaLibrary\Plugin\Update::get_instance() );
	}

	/**
	 * Return the decrypted global Dropbox token.
	 *
	 * @return mixed
	 */
	private function get_decrypted_token(): mixed {
		$value = get_option( 'efml_dropbox_access_tokens', '' );
		$this->assertIsString( $value );
		return json_decode( Crypt::get_instance()->decrypt( $value, DropBox::ACCESS_TOKENS_OPTION_CONTEXT ), true );
	}

	/**
	 * Test that the update to 5.2.3 encrypts the token of older versions and could run again without changing it
	 * (e.g. after an interrupted update, which has not saved the new version).
	 *
	 * @return void
	 */
	public function test_version523_could_run_again(): void {
		$token = array(
			'access_token'  => 'abc',
			'refresh_token' => 'def',
			'expires'       => 1234567890,
		);

		// the token of a version before 5.2.3.
		update_option( 'efml_dropbox_access_tokens', $token );

		// the update encrypts it.
		$this->run_version523();
		$encrypted = get_option( 'efml_dropbox_access_tokens', '' );
		$this->assertIsString( $encrypted );
		$this->assertSame( $token, $this->get_decrypted_token() );

		// a second run changes nothing.
		$this->run_version523();
		$this->assertSame( $encrypted, get_option( 'efml_dropbox_access_tokens', '' ) );
		$this->assertSame( $token, $this->get_decrypted_token() );
	}

	/**
	 * Test that the update to 5.2.3 does nothing without a token.
	 *
	 * @return void
	 */
	public function test_version523_without_token(): void {
		delete_option( 'efml_dropbox_access_tokens' );
		$this->run_version523();
		$this->assertFalse( get_option( 'efml_dropbox_access_tokens', false ) );
	}

	/**
	 * Run the given update step.
	 *
	 * @param string $version The name of the method, e.g. "version551".
	 *
	 * @return void
	 */
	private function run_step( string $version ): void {
		$method = new \ReflectionMethod( \ExternalFilesInMediaLibrary\Plugin\Update::class, $version );
		$method->invoke( \ExternalFilesInMediaLibrary\Plugin\Update::get_instance() );
	}

	/**
	 * Test the update to 4.0.0: the intervals of former versions are changed to the intervals of this plugin, also if
	 * the update runs again (e.g. after an interruption, which has not saved the new version).
	 *
	 * @return void
	 */
	public function test_version400_maps_intervals(): void {
		update_option( 'eml_check_interval', 'daily' );
		update_option( 'eml_queue_interval', 'weekly' );

		$this->run_step( 'version400' );

		$this->assertSame( 'efml_24hourly', get_option( 'eml_check_interval' ) );
		$this->assertSame( 'efml_weekly', get_option( 'eml_queue_interval' ) );

		// it could run again without changing them.
		$this->run_step( 'version400' );
		$this->assertSame( 'efml_24hourly', get_option( 'eml_check_interval' ) );
		$this->assertSame( 'efml_weekly', get_option( 'eml_queue_interval' ) );

		// a disabled check stays disabled.
		update_option( 'eml_check_interval', 'eml_disable_check' );
		$this->run_step( 'version400' );
		$this->assertSame( 'eml_disable_check', get_option( 'eml_check_interval' ) );
	}

	/**
	 * Test the update to 5.4.0: external sources with an interval and a schedule get the enabled synchronization.
	 *
	 * @return void
	 */
	public function test_version540_enables_synchronization_of_scheduled_sources(): void {
		$scheduled = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->add( 'local', 'file:///tmp/efml-update-scheduled/', array() );
		$other     = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->add( 'local', 'file:///tmp/efml-update-other/', array() );
		update_term_meta( $scheduled, 'interval', 'efml_hourly' );
		update_term_meta( $other, 'interval', 'efml_hourly' );

		// only the first one has a schedule, like versions before 5.4.0 saved it.
		update_option( 'eml_sync', 1 );
		\ExternalFilesInMediaLibrary\ExternalFiles\Synchronization::get_instance()->set_state( $scheduled, 1 );
		delete_term_meta( $scheduled, 'sync' );
		delete_term_meta( $other, 'sync' );

		$this->run_step( 'version540' );

		$this->assertSame( 1, absint( get_term_meta( $scheduled, 'sync', true ) ) );
		$this->assertSame( '', get_term_meta( $other, 'sync', true ) );
		\ExternalFilesInMediaLibrary\ExternalFiles\Synchronization::get_instance()->set_state( $scheduled, 0 );
	}

	/**
	 * Test the update to 5.5.1: URLs in the queue with HTML entities are decoded, duplicates are removed.
	 *
	 * @return void
	 */
	public function test_version551_decodes_urls_in_the_queue(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'eml_queue';
		\ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Queue::get_instance()->clear();

		$wpdb->insert( $table, array( 'url' => 'https://example.com/m&auml;rz.pdf', 'state' => 'error', 'time' => gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$broken = absint( $wpdb->insert_id );
		$wpdb->insert( $table, array( 'url' => 'https://example.com/b.pdf?a=1&b=2', 'state' => 'new', 'time' => gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$plain = absint( $wpdb->insert_id );
		$wpdb->insert( $table, array( 'url' => 'https://example.com/it&#039;s.pdf', 'state' => 'new', 'time' => gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$duplicate = absint( $wpdb->insert_id );
		$wpdb->insert( $table, array( 'url' => "https://example.com/it's.pdf", 'state' => 'new', 'time' => gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$this->run_step( 'version551' );

		$this->assertSame( 'https://example.com/märz.pdf', $wpdb->get_var( $wpdb->prepare( 'SELECT `url` FROM %i WHERE `id` = %d', $table, $broken ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( 'new', $wpdb->get_var( $wpdb->prepare( 'SELECT `state` FROM %i WHERE `id` = %d', $table, $broken ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertSame( 'https://example.com/b.pdf?a=1&b=2', $wpdb->get_var( $wpdb->prepare( 'SELECT `url` FROM %i WHERE `id` = %d', $table, $plain ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SELECT `url` FROM %i WHERE `id` = %d', $table, $duplicate ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Test the update from an older version: the steps of the newer versions run and the version is saved.
	 *
	 * @return void
	 */
	public function test_run_updates_from_older_version(): void {
		update_option( 'efmlVersion', '3.0.0' );
		update_option( 'eml_check_interval', 'daily' );

		\ExternalFilesInMediaLibrary\Plugin\Update::get_instance()->run( '6.2.0' );

		// the step of 4.0.0 changed the interval and the version is the new one.
		$this->assertSame( 'efml_24hourly', get_option( 'eml_check_interval' ) );
		$this->assertSame( '6.2.0', get_option( 'efmlVersion' ) );
	}

	/**
	 * Test that nothing runs for the installed version or an older one.
	 *
	 * @return void
	 */
	public function test_run_without_newer_version(): void {
		update_option( 'efmlVersion', '6.2.0' );
		update_option( 'eml_check_interval', 'daily' );

		// the same version.
		\ExternalFilesInMediaLibrary\Plugin\Update::get_instance()->run( '6.2.0' );
		$this->assertSame( 'daily', get_option( 'eml_check_interval' ) );
		$this->assertSame( '6.2.0', get_option( 'efmlVersion' ) );

		// an older version (e.g. after a downgrade).
		\ExternalFilesInMediaLibrary\Plugin\Update::get_instance()->run( '6.1.0' );
		$this->assertSame( 'daily', get_option( 'eml_check_interval' ) );
		$this->assertSame( '6.2.0', get_option( 'efmlVersion' ) );
	}

	/**
	 * Test that the hook "init" uses the version of the plugin files: in the repository they have no version number,
	 * so nothing runs.
	 *
	 * @return void
	 */
	public function test_run_via_hook_uses_version_of_files(): void {
		update_option( 'efmlVersion', '6.2.0' );
		update_option( 'eml_check_interval', 'daily' );

		// like do_action( 'init' ) calls it.
		\ExternalFilesInMediaLibrary\Plugin\Update::get_instance()->run( '' );
		$this->assertSame( 'daily', get_option( 'eml_check_interval' ) );
		$this->assertSame( '6.2.0', get_option( 'efmlVersion' ) );
	}
}
