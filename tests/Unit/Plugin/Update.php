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
}
