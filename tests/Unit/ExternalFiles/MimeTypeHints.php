<?php
/**
 * Tests for the hints about not allowed mime types.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocols\Http;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\LocalExportTrait;
use WP_Error;

/**
 * Object to test the hints about not allowed mime types: they link the setting of the allowed mime types.
 */
class MimeTypeHints extends externalFilesTests {
	use LocalExportTrait;

	/**
	 * A mime type, which is never allowed.
	 */
	private const NOT_ALLOWED = 'application/x-efml-not-allowed';

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_http_mock( array( $this, 'answer_with_not_allowed_type' ) );
		$this->disable_local_export();
		parent::tear_down();
	}

	/**
	 * Answer each request with the not allowed mime type.
	 *
	 * @param false|array<string,mixed>|WP_Error $response    The response.
	 * @param array<string,mixed>                $parsed_args The arguments of the request.
	 * @param string                             $url         The URL.
	 *
	 * @return array<string,mixed>
	 */
	public function answer_with_not_allowed_type( false|array|WP_Error $response, array $parsed_args, string $url ): array {
		return self::get_http_response( $url, 200, array( 'content-type' => self::NOT_ALLOWED ) );
	}

	/**
	 * Return the URL of the setting of the allowed mime types.
	 *
	 * @return string
	 */
	private function get_setting_url(): string {
		return Settings::get_instance()->get_setting_url( 'eml_allowed_mime_types', 'eml_general' );
	}

	/**
	 * Return the texts of the log entries of errors for the given URL.
	 *
	 * @param string $url The URL.
	 *
	 * @return string
	 */
	private function get_log_texts( string $url ): string {
		return implode( "\n", array_column( Log::get_instance()->get_logs( $url, 'error' ), 'log' ) );
	}

	/**
	 * Check that the given text links the setting of the allowed mime types.
	 *
	 * @param string $text The text.
	 *
	 * @return void
	 */
	private function assertLinksSetting( string $text ): void {
		$this->assertSame( 1, preg_match( '/<a href="([^"]+)">/', $text, $matches ), 'The text contains no link.' );
		$this->assertSame( $this->get_setting_url(), html_entity_decode( $matches[1] ) );
	}

	/**
	 * Test the URL of a single setting: it opens the tab of the setting and highlights it.
	 *
	 * @return void
	 */
	public function test_setting_url(): void {
		$url = wp_parse_url( $this->get_setting_url() );
		$this->assertIsArray( $url );
		parse_str( (string) $url['query'], $query );
		$this->assertSame( Settings::get_instance()->get_menu_slug(), $query['page'] );
		$this->assertSame( 'eml_general', $query['tab'] );
		$this->assertSame( 'eml_allowed_mime_types', $query['esfw_highlight'] );
	}

	/**
	 * Test that the log entry of an URL, which responds with a not allowed mime type, links the setting.
	 *
	 * @return void
	 */
	public function test_log_of_http_response_links_setting(): void {
		$this->replace_http_mock( array( $this, 'answer_with_not_allowed_type' ) );
		$url = 'https://example.com/efml-not-allowed.efml';

		$this->assertFalse( ( new Http( $url ) )->check_availability( $url ) );

		$log = $this->get_log_texts( $url );
		$this->assertStringContainsString( self::NOT_ALLOWED, $log );
		$this->assertLinksSetting( $log );
	}

	/**
	 * Test that the log entry of a file with a not allowed mime type links the setting.
	 *
	 * @return void
	 */
	public function test_log_of_file_links_setting(): void {
		$url = 'https://example.com/efml-not-allowed-file.efml';

		$this->assertSame( array(), Files::get_instance()->prevent_not_allowed_mime_type( array( 'mime-type' => self::NOT_ALLOWED ), $url ) );

		$log = $this->get_log_texts( $url );
		$this->assertStringContainsString( self::NOT_ALLOWED, $log );
		$this->assertLinksSetting( $log );
	}

	/**
	 * Test that the log entry of the export of a file with a not allowed mime type links the setting.
	 *
	 * @return void
	 */
	public function test_log_of_export_links_setting(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->enable_local_export( array( 'eml_export_do_not_delete_local_files' => 1 ), 'efml-mime-hint-' );
		$attachment_id = self::factory()->attachment->create_upload_object( TESTS_PLUGIN_DIR . '/tests/Data/example.pdf' );

		// PDF files are not allowed anymore.
		update_option( 'eml_allowed_mime_types', array_values( array_diff( (array) get_option( 'eml_allowed_mime_types', array() ), array( 'application/pdf' ) ) ) );

		$this->assertFalse( Export::get_instance()->export_file( $attachment_id ) );

		$log = $this->get_log_texts( Files::get_instance()->get_file( $attachment_id )->get_url( true ) );
		$this->assertStringContainsString( 'not allowed', $log );
		$this->assertLinksSetting( $log );
	}
}
