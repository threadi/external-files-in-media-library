<?php
/**
 * File to process the waiting tasks of attachments (e.g. delayed exports) via one event per task in WP-Cron.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Site_Copy;

/**
 * Object to process the waiting tasks of attachments via one event per task in WP-Cron.
 *
 * Each task is saved as post meta of its attachment, which also holds the time, when it is due:
 *
 * - "delayed_uploads": uploads, whose export waits for other plugins (see Delayed_Uploads).
 * - "unfinalized_uploads": uploads, whose sizes should have been created in the browser (see Client_Uploads).
 * - "sizes": exported images, whose sizes are exported again after errors (see Sizes).
 *
 * WP-Cron holds only one event per task, independent of the number of waiting files: WordPress saves all events in
 * one autoloaded option, which would grow with each file otherwise. The event processes the due files in portions
 * until the time limit of the request and plans itself again for the next due file.
 *
 * Events of older versions (one per file) are still processed via their hooks and are removed after the event of
 * their task has been planned. Their files are found via their post meta, so none is lost.
 */
class Attachment_Tasks {
	/**
	 * Name of the task for delayed exports of uploads.
	 *
	 * @var string
	 */
	public const DELAYED_UPLOADS = 'delayed_uploads';

	/**
	 * Name of the task for exports of uploads, whose sizes have not been finalized in the browser.
	 *
	 * @var string
	 */
	public const UNFINALIZED_UPLOADS = 'unfinalized_uploads';

	/**
	 * Name of the task for further attempts to export the sizes of images.
	 *
	 * @var string
	 */
	public const SIZES = 'sizes';

	/**
	 * Name of the WP-Cron hook, which exports the due delayed uploads.
	 *
	 * @var string
	 */
	public const DELAYED_UPLOADS_HOOK = 'efml_export_delayed_uploads_batch';

	/**
	 * Name of the WP-Cron hook, which exports the due uploads, which have not been finalized in the browser.
	 *
	 * @var string
	 */
	public const UNFINALIZED_UPLOADS_HOOK = 'efml_export_unfinalized_uploads_batch';

	/**
	 * Name of the WP-Cron hook, which exports the sizes of images again.
	 *
	 * @var string
	 */
	public const SIZES_HOOK = 'efml_retry_export_of_sizes_batch';

	/**
	 * Prefix of the options, which lock the processing of a task (followed by the name of the task).
	 *
	 * @var string
	 */
	private const LOCK_OPTION = 'efml_attachment_tasks_lock_';

	/**
	 * Number of files, which are loaded from the database at once.
	 *
	 * @var int
	 */
	private const PORTION = 20;

	/**
	 * Seconds until a file is tried again, whose task is still due after it has been processed (e.g. as another
	 * plugin still works with its local files).
	 *
	 * @var int
	 */
	private const PAUSE = 5 * MINUTE_IN_SECONDS;

	/**
	 * Instance of actual object.
	 *
	 * @var ?Attachment_Tasks
	 */
	private static ?Attachment_Tasks $instance = null;

	/**
	 * Constructor, not used as this a Singleton object.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning of this object.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Return instance of this object as singleton.
	 *
	 * @return Attachment_Tasks
	 */
	public static function get_instance(): Attachment_Tasks {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( self::DELAYED_UPLOADS_HOOK, array( $this, 'process_delayed_uploads' ) );
		add_action( self::UNFINALIZED_UPLOADS_HOOK, array( $this, 'process_unfinalized_uploads' ) );
		add_action( self::SIZES_HOOK, array( $this, 'process_sizes' ) );
	}

	/**
	 * Return the tasks with their settings.
	 *
	 * - hook: the WP-Cron hook of the task.
	 * - meta: the post meta, which marks a waiting file.
	 * - legacy_hook: the WP-Cron hook of older versions with one event per file (attachment ID as argument).
	 * - min_age: the minimum age in seconds of the timestamp in the post meta, before a file could be due; 0 if the
	 *   post meta holds no timestamp.
	 *
	 * @return array<string,array{hook: string, meta: string, legacy_hook: string, min_age: int}>
	 */
	public function get_tasks(): array {
		return array(
			self::DELAYED_UPLOADS     => array(
				'hook'        => self::DELAYED_UPLOADS_HOOK,
				'meta'        => Delayed_Uploads::META,
				'legacy_hook' => Delayed_Uploads::CRON_HOOK,
				'min_age'     => MINUTE_IN_SECONDS,
			),
			self::UNFINALIZED_UPLOADS => array(
				'hook'        => self::UNFINALIZED_UPLOADS_HOOK,
				'meta'        => Client_Uploads::META,
				'legacy_hook' => Client_Uploads::CRON_HOOK,
				'min_age'     => Client_Uploads::WAIT,
			),
			self::SIZES               => array(
				'hook'        => self::SIZES_HOOK,
				'meta'        => Sizes::RETRY_META,
				'legacy_hook' => Sizes::RETRY_HOOK,
				'min_age'     => 0,
			),
		);
	}

	/**
	 * Return the WP-Cron hooks of all tasks.
	 *
	 * @return array<int,string>
	 */
	public function get_hooks(): array {
		return array_column( $this->get_tasks(), 'hook' );
	}

	/**
	 * Return the WP-Cron hooks of older versions with one event per file.
	 *
	 * @return array<int,string>
	 */
	public function get_legacy_hooks(): array {
		return array_column( $this->get_tasks(), 'legacy_hook' );
	}

	/**
	 * Plan the event of the given task at the given time, if no event is planned before.
	 *
	 * There is never more than one event per task: a later event is moved to the given time.
	 *
	 * @param string $task      The name of the task.
	 * @param int    $timestamp The time, when a file is due.
	 *
	 * @return void
	 */
	public function schedule( string $task, int $timestamp ): void {
		// get the settings of the task.
		$tasks = $this->get_tasks();

		// bail if the task is unknown.
		if ( ! isset( $tasks[ $task ] ) ) {
			return;
		}

		// get the hook.
		$hook = $tasks[ $task ]['hook'];

		// use the actual time for due files.
		$timestamp = max( time(), $timestamp );

		// get the planned event.
		$next = wp_next_scheduled( $hook );

		// bail if it is planned at this time or before.
		if ( false !== $next && $next <= $timestamp ) {
			return;
		}

		// remove the later event.
		if ( false !== $next ) {
			wp_unschedule_event( $next, $hook );
		}

		// plan it.
		wp_schedule_single_event( $timestamp, $hook );
	}

	/**
	 * Plan the event of the given task, if files wait for it and the event is missing (e.g. after the activation of
	 * this plugin or if another request has saved the events of WP-Cron in parallel).
	 *
	 * Uses one query at most, independent of the number of waiting files.
	 *
	 * @param string $task The name of the task.
	 *
	 * @return void
	 */
	public function ensure( string $task ): void {
		// get the settings of the task.
		$tasks = $this->get_tasks();

		// bail if the task is unknown or its event is planned.
		if ( ! isset( $tasks[ $task ] ) || wp_next_scheduled( $tasks[ $task ]['hook'] ) ) {
			return;
		}

		// bail if this website is a copy: the tasks stay saved and are processed, after it is not a copy anymore.
		if ( Site_Copy::get_instance()->is_copy() ) {
			return;
		}

		// bail if no file waits.
		if ( ! $this->has_waiting_files( $task ) ) {
			return;
		}

		// plan it now: its run plans the next one at the time of the next due file.
		$this->schedule( $task, time() );

		// log this event.
		/* translators: %1$s will be replaced by the name of a hook. */
		Log::get_instance()->create( sprintf( __( 'The missing event %1$s has been planned again.', 'external-files-in-media-library' ), '<code>' . esc_html( $tasks[ $task ]['hook'] ) . '</code>' ), '', 'info', 2 );
	}

	/**
	 * Plan the events of all tasks, if files wait for them and their event is missing.
	 *
	 * @return void
	 */
	public function ensure_all(): void {
		foreach ( array_keys( $this->get_tasks() ) as $task ) {
			$this->ensure( $task );
		}
	}

	/**
	 * Return whether files wait for the given task.
	 *
	 * @param string $task The name of the task.
	 *
	 * @return bool
	 */
	public function has_waiting_files( string $task ): bool {
		global $wpdb;

		// get the settings of the task.
		$tasks = $this->get_tasks();

		// bail if the task is unknown.
		if ( ! isset( $tasks[ $task ] ) ) {
			return false;
		}

		// return whether a file with its post meta exists.
		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE `meta_key` = %s LIMIT 1', $wpdb->postmeta, $tasks[ $task ]['meta'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
	}

	/**
	 * Export the due delayed uploads (via WP-Cron).
	 *
	 * @return void
	 */
	public function process_delayed_uploads(): void {
		$this->process( self::DELAYED_UPLOADS );
	}

	/**
	 * Export the due uploads, which have not been finalized in the browser (via WP-Cron).
	 *
	 * @return void
	 */
	public function process_unfinalized_uploads(): void {
		$this->process( self::UNFINALIZED_UPLOADS );
	}

	/**
	 * Export the sizes of images again, whose next attempt is due (via WP-Cron).
	 *
	 * @return void
	 */
	public function process_sizes(): void {
		$this->process( self::SIZES );
	}

	/**
	 * Process the due files of the given task in portions until the time limit of the request, then plan the event
	 * again for the next due file.
	 *
	 * @param string $task  The name of the task.
	 * @param int    $limit The maximum number of files to process (0 for no limit besides the time limit).
	 *
	 * @return int The number of processed files.
	 */
	public function process( string $task, int $limit = 0 ): int {
		// get the settings of the task.
		$tasks = $this->get_tasks();

		// bail if the task is unknown.
		if ( ! isset( $tasks[ $task ] ) ) {
			return 0;
		}
		$settings = $tasks[ $task ];

		// bail if this website is a copy: nothing is exported and nothing is planned, the tasks stay saved.
		if ( Site_Copy::get_instance()->is_copy() ) {
			return 0;
		}

		// bail if another request processes this task.
		if ( ! $this->lock( $task ) ) {
			return 0;
		}

		try {
			$processed = $this->process_due_files( $task, $settings, $limit );
		} finally {
			$this->unlock( $task );
		}

		// remove the events of older versions: their files are processed via the event of this task.
		wp_unschedule_hook( $settings['legacy_hook'] );

		// return the number of processed files.
		return $processed;
	}

	/**
	 * Process the due files of the given task and plan its next event.
	 *
	 * @param string                                                               $task     The name of the task.
	 * @param array{hook: string, meta: string, legacy_hook: string, min_age: int} $settings The settings of the task.
	 * @param int                                                                  $limit    The maximum number of files (0 for no limit).
	 *
	 * @return int The number of processed files.
	 */
	private function process_due_files( string $task, array $settings, int $limit ): int {
		// get the time limit.
		$deadline = Import_Runs::get_instance()->get_deadline();

		// remember the time of the start: files, which are added later, are checked at the end.
		$start = time();

		// the time of the next event (0 for none) and the processed files.
		$next        = 0;
		$processed   = 0;
		$checked     = array();
		$last_id     = 0;
		$interrupted = false;

		// process the files in portions.
		while ( ! $interrupted ) {
			// get the next portion.
			$rows = $this->get_portion( $settings, $last_id, $start );

			// bail if no file is left.
			if ( empty( $rows ) ) {
				break;
			}

			foreach ( $rows as $row ) {
				// remember the position.
				$last_id = absint( $row['meta_id'] );

				// get the attachment ID.
				$attachment_id = absint( $row['post_id'] );

				// skip it, if it has been checked in this run already (e.g. a post meta saved twice).
				if ( isset( $checked[ $attachment_id ] ) ) {
					continue;
				}
				$checked[ $attachment_id ] = true;

				// get the time, when it is due.
				$due = $this->get_due_time( $task, $attachment_id, $row['meta_value'] );

				// skip it, if it holds no task (e.g. an invalid value).
				if ( 0 === $due ) {
					continue;
				}

				// skip it, if it is not due yet: it is the next one, if it is the earliest.
				if ( $due > time() ) {
					$next = $this->get_earlier( $next, $due );
					continue;
				}

				// stop at the time limit or the given number: the next run continues right away.
				if ( microtime( true ) >= $deadline || ( $limit > 0 && $processed >= $limit ) ) {
					$interrupted = true;
					break;
				}

				// process it.
				$this->run( $task, $attachment_id );
				++$processed;

				// get the time, when it is due again (e.g. if another plugin still works with its local files).
				$due = $this->get_due_time( $task, $attachment_id, get_post_meta( $attachment_id, $settings['meta'], true ) );

				// try it again later, if it still waits.
				if ( $due > 0 ) {
					$next = $this->get_earlier( $next, max( $due, time() + self::PAUSE ) );
				}
			}
		}

		// continue right away, if due files are left.
		if ( $interrupted ) {
			$next = time();
		}

		// add the earliest time of files, which have been too young to be due at the start.
		if ( ! $interrupted && $settings['min_age'] > 0 ) {
			$youngest = $this->get_earliest_timestamp_since( $settings['meta'], $start - $settings['min_age'] );
			if ( $youngest > 0 ) {
				$next = $this->get_earlier( $next, $youngest + $settings['min_age'] );
			}
		}

		// plan the next event.
		if ( $next > 0 ) {
			$this->schedule( $task, $next );
		}

		// return the number of processed files.
		return $processed;
	}

	/**
	 * Return the next portion of files with the post meta of the given task (meta_id, post_id, meta_value).
	 *
	 * Uses the index on "meta_key" of the post meta. For tasks with a timestamp in their post meta, only files are
	 * loaded, which are old enough to be due.
	 *
	 * @param array{hook: string, meta: string, legacy_hook: string, min_age: int} $settings The settings of the task.
	 * @param int                                                                  $last_id  The ID of the last loaded post meta.
	 * @param int                                                                  $start    The time of the start of the run.
	 *
	 * @return array<int,array<string,string>>
	 */
	private function get_portion( array $settings, int $last_id, int $start ): array {
		global $wpdb;

		// get the files of tasks with a timestamp, which are old enough.
		if ( $settings['min_age'] > 0 ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT `meta_id`, `post_id`, `meta_value` FROM %i WHERE `meta_key` = %s AND `meta_id` > %d AND CAST(`meta_value` AS UNSIGNED) <= %d ORDER BY `meta_id` ASC LIMIT %d', $wpdb->postmeta, $settings['meta'], $last_id, $start - $settings['min_age'], self::PORTION ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
			return is_array( $rows ) ? $rows : array();
		}

		// get the files of other tasks.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT `meta_id`, `post_id`, `meta_value` FROM %i WHERE `meta_key` = %s AND `meta_id` > %d ORDER BY `meta_id` ASC LIMIT %d', $wpdb->postmeta, $settings['meta'], $last_id, self::PORTION ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Return the earliest timestamp in the given post meta after the given time (0 if there is none).
	 *
	 * @param string $meta_key The post meta.
	 * @param int    $since    The time.
	 *
	 * @return int
	 */
	private function get_earliest_timestamp_since( string $meta_key, int $since ): int {
		global $wpdb;
		return absint( $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(CAST(`meta_value` AS UNSIGNED)) FROM %i WHERE `meta_key` = %s AND CAST(`meta_value` AS UNSIGNED) > %d', $wpdb->postmeta, $meta_key, $since ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
	}

	/**
	 * Return the time, when the task of the given file is due (0 if it does not wait for it).
	 *
	 * @param string $task          The name of the task.
	 * @param int    $attachment_id The attachment ID.
	 * @param mixed  $value         The value of its post meta.
	 *
	 * @return int
	 */
	private function get_due_time( string $task, int $attachment_id, mixed $value ): int {
		return match ( $task ) {
			self::DELAYED_UPLOADS => Delayed_Uploads::get_instance()->get_due_time_of_upload( $attachment_id, absint( $value ) ),
			self::UNFINALIZED_UPLOADS => Client_Uploads::get_instance()->get_due_time_of_upload( absint( $value ) ),
			self::SIZES => Sizes::get_instance()->get_retry_due_time( maybe_unserialize( $value ) ),
			default => 0,
		};
	}

	/**
	 * Run the given task for the given file.
	 *
	 * Errors of one file do not stop the other files: the file is tried again later.
	 *
	 * @param string $task          The name of the task.
	 * @param int    $attachment_id The attachment ID.
	 *
	 * @return void
	 */
	private function run( string $task, int $attachment_id ): void {
		try {
			switch ( $task ) {
				case self::DELAYED_UPLOADS:
					Delayed_Uploads::get_instance()->export( $attachment_id );
					break;
				case self::UNFINALIZED_UPLOADS:
					Client_Uploads::get_instance()->export_unfinalized_upload( $attachment_id );
					break;
				case self::SIZES:
					Sizes::get_instance()->retry_export( $attachment_id );
					break;
			}
		} catch ( \Throwable $e ) {
			/* translators: %1$s will be replaced by an error message. */
			Log::get_instance()->create( sprintf( __( 'The waiting task of this file could not be processed and is tried again later: %1$s', 'external-files-in-media-library' ), '<code>' . esc_html( $e->getMessage() ) . '</code>' ), (string) wp_get_attachment_url( $attachment_id ), 'error' );
		}
	}

	/**
	 * Return the earlier of the given times, where 0 means none.
	 *
	 * @param int $time1 The first time.
	 * @param int $time2 The second time.
	 *
	 * @return int
	 */
	private function get_earlier( int $time1, int $time2 ): int {
		if ( 0 === $time1 ) {
			return $time2;
		}
		return min( $time1, $time2 );
	}

	/**
	 * Lock the processing of the given task for this request (the lock expires after 10 minutes, e.g. after a
	 * timeout).
	 *
	 * @param string $task The name of the task.
	 *
	 * @return bool True if this request may process the task.
	 */
	private function lock( string $task ): bool {
		// get the name of the option.
		$option = self::LOCK_OPTION . $task;

		// lock it, if it is not locked.
		if ( add_option( $option, time(), '', false ) ) {
			return true;
		}

		// bail if the lock is valid.
		if ( time() - absint( get_option( $option ) ) < 10 * MINUTE_IN_SECONDS ) {
			return false;
		}

		// take over the expired lock.
		update_option( $option, time(), false );
		return true;
	}

	/**
	 * Remove the lock of the given task.
	 *
	 * @param string $task The name of the task.
	 *
	 * @return void
	 */
	private function unlock( string $task ): void {
		delete_option( self::LOCK_OPTION . $task );
	}

	/**
	 * Remove the data during the uninstallation: the events and the locks (the post meta are removed by the objects of
	 * the tasks).
	 *
	 * @return void
	 */
	public function uninstall(): void {
		foreach ( $this->get_tasks() as $task => $settings ) {
			wp_unschedule_hook( $settings['hook'] );
			wp_unschedule_hook( $settings['legacy_hook'] );
			$this->unlock( $task );
		}
	}
}
