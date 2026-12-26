<?php
/**
 * Tests for the connection test of SFTP with a real SFTP server.
 *
 * Start the servers with "bin/test-servers.sh start", otherwise these tests are skipped.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Servers;

/**
 * Object to test the connection test of SFTP with a real SFTP server: SFTP only supports the import.
 */
class SftpConnectionTest extends FtpConnectionTest {
	/**
	 * The name of the used test server.
	 *
	 * @var string
	 */
	protected string $server_name = 'sftp';

	/**
	 * Test the connection test: an existing file is read, nothing is uploaded.
	 *
	 * @return void
	 */
	public function test_connection_test(): void {
		$steps = $this->run_test( '', 'example.txt' );

		$this->assertTrue( $steps['connect']['success'], $steps['connect']['message'] );
		$this->assertTrue( $steps['login']['success'], $steps['login']['message'] );
		$this->assertTrue( $steps['list']['success'], $steps['list']['message'] );
		$this->assertTrue( $steps['upload']['skipped'] );
		$this->assertTrue( $steps['upload']['unsupported'] );
		$this->assertTrue( $steps['download']['success'], $steps['download']['message'] );
		$this->assertStringContainsString( 'example.txt', $steps['download']['message'] );

		// this is no problem.
		$this->assertSame( 'success', \ExternalFilesInMediaLibrary\Plugin\Connection_Test::get_instance()->get_report( array_values( $steps ) )['state'] );
	}
}
