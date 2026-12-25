<?php
/**
 * Tests for the check of uploaded XML files of the service ExternalFilesInMediaLibrary\Services\Xml.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Services;

use ExternalFilesInMediaLibrary\Services\Xml;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the check of uploaded XML files.
 */
class XmlUploads extends externalFilesTests {
	/**
	 * The temporary files of a test.
	 *
	 * @var array<int,string>
	 */
	private array $files = array();

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		foreach ( $this->files as $file ) {
			wp_delete_file( $file );
		}
		$this->files = array();
		parent::tear_down();
	}

	/**
	 * Prepare the test environment for each test: a user with the capability for this service.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_get_current_user()->add_cap( 'efml_cap_xml' );
		Xml::get_instance()->init();
	}

	/**
	 * Return whether WordPress would accept an upload with the given content.
	 *
	 * @param string $content The content of the file.
	 *
	 * @return bool
	 */
	private function is_accepted( string $content ): bool {
		$tmp_file      = wp_tempnam( 'efml-test.xml' );
		$this->files[] = $tmp_file;
		file_put_contents( $tmp_file, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$result = wp_check_filetype_and_ext( $tmp_file, 'list.xml' );
		return ! empty( $result['ext'] ) && ! empty( $result['type'] );
	}

	/**
	 * Return the data provider with XML files, which must still be uploadable.
	 *
	 * @return array<string,array<int,string>>
	 */
	public static function provide_safe_files(): array {
		return array(
			'sitemap'           => array( '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://example.com/a.jpg</loc></url></urlset>' ),
			'sitemap hreflang'  => array( '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml"><url><loc>https://example.com/de/</loc><xhtml:link rel="alternate" hreflang="en" href="https://example.com/en/"/></url></urlset>' ),
			'rss with cdata'    => array( '<?xml version="1.0"?><rss version="2.0"><channel><item><description><![CDATA[<script>alert(1)</script>]]></description><enclosure url="https://example.com/a.mp3" type="audio/mpeg" length="1"/></item></channel></rss>' ),
			'escaped html text' => array( '<?xml version="1.0"?><list><entry>&lt;script&gt;alert(1)&lt;/script&gt; https://example.com/a.pdf</entry></list>' ),
		);
	}

	/**
	 * Return the data provider with XML files, which browsers could execute.
	 *
	 * @return array<string,array<int,string>>
	 */
	public static function provide_unsafe_files(): array {
		return array(
			'xhtml script'   => array( '<?xml version="1.0"?><root><x:script xmlns:x="http://www.w3.org/1999/xhtml">alert(1)</x:script></root>' ),
			'xhtml img'      => array( '<?xml version="1.0"?><root><img xmlns="http://www.w3.org/1999/xhtml" src="x" onerror="alert(1)"/></root>' ),
			'xhtml link on*' => array( '<?xml version="1.0"?><root><link xmlns="http://www.w3.org/1999/xhtml" href="x" onload="alert(1)"/></root>' ),
			'svg'            => array( '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>' ),
			'stylesheet'     => array( '<?xml version="1.0"?><?xml-stylesheet type="text/xsl" href="evil.xsl"?><urlset/>' ),
			'doctype'        => array( '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "b">]><x>&a;</x>' ),
			'invalid'        => array( '<?xml version="1.0"?><x><y></x>' ),
		);
	}

	/**
	 * Test that lists of URLs could still be uploaded.
	 *
	 * @dataProvider provide_safe_files
	 *
	 * @param string $content The content of the file.
	 *
	 * @return void
	 */
	public function test_safe_files_are_accepted( string $content ): void {
		$this->assertTrue( $this->is_accepted( $content ) );
	}

	/**
	 * Test that XML files, which browsers could execute, are rejected.
	 *
	 * @dataProvider provide_unsafe_files
	 *
	 * @param string $content The content of the file.
	 *
	 * @return void
	 */
	public function test_unsafe_files_are_rejected( string $content ): void {
		$this->assertFalse( $this->is_accepted( $content ) );
	}

	/**
	 * Test that XML files are not checked, if WordPress or another plugin allows them anyway.
	 *
	 * @return void
	 */
	public function test_files_allowed_by_others_are_not_checked(): void {
		$callback = static function ( array $mime_types ): array {
			$mime_types['xml'] = 'text/xml';
			return $mime_types;
		};
		add_filter( 'upload_mimes', $callback, 5 );

		$this->assertTrue( $this->is_accepted( '<?xml version="1.0"?><!DOCTYPE list SYSTEM "list.dtd"><list/>' ) );

		remove_filter( 'upload_mimes', $callback, 5 );
	}
}
