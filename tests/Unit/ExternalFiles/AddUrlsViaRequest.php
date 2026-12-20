<?php
/**
 * Tests for the addition of URLs via the form without JavaScript.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Forms;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the addition of URLs via the form without JavaScript.
 *
 * Each test runs in its own process, as the request defines EFML_URL_IMPORT_RUNNING for the rest of the process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class AddUrlsViaRequest extends externalFilesTests {
	/**
	 * The page, from which the form is sent.
	 *
	 * @var string
	 */
	private string $referer = '';

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->referer = admin_url( 'media-new.php' );
	}

	/**
	 * Send the form with the given URLs and further values and return the result of the request.
	 *
	 * @param string              $urls  The URLs, one per line.
	 * @param array<string,mixed> $extra Further values of the form.
	 *
	 * @return array<string,mixed>
	 */
	private function send_form( string $urls, array $extra = array() ): array {
		$post = array_merge(
			array(
				'nonce'            => wp_create_nonce( 'efml-add-external-files' ),
				'_wp_http_referer' => $this->referer,
				'urls'             => $urls,
			),
			$extra
		);
		return $this->call_request( array( Forms::get_instance(), 'add_urls_by_request' ), array(), $post );
	}

	/**
	 * Return the message of the import, which is shown after the redirect.
	 *
	 * @return \ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transient
	 */
	private function get_message(): \ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transient {
		return Transients::get_instance()->get_transient_by_name( 'efml_url_import_error' );
	}

	/**
	 * Test that the URLs of the form are imported and the result is shown on the page of the form.
	 *
	 * @return void
	 */
	public function test_urls_are_imported(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$url = self::get_test_file( 'pdf', 'http' );

		$result = $this->send_form( $url );

		$this->assertSame( $this->referer, $result['redirect'] );
		$this->assertInstanceOf( \ExternalFilesInMediaLibrary\ExternalFiles\File::class, Files::get_instance()->get_file_by_url( $url ) );
		$this->assertSame( 'success', $this->get_message()->get_type() );
	}

	/**
	 * Test that a URL, which could not be imported, is shown as error.
	 *
	 * @return void
	 */
	public function test_failed_url_is_shown_as_error(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$url = self::get_faulty_test_file( 'pdf', 'http' );

		$result = $this->send_form( $url );

		$this->assertSame( $this->referer, $result['redirect'] );
		$this->assertFalse( Files::get_instance()->get_file_by_url( $url ) );
		$this->assertSame( 'error', $this->get_message()->get_type() );
		$this->assertStringContainsString( $url, $this->get_message()->get_message() );
	}

	/**
	 * Test that a form without URLs shows an error.
	 *
	 * @return void
	 */
	public function test_form_without_urls(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$count = $this->get_media_file_count();

		$result = $this->send_form( '' );

		$this->assertSame( $this->referer, $result['redirect'] );
		$this->assertSame( $count, $this->get_media_file_count() );
		$this->assertSame( 'error', $this->get_message()->get_type() );
		$this->assertStringContainsString( 'No URLs given', $this->get_message()->get_message() );
	}

	/**
	 * Test that the import with enabled credentials, but without them, is not started and shows an error.
	 *
	 * @return void
	 */
	public function test_enabled_credentials_without_credentials(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$count = $this->get_media_file_count();

		$result = $this->send_form( self::get_test_file( 'pdf', 'http' ), array( 'use_credentials' => 1 ) );

		$this->assertSame( $this->referer, $result['redirect'] );
		$this->assertSame( $count, $this->get_media_file_count() );
		$this->assertStringContainsString( 'No credentials are given', $this->get_message()->get_message() );
	}

	/**
	 * Test that a user without the capability to add external files imports nothing.
	 *
	 * @return void
	 */
	public function test_user_without_capability(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$count = $this->get_media_file_count();

		$result = $this->send_form( self::get_test_file( 'pdf', 'http' ) );

		$this->assertSame( $this->referer, $result['redirect'] );
		$this->assertSame( $count, $this->get_media_file_count() );
	}

	/**
	 * Test that a form without valid nonce imports nothing.
	 *
	 * @return void
	 */
	public function test_form_without_valid_nonce(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$count = $this->get_media_file_count();

		$result = $this->send_form( self::get_test_file( 'pdf', 'http' ), array( 'nonce' => 'invalid' ) );

		$this->assertNull( $result['redirect'] );
		$this->assertNotNull( $result['die'] );
		$this->assertSame( $count, $this->get_media_file_count() );
	}
}
