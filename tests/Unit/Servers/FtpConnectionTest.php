<?php
/**
 * Tests for the complete connection test of FTP with a real FTP server.
 *
 * Start the servers with "bin/test-servers.sh start", otherwise these tests are skipped.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Servers;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\TestServers;

/**
 * Object to test the connection test of FTP with a real FTP server.
 */
class FtpConnectionTest extends externalFilesTests {
	/**
	 * The name of the used test server.
	 *
	 * @var string
	 */
	protected string $server_name = 'ftp';

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$service = \ExternalFilesInMediaLibrary\Services\Ftp::get_instance();
		$service->set_fields( array() );
		$service->set_connection_test_directory( '' );
		parent::tear_down();
	}

	/**
	 * Run the connection test with the given password in a new directory and return the steps.
	 *
	 * @param string $password The password, if it should differ.
	 *
	 * @param string $file     The name of a file, which should exist in the directory.
	 *
	 * @return array<string,array<string,mixed>> The steps with their names as key.
	 */
	protected function run_test( string $password = '', string $file = '' ): array {
		$server    = TestServers::get( $this->server_name, $this );
		$directory = TestServers::create_directory( $server );
		if ( '' !== $file ) {
			file_put_contents( trailingslashit( $server['root'] ) . trim( $directory, '/' ) . '/' . $file, 'content' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}

		$service = \ExternalFilesInMediaLibrary\Services\Ftp::get_instance();
		$service->set_fields( TestServers::get_fields( $server, $password ) );
		$service->set_connection_test_directory( TestServers::get_url( $server, $directory ) );

		// PHP reports failed FTP commands as warnings, which are expected in some tests.
		return array_column( @$service->run_connection_test(), null, 'name' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * Test the connection test: the test file is uploaded and deleted, the public availability is not necessary.
	 *
	 * @return void
	 */
	public function test_connection_test(): void {
		$steps = $this->run_test();

		$this->assertSame( array( 'connect', 'login', 'list', 'upload', 'download', 'public', 'delete' ), array_keys( $steps ) );
		foreach ( $steps as $name => $step ) {
			$this->assertSame( 'public' !== $name, $step['success'], $step['message'] );
		}
		$this->assertTrue( $steps['public']['skipped'] );

		// the test file has been deleted on the server.
		$server = TestServers::get( $this->server_name, $this );
		$this->assertEmpty( glob( trailingslashit( $server['root'] ) . 'test-*/efml-connection-test-*' ) );
	}

	/**
	 * Test the connection test with a wrong password.
	 *
	 * @return void
	 */
	public function test_connection_test_with_wrong_password(): void {
		$steps = $this->run_test( 'wrong-password' );

		// the server is reachable, only the login failed.
		$this->assertTrue( $steps['connect']['success'], $steps['connect']['message'] );
		$this->assertFalse( $steps['login']['success'] );
		$this->assertStringContainsString( 'does not accept', $steps['login']['message'] );
		$this->assertNotEmpty( $steps['login']['hint'] );
		$this->assertTrue( $steps['list']['skipped'] );
		$this->assertTrue( $steps['upload']['skipped'] );

		// the details do not contain the credentials.
		$server = TestServers::get( $this->server_name, $this );
		$this->assertStringContainsString( '***', $steps['login']['details'] );
		$this->assertStringNotContainsString( TestServers::get_fields( $server )['login']['value'], $steps['login']['details'] );
	}

	/**
	 * Test the connection test with a server, which is not reachable, and without credentials.
	 *
	 * @return void
	 */
	public function test_connection_test_without_server(): void {
		$server  = TestServers::get( $this->server_name, $this );
		$service = \ExternalFilesInMediaLibrary\Services\Ftp::get_instance();

		// nothing listens on this port.
		$service->set_fields( TestServers::get_fields( $server ) );
		$service->set_connection_test_directory( $this->server_name . '://127.0.0.1:9/' );
		$steps = array_column( @$service->run_connection_test(), null, 'name' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$this->assertFalse( $steps['connect']['success'] );
		$this->assertStringContainsString( 'could not be reached', $steps['connect']['message'] );
		$this->assertArrayNotHasKey( 'login', $steps );

		// the password is missing.
		$fields                      = TestServers::get_fields( $server );
		$fields['password']['value'] = '';
		$service->set_fields( $fields );
		$service->set_connection_test_directory( TestServers::get_url( $server ) );
		$steps = array_column( $service->run_connection_test(), null, 'name' );
		$this->assertFalse( $steps['login']['success'] );
		$this->assertStringContainsString( 'missing', $steps['login']['message'] );
	}
}
