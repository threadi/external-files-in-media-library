<?php
/**
 * Tests for the results of imports, which the import dialog shows.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Forms;
use ExternalFilesInMediaLibrary\ExternalFiles\Results;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ReflectionProperty;

/**
 * Object to test the results of imports in the import dialog.
 */
class Import_Results extends externalFilesTests {
	/**
	 * Prepare each test: an administrator, whose former results are removed, and no import collects results.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		get_role( 'administrator' )->add_cap( EFML_CAP_NAME );
		$this->set_collecting( false );
	}

	/**
	 * Clean up after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->set_collecting( false );
		delete_option( 'efml_import_results_' . get_current_user_id() );
		delete_option( 'eml_import_running_' . get_current_user_id() );
		delete_option( 'eml_import_token_' . get_current_user_id() );
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * Set whether an import collects results in this request, like at the start of a new request.
	 *
	 * @param bool $collecting The value.
	 *
	 * @return void
	 */
	private function set_collecting( bool $collecting ): void {
		$property = new ReflectionProperty( Results::class, 'collecting' );
		$property->setAccessible( true ); // phpcs:ignore Generic.PHP.DeprecatedFunctions.Deprecated
		$property->setValue( Results::get_instance(), $collecting );
	}

	/**
	 * Return an external file for the tests.
	 *
	 * @return \ExternalFilesInMediaLibrary\ExternalFiles\File
	 */
	private function get_file(): \ExternalFilesInMediaLibrary\ExternalFiles\File {
		$attachment_id = self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) );
		return Files::get_instance()->get_file( $attachment_id );
	}

	/**
	 * Test that files, which are imported outside an import of the dialog (e.g. by a synchronization), do not appear
	 * in the results of the next import.
	 *
	 * @return void
	 */
	public function test_other_imports_are_not_collected(): void {
		// a file is imported, e.g. by a synchronization.
		do_action( 'efml_after_file_save', $this->get_file(), array(), 'https://example.com/synchronized.jpg' );
		$this->assertEmpty( Results::get_instance()->get_results() );

		// an import of the dialog collects its files.
		Results::get_instance()->prepare();
		do_action( 'efml_after_file_save', $this->get_file(), array(), 'https://example.com/imported.jpg' );
		$this->assertCount( 1, Results::get_instance()->get_results() );
	}

	/**
	 * Test that the info about the progress of an import does not show the results of the former import, if it is
	 * requested before the import has been started on the server.
	 *
	 * @return void
	 */
	public function test_info_waits_for_the_start_of_the_import(): void {
		$user_id = get_current_user_id();

		// the results of a former import.
		Results::get_instance()->prepare();
		do_action( 'efml_after_file_save', $this->get_file(), array(), 'https://example.com/former-import.jpg' );
		update_option( 'eml_import_token_' . $user_id, 'formerimport', false );
		delete_option( 'eml_import_running_' . $user_id );

		// the info for a new import, which has not been started yet, reports it as running without a result.
		$request = array(
			'nonce'        => wp_create_nonce( 'eml-url-upload-info-nonce' ),
			'import_token' => 'newimport',
		);
		$response = json_decode( $this->call_ajax( array( Forms::get_instance(), 'get_external_urls_import_info' ), $request )['output'], true );
		$this->assertIsArray( $response );
		$this->assertSame( 1, $response[2] );
		$this->assertEmpty( $response[4] );

		// after the start and the end of this import, its result is shown.
		update_option( 'eml_import_token_' . $user_id, 'newimport', false );
		$request['nonce'] = wp_create_nonce( 'eml-url-upload-info-nonce' );
		$response         = json_decode( $this->call_ajax( array( Forms::get_instance(), 'get_external_urls_import_info' ), $request )['output'], true );
		$this->assertIsArray( $response );
		$this->assertSame( 0, $response[2] );
		$this->assertNotEmpty( $response[4] );
	}

	/**
	 * Test that the continuation of an import (the dialog loads more in a new request) keeps the results of its
	 * former requests, so the dialog shows the results of the whole import.
	 *
	 * Runs in a separate process, as the import defines EFML_URL_IMPORT_RUNNING.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_continuation_keeps_results(): void {
		$user_id = get_current_user_id();

		// the first request of the import has imported a file and requested to load more.
		Results::get_instance()->prepare();
		do_action( 'efml_after_file_save', $this->get_file(), array(), 'https://example.com/first-part.jpg' );
		update_option( 'eml_import_token_' . $user_id, 'wholeimport', false );
		update_option( 'eml_import_url_loading_more_' . $user_id, 1 );
		$this->set_collecting( false );

		// the next request of this import (without URLs in this test, so it adds the result "no URLs").
		$this->call_ajax(
			array( Forms::get_instance(), 'add_urls_by_ajax' ),
			array(
				'nonce'        => wp_create_nonce( 'eml-urls-upload-nonce' ),
				'import_token' => 'wholeimport',
			)
		);

		// both results are in the list.
		$this->assertCount( 2, Results::get_instance()->get_results() );
	}

	/**
	 * Test that a new import starts with an empty list of results, also if the former import has requested to load
	 * more (e.g. the dialog has been closed).
	 *
	 * Runs in a separate process, as the import defines EFML_URL_IMPORT_RUNNING.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_new_import_starts_with_empty_results(): void {
		$user_id = get_current_user_id();

		// the former import has imported a file and requested to load more.
		Results::get_instance()->prepare();
		do_action( 'efml_after_file_save', $this->get_file(), array(), 'https://example.com/former-part.jpg' );
		update_option( 'eml_import_token_' . $user_id, 'formerimport', false );
		update_option( 'eml_import_url_loading_more_' . $user_id, 1 );
		$this->set_collecting( false );

		// a new import (without URLs in this test, so it adds the result "no URLs").
		$this->call_ajax(
			array( Forms::get_instance(), 'add_urls_by_ajax' ),
			array(
				'nonce'        => wp_create_nonce( 'eml-urls-upload-nonce' ),
				'import_token' => 'newimport',
			)
		);

		// only its result is in the list.
		$this->assertCount( 1, Results::get_instance()->get_results() );
	}
}
