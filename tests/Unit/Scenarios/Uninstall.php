<?php
/**
 * Tests a scenario.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Scenarios;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test this scenario.
 */
class Uninstall extends externalFilesTests {
	/**
	 * Run uninstallation with deletion of all external files and test the database.
	 *
	 * @return void
	 */
	public function test_uninstall_with_file_deletion(): void {
		// set to delete files on uninstallation.
		update_option( 'eml_delete_on_deinstallation', 1 );

		// add a test file.
		\ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( self::get_test_file( 'pdf', 'http' ) );

		// get file count.
		$files = \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_files();

		// run the uninstallation.
		$this->uninstallation();

		// test the file count.
		$test_files = \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_files();
		$this->assertEmpty( $test_files );
		$this->assertNotEquals( $files, $test_files );
	}

	/**
	 * Run uninstallation with deletion of all external files: exported and taken over files of the media library are kept.
	 *
	 * @return void
	 */
	public function test_uninstall_keeps_exported_files(): void {
		// set to delete files on uninstallation.
		update_option( 'eml_delete_on_deinstallation', 1 );
		update_option( 'eml_switch_on_uninstallation', 0 );

		// delete the plugin nevertheless, as the exported file could not be restored.
		$this->force_uninstallation();

		// add an external file, an exported file and a file taken over from another offload plugin.
		\ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( self::get_test_file( 'pdf', 'http' ) );
		$exported_id = self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );
		update_post_meta( $exported_id, EFML_POST_META_URL, 'https://example.com/exported.pdf' );
		update_post_meta( $exported_id, 'eml_exported_file', time() );
		$migrated_id = self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );
		update_post_meta( $migrated_id, EFML_POST_META_URL, 'https://example.com/migrated.pdf' );
		update_post_meta( $migrated_id, \ExternalFilesInMediaLibrary\ExternalFiles\Migrations::BACKUP_META, array( 'file' => 'migrated.pdf' ) );

		// run the uninstallation.
		$this->uninstallation();

		// only the exported and the taken over files are left.
		$this->assertInstanceOf( \WP_Post::class, get_post( $exported_id ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $migrated_id ) );
		$test_files = \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_files();
		$this->assertCount( 2, $test_files );
	}

	/**
	 * Run uninstallation with switching of all external files to local files and test the database.
	 *
	 * @return void
	 */
	public function test_uninstall_with_file_switch(): void {
		// set to not delete files on uninstallation.
		update_option( 'eml_delete_on_deinstallation', 0 );

		// set to delete files on uninstallation.
		update_option( 'eml_switch_on_uninstallation', 1 );

		// add a test file.
		\ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( self::get_test_file( 'pdf', 'http' ) );

		// get file count.
		$files = \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_files();

		// run the uninstallation.
		$this->uninstallation();

		// test if the file has been switched.
		$test_files = \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_files();
		$this->assertNotEmpty( $test_files );
		$this->assertEquals( $files, $test_files );

		// check the files in detail.
		foreach( $test_files as $file ) {
			$hosting_type = $file->is_locally_saved();
			$this->assertIsBool( $hosting_type );
			$this->assertTrue( $hosting_type );
		}
	}

	/**
	 * Test that the deletion of external files takes precedence over their switch to local hosting, if both options
	 * are enabled (as described in the settings).
	 *
	 * @return void
	 */
	public function test_uninstall_with_deletion_and_switch(): void {
		update_option( 'eml_delete_on_deinstallation', 1 );
		update_option( 'eml_switch_on_uninstallation', 1 );

		// add a test file.
		\ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( self::get_test_file( 'pdf', 'http' ) );
		$this->assertNotEmpty( \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_files() );

		// run the uninstallation.
		$this->uninstallation();

		// the file has been deleted, not switched.
		$this->assertEmpty( \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_files() );
	}

	/**
	 * Test that the settings of all users are deleted during the uninstallation, and options of others with the same
	 * beginning are kept.
	 *
	 * @return void
	 */
	public function test_uninstall_deletes_settings_of_users(): void {
		global $wpdb;

		update_option( 'eml_delete_on_deinstallation', 1 );

		// add settings for several users.
		$user_ids = self::factory()->user->create_many( 3 );
		foreach ( $user_ids as $user_id ) {
			update_user_meta( $user_id, 'efml_hide_dialog', 1 );
			update_user_meta( $user_id, 'efml_no_privacy_hint', 1 );
			update_user_meta( $user_id, 'efml_last_job_id', 'abc' );
			update_user_meta( $user_id, 'efml_ftp_server', 'ftp://example.com' );
			update_option( 'eml_import_running_' . $user_id, 1 );
			update_option( 'eml_import_url_count_' . $user_id, 5 );
			update_option( 'efml_import_results_' . $user_id, array( 'x' ) );
		}

		// an option of another plugin with the same beginning, which must be kept.
		update_option( 'eml_import_running_other', 'keep' );

		// run the uninstallation without loading the users.
		$queries = array();
		$logger  = static function ( string $query ) use ( &$queries ): string {
			$queries[] = $query;
			return $query;
		};
		add_filter( 'query', $logger );
		$this->uninstallation();
		remove_filter( 'query', $logger );
		$this->assertEmpty( preg_grep( '/FROM `?' . preg_quote( $wpdb->users, '/' ) . '`?\s/', $queries ) );

		// nothing is left of the settings of the users.
		foreach ( $user_ids as $user_id ) {
			wp_cache_delete( $user_id, 'user_meta' );
			foreach ( array( 'efml_hide_dialog', 'efml_no_privacy_hint', 'efml_last_job_id', 'efml_ftp_server' ) as $meta_key ) {
				$this->assertSame( '', get_user_meta( $user_id, $meta_key, true ), $meta_key );
			}
			foreach ( array( 'eml_import_running_', 'eml_import_url_count_', 'efml_import_results_' ) as $prefix ) {
				$this->assertFalse( get_option( $prefix . $user_id ), $prefix );
			}
		}
		$this->assertSame( 'keep', get_option( 'eml_import_running_other' ) );
		delete_option( 'eml_import_running_other' );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		unset( $_GET[ \ExternalFilesInMediaLibrary\Plugin\Uninstall::FORCE_PARAMETER ] );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Delete the plugin nevertheless, like the user does it via the link in the hint of an aborted uninstallation.
	 *
	 * @return void
	 */
	private function force_uninstallation(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// in a multisite only super admins could delete plugins.
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}

		$_GET[ \ExternalFilesInMediaLibrary\Plugin\Uninstall::FORCE_PARAMETER ] = wp_create_nonce( \ExternalFilesInMediaLibrary\Plugin\Uninstall::FORCE_PARAMETER );
	}

	/**
	 * Add an exported file, which could not be restored (its external source does not exist).
	 *
	 * @return int
	 */
	private function add_exported_file(): int {
		$exported_id = self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );
		update_post_meta( $exported_id, EFML_POST_META_URL, 'https://example.com/exported.pdf' );
		update_post_meta( $exported_id, 'eml_exported_file', time() );
		return $exported_id;
	}

	/**
	 * Test that the uninstallation is aborted before any data is deleted, if exported files could not be restored,
	 * and that the user gets the hint with the link to delete the plugin nevertheless.
	 *
	 * @return void
	 */
	public function test_uninstall_is_aborted_if_files_are_left(): void {
		$exported_id = $this->add_exported_file();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );

		// run the uninstallation.
		$message = '';
		try {
			\ExternalFilesInMediaLibrary\Plugin\Uninstall::get_instance()->run();
		} catch ( \WPDieException $e ) {
			$message = $e->getMessage();
		}

		// the hint names the file and contains the link to delete the plugin nevertheless.
		$this->assertStringContainsString( '1 file', $message );
		$this->assertStringContainsString( \ExternalFilesInMediaLibrary\Plugin\Uninstall::FORCE_PARAMETER . '=', $message );
		$this->assertStringContainsString( 'verify-delete=1', $message );

		// nothing has been deleted: the file is still exported and the settings exist.
		$this->assertNotEmpty( get_post_meta( $exported_id, 'eml_exported_file', true ) );
		$this->assertNotFalse( get_option( 'eml_delete_on_deinstallation' ) );
		$this->assertNotFalse( get_option( 'efmlVersion' ) );
	}

	/**
	 * Test that the list of plugins gets the hint of an aborted uninstallation as error of the deletion, which
	 * WordPress shows at the plugin.
	 *
	 * @return void
	 */
	public function test_uninstall_is_aborted_via_ajax(): void {
		$this->add_exported_file();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );

		// run the uninstallation like the list of plugins does it.
		$result = $this->call_ajax(
			static function (): void {
				\ExternalFilesInMediaLibrary\Plugin\Uninstall::get_instance()->run();
			},
			array( 'action' => 'delete-plugin' )
		);

		// the response is an error with the fields of WordPress.
		$response = json_decode( $result['output'], true );
		$this->assertIsArray( $response );
		$this->assertFalse( $response['success'] );
		$this->assertSame( 'plugin', $response['data']['delete'] );
		$this->assertSame( \ExternalFilesInMediaLibrary\Plugin\Helper::get_plugin_slug(), $response['data']['plugin'] );
		$this->assertStringContainsString( \ExternalFilesInMediaLibrary\Plugin\Uninstall::FORCE_PARAMETER . '=', $response['data']['errorMessage'] );
		$this->assertNotFalse( get_option( 'efmlVersion' ) );
	}

	/**
	 * Test the uninstallation in a multisite: if a file on a website could not be restored, nothing is deleted on any
	 * website, otherwise the data of all websites is deleted.
	 *
	 * @return void
	 */
	public function test_uninstall_in_multisite(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs only in a multisite (WP_MULTISITE=1).' );
		}

		// a second website with the settings of the plugin and an exported file, which could not be restored.
		$blog_id = absint( self::factory()->blog->create() );
		switch_to_blog( $blog_id );
		add_option( 'eml_delete_on_deinstallation', 1 );
		update_option( 'efmlVersion', '6.1.0' );
		$exported_id = $this->add_exported_file();
		restore_current_blog();
		update_option( 'eml_delete_on_deinstallation', 1 );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		grant_super_admin( get_current_user_id() );
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );

		// the uninstallation is aborted.
		try {
			\ExternalFilesInMediaLibrary\Plugin\Uninstall::get_instance()->run();
			$this->fail( 'The uninstallation has not been aborted.' );
		} catch ( \WPDieException $e ) {
			$this->assertStringContainsString( '1 file', $e->getMessage() );
		}

		// nothing has been deleted on any website.
		$this->assertNotFalse( get_option( 'eml_delete_on_deinstallation' ) );
		$this->assertNotFalse( get_blog_option( $blog_id, 'eml_delete_on_deinstallation' ) );

		// delete it nevertheless: the data of both websites is deleted, the exported file is kept.
		$this->force_uninstallation();
		$this->uninstallation();
		$this->assertFalse( get_option( 'eml_delete_on_deinstallation' ) );
		$this->assertFalse( get_blog_option( $blog_id, 'eml_delete_on_deinstallation' ) );
		$this->assertFalse( get_blog_option( $blog_id, 'efmlVersion' ) );
		switch_to_blog( $blog_id );
		$this->assertInstanceOf( \WP_Post::class, get_post( $exported_id ) );
		restore_current_blog();
	}

	/**
	 * The main tests for uninstallation.
	 *
	 * @return void
	 */
	private function uninstallation(): void {
		// start the time for the restore of the exported files now (it is counted from the start of the request).
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );

		// get list of settings.
		$settings = array();
		foreach( \ExternalFilesInMediaLibrary\Plugin\Settings::get_instance()->get_settings_obj()->get_settings() as $setting ) {
			$settings[ $setting->get_name() ] = $setting->get_value();
		}

		// set a transient.
		$transient = \ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients::get_instance()->add();
		$transient->set_name( 'my_test' );
		$transient->save();
		$this->assertIsObject( \ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients::get_instance()->get_transient_by_name( 'my_test' ) );

		// run the uninstallation.
		\ExternalFilesInMediaLibrary\Plugin\Uninstall::get_instance()->run();

		// test if the transient has been deleted.
		$test_transient = \ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients::get_instance()->get_transient_by_name( 'my_test' );
		$this->assertFalse( $test_transient->is_set() );

		// test if the settings have been deleted.
		foreach( $settings as $name => $value ) {
			$value = get_option( $name );
			$this->assertIsBool( $value );
			$this->assertFalse( $value );
		}
	}
}
