<?php
/**
 * Tests for the commands of WP-CLI with a minimal version of WP-CLI.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Scan;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Urls;
use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Queue;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\Plugin\Cli;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Site_Copy;
use ExternalFilesInMediaLibrary\Tests\ContentFilesTrait;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\LocalExportTrait;
use ExternalFilesInMediaLibrary\ThirdParty\PageCaches;

/**
 * Object to test the commands of WP-CLI.
 *
 * WP-CLI is not loaded during the tests: its minimal version (tests/Fakes/WP_CLI.php) collects the messages, and its
 * WP_CLI::error() ends a command with an exception. Each test runs in its own process, as the minimal version defines
 * the classes of WP-CLI for the whole process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class CliCommands extends externalFilesTests {
	use ContentFilesTrait;
	use LocalExportTrait;

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		require_once trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Fakes/WP_CLI.php';
		require_once trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Fakes/WP_CLI_Utils.php';
		\WP_CLI::reset();
	}

	/**
	 * Run the given command and return whether it has ended with WP_CLI::error().
	 *
	 * @param string            $command   The name of the method.
	 * @param array<int,string> $args      The arguments.
	 * @param array<string,mixed> $assoc_args The parameters.
	 *
	 * @return bool
	 */
	private function run_command( string $command, array $args = array(), array $assoc_args = array() ): bool {
		try {
			( new Cli() )->$command( $args, $assoc_args );
		} catch ( \WP_CLI_Fake_Error $e ) {
			return true;
		}
		return false;
	}

	/**
	 * Return the ID of a new local external source with the given path.
	 *
	 * @param string $path The path.
	 *
	 * @return int
	 */
	private function add_source( string $path ): int {
		$term_id = Taxonomy::get_instance()->add( 'local', 'file://' . $path, array( 'path' => array( 'value' => $path ) ) );
		$this->assertGreaterThan( 0, $term_id );
		return $term_id;
	}

	/**
	 * Test the deletion of external sources: one with exported files is kept with a warning.
	 *
	 * @return void
	 */
	public function test_delete_external_source(): void {
		$free      = $this->add_source( '/tmp/efml-cli-free/' );
		$protected = $this->add_source( '/tmp/efml-cli-protected/' );
		$path_free = (string) get_term_meta( $free, 'path', true );
		$path_prot = (string) get_term_meta( $protected, 'path', true );

		// mark a file of the media library as exported to the second external source.
		$attachment_id = self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );
		update_post_meta( $attachment_id, EFML_POST_META_URL, 'https://example.com/efml-cli.pdf' );
		update_post_meta( $attachment_id, 'eml_exported_file', time() );
		update_post_meta( $attachment_id, 'efml_export_sources', array( $protected ) );

		$this->assertFalse( $this->run_command( 'delete_external_source', array( $path_free, $path_prot ) ) );

		$this->assertNull( get_term( $free ) );
		$this->assertInstanceOf( \WP_Term::class, get_term( $protected ) );
		$this->assertCount( 1, \WP_CLI::get_messages( 'warning' ) );
		$this->assertStringContainsString( $path_prot, \WP_CLI::get_messages( 'warning' )[0] );
		$this->assertCount( 1, \WP_CLI::get_messages( 'success' ) );
	}

	/**
	 * Test the synchronization via WP-CLI: it needs the setting and names, and a running synchronization is not
	 * started again.
	 *
	 * @return void
	 */
	public function test_sync(): void {
		$term_id = $this->add_source( '/tmp/efml-cli-sync/' );
		$path    = (string) get_term_meta( $term_id, 'path', true );

		// without the enabled synchronization nothing happens.
		update_option( 'eml_sync', 0 );
		$this->assertFalse( $this->run_command( 'sync', array( $path ) ) );
		$this->assertStringContainsString( 'not enabled', \WP_CLI::get_messages( 'success' )[0] );

		// without names it ends with an error.
		update_option( 'eml_sync', 1 );
		Synchronization::get_instance()->init();
		\WP_CLI::reset();
		$this->assertTrue( $this->run_command( 'sync' ) );

		// a running synchronization is skipped with a warning.
		\WP_CLI::reset();
		add_option( Synchronization::LOCK_OPTION . $term_id, (string) time(), '', false );
		$this->assertFalse( $this->run_command( 'sync', array( $path ) ) );
		$this->assertCount( 1, \WP_CLI::get_messages( 'warning' ) );
		$this->assertStringContainsString( $path, \WP_CLI::get_messages( 'warning' )[0] );
		$this->assertEmpty( get_term_meta( $term_id, Synchronization::STARTED_META, true ) );
	}

	/**
	 * Test the change of the export state of external sources via WP-CLI.
	 *
	 * @return void
	 */
	public function test_change_export_state(): void {
		$term_id = $this->add_source( '/tmp/efml-cli-export/' );
		$path    = (string) get_term_meta( $term_id, 'path', true );

		// without the enabled export nothing happens.
		update_option( 'eml_export', 0 );
		$this->assertFalse( $this->run_command( 'change_export_state', array( $path ), array( 'enable' => true ) ) );
		$this->assertEmpty( get_term_meta( $term_id, 'efml_export', true ) );

		// without the setting it ends with an error.
		update_option( 'eml_export', 1 );
		$this->assertTrue( $this->run_command( 'change_export_state', array( $path ) ) );

		// enable and disable it.
		$this->assertFalse( $this->run_command( 'change_export_state', array( $path ), array( 'enable' => true ) ) );
		$this->assertNotEmpty( get_term_meta( $term_id, 'efml_export', true ) );
		$this->assertFalse( $this->run_command( 'change_export_state', array( $path ), array( 'disable' => true ) ) );
		$this->assertEmpty( get_term_meta( $term_id, 'efml_export', true ) );
	}

	/**
	 * Test the switch of an external file to local hosting and back via WP-CLI.
	 *
	 * @return void
	 */
	public function test_switch_hosting(): void {
		$url           = self::get_test_file( 'pdf', 'http' );
		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => 'example.pdf',
				'post_mime_type' => 'application/pdf',
				'guid'           => $url,
			)
		);
		update_post_meta( $attachment_id, EFML_POST_META_URL, $url );
		update_post_meta( $attachment_id, EFML_POST_META_AVAILABILITY, 1 );
		update_post_meta( $attachment_id, '_wp_attached_file', $url );

		$this->assertFalse( $this->run_command( 'switch_to_local', array( $url ) ) );
		$this->assertTrue( Files::get_instance()->get_file( $attachment_id )->is_locally_saved() );
		$this->assertFileExists( (string) get_attached_file( $attachment_id, true ) );

		$this->assertFalse( $this->run_command( 'switch_to_external', array( $url ) ) );
		$this->assertFalse( Files::get_instance()->get_file( $attachment_id )->is_locally_saved() );
		$this->assertCount( 2, \WP_CLI::get_messages( 'success' ) );
	}

	/**
	 * Test the deletion of external files via WP-CLI.
	 *
	 * @return void
	 */
	public function test_delete(): void {
		$url           = self::get_test_file( 'pdf', 'http' );
		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => 'example.pdf',
				'post_mime_type' => 'application/pdf',
				'guid'           => $url,
			)
		);
		update_post_meta( $attachment_id, EFML_POST_META_URL, $url );
		update_post_meta( $attachment_id, '_wp_attached_file', $url );

		// an unknown URL ends with an error.
		$this->assertTrue( $this->run_command( 'delete', array( 'https://example.com/efml-unknown.pdf' ) ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $attachment_id ) );

		// the file is deleted.
		$this->assertFalse( $this->run_command( 'delete', array( $url ) ) );
		$this->assertNull( get_post( $attachment_id ) );
	}

	/**
	 * Test the check of the availability via WP-CLI.
	 *
	 * @return void
	 */
	public function test_check(): void {
		$url           = 'https://example.com/efml-cli-missing.pdf';
		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => 'example.pdf',
				'post_mime_type' => 'application/pdf',
				'guid'           => $url,
			)
		);
		update_post_meta( $attachment_id, EFML_POST_META_URL, $url );
		update_post_meta( $attachment_id, EFML_POST_META_AVAILABILITY, 1 );

		// the file does not exist anymore on its server.
		add_filter(
			'pre_http_request',
			static function ( $response, array $parsed_args, string $requested_url ) use ( $url ) {
				return $url === $requested_url ? self::get_http_response( $url, 404 ) : $response;
			},
			1,
			3
		);

		$this->assertFalse( $this->run_command( 'check', array( $url ) ) );
		$this->assertFalse( Files::get_instance()->get_file( $attachment_id )->is_available() );
		$this->assertCount( 1, \WP_CLI::get_messages( 'success' ) );
	}

	/**
	 * Test the commands for the log and the queue.
	 *
	 * @return void
	 */
	public function test_log_and_queue(): void {
		// clear the log: only the entry about it is kept.
		Log::get_instance()->create( 'Entry before clearing', 'https://example.com/efml-log.pdf', 'error' );
		$this->assertFalse( $this->run_command( 'clear_log' ) );
		$this->assertEmpty( Log::get_instance()->get_logs( 'https://example.com/efml-log.pdf' ) );
		$this->assertCount( 1, \WP_CLI::get_messages( 'success' ) );

		// clear the queue.
		update_option( 'eml_queue', 1 );
		$this->assertTrue( Queue::get_instance()->add( self::get_test_file( 'pdf', 'http' ), array() ) );
		$this->assertGreaterThan( 0, Queue::get_instance()->count_urls() );
		$this->assertFalse( $this->run_command( 'clear_queue' ) );
		$this->assertSame( 0, Queue::get_instance()->count_urls() );

		// cleanup and process the empty queue.
		$this->assertFalse( $this->run_command( 'cleanup_queue' ) );
		$this->assertFalse( $this->run_command( 'process_queue' ) );
		$this->assertCount( 4, \WP_CLI::get_messages( 'success' ) );
	}

	/**
	 * Test the addition of an external source.
	 *
	 * @return void
	 */
	public function test_add_external_source(): void {
		$path = trailingslashit( get_temp_dir() ) . 'efml-cli-add-' . uniqid() . '/';

		// fields, which are not JSON.
		$this->assertTrue( $this->run_command( 'add_external_source', array( 'file://' . $path ), array( 'type' => 'local', 'fields' => 'no json' ) ) );

		// valid fields.
		$this->assertFalse( $this->run_command( 'add_external_source', array( 'file://' . $path ), array( 'type' => 'local', 'fields' => (string) wp_json_encode( array( 'path' => array( 'value' => $path ) ) ) ) ) );
		$this->assertCount( 1, \WP_CLI::get_messages( 'success' ) );
		$terms = get_terms(
			array(
				'taxonomy'   => Taxonomy::get_instance()->get_name(),
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		$this->assertIsArray( $terms );
		$this->assertCount( 1, $terms );
	}

	/**
	 * Test the deletion of synchronized files.
	 *
	 * @return void
	 */
	public function test_delete_synced_files(): void {
		// without enabled synchronization.
		update_option( 'eml_sync', 0 );
		$this->assertFalse( $this->run_command( 'delete_synced_files', array( '/tmp/' ) ) );
		$this->assertStringContainsString( 'not enabled', \WP_CLI::get_messages( 'success' )[0] );

		// without names.
		update_option( 'eml_sync', 1 );
		$this->assertTrue( $this->run_command( 'delete_synced_files' ) );

		// the synchronized files of an external source are deleted, the other files are kept.
		$path    = trailingslashit( get_temp_dir() ) . 'efml-cli-synced-' . uniqid() . '/';
		$term_id = $this->add_source( $path );
		$synced  = self::factory()->attachment->create_upload_object( TESTS_PLUGIN_DIR . '/tests/Data/example.pdf' );
		$other   = self::factory()->attachment->create_upload_object( TESTS_PLUGIN_DIR . '/tests/Data/example.pdf' );
		update_post_meta( $synced, EFML_POST_META_URL, 'file://' . $path . 'example.pdf' );
		update_post_meta( $synced, 'eml_synced_time', time() );
		wp_set_object_terms( $synced, array( $term_id ), Taxonomy::get_instance()->get_name() );
		$this->assertFalse( $this->run_command( 'delete_synced_files', array( 'file://' . $path, 'file:///efml-unknown/' ) ) );
		$this->assertNull( get_post( $synced ) );
		$this->assertNotNull( get_post( $other ) );
	}

	/**
	 * Test the cleanup of the files of lists.
	 *
	 * @return void
	 */
	public function test_cleanup_lists(): void {
		// unknown service.
		$this->assertTrue( $this->run_command( 'cleanup_lists', array(), array( 'service' => 'unknown' ) ) );

		// a disabled cleanup is skipped without --force.
		update_option( 'eml_csv_cleanup', 0 );
		update_option( 'eml_xml_cleanup', 0 );
		$this->assertFalse( $this->run_command( 'cleanup_lists', array(), array( 'service' => 'csv' ) ) );
		$this->assertCount( 1, \WP_CLI::get_messages( 'log' ) );

		// a test run.
		\WP_CLI::reset();
		$this->assertFalse( $this->run_command( 'cleanup_lists', array(), array( 'force' => true, 'dry-run' => true ) ) );
		$this->assertStringContainsString( 'would be deleted', \WP_CLI::get_messages( 'success' )[0] );
	}

	/**
	 * Test the commands, which start a run, without files for them.
	 *
	 * @return void
	 */
	public function test_runs_without_files(): void {
		foreach ( array( 'export', 'export_sizes', 'localize', 'delete_local_copies' ) as $command ) {
			$this->assertTrue( $this->run_command( $command ), $command );
		}
		$this->assertTrue( $this->run_command( 'working_copies', array( 'create' ) ) );
		$this->assertTrue( $this->run_command( 'working_copies', array( 'finish' ) ) );
		$this->assertTrue( $this->run_command( 'working_copies', array( 'unknown' ) ) );
		$this->assertCount( 7, \WP_CLI::get_messages( 'error' ) );

		// the status of the working copies.
		$this->assertFalse( $this->run_command( 'working_copies' ) );
		$this->assertStringContainsString( 'Images with working copy: 0', \WP_CLI::get_messages( 'line' )[0] );
	}

	/**
	 * Test the export of the local files via WP-CLI.
	 *
	 * @return void
	 */
	public function test_export(): void {
		$this->enable_local_export( array( 'eml_export_do_not_delete_local_files' => 1 ), 'efml-cli-export-' );
		self::factory()->attachment->create_upload_object( TESTS_PLUGIN_DIR . '/tests/Data/example.pdf' );
		$this->assertGreaterThan( 0, Export::get_instance()->count_local_files_for_export() );

		$this->assertFalse( $this->run_command( 'export' ) );
		$this->assertCount( 1, \WP_CLI::get_messages( 'success' ) );
		$this->assertSame( 0, Export::get_instance()->count_local_files_for_export() );

		$this->disable_local_export();
	}

	/**
	 * Test the commands for the state of the website as copy.
	 *
	 * @return void
	 */
	public function test_site(): void {
		// the status of the main website.
		$this->assertFalse( $this->run_command( 'site' ) );
		$this->assertStringContainsString( 'main website', \WP_CLI::get_messages( 'success' )[0] );

		// the main website could not be confirmed as copy.
		$this->assertTrue( $this->run_command( 'site', array( 'copy' ) ) );

		// unknown state.
		$this->assertTrue( $this->run_command( 'site', array( 'unknown' ) ) );

		// set as main website.
		$this->assertFalse( $this->run_command( 'site', array( 'main' ) ) );
		$this->assertFalse( Site_Copy::get_instance()->is_copy() );
		$this->assertCount( 2, \WP_CLI::get_messages( 'success' ) );
	}

	/**
	 * Test the commands for migrations from other offload plugins.
	 *
	 * @return void
	 */
	public function test_migration(): void {
		$this->assertFalse( $this->run_command( 'migration' ) );
		$this->assertStringContainsString( '0 files', \WP_CLI::get_messages( 'success' )[0] );

		$this->assertFalse( $this->run_command( 'migration', array( 'run' ) ) );
		$this->assertStringContainsString( 'No migration is running', \WP_CLI::get_messages( 'success' )[1] );

		$this->assertFalse( $this->run_command( 'migration', array( 'revert' ) ) );
		$this->assertStringContainsString( '0 files', \WP_CLI::get_messages( 'success' )[2] );

		$this->assertTrue( $this->run_command( 'migration', array( 'unknown' ) ) );
	}

	/**
	 * Test the search for files in contents.
	 *
	 * @return void
	 */
	public function test_content_scan(): void {
		$this->assertTrue( $this->run_command( 'content_scan', array( 'unknown' ) ) );
		\WP_CLI::reset();

		// nothing has been searched.
		$this->assertFalse( $this->run_command( 'content_scan', array( 'status' ) ) );
		$this->assertCount( 1, \WP_CLI::get_messages( 'line' ) );
		$this->assertFalse( Content_Scan::get_instance()->has_result() );

		// search.
		self::factory()->post->create( array( 'post_content' => '<img src="https://a.example/1.jpg">' ) );
		$this->assertFalse( $this->run_command( 'content_scan', array( 'start' ) ) );
		$this->assertStringContainsString( ': 1', \WP_CLI::get_messages( 'success' )[0] );
		$this->assertTrue( Content_Scan::get_instance()->has_result() );
	}

	/**
	 * Test the actions for files in contents, which are usable without a user.
	 *
	 * @return void
	 */
	public function test_content_files(): void {
		$url = 'https://cdn.example.net/cli.jpg';
		$this->create_external_image( $url );
		self::factory()->post->create( array( 'post_content' => '<img src="' . $url . '"><img src="https://a.example/1.jpg">' ) );
		$this->scan_contents();
		$id = (string) $this->get_entry( $url )['id'];

		// WP-CLI needs no user (this constant exists only in the process of this test).
		define( 'WP_CLI', true );
		wp_set_current_user( 0 );

		// wrong usage.
		$this->assertTrue( $this->run_command( 'content_files' ) );
		$this->assertTrue( $this->run_command( 'content_files', array( 'unknown', $id ) ) );
		$this->assertTrue( $this->run_command( 'content_files', array( 'deliver', '99999' ) ) );
		$this->assertFalse( $this->run_command( 'content_files', array( 'deliver' ) ) );
		$this->assertFalse( Content_Urls::get_instance()->is_used() );
		\WP_CLI::reset();

		// the list.
		$this->assertFalse( $this->run_command( 'content_files', array( 'list' ) ) );

		// deliver all, for which it is possible.
		$this->assertFalse( $this->run_command( 'content_files', array( 'deliver' ), array( 'all' => true ) ) );
		$this->assertCount( 1, \WP_CLI::get_messages( 'success' ) );
		$this->assertSame( 'active', $this->get_entry( $url )['status'] );
		$this->assertSame( 'open', $this->get_entry( 'https://a.example/1.jpg' )['status'] );

		// one of two files fails: the other one is changed anyway.
		$other = (string) $this->get_entry( 'https://a.example/1.jpg' )['id'];
		$this->assertTrue( $this->run_command( 'content_files', array( 'ignore', $id, $other ) ) );
		$this->assertCount( 1, \WP_CLI::get_messages( 'warning' ) );
		$this->assertSame( 'active', $this->get_entry( $url )['status'] );
		$this->assertSame( 'ignored', $this->get_entry( 'https://a.example/1.jpg' )['status'] );
		$this->assertFalse( $this->run_command( 'content_files', array( 'stop', $id ) ) );
		$this->assertFalse( Content_Urls::get_instance()->is_used() );
	}

	/**
	 * Test that all pages in a cache are cleared once at the end, if many files are changed.
	 *
	 * The functions of the page caches are defined here, as this class runs its tests in separate processes.
	 *
	 * @return void
	 */
	public function test_page_caches(): void {
		$GLOBALS['efml_test_calls'] = array();
		foreach ( array( 'w3tc_flush_post', 'wpfc_clear_post_cache_by_id', 'rocket_clean_post', 'wpsc_delete_post_cache', 'sg_cachepress_purge_cache', 'w3tc_flush_posts', 'wpfc_clear_all_cache', 'rocket_clean_domain', 'wp_cache_clear_cache', 'wpo_cache_flush', 'sg_cachepress_purge_everything' ) as $function ) {
			eval( 'function ' . $function . '( ...$args ) { $GLOBALS["efml_test_calls"][] = array( "' . $function . '", $args ); }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
		}
		eval( 'class WPO_Page_Cache { public static function delete_single_post_cache( ...$args ) { $GLOBALS["efml_test_calls"][] = array( "wpo", $args ); } }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
		eval( 'class comet_cache { public static function clear( ...$args ) { $GLOBALS["efml_test_calls"][] = array( "comet", $args ); } }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged

		$post_id = self::factory()->post->create();
		$caches  = PageCaches::get_instance();

		// a single page.
		$caches->clear( array( $post_id ), false );
		$calls = array_column( $GLOBALS['efml_test_calls'], 1, 0 );
		$this->assertCount( 6, $calls );
		foreach ( array( 'w3tc_flush_post', 'wpfc_clear_post_cache_by_id', 'rocket_clean_post', 'wpsc_delete_post_cache', 'wpo' ) as $name ) {
			$this->assertSame( array( $post_id ), $calls[ $name ], $name );
		}
		$this->assertSame( array( get_permalink( $post_id ) ), $calls['sg_cachepress_purge_cache'] );

		// many files, which could be used in each page.
		$GLOBALS['efml_test_calls'] = array();
		$caches->clear( array(), true );
		$caches->clear( array( $post_id ), true );
		$this->assertSame( array(), $GLOBALS['efml_test_calls'] );
		$this->assertSame( 2, did_action( 'litespeed_purge_all' ) );
		$this->assertSame( 10, has_action( 'shutdown', array( $caches, 'clear_all' ) ) );
		$caches->clear_all();
		$this->assertSame( array( 'w3tc_flush_posts', 'wpfc_clear_all_cache', 'rocket_clean_domain', 'wp_cache_clear_cache', 'wpo_cache_flush', 'sg_cachepress_purge_everything', 'comet' ), array_column( $GLOBALS['efml_test_calls'], 0 ) );
	}

	/**
	 * Test the command to ask the help.
	 *
	 * @return void
	 */
	public function test_ask(): void {
		$this->assertFalse( $this->run_command( 'ask', array( 'timeout' ) ) );
		$this->assertStringContainsString( 'The server does not answer in time', (string) wp_json_encode( \WP_CLI::$messages ) );
	}
}
