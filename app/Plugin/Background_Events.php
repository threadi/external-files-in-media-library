<?php
/**
 * File to handle the single events of this plugin in WP-Cron (e.g. delayed exports).
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\ExternalFiles\Attachment_Tasks;
use ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Queue;
use ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs;
use ExternalFilesInMediaLibrary\ExternalFiles\Local_Urls;
use ExternalFilesInMediaLibrary\ExternalFiles\Migrations;
use ExternalFilesInMediaLibrary\ExternalFiles\Url_Index;

/**
 * Object to handle the single events of this plugin in WP-Cron.
 *
 * Unlike the schedules (see Schedules), these events are planned for single tasks, e.g. the delayed export of
 * uploads. They are removed, if the plugin is deactivated. Their tasks are saved in the database (e.g. as post meta),
 * so they are planned again after the plugin has been activated again. Tasks of attachments use one event per task
 * for all files (see Attachment_Tasks).
 */
class Background_Events {
	/**
	 * Name of the option with the time of the next check for missing events.
	 *
	 * It is autoloaded, so it needs no own query in each request in the backend (unlike a transient with an
	 * expiration, which WordPress does not autoload).
	 *
	 * @var string
	 */
	public const CHECK_OPTION = 'efml_background_events_next_check';

	/**
	 * Instance of actual object.
	 *
	 * @var ?Background_Events
	 */
	private static ?Background_Events $instance = null;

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
	 * @return Background_Events
	 */
	public static function get_instance(): Background_Events {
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
		add_action( 'delete_attachment', array( $this, 'remove_events_of_attachment' ) );
		add_action( 'wp_loaded', array( $this, 'check' ) );
	}

	/**
	 * Plan missing events for saved tasks of attachments again (every 5 minutes at most, in WP-Cron and backend).
	 *
	 * Events could get lost, as WordPress saves all of them in one option: if another request (e.g. the background
	 * processing of an image optimizer) saves this option with its older state at the same time, the new event is
	 * missing afterward.
	 *
	 * @return void
	 */
	public function check(): void {
		// only during WP-Cron and in the backend.
		if ( ! wp_doing_cron() && ! is_admin() ) {
			return;
		}

		// bail if it has been checked in the last 5 minutes.
		if ( absint( get_option( self::CHECK_OPTION, 0 ) ) > time() ) {
			return;
		}
		update_option( self::CHECK_OPTION, time() + 5 * MINUTE_IN_SECONDS, true );

		// process due files of tasks, whose event is missing, during WP-Cron directly (5 at most per task): a planned
		// event could get lost again, as long as another plugin saves the events in parallel requests.
		if ( wp_doing_cron() ) {
			$this->process_tasks_without_event();
		}

		// plan the missing events: the exports and deletions of the queue at the time of their next attempt and one
		// event per task of attachments.
		Queue::get_instance()->schedule_waiting_exports();
		Attachment_Tasks::get_instance()->ensure_all();
	}

	/**
	 * Return the hooks of all single events of this plugin.
	 *
	 * @return array<int,string>
	 */
	public function get_hooks(): array {
		return array_merge(
			Attachment_Tasks::get_instance()->get_hooks(),
			Attachment_Tasks::get_instance()->get_legacy_hooks(),
			array(
				Import_Runs::CRON_HOOK,
				Local_Urls::CRON_HOOK,
				Url_Index::CRON_HOOK,
				Migrations::CRON_HOOK,
				Queue::EXPORT_HOOK,
				Update::CRON_METADATA_FILE,
				Update::CRON_LOG_CREDENTIALS,
				Update::CRON_PROXY_NAMES,
				Update::CRON_OLD_CREDENTIALS,
			)
		);
	}

	/**
	 * Remove the planned events of older versions of the given attachment, as it is deleted.
	 *
	 * The events of the tasks of attachments are shared by all files: the task of a deleted file ends with its post
	 * meta.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return void
	 */
	public function remove_events_of_attachment( int $attachment_id ): void {
		foreach ( Attachment_Tasks::get_instance()->get_legacy_hooks() as $hook ) {
			wp_clear_scheduled_hook( $hook, array( $attachment_id ) );
		}
	}

	/**
	 * Remove all single events of this plugin (e.g. during its deactivation).
	 *
	 * Their tasks stay saved and are planned again via resume() after the activation.
	 *
	 * @return void
	 */
	public function remove_all(): void {
		foreach ( $this->get_hooks() as $hook ) {
			wp_unschedule_hook( $hook );
		}
		delete_option( self::CHECK_OPTION );
	}

	/**
	 * Plan the single events again for their saved tasks (e.g. after the activation of this plugin).
	 *
	 * @return void
	 */
	public function resume(): void {
		// plan the events of the tasks of attachments.
		Attachment_Tasks::get_instance()->ensure_all();

		// continue the exports and deletions of the queue, the runs in the background, the backfill of local URLs and of
		// the index of URLs and a migration.
		Queue::get_instance()->schedule_waiting_exports();
		Import_Runs::get_instance()->resume();
		Local_Urls::get_instance()->schedule_backfill();
		Url_Index::get_instance()->schedule_backfill();
		Migrations::get_instance()->resume();
		Update::get_instance()->resume_metadata_file_migration();
	}

	/**
	 * Process due files of the tasks of attachments, whose event is missing, directly (5 at most per task).
	 *
	 * Each run plans the event of its task again, if further files wait.
	 *
	 * @return void
	 */
	private function process_tasks_without_event(): void {
		// bail if this website is a copy: nothing is exported there.
		if ( Site_Copy::get_instance()->is_copy() ) {
			return;
		}

		// get the object.
		$tasks_obj = Attachment_Tasks::get_instance();

		foreach ( $tasks_obj->get_tasks() as $task => $settings ) {
			// bail if its event is planned or no file waits.
			if ( wp_next_scheduled( $settings['hook'] ) || ! $tasks_obj->has_waiting_files( $task ) ) {
				continue;
			}

			// process the due files.
			$processed = $tasks_obj->process( $task, 5 );

			// log this event, if files have been due.
			if ( $processed > 0 ) {
				/* translators: %1$s will be replaced by the name of a hook, %2$d by a number. */
				Log::get_instance()->create( sprintf( __( 'The planned event %1$s was missing in WP-Cron. %2$d due files have been processed directly.', 'external-files-in-media-library' ), '<code>' . esc_html( $settings['hook'] ) . '</code>', $processed ), '', 'info', 1 );
			}
		}
	}
}
