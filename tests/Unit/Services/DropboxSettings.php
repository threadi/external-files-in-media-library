<?php
/**
 * Tests for the settings of DropBox.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Services;

use easySettingsForWordPress\Setting;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use ExternalFilesInMediaLibrary\Services\DropBox;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use Spatie\Dropbox\Client;

/**
 * Simulated DropBox client, which counts the requests of the account infos.
 */
class DropboxAccountInfoClient extends Client {
	/**
	 * Number of requests of the account infos.
	 *
	 * @var int
	 */
	public int $account_info_requests = 0;

	/**
	 * Return the account infos without a request.
	 *
	 * @return array<string,mixed>
	 */
	public function getAccountInfo(): array {
		++$this->account_info_requests;
		return array(
			'name'       => array( 'display_name' => 'Test Account' ),
			'email'      => 'test@example.com',
			'account_id' => 'dbid:test',
		);
	}
}

/**
 * Object to test the settings of DropBox.
 *
 * The settings are registered only once per process: each test needs its own process to register them itself.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class DropboxSettings extends externalFilesTests {
	/**
	 * The simulated client.
	 *
	 * @var DropboxAccountInfoClient|null
	 */
	private ?DropboxAccountInfoClient $client = null;

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// DropBox is connected for the website.
		update_option( 'eml_dropbox_credentials_vault', 'global' );
		update_option( 'efml_dropbox_access_tokens', \easyDirectoryListingForWordPress\Crypt::get_instance()->encrypt( (string) wp_json_encode( array( 'access_token' => 'test-token', 'expires' => time() + HOUR_IN_SECONDS ) ), DropBox::ACCESS_TOKENS_OPTION_CONTEXT ) );

		// use the simulated client.
		$this->client = new DropboxAccountInfoClient( 'test-token' );
		add_filter( 'efml_dropbox_client', array( $this, 'get_client' ) );
	}

	/**
	 * Return the simulated client.
	 *
	 * @return DropboxAccountInfoClient|null
	 */
	public function get_client(): ?DropboxAccountInfoClient {
		return $this->client;
	}

	/**
	 * Test that the settings, which are registered during each request, request the account infos of DropBox
	 * only if the field is shown.
	 *
	 * @return void
	 */
	public function test_account_infos_are_requested_only_for_the_output(): void {
		$this->assertTrue( DropBox::get_instance()->is_connected_via_oauth() );

		// register the settings like each request does it.
		DropBox::get_instance()->add_settings();
		$this->assertInstanceOf( DropboxAccountInfoClient::class, $this->client );
		$this->assertEquals( 0, $this->client->account_info_requests );

		// the field shows the account infos.
		$setting = Settings::get_instance()->get_settings_obj()->get_setting( 'eml_dropbox_connector' );
		$this->assertInstanceOf( Setting::class, $setting );
		$field = $setting->get_field();
		$this->assertNotNull( $field );
		$this->assertStringContainsString( 'Test Account', $field->get_description() );
		$this->assertEquals( 1, $this->client->account_info_requests );

		// a further output uses the loaded infos.
		$this->assertStringContainsString( 'Test Account', $field->get_description() );
		$this->assertEquals( 1, $this->client->account_info_requests );
	}
}
