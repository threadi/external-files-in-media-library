<?php
/**
 * Tests for the installation of plugins from ZIP files in external sources.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles\Extensions;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use WP_Post;
use ZipArchive;

/**
 * Object to test the class ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Plugin_Installation.
 */
class Plugin_Installation extends externalFilesTests {
	/**
	 * The URL of the ZIP file.
	 *
	 * @var string
	 */
	private const URL = 'https://example.com/plugins/efml-zip-plugin.zip';

	/**
	 * The content of the ZIP file.
	 *
	 * @var string
	 */
	private string $content = '';

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		if ( is_multisite() ) {
			$this->markTestSkipped( 'In a multisite plugins are installed in the network.' );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( 'eml_plugin_installation', 1 );
		$this->replace_http_mock( array( $this, 'answer_request' ) );
		$this->set_zip( array( 'efml-zip-plugin/readme.txt' => '=== Test ===', 'efml-zip-plugin/efml-zip-plugin.php' => "<?php\n/**\n * Plugin Name: EFML ZIP Plugin\n */\n" ) );

		// prevent the checks for updates after the installation.
		remove_action( 'upgrader_process_complete', 'wp_version_check' );
		remove_action( 'upgrader_process_complete', 'wp_update_plugins' );
		remove_action( 'upgrader_process_complete', 'wp_update_themes' );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_http_mock( array( $this, 'answer_request' ) );
		\ExternalFilesInMediaLibrary\Plugin\Helper::delete_directory_recursively( WP_PLUGIN_DIR . '/efml-zip-plugin/' );
		parent::tear_down();
	}

	/**
	 * Set the content of the ZIP file.
	 *
	 * @param array<string,string> $files The files with their content.
	 *
	 * @return void
	 */
	private function set_zip( array $files ): void {
		$path = trailingslashit( get_temp_dir() ) . 'efml-' . wp_generate_password( 8, false ) . '.zip';
		$zip  = new ZipArchive();
		$zip->open( $path, ZipArchive::CREATE );
		foreach ( $files as $name => $content ) {
			$zip->addFromString( $name, $content );
		}
		$zip->close();
		$this->content = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $path );
	}

	/**
	 * Answer the requests to the ZIP file.
	 *
	 * @param mixed               $response The response.
	 * @param array<string,mixed> $args     The arguments.
	 * @param string              $url      The URL.
	 *
	 * @return array<string,mixed>
	 */
	public function answer_request( mixed $response, array $args, string $url ): array {
		$this->assertSame( self::URL, untrailingslashit( $url ) );
		$headers = array(
			'content-type'   => 'application/zip',
			'content-length' => (string) strlen( $this->content ),
		);
		if ( ! empty( $args['filename'] ) ) {
			file_put_contents( $args['filename'], $this->content ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return array_merge( self::get_http_response( $url, 200, $headers ), array( 'filename' => $args['filename'] ) );
		}
		return self::get_http_response( $url, 200, $headers, 'HEAD' === $args['method'] ? '' : $this->content );
	}

	/**
	 * Add the ZIP file as exported file and return its ID.
	 *
	 * @return int
	 */
	private function add_file(): int {
		$attachment_id = self::factory()->attachment->create( array( 'post_mime_type' => 'application/zip' ) );
		update_post_meta( $attachment_id, EFML_POST_META_URL, self::URL );
		update_post_meta( $attachment_id, 'eml_exported_file', time() );
		return $attachment_id;
	}

	/**
	 * Return the object to test.
	 *
	 * @return \ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Plugin_Installation
	 */
	private function get_object(): \ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Plugin_Installation {
		return \ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Plugin_Installation::get_instance();
	}

	/**
	 * Request the installation and return where the user is redirected to.
	 *
	 * @param int    $attachment_id The file.
	 * @param string $nonce         The action of the nonce.
	 *
	 * @return string
	 */
	private function install( int $attachment_id, string $nonce = 'efml-install-plugin' ): string {
		return (string) $this->call_request(
			array( $this->get_object(), 'install_plugin_by_request' ),
			array(
				'nonce' => wp_create_nonce( $nonce ),
				'post'  => (string) $attachment_id,
			)
		)['redirect'];
	}

	/**
	 * The plugin is installed, but not activated.
	 *
	 * @return void
	 */
	public function test_install(): void {
		$redirect = $this->install( $this->add_file() );
		$this->assertStringContainsString( 'plugins.php?s=efml-zip-plugin', $redirect );
		$this->assertFileExists( WP_PLUGIN_DIR . '/efml-zip-plugin/efml-zip-plugin.php' );
		$this->assertFalse( is_plugin_active( 'efml-zip-plugin/efml-zip-plugin.php' ) );
	}

	/**
	 * An installed plugin is never overwritten.
	 *
	 * @return void
	 */
	public function test_installed_plugin_is_kept(): void {
		wp_mkdir_p( WP_PLUGIN_DIR . '/efml-zip-plugin' );
		file_put_contents( WP_PLUGIN_DIR . '/efml-zip-plugin/efml-zip-plugin.php', 'original' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertStringContainsString( 'upload.php', $this->install( $this->add_file() ) );
		$this->assertSame( 'original', file_get_contents( WP_PLUGIN_DIR . '/efml-zip-plugin/efml-zip-plugin.php' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Return ZIP files, which are no usable plugins.
	 *
	 * @return array<string,array{0:array<string,string>}>
	 */
	public function get_unusable_files(): array {
		return array(
			'no readme'                 => array( array( 'efml-zip-plugin/efml-zip-plugin.php' => '<?php' ) ),
			'readme in the main folder' => array( array( 'readme.txt' => 'x', 'efml-zip-plugin.php' => '<?php' ) ),
			'path to another folder'    => array( array( '../readme.txt' => 'x', '../efml-zip-plugin.php' => '<?php' ) ),
			'readme only in sub folder' => array( array( 'a/b/readme.txt' => 'x' ) ),
		);
	}

	/**
	 * ZIP files, which are no plugins, or with an unsafe path do not change the plugin directory.
	 *
	 * @dataProvider get_unusable_files
	 *
	 * @param array<string,string> $files The files.
	 *
	 * @return void
	 */
	public function test_unusable_files( array $files ): void {
		$before = scandir( WP_PLUGIN_DIR );
		$this->set_zip( $files );
		$this->assertStringContainsString( 'upload.php', $this->install( $this->add_file() ) );
		$this->assertSame( $before, scandir( WP_PLUGIN_DIR ) );
	}

	/**
	 * The installation and its link are only available with permission, if it is enabled and for exported ZIP files.
	 *
	 * @return void
	 */
	public function test_requirements(): void {
		$attachment_id = $this->add_file();
		$post          = get_post( $attachment_id );
		$this->assertInstanceOf( WP_Post::class, $post );
		$has_link = fn(): bool => array_key_exists( 'eml-install-plugin', $this->get_object()->change_media_row_actions( array(), $post ) );
		$this->assertTrue( $has_link() );
		$this->assertStringContainsString( 'post=' . $attachment_id, $this->get_object()->change_media_row_actions( array(), $post )['eml-install-plugin'] );

		// no file and a wrong nonce.
		$this->assertStringContainsString( 'upload.php', $this->install( 0 ) );
		$this->assertSame( '', $this->install( $attachment_id, 'wrong' ) );

		// not enabled.
		update_option( 'eml_plugin_installation', 0 );
		$this->assertFalse( $has_link() );
		$this->assertStringContainsString( 'upload.php', $this->install( $attachment_id ) );
		update_option( 'eml_plugin_installation', 1 );

		// without permission.
		$admin_id = get_current_user_id();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( $has_link() );
		$this->assertStringContainsString( 'upload.php', $this->install( $attachment_id ) );
		wp_set_current_user( $admin_id );

		// no ZIP file.
		$post->post_mime_type = 'application/pdf';
		wp_update_post( $post );
		$this->assertFalse( $has_link() );

		// a file, which is not in an external source.
		delete_post_meta( $attachment_id, 'eml_exported_file' );
		$this->assertFalse( $has_link() );
		$this->assertStringContainsString( 'upload.php', $this->install( $attachment_id ) );

		$this->assertDirectoryDoesNotExist( WP_PLUGIN_DIR . '/efml-zip-plugin' );
	}
}
