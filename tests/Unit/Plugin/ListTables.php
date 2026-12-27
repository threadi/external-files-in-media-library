<?php
/**
 * Tests for the lists of the log and the queue in the backend.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Queue;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Request;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the lists of the log and the queue in the backend, like on the settings page.
 */
class ListTables extends externalFilesTests {
	/**
	 * Prepare each test: an administrator on the settings page.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'settings_page_eml_settings' );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		set_current_screen( 'front' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Return the output of the given callback.
	 *
	 * @param callable $callback The callback.
	 *
	 * @return string
	 */
	private function get_output( callable $callback ): string {
		ob_start();
		$callback();
		return (string) ob_get_clean();
	}

	/**
	 * Test the list of the log with its filter for errors.
	 *
	 * @return void
	 */
	public function test_log(): void {
		Log::get_instance()->truncate_log();
		Log::get_instance()->create( 'EFML list info entry', 'https://example.com/efml-list-info.pdf', 'info' );
		Log::get_instance()->create( 'EFML list error entry', 'https://example.com/efml-list-error.pdf', 'error' );

		// all entries are shown, with the filters.
		$output = $this->get_output( array( Settings::get_instance(), 'show_logs' ) );
		$this->assertStringContainsString( 'EFML list info entry', $output );
		$this->assertStringContainsString( 'EFML list error entry', $output );
		$this->assertStringContainsString( 'errors=1', $output );

		// only the errors are shown with their filter, which is marked.
		Request::set_test_values( INPUT_GET, array( 'errors' => '1' ) );
		$output = $this->get_output( array( Settings::get_instance(), 'show_logs' ) );
		$this->assertStringNotContainsString( 'EFML list info entry', $output );
		$this->assertStringContainsString( 'EFML list error entry', $output );
		$this->assertMatchesRegularExpression( '/errors=1[^>]*class="current"/', $output );

		// the search for a URL (e.g. via the link to the log of a file) shows only its entries.
		Request::set_test_values( INPUT_GET, array( 's' => 'efml-list-info.pdf' ) );
		$output = $this->get_output( array( Settings::get_instance(), 'show_logs' ) );
		$this->assertStringContainsString( 'EFML list info entry', $output );
		$this->assertStringNotContainsString( 'EFML list error entry', $output );
	}

	/**
	 * Test the list of the log without entries.
	 *
	 * @return void
	 */
	public function test_empty_log(): void {
		Log::get_instance()->truncate_log();
		$output = $this->get_output( array( Settings::get_instance(), 'show_logs' ) );
		$this->assertStringContainsString( 'no-items', $output );
	}

	/**
	 * Test the list of the queue with its filter for errors.
	 *
	 * @return void
	 */
	public function test_queue(): void {
		global $wpdb;

		$queue = Queue::get_instance();
		$queue->clear();
		$this->assertTrue( $queue->add( 'https://example.com/efml-queue-new.pdf', array() ) );
		$this->assertTrue( $queue->add( 'https://example.com/efml-queue-error.pdf', array() ) );
		$wpdb->update( $wpdb->prefix . 'eml_queue', array( 'state' => 'error' ), array( 'url' => 'https://example.com/efml-queue-error.pdf' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// all entries are shown.
		$this->assertTrue( $queue->add( 'https://example.com/efml-queue-local.pdf', array() ) );
		$wpdb->update( $wpdb->prefix . 'eml_queue', array( 'url' => 'file:///tmp/efml-queue-local.pdf' ), array( 'url' => 'https://example.com/efml-queue-local.pdf' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$output = $this->get_output( array( $queue, 'show_queue' ) );
		$this->assertStringContainsString( '<a href="https://example.com/efml-queue-new.pdf"', $output );
		$this->assertStringContainsString( '>file:///tmp/efml-queue-local.pdf</span>', $output );
		$this->assertStringContainsString( 'efml-queue-error.pdf', $output );

		// only the errors are shown with their filter.
		Request::set_test_values( INPUT_GET, array( 'errors' => '1' ) );
		$output = $this->get_output( array( $queue, 'show_queue' ) );
		$this->assertStringNotContainsString( 'efml-queue-new.pdf', $output );
		$this->assertStringContainsString( 'efml-queue-error.pdf', $output );
		$queue->clear();
	}

	/**
	 * Return the content of the given column of the list of external sources for the given external source.
	 *
	 * @param string $column  The name of the column.
	 * @param int    $term_id The ID of the external source.
	 *
	 * @return string
	 */
	private function get_column( string $column, int $term_id ): string {
		return (string) apply_filters( 'efml_directory_listing_column', '', $column, $term_id );
	}

	/**
	 * Test the columns of the export and the synchronization in the list of external sources.
	 *
	 * @return void
	 */
	public function test_columns_of_external_sources(): void {
		// enable the export and the synchronization like the settings do it and register their hooks like a request.
		update_option( 'eml_export', 1 );
		update_option( 'eml_sync', 1 );
		\ExternalFilesInMediaLibrary\ExternalFiles\Export::get_instance()->init();
		\ExternalFilesInMediaLibrary\ExternalFiles\Synchronization::get_instance()->init();
		\ExternalFilesInMediaLibrary\Services\Local::get_instance()->init();
		\ExternalFilesInMediaLibrary\Services\Ftp::get_instance()->init();

		$directory = trailingslashit( get_temp_dir() ) . 'efml-columns-' . uniqid() . '/';
		$local     = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->add( 'local', 'file://' . $directory, array( 'path' => array( 'value' => $directory ) ) );
		$ftp       = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->add( 'ftp', 'ftp://example.com/efml-columns/', array() );

		// the synchronization could be started for the FTP source, the local source does not support it.
		$column = $this->get_column( 'synchronization', $ftp );
		$this->assertStringContainsString( 'efml_sync_load_preview', $column );

		// without preview the synchronization is only confirmed.
		update_option( 'eml_sync_preview', 0 );
		$column = $this->get_column( 'synchronization', $ftp );
		$this->assertStringContainsString( 'efml_sync_from_directory(\\&quot;ftp\\&quot;, ' . $ftp . ')', $column );
		$this->assertStringContainsString( '<span class="button button-secondary efml-sync" data-term-id="' . $ftp . '">Configure</span>', $column );
		$this->assertStringNotContainsString( 'efml_sync_from_directory', $this->get_column( 'synchronization', $local ) );
		$this->assertNotSame( '', $this->get_column( 'efml_sync_hint', $ftp ) );

		// the export of the local source could be switched on: the column shows its state.
		$disabled = $this->get_column( 'efml_export', $local );
		$this->assertNotSame( '', $disabled );
		\ExternalFilesInMediaLibrary\ExternalFiles\Export::get_instance()->set_state_for_term( $local, 1 );
		update_term_meta( $local, 'efml_export_url', 'https://example.com/export/' );
		$this->assertNotSame( $disabled, $this->get_column( 'efml_export', $local ) );
		$this->assertNotSame( '', $this->get_column( 'efml_export_hint', $local ) );

		// the column of the exported files links to them in the media library, if there are some.
		$attachment_id = self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );
		update_post_meta( $attachment_id, EFML_POST_META_URL, 'https://example.com/export/efml-columns.pdf' );
		update_post_meta( $attachment_id, 'eml_exported_file', time() );
		update_post_meta( $attachment_id, 'efml_export_sources', array( $local ) );
		wp_set_object_terms( $attachment_id, $local, \easyDirectoryListingForWordPress\Taxonomy::get_instance()->get_name() );
		$this->assertStringContainsString( 'admin_filter_media_external_files=' . $local, $this->get_column( 'efml_export_files', $local ) );
	}

	/**
	 * Test which external sources are visible depending on the user and the permission for the service.
	 *
	 * @return void
	 */
	public function test_visible_external_sources(): void {
		update_option( 'eml_show_all_external_sources', 0 );
		\ExternalFilesInMediaLibrary\ExternalFiles\Tables::get_instance()->init();
		$taxonomy = \easyDirectoryListingForWordPress\Taxonomy::get_instance();
		$get_ids  = static fn(): array => get_terms(
			array(
				'taxonomy'   => $taxonomy->get_name(),
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);

		// create a user, which is only allowed to use FTP and an unavailable service, and a source for each case.
		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$user->add_cap( 'efml_cap_ftp' );
		$user->add_cap( 'efml_cap_unavailable' );
		$sources = array();
		foreach ( array( 'ftp', 'local', 'unavailable' ) as $type ) {
			$sources[ $type ] = $taxonomy->add( $type, 'https://example.com/visible/' . $type . '/', array() );
			update_term_meta( $sources[ $type ], 'user_id', $user->ID );
		}
		$sources['other'] = $taxonomy->add( 'ftp', 'https://example.com/visible/other/', array() );
		update_term_meta( $sources['other'], 'user_id', get_current_user_id() );

		// assign a file to an external source of a service, which the user is not allowed to use.
		$assigned_id = self::factory()->attachment->create();
		wp_set_object_terms( $assigned_id, $sources['local'], $taxonomy->get_name() );

		// administrators see all of them.
		$this->assertEmpty( array_diff( $sources, $get_ids() ) );

		// the user sees only the own sources of the allowed services.
		wp_set_current_user( $user->ID );
		$this->assertEqualsCanonicalizing( array( $sources['ftp'], $sources['unavailable'] ), $get_ids() );

		// the own sources of a file are always known, also without the permission for their service.
		$this->assertSame( array( $sources['local'] ), wp_get_object_terms( $assigned_id, $taxonomy->get_name(), array( 'fields' => 'ids' ) ) );
	}
}
