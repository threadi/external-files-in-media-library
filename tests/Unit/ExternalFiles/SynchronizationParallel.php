<?php
/**
 * Tests for synchronizations of the same external source, which overlap.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Abilities;
use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\SynchronizationTrait;
use WP_Error;

/**
 * Object to test synchronizations, which run at the same time.
 */
class SynchronizationParallel extends externalFilesTests {
	use SynchronizationTrait;

	/**
	 * The local directory with the files.
	 *
	 * @var string
	 */
	private string $directory = '';

	/**
	 * The URL of the directory.
	 *
	 * @var string
	 */
	private string $url = '';

	/**
	 * The ID of the external source.
	 *
	 * @var int
	 */
	private int $term_id = 0;

	/**
	 * Prepare each test: a local external source with files.
	 *
	 * @return void
	 */
	public function set_up(): void {
		global $wpdb;

		parent::set_up();

		// start without runs and entries in the queue.
		$wpdb->query( 'DELETE FROM ' . $wpdb->prefix . 'efml_import_runs' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'DELETE FROM ' . $wpdb->prefix . 'eml_queue' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// create the directory in the uploads, which are allowed for local files.
		$upload_dir      = wp_upload_dir();
		$this->directory = trailingslashit( $upload_dir['basedir'] ) . 'efml-parallel-' . strtolower( wp_generate_password( 8, false, false ) ) . '/';
		wp_mkdir_p( $this->directory );

		// create the external source.
		$this->enable_synchronization();
		$this->url     = 'file://' . $this->directory;
		$this->term_id = Taxonomy::get_instance()->add( 'local', $this->url, array() );

		// use an administrator, who could synchronize.
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user    = get_user_by( 'id', $user_id );
		$user->add_cap( EFML_CAP_NAME );
		$user->add_cap( 'efml_cap_tools_sync' );
		wp_set_current_user( $user_id );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		global $wpdb;
		remove_all_filters( 'efml_import_run_time_limit' );
		remove_all_filters( 'efml_sync_run_timeout' );
		remove_all_filters( 'efml_sync_lock_timeout' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE `option_name` LIKE %s', $wpdb->options, $wpdb->esc_like( Synchronization::LOCK_OPTION ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		Helper::delete_directory_recursively( $this->directory );
		parent::tear_down();
	}

	/**
	 * Add the given number of files to the directory and return their URLs.
	 *
	 * @param int $count The number of files.
	 *
	 * @return array<int,string>
	 */
	private function add_files( int $count ): array {
		$urls = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$file = $this->directory . 'file-' . $i . '.jpg';
			copy( trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Data/ftp/example-red.jpg', $file );
			$urls[] = Helper::get_file_url_from_path( $file );
		}
		return $urls;
	}

	/**
	 * Return the IDs of the files of the external source.
	 *
	 * @return array<int,int>
	 */
	private function get_file_ids(): array {
		$ids = get_objects_in_term( $this->term_id, Taxonomy::get_instance()->get_name() );
		$ids = is_array( $ids ) ? array_map( 'absint', $ids ) : array();
		sort( $ids );
		return $ids;
	}

	/**
	 * Return the runs of synchronizations.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function get_sync_runs(): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE `type` = %s ORDER BY `id`', array( $wpdb->prefix . 'efml_import_runs', 'sync' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Save the marker of a synchronized file as versions before 6.2.0 did it (directly in the database, as the
	 * plugin saves "1" with the time now).
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return void
	 */
	private function set_legacy_marker( int $attachment_id ): void {
		global $wpdb;
		delete_post_meta( $attachment_id, 'eml_synced' );
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $attachment_id, 'meta_key' => 'eml_synced', 'meta_value' => '1' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		wp_cache_delete( $attachment_id, 'post_meta' );
	}

	/**
	 * Synchronize the external source.
	 *
	 * @return void
	 */
	private function sync(): void {
		Synchronization::get_instance()->sync( $this->url, Taxonomy::get_instance()->get_entry( $this->term_id ), $this->term_id );
	}

	/**
	 * Lock the start of the synchronization as another request would do it.
	 *
	 * @param int $time The time of the lock.
	 *
	 * @return void
	 */
	private function lock( int $time ): void {
		global $wpdb;
		$wpdb->insert( $wpdb->options, array( 'option_name' => Synchronization::LOCK_OPTION . $this->term_id, 'option_value' => (string) $time, 'autoload' => 'off' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Test the start of a synchronization during the end of another one of the same external source (finding 1):
	 * no file is deleted, which still exists on the external source.
	 *
	 * The second synchronization is started, when the first one has saved its last file, i.e. directly before it
	 * deletes the files, which have not been synchronized.
	 *
	 * @return void
	 */
	public function test_parallel_start_deletes_no_files(): void {
		$this->add_files( 6 );
		$this->sync();
		$before = $this->get_file_ids();
		$this->assertCount( 6, $before );

		// synchronize again: after the last file, the same external source is synchronized again.
		$saved = 0;
		$self  = $this;
		$start = static function () use ( &$saved, $self ): void {
			++$saved;
			if ( 6 === $saved ) {
				$self->sync_public();
			}
		};
		add_action( 'efml_after_file_save', $start, 20 );
		$this->sync();
		remove_action( 'efml_after_file_save', $start, 20 );

		// all files still exist with their IDs.
		$this->assertSame( 6, $saved );
		$this->assertSame( $before, $this->get_file_ids() );
	}

	/**
	 * Synchronize the external source (for callbacks).
	 *
	 * @return void
	 */
	public function sync_public(): void {
		$this->sync();
	}

	/**
	 * Test the files deleted at the end of a synchronization: only files without marker, with a marker older than its
	 * start or with the marker of version before 6.2.0, not those marked by a later synchronization.
	 *
	 * @return void
	 */
	public function test_cleanup_by_time_of_marker(): void {
		$started = microtime( true );
		$ids     = array();
		foreach ( array( 'seen', 'later', 'legacy', 'old', 'none' ) as $name ) {
			$ids[ $name ] = self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) );
			update_post_meta( $ids[ $name ], EFML_POST_META_URL, $this->url . $name . '.jpg' );
			update_post_meta( $ids[ $name ], 'eml_synced_time', time() );
			wp_set_object_terms( $ids[ $name ], $this->term_id, Taxonomy::get_instance()->get_name() );
		}
		update_post_meta( $ids['seen'], 'eml_synced', sprintf( '%.6F', $started + 0.5 ) );
		update_post_meta( $ids['later'], 'eml_synced', sprintf( '%.6F', $started + 300 ) );
		$this->set_legacy_marker( $ids['legacy'] );
		update_post_meta( $ids['old'], 'eml_synced', sprintf( '%.6F', $started - 0.5 ) );

		Synchronization::get_instance()->complete( $this->url, $this->term_id, true, false, $started );

		$this->assertNotNull( get_post( $ids['seen'] ) );
		$this->assertNotNull( get_post( $ids['later'] ) );
		$this->assertNull( get_post( $ids['legacy'] ) );
		$this->assertNull( get_post( $ids['old'] ) );
		$this->assertNull( get_post( $ids['none'] ) );
	}

	/**
	 * Test a marker saved as "1" during a synchronization (e.g. by an extension like versions before 6.2.0 did it for
	 * unchanged files, which it skips): it is saved with the time, so the file is not deleted.
	 *
	 * @return void
	 */
	public function test_marker_one_is_saved_with_time(): void {
		$attachment_id = self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) );
		update_post_meta( $attachment_id, EFML_POST_META_URL, $this->url . 'unchanged.jpg' );
		wp_set_object_terms( $attachment_id, $this->term_id, Taxonomy::get_instance()->get_name() );

		$started = microtime( true );
		update_post_meta( $attachment_id, 'eml_synced', 1 );
		$this->assertGreaterThanOrEqual( $started, (float) get_post_meta( $attachment_id, 'eml_synced', true ) );

		Synchronization::get_instance()->complete( $this->url, $this->term_id, true, false, $started );
		$this->assertNotNull( get_post( $attachment_id ) );
	}

	/**
	 * Test the end of a synchronization, which has been started by a version before 6.2.0 (without saved start): only
	 * files without marker are deleted, as that version reset the markers at its start.
	 *
	 * @return void
	 */
	public function test_cleanup_without_start(): void {
		delete_term_meta( $this->term_id, Synchronization::STARTED_META );
		$ids = array();
		foreach ( array( 'legacy', 'none' ) as $name ) {
			$ids[ $name ] = self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) );
			update_post_meta( $ids[ $name ], EFML_POST_META_URL, $this->url . $name . '.jpg' );
			wp_set_object_terms( $ids[ $name ], $this->term_id, Taxonomy::get_instance()->get_name() );
		}
		$this->set_legacy_marker( $ids['legacy'] );

		Synchronization::get_instance()->complete( $this->url, $this->term_id, true );

		$this->assertNotNull( get_post( $ids['legacy'] ) );
		$this->assertNull( get_post( $ids['none'] ) );
	}

	/**
	 * Test two synchronizations in the same second: the file deleted on the external source in between is deleted.
	 *
	 * @return void
	 */
	public function test_cleanup_in_the_same_second(): void {
		$urls = $this->add_files( 3 );
		$this->sync();
		wp_delete_file( Helper::get_local_path_from_url( $urls[0] ) );
		$this->sync();

		$this->assertFalse( Files::get_instance()->get_file_by_url( $urls[0] ) );
		$this->assertInstanceOf( File::class, Files::get_instance()->get_file_by_url( $urls[1] ) );
	}

	/**
	 * Test a synchronization, which is started while another request starts it (locked): it is skipped.
	 *
	 * @return void
	 */
	public function test_sync_is_skipped_while_locked(): void {
		$this->add_files( 2 );
		$this->lock( time() );

		$this->assertNotEmpty( Synchronization::get_instance()->get_running_problem( $this->term_id ) );
		$this->sync();
		$this->assertEmpty( $this->get_file_ids() );
	}

	/**
	 * Test a synchronization with an expired lock (e.g. after a timeout of its request): it is synchronized.
	 *
	 * @return void
	 */
	public function test_expired_lock_is_taken_over(): void {
		$this->add_files( 2 );
		$this->lock( time() - 2 * HOUR_IN_SECONDS );

		$this->assertEmpty( Synchronization::get_instance()->get_running_problem( $this->term_id ) );
		$this->sync();
		$this->assertCount( 2, $this->get_file_ids() );

		// the lock is removed after the synchronization.
		global $wpdb;
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SELECT `option_value` FROM %i WHERE `option_name` = %s', array( $wpdb->options, Synchronization::LOCK_OPTION . $this->term_id ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Test synchronizations of a large external source, which take longer than the time of a request (finding 5):
	 * further starts do not cancel the running synchronization, which is completed in the background.
	 *
	 * @return void
	 */
	public function test_running_sync_is_not_cancelled(): void {
		$urls = $this->add_files( 6 );

		// each request processes only some files.
		add_filter( 'efml_import_run_time_limit', '__return_zero' );
		$this->sync();
		$this->sync();
		$this->sync();
		remove_filter( 'efml_import_run_time_limit', '__return_zero' );

		// one run, which is not cancelled.
		$runs = $this->get_sync_runs();
		$this->assertCount( 1, $runs );
		$this->assertContains( $runs[0]['state'], array( 'listing', 'processing' ) );
		$this->assertNotEmpty( Synchronization::get_instance()->get_running_problem( $this->term_id ) );

		// it is completed in the background.
		$completed                     = did_action( 'efml_sync_completed' );
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
		Import_Runs::get_instance()->process();
		$this->assertSame( $completed + 1, did_action( 'efml_sync_completed' ) );
		foreach ( $urls as $url ) {
			$this->assertInstanceOf( File::class, Files::get_instance()->get_file_by_url( $url ) );
		}
		$this->assertEmpty( Synchronization::get_instance()->get_running_problem( $this->term_id ) );
	}

	/**
	 * Test the synchronization without background processing: all files are imported in one request without run,
	 * also if the time of the request would only be enough for some of them.
	 *
	 * @return void
	 */
	public function test_sync_without_background(): void {
		$urls = $this->add_files( 6 );
		update_option( 'eml_sync_without_background', 1 );

		$completed = did_action( 'efml_sync_completed' );
		add_filter( 'efml_import_run_time_limit', '__return_zero' );
		$this->sync();
		remove_filter( 'efml_import_run_time_limit', '__return_zero' );
		update_option( 'eml_sync_without_background', 0 );

		// no run, all files imported and the synchronization completed.
		$this->assertEmpty( $this->get_sync_runs() );
		$this->assertSame( $completed + 1, did_action( 'efml_sync_completed' ) );
		foreach ( $urls as $url ) {
			$this->assertInstanceOf( File::class, Files::get_instance()->get_file_by_url( $url ) );
		}

		// files deleted on the external source are deleted with the next synchronization.
		wp_delete_file( Helper::get_local_path_from_url( $urls[0] ) );
		update_option( 'eml_sync_without_background', 1 );
		$this->sync();
		update_option( 'eml_sync_without_background', 0 );
		$this->assertFalse( Files::get_instance()->get_file_by_url( $urls[0] ) );
		$this->assertCount( 5, $this->get_file_ids() );
	}

	/**
	 * Test a synchronization, whose run has not been processed for a long time: a new synchronization cancels it and
	 * starts again.
	 *
	 * @return void
	 */
	public function test_stale_run_is_cancelled(): void {
		global $wpdb;
		$this->add_files( 3 );

		// start a synchronization, which is not processed further.
		add_filter( 'efml_import_run_time_limit', '__return_zero' );
		$this->sync();
		remove_filter( 'efml_import_run_time_limit', '__return_zero' );
		$runs = $this->get_sync_runs();
		$this->assertCount( 1, $runs );

		// it has not been processed for two days.
		$old = gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS );
		$wpdb->update( $wpdb->prefix . 'efml_import_runs', array( 'time' => $old, 'updated' => $old ), array( 'id' => $runs[0]['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertEmpty( Synchronization::get_instance()->get_running_problem( $this->term_id ) );

		// a new synchronization cancels it and runs.
		$this->sync();
		$runs = $this->get_sync_runs();
		$this->assertCount( 2, $runs );
		$this->assertSame( 'cancelled', $runs[0]['state'] );
		$this->assertCount( 3, $this->get_file_ids() );
	}

	/**
	 * Test the synchronization via the ability, while the synchronization of the external source is running.
	 *
	 * @return void
	 */
	public function test_ability_reports_running_sync(): void {
		// use an external source of a service with synchronization.
		$this->term_id = Taxonomy::get_instance()->add( 'ftp', 'ftp://example.com/directory/', array() );
		$this->lock( time() );

		$result = Abilities::get_instance()->sync_source( array( 'source_id' => $this->term_id ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'efml_sync_running', $result->get_error_code() );
	}

	/**
	 * Test an entry of a run, whose processing has been aborted again and again (finding 12): after the maximum
	 * number of attempts it is marked as error and the run is finished.
	 *
	 * @return void
	 */
	public function test_aborted_entry_is_marked_as_error(): void {
		global $wpdb;
		$queue = $wpdb->prefix . 'eml_queue';
		$runs  = $wpdb->prefix . 'efml_import_runs';

		// a run of an import with one entry, whose processing has been aborted.
		$now = gmdate( 'Y-m-d H:i:s' );
		$wpdb->insert( $runs, array( 'time' => $now, 'updated' => $now, 'type' => 'import', 'url' => $this->url, 'url_hash' => md5( $this->url ), 'fields' => '', 'options' => '', 'cursor' => '', 'state' => 'processing', 'background' => 1, 'total' => 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$run_id = absint( $wpdb->insert_id );
		$wpdb->insert( $queue, array( 'time' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ), 'url' => $this->url . 'crash.jpg', 'url_hash' => md5( $this->url . 'crash.jpg' ), 'fields' => '', 'state' => 'processing', 'options' => '', 'run_id' => $run_id, 'attempts' => 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$entry_id = absint( $wpdb->insert_id );

		// reset it like the processing in the background does it: after each reset, the processing is aborted again.
		$method = new \ReflectionMethod( Import_Runs::class, 'reset_aborted_entries' );
		$states = array();
		for ( $i = 1; $i <= 3; $i++ ) {
			$method->invoke( Import_Runs::get_instance() );
			$entry    = $wpdb->get_row( $wpdb->prepare( 'SELECT `state`, `attempts` FROM %i WHERE `id` = %d', array( $queue, $entry_id ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$states[] = $entry['state'] . ':' . $entry['attempts'];
			if ( 'new' === $entry['state'] ) {
				$wpdb->update( $queue, array( 'state' => 'processing', 'time' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ), array( 'id' => $entry_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}

		// it has been tried three times and is marked as error, which counts for the run.
		$this->assertSame( array( 'new:1', 'new:2', 'error:3' ), $states );
		$this->assertSame( '1', (string) $wpdb->get_var( $wpdb->prepare( 'SELECT `errors` FROM %i WHERE `id` = %d', array( $runs, $run_id ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// the run is finished.
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
		Import_Runs::get_instance()->process();
		$this->assertSame( 'done', (string) $wpdb->get_var( $wpdb->prepare( 'SELECT `state` FROM %i WHERE `id` = %d', array( $runs, $run_id ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Test an existing file of a synchronization, whose processing has been aborted too often: it is kept, as it is
	 * still listed on the external source.
	 *
	 * @return void
	 */
	public function test_aborted_entry_of_sync_keeps_file(): void {
		global $wpdb;
		$urls = $this->add_files( 1 );
		$this->sync();
		$file = Files::get_instance()->get_file_by_url( $urls[0] );
		$this->assertInstanceOf( File::class, $file );
		$this->set_legacy_marker( $file->get_id() );

		// a run of the synchronization, whose entry for this file has been aborted for the last time.
		$now = gmdate( 'Y-m-d H:i:s' );
		$wpdb->insert( $wpdb->prefix . 'efml_import_runs', array( 'time' => $now, 'updated' => $now, 'type' => 'sync', 'url' => $this->url, 'url_hash' => md5( $this->url ), 'fields' => '', 'options' => '', 'cursor' => '', 'term_id' => $this->term_id, 'state' => 'processing', 'background' => 1, 'total' => 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$run_id = absint( $wpdb->insert_id );
		$wpdb->insert( $wpdb->prefix . 'eml_queue', array( 'time' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ), 'url' => $urls[0], 'url_hash' => md5( $urls[0] ), 'fields' => '', 'state' => 'processing', 'options' => '', 'run_id' => $run_id, 'attempts' => 2 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$method = new \ReflectionMethod( Import_Runs::class, 'reset_aborted_entries' );
		$method->invoke( Import_Runs::get_instance() );

		// the file has a new marker, so it is not deleted at the end of the synchronization.
		$this->assertGreaterThan( 1, (float) get_post_meta( $file->get_id(), 'eml_synced', true ) );
	}

	/**
	 * Test the protection of synchronized files against their deletion (finding 8): a parameter "tag_ID" in the
	 * request does not allow it, the deletion together with the external source does.
	 *
	 * @return void
	 */
	public function test_protection_against_deletion(): void {
		$urls = $this->add_files( 1 );
		$this->sync();
		$file = Files::get_instance()->get_file_by_url( $urls[0] );
		$this->assertInstanceOf( File::class, $file );
		$this->assertTrue( Synchronization::get_instance()->is_protected_from_deletion( $file->get_id() ) );

		// the deletion is prevented, also with the parameter of the deletion of terms.
		$_GET['tag_ID'] = $this->term_id;
		$post           = get_post( $file->get_id() );
		$this->assertFalse( Synchronization::get_instance()->prevent_deletion( null, $post ) );
		unset( $_GET['tag_ID'] );

		// the deletion of the external source deletes it.
		Synchronization::get_instance()->delete_synced_files( $this->term_id );
		$this->assertNull( get_post( $file->get_id() ) );
	}
}
