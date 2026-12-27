<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\Plugin\Helper.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\Plugin\Helper.
 */
class Helper extends externalFilesTests {

	/**
	 * Test if the returning variable is an array and has the key "image/jpeg".
	 *
	 * @return void
	 */
	public function test_get_possible_mime_types(): void {
		$possible_mime_types = \ExternalFilesInMediaLibrary\Plugin\Helper::get_possible_mime_types();
		$this->assertIsArray( $possible_mime_types );
		$this->assertArrayHasKey( 'image/jpeg', $possible_mime_types );
	}

	/**
	 * Test if the returning variable is an array and contains "image/jpeg".
	 *
	 * @return void
	 */
	public function test_get_allowed_mime_types(): void {
		$allowed_mime_types = \ExternalFilesInMediaLibrary\Plugin\Helper::get_allowed_mime_types();
		$this->assertIsArray( $allowed_mime_types );
		$this->assertContains( 'image/jpeg', $allowed_mime_types );
	}

	/**
	 * Test if the returning variable is an int.
	 *
	 * @return void
	 */
	public function test_get_current_user_id(): void {
		$current_user_id = \ExternalFilesInMediaLibrary\Plugin\Helper::get_current_user_id();
		$this->assertIsInt( $current_user_id );
		$this->assertEquals( 1, $current_user_id );
	}

	/**
	 * Test if the returning variable is an array.
	 *
	 * @return void
	 */
	public function test_get_intervals(): void {
		$intervals = \ExternalFilesInMediaLibrary\Plugin\Intervals::get_instance()->get_intervals_for_settings();
		$this->assertIsArray( $intervals );
		$this->assertArrayHasKey( 'eml_disable_check', $intervals );
	}

	/**
	 * Test if the returning variable is a shortened URL.
	 *
	 * @return void
	 */
	public function test_shorten_url(): void {
		$shorten_url = \ExternalFilesInMediaLibrary\Plugin\Helper::shorten_url( 'https://github.com/threadi/external-files-in-media-library' );
		$this->assertIsString( $shorten_url );
		$this->assertEquals( 'https://github.com/../external-files-in-media-library', $shorten_url );
	}

	/**
	 * Test if the returning variable is a WP_Filesysten_Base object.
	 *
	 * @return void
	 */
	public function test_get_wp_filesystem(): void {
		$wp_filesystem = \ExternalFilesInMediaLibrary\Plugin\Helper::get_wp_filesystem();
		$this->assertInstanceOf( \WP_Filesystem_Base::class, $wp_filesystem );
	}

	/**
	 * Test if the returning variable is a string.
	 *
	 * @return void
	 */
	public function test_get_as_string(): void {
		// test 1 with an array.
		$string_1 = \ExternalFilesInMediaLibrary\Plugin\Helper::get_as_string( array( 'test' ) );
		$this->assertIsString( $string_1 );
		$this->assertEquals( '', $string_1 );

		// test 2 with an int.
		$string_2 = \ExternalFilesInMediaLibrary\Plugin\Helper::get_as_string( 1 );
		$this->assertIsString( $string_2 );
		$this->assertEquals( '', $string_2 );

		// test 3 with a string.
		$string_3 = \ExternalFilesInMediaLibrary\Plugin\Helper::get_as_string( 'test 3' );
		$this->assertIsString( $string_3 );
		$this->assertEquals( 'test 3', $string_3 );
	}

	/**
	 * Test if the returning variable is correct.
	 *
	 * @return void
	 */
	public function test_has_current_user_role(): void {
		// test 1: not logged in.
		$not_logged_in = \ExternalFilesInMediaLibrary\Plugin\Helper::has_current_user_role( 'administrator' );
		$this->assertIsBool( $not_logged_in );
		$this->assertFalse( $not_logged_in );

		// test 2: logged in.
		$user_id = 1;
		$user_login = 'admin';
		wp_set_current_user( $user_id, $user_login );
		wp_set_auth_cookie( $user_id );
		do_action('wp_login', $user_login );
		$logged_in = \ExternalFilesInMediaLibrary\Plugin\Helper::has_current_user_role( 'administrator' );
		$this->assertIsBool( $logged_in );
		$this->assertTrue( $logged_in );
	}

	/**
	 * Test if the returning variable is correct.
	 *
	 * @return void
	 */
	public function test_get_plugin_name(): void {
		$plugin_name = \ExternalFilesInMediaLibrary\Plugin\Helper::get_plugin_name();
		$this->assertIsString( $plugin_name );
		$this->assertEquals( 'External files in Media Library', $plugin_name );
	}

	/**
	 * Test if not allowed HTML is removed from texts for log entries and results.
	 *
	 * @return void
	 */
	public function test_kses_log_removes_not_allowed_html(): void {
		// an image with event handler, e.g. from an HTTP header of an external server.
		$text = \ExternalFilesInMediaLibrary\Plugin\Helper::kses_log( '<code>x<img src=x onerror=alert(1)></code>' );
		$this->assertEquals( '<code>x</code>', $text );

		// a script.
		$text = \ExternalFilesInMediaLibrary\Plugin\Helper::kses_log( 'a<script>alert(1)</script>b' );
		$this->assertStringNotContainsString( '<script', $text );

		// a link with attributes, which could be used to open a dialog, and a not allowed protocol.
		$text = \ExternalFilesInMediaLibrary\Plugin\Helper::kses_log( '<a class="easy-dialog-for-wordpress" data-dialog="{}" href="javascript:alert(1)">link</a>' );
		$this->assertStringNotContainsString( 'class=', $text );
		$this->assertStringNotContainsString( 'data-dialog', $text );
		$this->assertStringNotContainsString( 'javascript', $text );
	}

	/**
	 * Test if the HTML we use ourselves in log entries and results is not removed.
	 *
	 * @return void
	 */
	public function test_kses_log_keeps_allowed_html(): void {
		$text = 'Check the <a href="https://example.com/wp-admin/" target="_blank">log' . \ExternalFilesInMediaLibrary\Plugin\Helper::get_a11n_window_hint() . '</a> for <code>details</code>, <em>please</em>.<br>';
		$this->assertEquals( $text, \ExternalFilesInMediaLibrary\Plugin\Helper::kses_log( $text ) );
	}

	/**
	 * Test the check for local paths, which must be located in the allowed base directory.
	 *
	 * @return void
	 */
	public function test_is_local_path_allowed(): void {
		// use the plugin path as allowed base directory.
		add_filter( 'efml_file_base', array( $this, 'set_plugin_path_as_base' ) );
		$plugin_path = \ExternalFilesInMediaLibrary\Plugin\Helper::get_plugin_path();

		// existing file with and without protocol.
		$this->assertTrue( \ExternalFilesInMediaLibrary\Plugin\Helper::is_local_path_allowed( $plugin_path . 'tests/Data/example.pdf' ) );
		$this->assertTrue( \ExternalFilesInMediaLibrary\Plugin\Helper::is_local_path_allowed( 'file://' . $plugin_path . 'tests/Data/example.pdf' ) );

		// not existing file in an existing directory (e.g., the target of an export).
		$this->assertTrue( \ExternalFilesInMediaLibrary\Plugin\Helper::is_local_path_allowed( $plugin_path . 'tests/Data/not-existing-file.pdf' ) );

		// file outside the base directory.
		$outside_file = wp_tempnam( 'efml-outside' );
		$this->assertFalse( \ExternalFilesInMediaLibrary\Plugin\Helper::is_local_path_allowed( $outside_file ) );
		$this->assertFalse( \ExternalFilesInMediaLibrary\Plugin\Helper::is_local_path_allowed( 'file://' . $outside_file ) );

		// path, which leaves the base directory.
		$this->assertFalse( \ExternalFilesInMediaLibrary\Plugin\Helper::is_local_path_allowed( $plugin_path . 'tests/Data/../../../' . basename( $outside_file ) ) );

		// not existing directory and empty path.
		$this->assertFalse( \ExternalFilesInMediaLibrary\Plugin\Helper::is_local_path_allowed( $plugin_path . 'not-existing-directory/sub/file.pdf' ) );
		$this->assertFalse( \ExternalFilesInMediaLibrary\Plugin\Helper::is_local_path_allowed( '' ) );

		// cleanup.
		wp_delete_file( $outside_file );
		remove_filter( 'efml_file_base', array( $this, 'set_plugin_path_as_base' ) );
	}

	/**
	 * Test if the file version for enqueued files is not the path of the plugin.
	 *
	 * @return void
	 */
	public function test_get_file_version(): void {
		$file_version = \ExternalFilesInMediaLibrary\Plugin\Helper::get_file_version( \ExternalFilesInMediaLibrary\Plugin\Helper::get_plugin_path() . 'admin/js.js' );
		$this->assertIsString( $file_version );
		$this->assertNotEmpty( $file_version );
		$this->assertStringNotContainsString( '/', $file_version );
		$this->assertStringNotContainsString( '.php', $file_version );
	}

	/**
	 * Return the test cases for the domain check.
	 *
	 * @return array<string,array<int,string|bool>>
	 */
	public function provide_url_on_domain(): array {
		return array(
			'domain'                => array( 'https://imgur.com/a.jpg', 'imgur.com', true ),
			'subdomain'             => array( 'https://i.imgur.com/a.jpg', 'imgur.com', true ),
			'upper case'            => array( 'https://I.IMGUR.COM/a.jpg', 'imgur.com', true ),
			'domain in path'        => array( 'https://example.com/imgur.com/a.jpg', 'imgur.com', false ),
			'domain in query'       => array( 'https://example.com/a.jpg?imgur.com', 'imgur.com', false ),
			'domain as prefix'      => array( 'https://imgur.com.example.com/a.jpg', 'imgur.com', false ),
			'domain as suffix part' => array( 'https://notimgur.com/a.jpg', 'imgur.com', false ),
			'no URL'                => array( 'imgur.com', 'imgur.com', false ),
			'empty'                 => array( '', 'imgur.com', false ),
		);
	}

	/**
	 * Test the check whether a URL is located on a given domain.
	 *
	 * @dataProvider provide_url_on_domain
	 *
	 * @param string $url The URL.
	 * @param string $domain The domain.
	 * @param bool   $expected The expected result.
	 *
	 * @return void
	 */
	public function test_is_url_on_domain( string $url, string $domain, bool $expected ): void {
		$this->assertSame( $expected, \ExternalFilesInMediaLibrary\Plugin\Helper::is_url_on_domain( $url, $domain ) );
	}

	/**
	 * Test the creation of a directory with missing parent directories.
	 *
	 * @return void
	 */
	public function test_create_directory(): void {
		$base = trailingslashit( get_temp_dir() ) . 'efml-create-' . wp_generate_password( 8, false );
		$path = $base . '/first/second/third';

		$this->assertTrue( \ExternalFilesInMediaLibrary\Plugin\Helper::create_directory( $path ) );
		$this->assertDirectoryExists( $path );

		// an existing directory results in true.
		$this->assertTrue( \ExternalFilesInMediaLibrary\Plugin\Helper::create_directory( $path . '/' ) );

		// an empty path results in false.
		$this->assertFalse( \ExternalFilesInMediaLibrary\Plugin\Helper::create_directory( '' ) );

		\ExternalFilesInMediaLibrary\Plugin\Helper::delete_directory_recursively( $base );
	}


	/**
	 * Test the check whether a table of this plugin exists.
	 *
	 * @return void
	 */
	public function test_is_table_available(): void {
		$this->assertTrue( \ExternalFilesInMediaLibrary\Plugin\Helper::is_table_available( 'eml_logs' ) );
		$this->assertTrue( \ExternalFilesInMediaLibrary\Plugin\Helper::is_table_available( 'eml_queue' ) );
		$this->assertFalse( \ExternalFilesInMediaLibrary\Plugin\Helper::is_table_available( 'eml_not_existing' ) );
	}

	/**
	 * Test that no database errors occur on another website of a multisite, where this plugin has not been installed.
	 *
	 * @return void
	 */
	public function test_no_database_errors_on_website_without_tables(): void {
		global $wpdb;

		// bail if this is not a multisite.
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs only in a multisite (WP_MULTISITE=1).' );
		}

		// create a website without the tables of this plugin and an attachment on it.
		$blog_id = absint( self::factory()->blog->create() );
		switch_to_blog( $blog_id );
		$attachment_id = (int) self::factory()->attachment->create_upload_object( \ExternalFilesInMediaLibrary\Plugin\Helper::get_plugin_path() . 'tests/Data/example.pdf' );
		$this->assertFalse( \ExternalFilesInMediaLibrary\Plugin\Helper::is_table_available( 'eml_logs' ) );
		$this->assertFalse( \ExternalFilesInMediaLibrary\Plugin\Helper::is_table_available( 'eml_queue' ) );

		// delete the attachment and write a log entry: no database errors.
		$wpdb->last_error = '';
		$suppress         = $wpdb->suppress_errors( false );
		ob_start();
		wp_delete_attachment( $attachment_id, true );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'test', '', 'info' );
		$output = (string) ob_get_clean();
		$wpdb->suppress_errors( $suppress );
		$this->assertSame( '', $wpdb->last_error );
		$this->assertStringNotContainsString( 'database error', $output );
		$this->assertNull( get_post( $attachment_id ) );
		restore_current_blog();

		// the tables of the main website are still detected.
		$this->assertTrue( \ExternalFilesInMediaLibrary\Plugin\Helper::is_table_available( 'eml_logs' ) );
	}

	/**
	 * Test the download from a local filesystem, which is not supported (the caller should use get_contents() then).
	 *
	 * @return void
	 */
	public function test_download_from_remote_filesystem_not_supported(): void {
		$this->assertNull( \ExternalFilesInMediaLibrary\Plugin\Helper::download_from_remote_filesystem( \ExternalFilesInMediaLibrary\Plugin\Helper::get_wp_filesystem(), __FILE__, wp_tempnam() ) );
	}

	/**
	 * Test the download via SFTP: the file is copied via the SFTP stream into the local file.
	 *
	 * @return void
	 */
	public function test_download_from_remote_filesystem_via_sftp(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-ssh2.php';

		// create a remote file, which is reachable via the path of the SFTP stream.
		$remote = wp_tempnam();
		file_put_contents( $remote, str_repeat( 'sftp', 1024 * 1024 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$local = wp_tempnam();

		// get a SSH2 filesystem, which uses the path directly instead of the SFTP stream.
		$filesystem = ( new \ReflectionClass(
			get_class(
				new class() extends \WP_Filesystem_SSH2 {
					/**
					 * Constructor without connection.
					 */
					public function __construct() {}

					/**
					 * Return the path of the file.
					 *
					 * @param string $path The path.
					 *
					 * @return string
					 */
					public function sftp_path( $path ) {
						return $path;
					}
				}
			)
		) )->newInstanceWithoutConstructor();

		$this->assertTrue( \ExternalFilesInMediaLibrary\Plugin\Helper::download_from_remote_filesystem( $filesystem, $remote, $local ) );
		$this->assertSame( md5_file( $remote ), md5_file( $local ) );

		// a missing file results in false and no local file.
		$this->assertFalse( \ExternalFilesInMediaLibrary\Plugin\Helper::download_from_remote_filesystem( $filesystem, $remote . '-missing', $local . '-missing' ) );
		$this->assertFileDoesNotExist( $local . '-missing' );

		wp_delete_file( $remote );
		wp_delete_file( $local );
	}

	/**
	 * Test the download via FTP sockets: the file is written via the handle into the local file.
	 *
	 * @return void
	 */
	public function test_download_from_remote_filesystem_via_ftp_sockets(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-ftpsockets.php';

		// get a filesystem with an FTP object, which writes the content into the handle.
		$filesystem      = ( new \ReflectionClass( \WP_Filesystem_ftpsockets::class ) )->newInstanceWithoutConstructor();
		$filesystem->ftp = new class() {
			/**
			 * Write the content of the requested file into the handle.
			 *
			 * @param resource $handle The handle.
			 * @param string   $file   The file.
			 *
			 * @return bool
			 */
			public function fget( $handle, string $file ): bool {
				if ( 'missing.jpg' === $file ) {
					return false;
				}
				fwrite( $handle, 'content of ' . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				return true;
			}

			/**
			 * Close the connection (called by the destructor of the filesystem).
			 *
			 * @return void
			 */
			public function quit(): void {}
		};
		$local           = wp_tempnam();

		$this->assertTrue( \ExternalFilesInMediaLibrary\Plugin\Helper::download_from_remote_filesystem( $filesystem, 'example.jpg', $local ) );
		$this->assertSame( 'content of example.jpg', file_get_contents( $local ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assertFalse( \ExternalFilesInMediaLibrary\Plugin\Helper::download_from_remote_filesystem( $filesystem, 'missing.jpg', $local ) );
		$this->assertFileDoesNotExist( $local );
	}

	/**
	 * Test the removal of credentials from URLs.
	 *
	 * @return void
	 */
	public function test_mask_credentials_in_url(): void {
		$helper = \ExternalFilesInMediaLibrary\Plugin\Helper::class;
		$this->assertSame( 'ftp://example.com/file.pdf', $helper::mask_credentials_in_url( 'ftp://user:secret@example.com/file.pdf' ) );
		$this->assertSame( 'https://example.com/file.pdf', $helper::mask_credentials_in_url( 'https://user@example.com/file.pdf' ) );
		$this->assertSame( 'https://example.com/file.pdf', $helper::mask_credentials_in_url( 'https://example.com/file.pdf' ) );
		$this->assertSame( 'https://example.com/a@b.pdf', $helper::mask_credentials_in_url( 'https://example.com/a@b.pdf' ) );
		$this->assertSame( '', $helper::mask_credentials_in_url( '' ) );

		// a password with "@" is removed completely, an "@" in the query or the fragment is kept.
		$this->assertSame( 'ftp://example.com/file.pdf', $helper::mask_credentials_in_url( 'ftp://user:p@ss@example.com/file.pdf' ) );
		$this->assertSame( 'sftp://example.com:22', $helper::mask_credentials_in_url( 'sftp://user:secret@example.com:22' ) );
		$this->assertSame( 'https://example.com?mail=a@b.de', $helper::mask_credentials_in_url( 'https://example.com?mail=a@b.de' ) );
		$this->assertSame( 'https://example.com#a@b', $helper::mask_credentials_in_url( 'https://example.com#a@b' ) );
	}

	/**
	 * Test the removal of credentials from all URLs in a text.
	 *
	 * @return void
	 */
	public function test_mask_credentials_in_text(): void {
		$helper = \ExternalFilesInMediaLibrary\Plugin\Helper::class;
		$this->assertSame( 'File <em>ftp://example.com/a.pdf</em> and <a href="https://example.com/x">link</a>.', $helper::mask_credentials_in_text( 'File <em>ftp://user:secret@example.com/a.pdf</em> and <a href="https://u:p@ss@example.com/x">link</a>.' ) );

		// e-mail addresses and "@" in paths stay unchanged.
		$this->assertSame( 'Write to info@example.com about https://example.com/a@b.pdf', $helper::mask_credentials_in_text( 'Write to info@example.com about https://example.com/a@b.pdf' ) );
		$this->assertSame( 'No URL here.', $helper::mask_credentials_in_text( 'No URL here.' ) );
	}

	/**
	 * Test that URLs are only linked, if browsers could open them, but are always shown.
	 *
	 * @return void
	 */
	public function test_get_url_html(): void {
		foreach ( array( 'https://example.com/a.pdf', 'ftp://example.com/a.pdf' ) as $url ) {
			$html = \ExternalFilesInMediaLibrary\Plugin\Helper::get_url_html( $url );
			$this->assertStringContainsString( '<a href="' . $url . '" target="_blank"', $html );
			$this->assertStringContainsString( '>' . $url . '<', $html );
		}
		foreach ( array( 'file:///tmp/a.pdf', 'sftp://example.com/a.pdf', 'no url' ) as $url ) {
			$this->assertSame( '<span title="' . $url . '">' . $url . '</span>', \ExternalFilesInMediaLibrary\Plugin\Helper::get_url_html( $url ) );
		}

		// use the given label and escape everything.
		$this->assertStringContainsString( '>short<', \ExternalFilesInMediaLibrary\Plugin\Helper::get_url_html( 'https://example.com/a.pdf', 'short' ) );
		$this->assertStringNotContainsString( '<img', \ExternalFilesInMediaLibrary\Plugin\Helper::get_url_html( 'x"><img src=x>' ) );
	}
}
