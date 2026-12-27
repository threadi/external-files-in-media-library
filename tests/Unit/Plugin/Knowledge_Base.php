<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\Plugin\Knowledge_Base.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use ExternalFilesInMediaLibrary\ExternalFiles\Abilities;
use ExternalFilesInMediaLibrary\ExternalFiles\Results\Url_Result;
use ExternalFilesInMediaLibrary\Plugin\Admin\Help_System;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Tests\AbilitiesTrait;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\Plugin\Knowledge_Base.
 */
class Knowledge_Base extends externalFilesTests {
	use AbilitiesTrait;

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Return the object to test.
	 *
	 * @return \ExternalFilesInMediaLibrary\Plugin\Knowledge_Base
	 */
	private function get_object(): \ExternalFilesInMediaLibrary\Plugin\Knowledge_Base {
		return \ExternalFilesInMediaLibrary\Plugin\Knowledge_Base::get_instance();
	}

	/**
	 * Test all entries: they have unique names, texts, a known group and their settings exist.
	 *
	 * @return void
	 */
	public function test_entries(): void {
		$entries = $this->get_object()->get_entries();
		$files   = glob( trailingslashit( TESTS_PLUGIN_DIR ) . 'app/Plugin/Knowledge_Base/*.php' );
		$this->assertCount( count( (array) $files ), $entries );

		$settings_obj = \ExternalFilesInMediaLibrary\Plugin\Settings::get_instance()->get_settings_obj();
		foreach ( $entries as $name => $entry ) {
			$text = $this->get_object()->get_text( $entry );
			$this->assertSame( $name, $entry->get_name() );
			$this->assertNotEmpty( $entry->get_title(), $name );
			$this->assertNotEmpty( $entry->get_keywords(), $name );
			$this->assertArrayHasKey( $entry->get_group(), $this->get_object()->get_groups(), $name );
			$this->assertStringNotContainsString( '%1$s', $text, $name );

			// check the linked settings.
			preg_match_all( '/esfw_highlight=([a-z_]+)/', $text, $matches );
			foreach ( $matches[1] as $setting ) {
				$this->assertNotFalse( $settings_obj->get_setting( $setting ), $name . ': ' . $setting );
			}

			// check the linked documentations.
			preg_match_all( '#/docs/([A-Za-z/_-]+\.md)#', $text, $matches );
			foreach ( $matches[1] as $file ) {
				$this->assertFileExists( trailingslashit( TESTS_PLUGIN_DIR ) . 'docs/' . $file, $name );
			}
		}
	}

	/**
	 * Return messages with the entry, which explains them.
	 *
	 * @return array<string,array{0: string, 1: string}>
	 */
	public static function get_messages(): array {
		return array(
			'timeout'         => array( 'cURL error 28: Operation timed out after 30001 milliseconds with 0 bytes received', 'timeout' ),
			'mime type'       => array( 'Specified URL response with a not allowed mime-type <em>text/html</em>.', 'mime_type' ),
			'404'             => array( 'Specified URL response with HTTP-status <code>404</code>.', 'not_found' ),
			'404 code'        => array( 'http_404', 'not_found' ),
			'403'             => array( 'External URL response with unexpected HTTP-status: <code>403</code>', 'forbidden' ),
			'dns'             => array( 'cURL error 6: Could not resolve host: example.invalid', 'unknown_server' ),
			'ssl'             => array( 'cURL error 60: SSL certificate problem: certificate has expired', 'ssl' ),
			'refused'         => array( 'cURL error 7: Failed to connect to localhost port 80', 'not_reachable' ),
			'private network' => array( 'A valid URL was not provided.', 'private_networks' ),
			'exists'          => array( 'Specified URL already exists in your media library.', 'already_exists' ),
			'case'            => array( 'NO SPACE LEFT ON DEVICE', 'storage_full' ),
			'unknown'         => array( 'Something completely different.', '' ),
			'empty'           => array( '', '' ),
		);
	}

	/**
	 * Test to find the entry for a message.
	 *
	 * @dataProvider get_messages
	 *
	 * @param string $message  The message.
	 * @param string $expected The name of the entry.
	 *
	 * @return void
	 */
	public function test_get_entry_by_message( string $message, string $expected ): void {
		$entry = $this->get_object()->get_entry_by_message( $message );
		$this->assertSame( $expected, $entry ? $entry->get_name() : '' );
	}

	/**
	 * Test that each message of an entry is explained by this entry and not by one before it.
	 *
	 * @return void
	 */
	public function test_patterns_lead_to_their_entry(): void {
		foreach ( $this->get_object()->get_entries() as $entry ) {
			foreach ( $entry->get_patterns() as $pattern ) {
				$found = $this->get_object()->get_entry_by_message( (string) preg_replace( '/%\d\$[sd]/', 'example', $pattern ) );
				$this->assertSame( $entry->get_name(), $found ? $found->get_name() : '', $pattern );
			}
		}
	}

	/**
	 * Test the explanation of a message: unknown ones are not changed, for others the message is kept in the details.
	 *
	 * @return void
	 */
	public function test_explanation(): void {
		$this->assertSame( 'Unknown <b>problem</b>', $this->get_object()->get_explanation( 'Unknown <b>problem</b>' ) );
		$this->assertSame( '', $this->get_object()->get_hint( 'Unknown problem' ) );
		$text = $this->get_object()->get_explanation( 'cURL error 28: timeout' );
		$this->assertStringContainsString( 'The server does not answer in time', $text );
		$this->assertStringContainsString( 'eml_timeout', $text );
		$this->assertStringContainsString( 'Technical details</summary><p>cURL error 28: timeout</p>', $text );
	}

	/**
	 * Test the result of an import: general texts are explained by the log of this URL.
	 *
	 * @return void
	 */
	public function test_url_result(): void {
		$url    = 'https://example.com/' . wp_generate_password( 8, false ) . '.pdf';
		$result = new Url_Result();
		$result->set_url( $url );
		$result->set_error( true );
		$result->set_result_text( 'Something went wrong.' );
		$this->assertStringNotContainsString( 'efml-knowledge-base-explanation', $result->get_text() );

		Log::get_instance()->create( 'cURL error 28: Operation timed out', $url, 'error' );
		$this->assertStringContainsString( 'The server does not answer in time', $result->get_text() );
		$this->assertStringContainsString( 'Something went wrong.', $result->get_text() );

		// successful results are not explained.
		$result->set_error( false );
		$this->assertStringNotContainsString( 'efml-knowledge-base-explanation', $result->get_text() );
	}

	/**
	 * Test the tabs in the help: one for each group, without the texts of the settings.
	 *
	 * @return void
	 */
	public function test_help_tabs(): void {
		$tabs = $this->get_object()->add_help_tabs( array() );
		$this->assertCount( count( $this->get_object()->get_groups() ), $tabs );
		$this->assertStringContainsString( 'id="efml-help-timeout"', implode( '', array_column( $tabs, 'content' ) ) );

		$ids = array_column( Help_System::get_instance()->add_overview( apply_filters( 'efml_help_tabs', array() ) ), 'id' );
		$this->assertNotContains( 'eml-setting', $ids );
		$this->assertContains( 'efml-knowledge-base-import', $ids );
	}

	/**
	 * Test the search.
	 *
	 * @return void
	 */
	public function test_search(): void {
		$this->assertSame( 'timeout', $this->get_object()->search( 'cURL error 28' )[0]->get_name() );
		$this->assertSame( 'youtube', $this->get_object()->search( 'How do I add YouTube videos?' )[0]->get_name() );
		$this->assertSame( 'offload', $this->get_object()->search( 'save storage space on my hosting' )[0]->get_name() );
		$this->assertLessThanOrEqual( 2, count( $this->get_object()->search( 'file', 2 ) ) );
		$this->assertSame( array(), $this->get_object()->search( 'xyzxyz' ) );
	}

	/**
	 * Test users without access to the settings: they get the names of settings without links.
	 *
	 * @return void
	 */
	public function test_without_settings_permission(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$entry = $this->get_object()->get_entry_by_name( 'timeout' );
		$this->assertNotFalse( $entry );
		$this->assertStringNotContainsString( 'esfw_highlight', $this->get_object()->get_text( $entry ) );
		$this->assertStringContainsString( 'only for administrators', $this->get_object()->get_text( $entry ) );
	}

	/**
	 * Test the ability.
	 *
	 * @return void
	 */
	public function test_ability(): void {
		$abilities_obj = Abilities::get_instance();
		$this->assertArrayHasKey( 'get-help', $abilities_obj->get_abilities() );
		$this->assertCount( count( $this->get_object()->get_entries() ), $abilities_obj->get_help()['entries'] );
		$this->require_abilities();
		$this->assertCount( count( $this->get_object()->get_entries() ), $this->run_ability( 'get-help' )['entries'] );
		$result = $this->run_ability( 'get-help', array( 'search' => 'http_404' ) );
		$this->assertSame( 'not_found', $result['entries'][0]['name'] );
		$this->assertStringNotContainsString( '<', $result['entries'][0]['text'] );
		$this->assertStringContainsString( 'efml_help=not_found', $result['entries'][0]['url'] );
	}
}
