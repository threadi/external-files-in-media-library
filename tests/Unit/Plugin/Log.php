<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\Plugin\Log.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\Plugin\Log.
 */
class Log extends externalFilesTests {

	/**
	 * Test if HTML from external sources is removed from a log entry before it is saved.
	 *
	 * @return void
	 */
	public function test_create_removes_not_allowed_html(): void {
		$url = 'https://example.com/log-test-html.jpg';
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Not allowed mime-type <code>x<img src=x onerror=alert(1)></code> <script>alert(1)</script>', $url, 'error' );

		// get the entry.
		$entries = \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->get_entries( array( 'url' => $url ) );
		$this->assertCount( 1, $entries );
		$this->assertStringNotContainsString( '<img', $entries[0]['log'] );
		$this->assertStringNotContainsString( 'onerror', $entries[0]['log'] );
		$this->assertStringNotContainsString( '<script', $entries[0]['log'] );
		$this->assertStringContainsString( '<code>x</code>', $entries[0]['log'] );
	}

	/**
	 * Test if the HTML we use ourselves in log entries is still saved.
	 *
	 * @return void
	 */
	public function test_create_keeps_allowed_html(): void {
		$url     = 'https://example.com/log-test-allowed.jpg';
		$message = 'Text with <code>code</code>, <em>em</em> and <a href="https://example.com/" target="_blank">a link</a>.';
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( $message, $url, 'info' );

		// get the entry.
		$entries = \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->get_entries( array( 'url' => $url ) );
		$this->assertCount( 1, $entries );
		$this->assertEquals( $message, $entries[0]['log'] );
	}

	/**
	 * Reset the settings of the debug mode after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		unset( $_REQUEST['nonce'] );
		wp_set_current_user( 0 );
		update_option( 'efml_debug', 1 );
		update_option( 'efml_debug_categories', array() );
		update_option( 'efml_debug_auto_off', 0 );
		parent::tear_down();
	}

	/**
	 * Return the entries for the given URL.
	 *
	 * @param string $url The URL.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function get_entries_for( string $url ): array {
		return \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->get_entries( array( 'url' => $url ) );
	}

	/**
	 * Test if an info entry is only saved if the debug mode is enabled.
	 *
	 * @return void
	 */
	public function test_create_respects_debug_mode(): void {
		$url = 'https://example.com/log-test-level.jpg';

		// disable the debug mode.
		update_option( 'efml_debug', 0 );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Debug entry', $url, 'info', 2 );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Info entry', $url, 'info' );
		$this->assertCount( 0, $this->get_entries_for( $url ) );

		// enable the debug mode.
		update_option( 'efml_debug', 1 );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Debug entry', $url, 'info', 2 );
		$this->assertCount( 1, $this->get_entries_for( $url ) );
	}

	/**
	 * Test if errors with level 0 are saved without the debug mode, but errors with a higher level not.
	 *
	 * @return void
	 */
	public function test_errors_without_debug_mode(): void {
		$url = 'https://example.com/log-test-errors.jpg';

		// disable the debug mode.
		update_option( 'efml_debug', 0 );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Error entry', $url, 'error' );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Error entry which visitors could cause', $url, 'error', 2 );

		// only the first one must be saved.
		$entries = $this->get_entries_for( $url );
		$this->assertCount( 1, $entries );
		$this->assertEquals( 'Error entry', $entries[0]['log'] );
	}

	/**
	 * Test if summaries of runs are saved without the debug mode.
	 *
	 * @return void
	 */
	public function test_summary_without_debug_mode(): void {
		$url = 'https://example.com/log-test-summary.jpg';

		// disable the debug mode.
		update_option( 'efml_debug', 0 );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create_summary( 'Summary entry', $url, 'success' );
		$this->assertCount( 1, $this->get_entries_for( $url ) );
	}

	/**
	 * Test if the chosen categories limit the saved entries, but not the errors.
	 *
	 * @return void
	 */
	public function test_debug_categories(): void {
		$url = 'https://example.com/log-test-categories.jpg';

		// enable the debug mode for the synchronization.
		update_option( 'efml_debug', 1 );
		update_option( 'efml_debug_categories', array( 'synchronization' ) );

		// an entry of another category is not saved.
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Import entry', $url, 'info', 2, '', 'import' );
		$this->assertCount( 0, $this->get_entries_for( $url ) );

		// an entry of the chosen category is saved, with its category.
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Sync entry', $url, 'info', 2, '', 'synchronization' );
		$entries = $this->get_entries_for( $url );
		$this->assertCount( 1, $entries );
		$this->assertStringContainsString( 'synchronization', (string) $entries[0]['category'] );

		// an error is saved in any case.
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Import error', $url, 'error', 0, '', 'import' );
		$this->assertCount( 2, $this->get_entries_for( $url ) );

		// the entries could be filtered by their category.
		$entries = \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->get_entries(
			array(
				'url'      => $url,
				'category' => 'import',
			)
		);
		$this->assertCount( 1, $entries );
		$this->assertEquals( 'Import error', $entries[0]['log'] );
	}

	/**
	 * Test if the category is detected by the objects, which create the entry.
	 *
	 * @return void
	 */
	public function test_category_is_detected(): void {
		$url = 'https://example.com/log-test-detection.jpg';

		// an entry of an unknown object gets the category "system".
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Entry', $url, 'info' );
		$entries = $this->get_entries_for( $url );
		$this->assertCount( 1, $entries );
		$this->assertEquals( 'system', $entries[0]['category'] );

		// the categories contain the processes and the services.
		$categories = \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->get_categories();
		$this->assertArrayHasKey( 'import', $categories );
		$this->assertArrayHasKey( 'synchronization', $categories );
		$this->assertArrayHasKey( \ExternalFilesInMediaLibrary\Plugin\Log::SERVICE_PREFIX . 'dropbox', $categories );
	}

	/**
	 * Test if the service and the categories are detected for entries of a protocol of an extension, which calls the
	 * log as before version 6.1.0 (without a category).
	 *
	 * @return void
	 */
	public function test_service_is_detected_for_extensions(): void {
		$url = 'https://example.com/log-test-extension.jpg';

		// a protocol like the ones of the extensions.
		$protocol = new class( $url ) extends \ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base {
			/**
			 * The name of the protocol.
			 *
			 * @var string
			 */
			protected string $name = 'dropbox';

			/**
			 * Log an entry as the extensions do.
			 *
			 * @return void
			 */
			public function log_something(): void {
				\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Entry of an extension', $this->get_url(), 'info', 2 );
			}
		};

		// enable the debug mode only for the service.
		update_option( 'efml_debug_categories', array( \ExternalFilesInMediaLibrary\Plugin\Log::SERVICE_PREFIX . 'dropbox' ) );

		// log the entry.
		$protocol->log_something();

		// the entry must be saved with its service.
		$entries = $this->get_entries_for( $url );
		$this->assertCount( 1, $entries );
		$this->assertEquals( 'dropbox', $entries[0]['service'] );

		// an entry of another service is not saved.
		update_option( 'efml_debug_categories', array( \ExternalFilesInMediaLibrary\Plugin\Log::SERVICE_PREFIX . 'ftp' ) );
		$protocol->log_something();
		$this->assertCount( 1, $this->get_entries_for( $url ) );
	}

	/**
	 * Test if the categories and services used in the log are returned for the filter.
	 *
	 * @return void
	 */
	public function test_get_used_categories(): void {
		// start with an empty log.
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->truncate_log();
		wp_cache_flush();
		$this->assertEmpty( \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->get_used_categories() );

		// add entries of different categories.
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Import entry', 'https://example.com/used.jpg', 'info', 2, '', 'import' );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Export entry', 'https://example.com/used.jpg', 'info', 2, '', 'export' );

		// the list contains them, but no category without entries.
		$used = \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->get_used_categories();
		$this->assertContains( 'import', $used );
		$this->assertContains( 'export', $used );
		$this->assertNotContains( 'synchronization', $used );
	}

	/**
	 * Test the CSV-file of the log: only the filtered entries, without HTML and without formulas.
	 *
	 * @return void
	 */
	public function test_write_csv(): void {
		// start with an empty log.
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->truncate_log();

		// add entries.
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Import <code>entry</code>', 'https://example.com/csv.jpg', 'info', 2, '', 'import' );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( '=HYPERLINK("https://example.com")', 'https://example.com/csv.jpg', 'error', 0, '', 'import' );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Export entry', 'https://example.com/csv.jpg', 'info', 2, '', 'export' );

		// add an entry of an external source of DropBox.
		$term_id  = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->add( 'dropbox', '/', array() );
		$previous = \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->set_source( $term_id );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'DropBox entry', 'https://example.com/csv.jpg', 'info', 2, '', 'import' );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->set_source( $previous );

		// write the entries of the category "import".
		$handle = fopen( 'php://memory', 'w+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$count  = \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->write_csv( $handle, array( 'category' => 'import' ) );
		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		// check the result.
		$this->assertEquals( 3, $count );
		$this->assertStringStartsWith( "\xEF\xBB\xBF", $csv );
		$this->assertStringContainsString( 'Import entry', $csv );
		$this->assertStringNotContainsString( '<code>', $csv );
		$this->assertStringNotContainsString( 'Export entry', $csv );
		$this->assertStringContainsString( "'=HYPERLINK", $csv );

		// the column of the service contains only its name.
		$this->assertStringContainsString( ',DropBox,', $csv );
		$this->assertStringNotContainsString( 'Service:', $csv );
	}

	/**
	 * Test that the download of the log as CSV-file requires a valid nonce.
	 *
	 * @return void
	 */
	public function test_export_csv_requires_nonce(): void {
		// use an administrator with a wrong nonce.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_REQUEST['nonce'] = 'wrong';

		// the download must be stopped.
		$this->expectException( \WPDieException::class );
		\ExternalFilesInMediaLibrary\Plugin\Admin\Admin::get_instance()->export_log_csv();
	}

	/**
	 * Test that the download of the log as CSV-file requires the capability of the settings, also with a valid nonce.
	 *
	 * @return void
	 */
	public function test_export_csv_requires_capability(): void {
		// use an editor with an own valid nonce.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_REQUEST['nonce'] = wp_create_nonce( 'efml-log-export-csv' );
		$this->assertFalse( \ExternalFilesInMediaLibrary\Plugin\Admin\Admin::get_instance()->can_see_log() );

		// the download must be stopped.
		$this->expectException( \WPDieException::class );
		$this->expectExceptionMessage( 'not allowed' );
		\ExternalFilesInMediaLibrary\Plugin\Admin\Admin::get_instance()->export_log_csv();
	}

	/**
	 * Test if entries get the service of the processed external source, if no object of a service creates them
	 * (e.g. the results of a synchronization).
	 *
	 * @return void
	 */
	public function test_service_of_source(): void {
		$url = 'https://example.com/log-test-source.jpg';

		// create an external source of DropBox.
		$term_id = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->add( 'dropbox', '/', array() );
		$this->assertGreaterThan( 0, $term_id );

		// log an entry during the processing of this external source.
		$previous = \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->set_source( $term_id );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Entry of the source', $url, 'error' );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->set_source( $previous );

		// log an entry afterward.
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Entry without source', $url, 'error' );

		// only the first entry has the service.
		$entries = \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->get_entries(
			array(
				'url'   => $url,
				'order' => 'ASC',
			)
		);
		$this->assertCount( 2, $entries );
		$this->assertEquals( 'dropbox', $entries[0]['service'] );
		$this->assertEquals( '', $entries[1]['service'] );
	}

	/**
	 * Test if the debug mode is disabled automatically after its time.
	 *
	 * @return void
	 */
	public function test_auto_off(): void {
		// bail in development mode, which does not disable the debug mode.
		if ( \ExternalFilesInMediaLibrary\Plugin\Helper::is_development_mode() ) {
			$this->markTestSkipped( 'The development mode does not disable the debug mode.' );
		}

		// enable the debug mode for 1 hour, which has started 2 hours ago.
		update_option( 'efml_debug_auto_off', 1 );
		update_option( 'efml_debug', 0 );
		update_option( 'efml_debug', 1 );
		$this->assertGreaterThan( 0, absint( get_option( 'efml_debug_since' ) ) );
		update_option( 'efml_debug_since', time() - 2 * HOUR_IN_SECONDS );

		// the debug mode must be disabled now.
		$this->assertFalse( \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->is_debug() );
		$this->assertEquals( 0, absint( get_option( 'efml_debug' ) ) );

		// the disabling is logged.
		$entries = \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->get_entries( array( 'limit' => 1 ) );
		$this->assertStringContainsString( 'disabled automatically', (string) $entries[0]['log'] );
	}

	/**
	 * Test if the time of the debug mode starts, if it is enabled without a start (e.g. after leaving the
	 * development mode).
	 *
	 * @return void
	 */
	public function test_auto_off_starts_without_start(): void {
		// bail in development mode, which does not disable the debug mode.
		if ( \ExternalFilesInMediaLibrary\Plugin\Helper::is_development_mode() ) {
			$this->markTestSkipped( 'The development mode does not disable the debug mode.' );
		}

		// enable the debug mode without a start.
		update_option( 'efml_debug_auto_off', 24 );
		update_option( 'efml_debug', 1 );
		delete_option( 'efml_debug_since' );

		// the debug mode is active and its time has been started.
		$this->assertTrue( \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->is_debug() );
		$this->assertGreaterThan( time() - MINUTE_IN_SECONDS, absint( get_option( 'efml_debug_since' ) ) );
		$this->assertGreaterThan( time(), \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->get_auto_off_time() );
	}

	/**
	 * Test if the former log mode still changes the debug mode, if it is set by code.
	 *
	 * @return void
	 */
	public function test_legacy_log_mode(): void {
		update_option( 'eml_log_mode', 0 );
		$this->assertEquals( 0, absint( get_option( 'efml_debug' ) ) );
		update_option( 'eml_log_mode', 2 );
		$this->assertEquals( 1, absint( get_option( 'efml_debug' ) ) );
		delete_option( 'eml_log_mode' );
	}

	/**
	 * Test the migration of the former log mode.
	 *
	 * @return void
	 */
	public function test_migrate_log_mode(): void {
		// "log all" enables the debug mode.
		update_option( 'efml_debug', 0 );
		add_option( 'eml_log_mode', 2 );
		update_option( 'efml_debug', 0 );
		\ExternalFilesInMediaLibrary\Plugin\Update::get_instance()->migrate_log_mode();
		$this->assertEquals( 1, absint( get_option( 'efml_debug' ) ) );
		$this->assertFalse( get_option( 'eml_log_mode' ) );

		// "log warnings" disables it.
		add_option( 'eml_log_mode', 1 );
		\ExternalFilesInMediaLibrary\Plugin\Update::get_instance()->migrate_log_mode();
		$this->assertEquals( 0, absint( get_option( 'efml_debug' ) ) );
		$this->assertFalse( get_option( 'eml_log_mode' ) );
	}

	/**
	 * Test the counter of errors, which the user has not seen.
	 *
	 * @return void
	 */
	public function test_unseen_errors(): void {
		// use an administrator.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// the first check starts with the actual entries.
		$this->assertEquals( 0, \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->get_unseen_error_count() );

		// a new error is counted, an info not.
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Unseen error', 'https://example.com/log-test-unseen.jpg', 'error' );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Unseen info', 'https://example.com/log-test-unseen.jpg', 'info' );
		wp_cache_flush();
		$this->assertEquals( 1, \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->get_unseen_error_count() );

		// after viewing the log no error is new.
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->mark_errors_as_seen();
		wp_cache_flush();
		$this->assertEquals( 0, \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->get_unseen_error_count() );

		wp_set_current_user( 0 );
	}

	/**
	 * Test that the tabs "Status" and "Logs" of the settings are marked, if there are errors, which the user has not
	 * seen, so the way to the log could be found from the amount in the menu.
	 *
	 * @return void
	 */
	public function test_tabs_to_log_are_marked_for_unseen_errors(): void {
		// use an administrator, who has seen all errors.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->mark_errors_as_seen();

		// get the tabs.
		$settings   = \ExternalFilesInMediaLibrary\Plugin\Settings::get_instance();
		$status_tab = $settings->get_group_tab( 'eml_status' );
		$this->assertInstanceOf( \easySettingsForWordPress\Tab::class, $status_tab );
		$logs_tab = $status_tab->get_tab( 'eml_logs' );
		$this->assertInstanceOf( \easySettingsForWordPress\Tab::class, $logs_tab );
		$other_tab = $settings->get_group_tab( 'eml_advanced' );
		$this->assertInstanceOf( \easySettingsForWordPress\Tab::class, $other_tab );

		// no tab is marked without new errors.
		$this->assertStringNotContainsString( 'efml-new-errors', $status_tab->get_tab_class() );
		$this->assertStringNotContainsString( 'efml-new-errors', $logs_tab->get_tab_class() );

		// a new error marks the tabs to the log, not the other tabs.
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Unseen error for the tabs', 'https://example.com/log-test-tabs.jpg', 'error' );
		wp_cache_flush();
		$this->assertStringContainsString( 'efml-new-errors', $status_tab->get_tab_class() );
		$this->assertStringContainsString( 'efml-new-errors', $logs_tab->get_tab_class() );
		$this->assertStringNotContainsString( 'efml-new-errors', $other_tab->get_tab_class() );

		// the marker shows the amount on the settings page.
		set_current_screen( 'settings_page_eml_settings' );
		ob_start();
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->add_error_count_style();
		$style = (string) ob_get_clean();
		set_current_screen( 'front' );
		$this->assertStringContainsString( '.efml-new-errors-count', $style );
		$this->assertStringContainsString( 'const count = 1;', $style );

		// after viewing the log no tab is marked.
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->mark_errors_as_seen();
		wp_cache_flush();
		$this->assertStringNotContainsString( 'efml-new-errors', $status_tab->get_tab_class() );
		$this->assertStringNotContainsString( 'efml-new-errors', $logs_tab->get_tab_class() );

		wp_set_current_user( 0 );
	}

	/**
	 * Test if the search for a URL with special chars does find the entry, also if the
	 * requested value has been entity-encoded by the sanitizing of the request.
	 *
	 * @return void
	 */
	public function test_get_entries_for_url_with_special_chars(): void {
		$url = 'https://example.com/log-test-search.jpg?a=1&b=2';
		\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->create( 'Search entry', $url, 'info' );

		// search with the original URL.
		$entries = \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->get_entries(
			array(
				'url'      => $url,
				'url_like' => true,
			)
		);
		$this->assertCount( 1, $entries );

		// search with the URL as it is returned by filter_input() with FILTER_SANITIZE_FULL_SPECIAL_CHARS.
		$entries = \ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->get_entries(
			array(
				'url'      => 'https://example.com/log-test-search.jpg?a=1&amp;b=2',
				'url_like' => true,
			)
		);
		$this->assertCount( 1, $entries );
	}

	/**
	 * Test if the log URL contains the given URL in encoded form.
	 *
	 * @return void
	 */
	public function test_get_log_url_encodes_the_url(): void {
		$log_url = \ExternalFilesInMediaLibrary\Plugin\Helper::get_log_url( 'https://example.com/a"onmouseover="alert(1)".jpg?a=1&b=2' );
		$this->assertIsString( $log_url );
		$this->assertStringNotContainsString( '"', $log_url );
		$this->assertStringNotContainsString( '&b=2', $log_url );

		// the value must be readable again from the URL.
		parse_str( (string) wp_parse_url( $log_url, PHP_URL_QUERY ), $query );
		$this->assertEquals( 'https://example.com/a"onmouseover="alert(1)".jpg?a=1&b=2', $query['s'] );
	}
}
