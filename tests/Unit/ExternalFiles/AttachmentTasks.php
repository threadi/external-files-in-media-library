<?php
/**
 * Tests for the events of the waiting tasks of attachments (one event per task in WP-Cron).
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\ExternalFiles\Attachment_Tasks;
use ExternalFilesInMediaLibrary\ExternalFiles\Client_Uploads;
use ExternalFilesInMediaLibrary\ExternalFiles\Delayed_Uploads;
use ExternalFilesInMediaLibrary\ExternalFiles\Sizes;
use ExternalFilesInMediaLibrary\Plugin\Background_Events;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the events of the waiting tasks of attachments.
 *
 * The files are not exported in these tests: with the export disabled, a due delayed upload ends its waiting without
 * export, which is enough to test the processing of the tasks.
 */
class AttachmentTasks extends externalFilesTests {

	/**
	 * Prepare the test environment for each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		// the files stay local.
		update_option( 'eml_export', 0 );

		// start without events.
		Attachment_Tasks::get_instance()->uninstall();
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_all_filters( 'efml_import_run_time_limit' );
		Attachment_Tasks::get_instance()->uninstall();
		parent::tear_down();
	}

	/**
	 * Create the given number of images, which wait for their delayed export since the given time.
	 *
	 * @param int $count The number of images.
	 * @param int $since The time of their upload.
	 *
	 * @return array<int,int>
	 */
	private function create_waiting_uploads( int $count, int $since ): array {
		$ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$attachment_id = self::factory()->attachment->create_object( 'efml-task-' . $i . '.jpg', 0, array( 'post_mime_type' => 'image/jpeg' ) );
			update_post_meta( $attachment_id, Delayed_Uploads::META, $since );
			$ids[] = $attachment_id;
		}
		return $ids;
	}

	/**
	 * Return the number of events of the given hook in WP-Cron.
	 *
	 * @param string $hook The hook.
	 *
	 * @return int
	 */
	private function count_events( string $hook ): int {
		$count = 0;
		foreach ( (array) _get_cron_array() as $events ) {
			if ( isset( $events[ $hook ] ) ) {
				$count += count( $events[ $hook ] );
			}
		}
		return $count;
	}

	/**
	 * Return the number of files, which wait for their delayed export.
	 *
	 * @return int
	 */
	private function count_waiting_uploads(): int {
		global $wpdb;
		return absint( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE `meta_key` = %s', $wpdb->postmeta, Delayed_Uploads::META ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
	}

	/**
	 * Run the event of the delayed uploads like WP-Cron does it (which removes the event before its run).
	 *
	 * @return void
	 */
	private function run_event(): void {
		wp_clear_scheduled_hook( Attachment_Tasks::DELAYED_UPLOADS_HOOK );
		do_action( Attachment_Tasks::DELAYED_UPLOADS_HOOK );
	}

	/**
	 * Test that 500 waiting uploads use exactly one event in WP-Cron.
	 *
	 * @return void
	 */
	public function test_one_event_for_many_files(): void {
		$ids = $this->create_waiting_uploads( 500, time() );

		// plan their export like after an upload.
		foreach ( $ids as $attachment_id ) {
			Delayed_Uploads::get_instance()->schedule( $attachment_id, 5 * MINUTE_IN_SECONDS );
		}
		$this->assertSame( 1, $this->count_events( Attachment_Tasks::DELAYED_UPLOADS_HOOK ) );
		$this->assertSame( 0, $this->count_events( Delayed_Uploads::CRON_HOOK ) );

		// the check for missing events plans none per file.
		delete_option( Background_Events::CHECK_OPTION );
		set_current_screen( 'upload' );
		Background_Events::get_instance()->check();
		set_current_screen( 'front' );
		$this->assertSame( 1, $this->count_events( Attachment_Tasks::DELAYED_UPLOADS_HOOK ) );
		$this->assertSame( 0, $this->count_events( Delayed_Uploads::CRON_HOOK ) );

		// the lost event is planned again as one event.
		wp_clear_scheduled_hook( Attachment_Tasks::DELAYED_UPLOADS_HOOK );
		delete_option( Background_Events::CHECK_OPTION );
		set_current_screen( 'upload' );
		Background_Events::get_instance()->check();
		set_current_screen( 'front' );
		$this->assertSame( 1, $this->count_events( Attachment_Tasks::DELAYED_UPLOADS_HOOK ) );
		$this->assertSame( 0, $this->count_events( Delayed_Uploads::CRON_HOOK ) );
	}

	/**
	 * Test that a later event is moved to an earlier time and never duplicated.
	 *
	 * @return void
	 */
	public function test_schedule_moves_event_forward(): void {
		$tasks_obj = Attachment_Tasks::get_instance();

		$tasks_obj->schedule( Attachment_Tasks::SIZES, time() + HOUR_IN_SECONDS );
		$this->assertEqualsWithDelta( time() + HOUR_IN_SECONDS, wp_next_scheduled( Attachment_Tasks::SIZES_HOOK ), 5 );

		// an earlier time moves it.
		$tasks_obj->schedule( Attachment_Tasks::SIZES, time() + 10 * MINUTE_IN_SECONDS );
		$this->assertEqualsWithDelta( time() + 10 * MINUTE_IN_SECONDS, wp_next_scheduled( Attachment_Tasks::SIZES_HOOK ), 5 );

		// a later time keeps it.
		$tasks_obj->schedule( Attachment_Tasks::SIZES, time() + 2 * HOUR_IN_SECONDS );
		$this->assertEqualsWithDelta( time() + 10 * MINUTE_IN_SECONDS, wp_next_scheduled( Attachment_Tasks::SIZES_HOOK ), 5 );

		// a time in the past plans it now.
		$tasks_obj->schedule( Attachment_Tasks::SIZES, time() - HOUR_IN_SECONDS );
		$this->assertEqualsWithDelta( time(), wp_next_scheduled( Attachment_Tasks::SIZES_HOOK ), 5 );
		$this->assertSame( 1, $this->count_events( Attachment_Tasks::SIZES_HOOK ) );

		// unknown tasks are ignored.
		$tasks_obj->schedule( 'efml_unknown', time() );
		$this->assertSame( 0, $tasks_obj->process( 'efml_unknown' ) );
	}

	/**
	 * Test that the due files are processed in portions and the event plans itself again until no file is left.
	 *
	 * @return void
	 */
	public function test_process_in_portions(): void {
		$this->create_waiting_uploads( 30, time() - 10 * MINUTE_IN_SECONDS );
		$tasks_obj = Attachment_Tasks::get_instance();

		// a limited run processes a portion and continues right away.
		$this->assertSame( 10, $tasks_obj->process( Attachment_Tasks::DELAYED_UPLOADS, 10 ) );
		$this->assertSame( 20, $this->count_waiting_uploads() );
		$this->assertLessThanOrEqual( time(), wp_next_scheduled( Attachment_Tasks::DELAYED_UPLOADS_HOOK ) );

		// the next run processes the rest and plans no further event.
		$this->run_event();
		$this->assertSame( 0, $this->count_waiting_uploads() );
		$this->assertFalse( wp_next_scheduled( Attachment_Tasks::DELAYED_UPLOADS_HOOK ) );
	}

	/**
	 * Test that a run stops at the time limit and the next run continues right away.
	 *
	 * @return void
	 */
	public function test_process_stops_at_time_limit(): void {
		$this->create_waiting_uploads( 5, time() - 10 * MINUTE_IN_SECONDS );

		// no time is left in this request.
		add_filter( 'efml_import_run_time_limit', '__return_zero' );
		$this->run_event();
		remove_filter( 'efml_import_run_time_limit', '__return_zero' );
		$this->assertSame( 5, $this->count_waiting_uploads() );
		$this->assertLessThanOrEqual( time(), wp_next_scheduled( Attachment_Tasks::DELAYED_UPLOADS_HOOK ) );

		// the next request continues.
		$this->run_event();
		$this->assertSame( 0, $this->count_waiting_uploads() );
	}

	/**
	 * Test that files, which are not due yet, plan the event at the time of the earliest one.
	 *
	 * @return void
	 */
	public function test_event_at_time_of_next_due_file(): void {
		$due   = $this->create_waiting_uploads( 2, time() - 10 * MINUTE_IN_SECONDS );
		$young = $this->create_waiting_uploads( 1, time() );

		// the due files are processed, the young one waits for its delay of one minute.
		$this->run_event();
		$this->assertFalse( Delayed_Uploads::get_instance()->is_waiting( $due[0] ) );
		$this->assertFalse( Delayed_Uploads::get_instance()->is_waiting( $due[1] ) );
		$this->assertTrue( Delayed_Uploads::get_instance()->is_waiting( $young[0] ) );
		$this->assertEqualsWithDelta( time() + MINUTE_IN_SECONDS, wp_next_scheduled( Attachment_Tasks::DELAYED_UPLOADS_HOOK ), 5 );

		// a longer delay of another plugin is used.
		$delay = static function () {
			return 5 * MINUTE_IN_SECONDS;
		};
		add_filter( 'efml_export_upload_delay', $delay );
		update_post_meta( $young[0], Delayed_Uploads::META, time() - 2 * MINUTE_IN_SECONDS );
		$this->run_event();
		remove_filter( 'efml_export_upload_delay', $delay );
		$this->assertTrue( Delayed_Uploads::get_instance()->is_waiting( $young[0] ) );
		$this->assertEqualsWithDelta( time() + 3 * MINUTE_IN_SECONDS, wp_next_scheduled( Attachment_Tasks::DELAYED_UPLOADS_HOOK ), 5 );
	}

	/**
	 * Test that a file, which is still due after its run, does not block the run and is tried again after a pause.
	 *
	 * @return void
	 */
	public function test_file_still_due_is_tried_later(): void {
		$ids = $this->create_waiting_uploads( 3, time() - 10 * MINUTE_IN_SECONDS );

		// another plugin works with the files of the first upload.
		Delayed_Uploads::get_instance()->set_busy( $ids[0] );
		$this->run_event();

		// the others are processed, the first one is tried again in 5 minutes.
		$this->assertTrue( Delayed_Uploads::get_instance()->is_waiting( $ids[0] ) );
		$this->assertFalse( Delayed_Uploads::get_instance()->is_waiting( $ids[1] ) );
		$this->assertFalse( Delayed_Uploads::get_instance()->is_waiting( $ids[2] ) );
		$this->assertEqualsWithDelta( time() + 5 * MINUTE_IN_SECONDS, wp_next_scheduled( Attachment_Tasks::DELAYED_UPLOADS_HOOK ), 5 );
	}

	/**
	 * Test that only one request processes a task at a time.
	 *
	 * @return void
	 */
	public function test_lock(): void {
		$this->create_waiting_uploads( 2, time() - 10 * MINUTE_IN_SECONDS );

		// another request processes the task.
		add_option( 'efml_attachment_tasks_lock_' . Attachment_Tasks::DELAYED_UPLOADS, time(), '', false );
		$this->assertSame( 0, Attachment_Tasks::get_instance()->process( Attachment_Tasks::DELAYED_UPLOADS ) );
		$this->assertSame( 2, $this->count_waiting_uploads() );

		// an expired lock is taken over and removed afterward.
		update_option( 'efml_attachment_tasks_lock_' . Attachment_Tasks::DELAYED_UPLOADS, time() - HOUR_IN_SECONDS, false );
		$this->assertSame( 2, Attachment_Tasks::get_instance()->process( Attachment_Tasks::DELAYED_UPLOADS ) );
		$this->assertFalse( get_option( 'efml_attachment_tasks_lock_' . Attachment_Tasks::DELAYED_UPLOADS ) );
	}

	/**
	 * Test that events of older versions are removed after their files have been found via the event of the task.
	 *
	 * @return void
	 */
	public function test_events_of_older_versions_are_removed(): void {
		$ids = $this->create_waiting_uploads( 3, time() - 10 * MINUTE_IN_SECONDS );
		foreach ( $ids as $attachment_id ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, Delayed_Uploads::CRON_HOOK, array( $attachment_id ) );
		}
		$this->assertSame( 3, $this->count_events( Delayed_Uploads::CRON_HOOK ) );

		// the event of the task processes their files and removes them.
		$this->run_event();
		$this->assertSame( 0, $this->count_waiting_uploads() );
		$this->assertSame( 0, $this->count_events( Delayed_Uploads::CRON_HOOK ) );

		// an event of an older version, which runs anyway, does nothing for a processed file.
		do_action( Delayed_Uploads::CRON_HOOK, $ids[0] );
		$this->assertFalse( Delayed_Uploads::get_instance()->is_waiting( $ids[0] ) );
	}

	/**
	 * Test that the deadline of attempts to export sizes is read from the post meta of this and older versions.
	 *
	 * @return void
	 */
	public function test_sizes_retry_due_time(): void {
		$sizes_obj = Sizes::get_instance();

		// values of this version.
		$this->assertSame(
			12345,
			$sizes_obj->get_retry_due_time(
				array(
					'attempts' => 2,
					'next'     => 12345,
				)
			)
		);
		$this->assertSame( 0, $sizes_obj->get_retry_due_time( array( 'attempts' => 0 ) ) );

		// values of older versions are due.
		$this->assertSame( 1, $sizes_obj->get_retry_due_time( 2 ) );
		$this->assertSame( 1, $sizes_obj->get_retry_due_time( '2' ) );
		$this->assertSame( 0, $sizes_obj->get_retry_due_time( '' ) );

		// the number of attempts of both.
		$attachment_id = self::factory()->attachment->create_object( 'efml-sizes.jpg', 0, array( 'post_mime_type' => 'image/jpeg' ) );
		update_post_meta( $attachment_id, Sizes::RETRY_META, 2 );
		$this->assertSame( 2, $sizes_obj->get_retry_attempts( $attachment_id ) );
		update_post_meta(
			$attachment_id,
			Sizes::RETRY_META,
			array(
				'attempts' => 3,
				'next'     => time(),
			)
		);
		$this->assertSame( 3, $sizes_obj->get_retry_attempts( $attachment_id ) );
	}

	/**
	 * Test that the uploads of the client-side media processing are due after one hour.
	 *
	 * @return void
	 */
	public function test_unfinalized_uploads_due_time(): void {
		$this->assertSame( 0, Client_Uploads::get_instance()->get_due_time_of_upload( 0 ) );
		$this->assertSame( 1000 + HOUR_IN_SECONDS, Client_Uploads::get_instance()->get_due_time_of_upload( 1000 ) );
	}

	/**
	 * Test that the deactivation and the uninstallation remove the events of the tasks.
	 *
	 * @return void
	 */
	public function test_events_are_removed(): void {
		$tasks_obj = Attachment_Tasks::get_instance();
		foreach ( array_keys( $tasks_obj->get_tasks() ) as $task ) {
			$tasks_obj->schedule( $task, time() );
		}

		// the deactivation removes them.
		Background_Events::get_instance()->remove_all();
		foreach ( $tasks_obj->get_hooks() as $hook ) {
			$this->assertFalse( wp_next_scheduled( $hook ) );
		}

		// the uninstallation removes them and the locks.
		foreach ( array_keys( $tasks_obj->get_tasks() ) as $task ) {
			$tasks_obj->schedule( $task, time() );
			add_option( 'efml_attachment_tasks_lock_' . $task, time(), '', false );
		}
		$tasks_obj->uninstall();
		foreach ( $tasks_obj->get_tasks() as $task => $settings ) {
			$this->assertFalse( wp_next_scheduled( $settings['hook'] ) );
			$this->assertFalse( get_option( 'efml_attachment_tasks_lock_' . $task ) );
		}
	}
}
