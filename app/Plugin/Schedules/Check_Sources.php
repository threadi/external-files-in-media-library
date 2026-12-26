<?php
/**
 * File for the schedule, which checks the external sources for the notifications.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Schedules;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Notifications;
use ExternalFilesInMediaLibrary\Plugin\Schedules_Base;

/**
 * Object for the schedule, which checks the external sources for the notifications.
 *
 * @since 7.0.0 Available since 7.0.0.
 */
class Check_Sources extends Schedules_Base {

	/**
	 * Name of this event.
	 *
	 * Must start with "eml_", as only these events are handled as events of this plugin.
	 *
	 * @var string
	 */
	protected string $name = 'eml_check_sources';

	/**
	 * Define the default interval.
	 *
	 * @var string
	 */
	protected string $default_interval = 'efml_24hourly';

	/**
	 * Initialize this schedule.
	 */
	public function __construct() {
		$this->interval = $this->get_default_interval();
	}

	/**
	 * Return whether this schedule is enabled: only if anybody wants to be notified.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return Notifications::get_instance()->is_source_check_enabled() && parent::is_enabled();
	}

	/**
	 * Run this schedule.
	 *
	 * @return void
	 */
	public function run(): void {
		// bail if uninstallation is running.
		if ( defined( 'EFML_DEINSTALLATION_RUNNING' ) ) {
			return;
		}

		// log event.
		Log::get_instance()->create( __( 'Check of the external sources starting.', 'external-files-in-media-library' ), '', 'info', 2 );

		// run the check.
		Notifications::get_instance()->check_sources();
	}
}
