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
	 * Test the update to 6.3.0: the export of external sources as JSON is still shown, a choice of the user is kept.
	 *
	 * @return void
	 */
	public function test_additional_actions_after_update(): void {
		$option = \ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing::OPTION_ACTIONS;
		delete_option( $option );
		update_option( 'efmlVersion', '6.2.0' );
		\ExternalFilesInMediaLibrary\Plugin\Update::get_instance()->run( '6.3.0' );
		$this->assertSame( array( 'export' => 1 ), get_option( $option ) );

		update_option( $option, array() );
		update_option( 'efmlVersion', '6.2.0' );
		\ExternalFilesInMediaLibrary\Plugin\Update::get_instance()->run( '6.3.0' );
		$this->assertSame( array(), get_option( $option ) );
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

	/**
	 * Encrypt a value like version 4.0.0 did it.
	 *
	 * @param string $plain_text The text.
	 * @param string $key        The key.
	 *
	 * @return string
	 */
	private function encrypt_old_value( string $plain_text, string $key ): string {
		$iv   = random_bytes( 16 );
		$text = (string) openssl_encrypt( $plain_text, 'AES-128-CBC', $key, OPENSSL_RAW_DATA, $iv );
		return base64_encode( base64_encode( $iv ) . ':' . base64_encode( hash_hmac( 'sha256', $text, $key, true ) . $text ) );
	}

	/**
	 * Create an external source like version 4.0.0 did it.
	 *
	 * @param string $type     The type.
	 * @param string $name     The directory.
	 * @param string $login    The login.
	 * @param string $password The password.
	 * @param string $api_key  The API key.
	 * @param string $key      The key for the encryption.
	 *
	 * @return int
	 */
	private function create_old_source( string $type, string $name, string $login, string $password, string $api_key, string $key ): int {
		$term = wp_insert_term( $name, 'edlfw_archive', array( 'slug' => md5( $type . $name ) ) );
		$this->assertIsArray( $term );
		update_term_meta( $term['term_id'], 'type', $type );
		update_term_meta( $term['term_id'], 'login', $this->encrypt_old_value( $login, $key ) );
		update_term_meta( $term['term_id'], 'password', $this->encrypt_old_value( $password, $key ) );
		update_term_meta( $term['term_id'], 'api_key', $this->encrypt_old_value( $api_key, $key ) );
		return $term['term_id'];
	}

	/**
	 * Test that the credentials of external sources of version 4.0.0 are converted.
	 *
	 * @return void
	 */
	public function test_convert_old_credentials_of_sources(): void {
		$key = hash( 'sha256', 'old-source-key' );
		update_option( 'edlfw_hash', $key );
		$ftp     = $this->create_old_source( 'ftp', 'ftps://example.org/a/', 'user', 'p@ss:"ö€', '', $key );
		$youtube = $this->create_old_source( 'youtube', 'UCabc', '', '', 'AIza', $key );

		// an array without values is the result of the update to 5.0.0.
		update_term_meta( $ftp, 'fields', array( 'login' => array( 'value' => '' ) ) );

		\ExternalFilesInMediaLibrary\Plugin\Update::get_instance()->convert_old_credentials_of_sources();

		$entry = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->get_entry( $ftp );
		$this->assertSame( 'ftps://example.org/a/', $entry['directory'] );
		$this->assertSame( 'user', $entry['fields']['login']['value'] );
		$this->assertSame( 'p@ss:"ö€', $entry['fields']['password']['value'] );
		$this->assertSame( '', get_term_meta( $ftp, 'password', true ) );

		$entry = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->get_entry( $youtube );
		$this->assertSame( 'UCabc', $entry['fields']['channel_id']['value'] );
		$this->assertSame( 'AIza', $entry['fields']['api_key']['value'] );
	}

	/**
	 * Test that old credentials are not changed, if they could not be decrypted or newer ones are saved.
	 *
	 * @return void
	 */
	public function test_convert_old_credentials_keeps_other_values(): void {
		$key = hash( 'sha256', 'old-source-key' );
		update_option( 'edlfw_hash', $key );
		$other = $this->create_old_source( 'ftp', 'ftps://example.org/b/', 'user', 'pass', '', 'another-key' );
		$newer = $this->create_old_source( 'ftp', 'ftps://example.org/c/', 'user', 'pass', '', $key );
		update_term_meta( $newer, 'fields', 'newer-fields' );
		$login = get_term_meta( $other, 'login', true );

		\ExternalFilesInMediaLibrary\Plugin\Update::get_instance()->convert_old_credentials_of_sources();

		$this->assertSame( $login, get_term_meta( $other, 'login', true ) );
		$this->assertSame( '', get_term_meta( $other, 'fields', true ) );
		$this->assertSame( 'newer-fields', get_term_meta( $newer, 'fields', true ) );
	}

	/**
	 * Test that the credentials of files of version 4.0.0 are converted, also if this is continued later.
	 *
	 * @return void
	 */
	public function test_convert_old_credentials_of_files(): void {
		$key = hash( 'sha256', 'old-file-key' );
		update_option( 'eml_hash', $key );
		$attachment_id = self::factory()->attachment->create();
		update_post_meta( $attachment_id, 'eml_login', $this->encrypt_old_value( 'user', $key ) );
		update_post_meta( $attachment_id, 'eml_password', $this->encrypt_old_value( 'pass', $key ) );

		// without any time nothing is converted, but the continuation is planned.
		$update_obj = \ExternalFilesInMediaLibrary\Plugin\Update::get_instance();
		$this->assertFalse( $update_obj->convert_old_credentials_of_files( 0 ) );
		$this->assertNotFalse( wp_next_scheduled( \ExternalFilesInMediaLibrary\Plugin\Update::CRON_OLD_CREDENTIALS ) );

		// the continuation converts it.
		$this->assertTrue( $update_obj->convert_old_credentials_of_files() );
		$this->assertFalse( wp_next_scheduled( \ExternalFilesInMediaLibrary\Plugin\Update::CRON_OLD_CREDENTIALS ) );
		$fields = ( new \ExternalFilesInMediaLibrary\ExternalFiles\File( $attachment_id ) )->get_fields();
		$this->assertSame( 'user', $fields['login']['value'] );
		$this->assertSame( 'pass', $fields['password']['value'] );
		$this->assertSame( '', get_post_meta( $attachment_id, 'eml_password', true ) );
	}
}
