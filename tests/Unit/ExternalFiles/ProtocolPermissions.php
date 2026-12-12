<?php
/**
 * Tests for the permissions of the protocols during imports and for the queue.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Queue;
use ExternalFilesInMediaLibrary\ExternalFiles\Import;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocols\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocols\Ftp;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocols\Http;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocols\Sftp;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the permissions of the protocols.
 *
 * Runs in separate processes, as other tests define constants like "EFML_SYNC_RUNNING", which allow every import.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class ProtocolPermissions extends externalFilesTests {
	/**
	 * The directory for the test files.
	 *
	 * @var string
	 */
	private string $directory = '';

	/**
	 * Prepare each test: a directory for the test files inside the allowed directory for local files.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$upload_dir      = wp_upload_dir();
		$this->directory = trailingslashit( $upload_dir['basedir'] ) . 'efml-permissions-' . strtolower( wp_generate_password( 8, false, false ) ) . '/';
		wp_mkdir_p( $this->directory );
		copy( trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Data/ftp/example-red.jpg', $this->directory . 'example.jpg' );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		Helper::get_wp_filesystem()->delete( $this->directory, true );
		Import::get_instance()->set_permission_checked_by_caller( false );
		parent::tear_down();
	}

	/**
	 * Return an editor without the capabilities of the services "local" and "ftp", who could add external files.
	 *
	 * @return int
	 */
	private function get_editor_without_service_caps(): int {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$user    = get_user_by( 'id', $user_id );
		$user->add_cap( EFML_CAP_NAME );
		$user->add_cap( 'efml_cap_local', false );
		$user->add_cap( 'efml_cap_ftp', false );
		wp_set_current_user( $user_id );
		return $user_id;
	}

	/**
	 * Test that the protocols of local files, FTP and SFTP need the capability of their service, HTTP does not.
	 *
	 * @return void
	 */
	public function test_protocols_check_the_capability_of_their_service(): void {
		$this->get_editor_without_service_caps();

		$this->assertFalse( ( new File( 'file://' . $this->directory . 'example.jpg' ) )->is_import_allowed_for_user() );
		$this->assertFalse( ( new Ftp( 'ftp://example.com/example.jpg' ) )->is_import_allowed_for_user() );
		$this->assertFalse( ( new Sftp( 'sftp://example.com/example.jpg' ) )->is_import_allowed_for_user() );
		$this->assertTrue( ( new Http( 'https://example.com/example.jpg' ) )->is_import_allowed_for_user() );

		// with the capability of the services.
		$user = wp_get_current_user();
		$user->add_cap( 'efml_cap_local' );
		$user->add_cap( 'efml_cap_ftp' );
		$this->assertTrue( ( new File( 'file://' . $this->directory . 'example.jpg' ) )->is_import_allowed_for_user() );
		$this->assertTrue( ( new Ftp( 'ftp://example.com/example.jpg' ) )->is_import_allowed_for_user() );
		$this->assertTrue( ( new Sftp( 'sftp://example.com/example.jpg' ) )->is_import_allowed_for_user() );
	}

	/**
	 * Test that a user without the capability of the local service could not import a local file via its URL.
	 *
	 * @return void
	 */
	public function test_import_of_local_file_without_capability(): void {
		$this->get_editor_without_service_caps();
		$url = 'file://' . $this->directory . 'example.jpg';

		$this->assertFalse( Import::get_instance()->add_url( $url ) );
		$this->assertFalse( \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_file_by_url( $url ) instanceof \ExternalFilesInMediaLibrary\ExternalFiles\File );
	}

	/**
	 * Test that requests without logged-in user (e.g. cron, the proxy or code of other plugins) could import local
	 * files, like before.
	 *
	 * @return void
	 */
	public function test_import_without_login_is_allowed(): void {
		wp_set_current_user( 0 );

		$this->assertTrue( ( new File( 'file://' . $this->directory . 'example.jpg' ) )->is_import_allowed_for_user() );
		$this->assertTrue( ( new Ftp( 'ftp://example.com/example.jpg' ) )->is_import_allowed_for_user() );
		$this->assertTrue( Import::get_instance()->add_url( 'file://' . $this->directory . 'example.jpg' ) );
	}

	/**
	 * Test that runs via cron could import local files, like before.
	 *
	 * @return void
	 */
	public function test_import_via_cron_is_allowed(): void {
		wp_set_current_user( 0 );
		add_filter( 'wp_doing_cron', '__return_true' );

		$this->assertTrue( ( new File( 'file://' . $this->directory . 'example.jpg' ) )->is_import_allowed_for_user() );
		$this->assertTrue( ( new Ftp( 'ftp://example.com/example.jpg' ) )->is_import_allowed_for_user() );

		remove_filter( 'wp_doing_cron', '__return_true' );
	}

	/**
	 * Test that the hook "efml_add_url" works for code like before (the calling code checks the permission).
	 *
	 * @return void
	 */
	public function test_hook_efml_add_url_works_like_before(): void {
		$this->get_editor_without_service_caps();
		$url = 'file://' . $this->directory . 'example.jpg';

		$attachment_id = apply_filters( 'efml_add_url', 0, $url, '', '' );
		$this->assertGreaterThan( 0, $attachment_id );

		// the marker is reset afterward.
		$this->assertFalse( Import::get_instance()->is_permission_checked_by_caller() );
	}

	/**
	 * Test that the former behavior could be restored via hook.
	 *
	 * @return void
	 */
	public function test_hook_efml_protocol_import_allowed(): void {
		$this->get_editor_without_service_caps();
		add_filter( 'efml_protocol_import_allowed', '__return_true' );
		$this->assertTrue( ( new File( 'file://' . $this->directory . 'example.jpg' ) )->is_import_allowed_for_user() );
		remove_filter( 'efml_protocol_import_allowed', '__return_true' );
	}

	/**
	 * Test that a URL is only added to the queue, if the actual user could import it.
	 *
	 * @return void
	 */
	public function test_queue_checks_the_permission(): void {
		Queue::get_instance()->maybe_install();
		$this->get_editor_without_service_caps();
		$url = 'file://' . $this->directory . 'example.jpg';

		// without the capability.
		$this->assertFalse( Queue::get_instance()->add( $url, array() ) );

		// with the capability.
		wp_get_current_user()->add_cap( 'efml_cap_local' );
		$this->assertTrue( Queue::get_instance()->add( $url, array() ) );

		// URLs of other protocols are added as before.
		$this->assertTrue( Queue::get_instance()->add( self::get_test_file( 'pdf', 'http' ), array() ) );
	}

	/**
	 * Test that local files outside the allowed base directory are not added to the queue, as the queue could be
	 * processed with another base directory (e.g. via WP CLI without document root).
	 *
	 * @return void
	 */
	public function test_queue_rejects_local_files_outside_the_base_directory(): void {
		Queue::get_instance()->maybe_install();
		$this->get_editor_without_service_caps();
		wp_get_current_user()->add_cap( 'efml_cap_local' );

		// use the directory of the test files as base directory.
		$base = $this->directory;
		add_filter( 'efml_file_base', static fn() => $base );

		// a file inside of it.
		$this->assertTrue( Queue::get_instance()->add( 'file://' . $this->directory . 'example.jpg', array() ) );

		// a file outside of it.
		$this->assertFalse( Queue::get_instance()->add( 'file://' . trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Data/example.pdf', array() ) );
	}
}
