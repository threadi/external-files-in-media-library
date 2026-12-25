<?php
/**
 * This file contains the object, which logs events.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\ExternalFiles\Export_Base;
use ExternalFilesInMediaLibrary\ExternalFiles\Import;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\Services\Service_Base;
use ExternalFilesInMediaLibrary\Services\Service_Plugin_Base;
use ExternalFilesInMediaLibrary\Services\Services;
use easySettingsForWordPress\Tab;
use WP_Admin_Bar;
use WP_Screen;

/**
 * Object for logging events.
 *
 * Without the debug mode only errors and the summaries of runs (e.g. "Import of the directory has been finished") are
 * logged. With the debug mode everything is logged, or, if categories are chosen, everything of these categories, all
 * errors and the summaries.
 *
 * Errors with a level higher than 0 are only logged in debug mode, as they could be caused by any visitor (e.g. a
 * request for an unknown file via the proxy) or happen very often (e.g. checks of access tokens).
 *
 * The categories of an entry are detected by the objects, which have created it (e.g. the synchronization, which uses
 * the import, which uses the protocol of a service). So the entries of extensions are assigned to the right categories
 * without any change on their side.
 */
class Log {
	/**
	 * Name of the option for the debug mode.
	 */
	public const OPTION_DEBUG = 'efml_debug';

	/**
	 * Name of the option with the categories to debug.
	 */
	public const OPTION_CATEGORIES = 'efml_debug_categories';

	/**
	 * Name of the option with the hours after which the debug mode is disabled automatically (0 = never).
	 */
	public const OPTION_AUTO_OFF = 'efml_debug_auto_off';

	/**
	 * Name of the option with the time since the debug mode is active (for the automatic disabling).
	 */
	public const OPTION_SINCE = 'efml_debug_since';

	/**
	 * Name of the option with the version of the table.
	 */
	public const OPTION_TABLE_VERSION = 'efml_log_table_version';

	/**
	 * Name of the user option with the ID of the last error the user has seen in the log.
	 */
	public const USER_OPTION_LAST_SEEN = 'efml_log_last_seen_error';

	/**
	 * Name of the option with the ID of the last error in the log (autoloaded, so the amount of new errors is only
	 * counted, if there are new errors).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 */
	public const OPTION_LAST_ERROR = 'efml_log_last_error_id';

	/**
	 * Name of the option with the time of the last cleanup of the log (autoloaded).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 */
	public const OPTION_LAST_CLEANUP = 'efml_log_last_cleanup';

	/**
	 * Prefix for the categories of services.
	 */
	public const SERVICE_PREFIX = 'service_';

	/**
	 * The actual version of the table (2 = with the columns "category" and "service").
	 */
	private const TABLE_VERSION = 2;

	/**
	 * Own instance
	 *
	 * @var Log|null
	 */
	private static ?Log $instance = null;

	/**
	 * Cached names of the services for each class of an export object.
	 *
	 * @var array<string,string>|null
	 */
	private ?array $export_services = null;

	/**
	 * The ID of the external source, whose service is used for entries without a detected service.
	 *
	 * @var int
	 */
	private int $source_term_id = 0;

	/**
	 * Marker, whether the debug mode is disabled automatically right now.
	 *
	 * @var bool
	 */
	private bool $auto_off_running = false;

	/**
	 * The amounts of errors in the log, which the users have not seen yet, counted in this request (user ID => amount).
	 *
	 * @var array<int,int>
	 */
	private array $unseen_error_counts = array();

	/**
	 * The CSS class of the tabs of the settings, which lead to the log, if there are new errors.
	 */
	private const NEW_ERRORS_CLASS = 'efml-new-errors';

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
	 * @return Log
	 */
	public static function get_instance(): Log {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize the log.
	 *
	 * @return void
	 */
	public function init(): void {
		// add the new columns, if the update has not been run (e.g. in development mode or on a website of a multisite).
		add_action( 'admin_init', array( $this, 'maybe_update_table' ) );

		// save the start of the debug mode for the automatic disabling.
		add_action( 'add_option_' . self::OPTION_DEBUG, array( $this, 'debug_added' ), 10, 2 );
		add_action( 'update_option_' . self::OPTION_DEBUG, array( $this, 'debug_changed' ), 10, 2 );

		// use the former setting for the log mode, if it is still set by code (e.g. by tests of extensions).
		add_action( 'add_option_eml_log_mode', array( $this, 'legacy_log_mode_added' ), 10, 2 );
		add_action( 'update_option_eml_log_mode', array( $this, 'legacy_log_mode_changed' ), 10, 2 );

		// show the active debug mode and new errors.
		add_action( 'admin_bar_menu', array( $this, 'add_debug_to_admin_bar' ), 410 );
		add_action( 'admin_menu', array( $this, 'add_error_count_to_menu' ), PHP_INT_MAX );

		// show the amount of new errors also at the tabs, which lead to the log.
		add_filter( 'efml_settings_tab_class', array( $this, 'add_error_class_to_tabs' ), 10, 2 );
		add_action( 'admin_head', array( $this, 'add_error_count_style' ) );
	}

	/**
	 * Install necessary DB-table.
	 *
	 * @return void
	 */
	public function install(): void {
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();

		// table for import-log.
		$sql = 'CREATE TABLE ' . $wpdb->prefix . "eml_logs (
		    `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		    `time` datetime DEFAULT '1970-01-01 00:00:00' NOT NULL,
		    `log` longtext NOT NULL,
		    `url` text NOT NULL,
		    `state` varchar(40) NOT NULL DEFAULT '',
		    `identifier` varchar(255) NOT NULL DEFAULT '',
		    `category` varchar(255) NOT NULL DEFAULT '',
		    `service` varchar(100) NOT NULL DEFAULT '',
		    PRIMARY KEY  (id),
			KEY time (time),
			KEY state (state),
			KEY identifier (identifier),
			KEY service (service)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php'; // @phpstan-ignore requireOnce.fileNotFound
		dbDelta( $sql );

		// save the version of the table, if it has been created.
		if ( Helper::is_table_available( 'eml_logs', false ) ) {
			update_option( self::OPTION_TABLE_VERSION, self::TABLE_VERSION, true );
		}
	}

	/**
	 * Add the new columns to the table, if they are missing.
	 *
	 * The update of the plugin does not run in development mode, and the table of a website in a multisite
	 * could be older than the update.
	 *
	 * @return void
	 */
	public function maybe_update_table(): void {
		// bail if the table has the actual version.
		if ( $this->has_category_columns() ) {
			return;
		}

		// bail if the table does not exist (it is created during the activation).
		if ( ! Helper::is_table_available( 'eml_logs' ) ) {
			return;
		}

		// update the table.
		$this->install();
	}

	/**
	 * Return whether the table has the columns for category and service.
	 *
	 * @return bool
	 */
	private function has_category_columns(): bool {
		return absint( get_option( self::OPTION_TABLE_VERSION, 0 ) ) >= self::TABLE_VERSION;
	}

	/**
	 * Delete the table on uninstallation.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'eml_logs' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

		// delete the options of the log.
		delete_option( self::OPTION_SINCE );
		delete_option( self::OPTION_TABLE_VERSION );
		delete_option( self::OPTION_LAST_ERROR );
		delete_option( self::OPTION_LAST_CLEANUP );

		// delete the marker for seen errors of all users.
		delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . self::USER_OPTION_LAST_SEEN, '', true );
	}

	/**
	 * Create new Log-entry
	 *
	 * Without the debug mode only errors with level 0 are saved. With the debug mode all entries are saved, or, if
	 * categories are chosen, all errors with level 0 and the entries of these categories.
	 *
	 * @param string $message    The text for this entry.
	 * @param string $url        The URL this entry is assigned to.
	 * @param string $state      The state for this entry (success/error/info).
	 * @param int    $level      0 for errors, which are logged in any case, higher for errors, which are only logged
	 *                           in debug mode. Not used for other states since 6.1.0.
	 * @param string $identifier The identifier for this entry.
	 * @param string $category   The category for this entry (optional, since 6.1.0). It is added to the categories,
	 *                           which are detected automatically.
	 *
	 * @return void
	 */
	public function create( string $message, string $url, string $state, int $level = 0, string $identifier = '', string $category = '' ): void {
		$this->add_entry( $message, $url, $state, $level, $identifier, $category, false );
	}

	/**
	 * Create a log entry with the summary of a run (e.g. an import of a directory or a synchronization).
	 *
	 * It is also saved without the debug mode, so you could see that the run has happened.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @param string $message    The text for this entry.
	 * @param string $url        The URL this entry is assigned to.
	 * @param string $state      The state for this entry (success/error/info).
	 * @param string $identifier The identifier for this entry.
	 * @param string $category   The category for this entry (optional).
	 *
	 * @return void
	 */
	public function create_summary( string $message, string $url, string $state, string $identifier = '', string $category = '' ): void {
		$this->add_entry( $message, $url, $state, 0, $identifier, $category, true );
	}

	/**
	 * Save a log entry, if it should be logged.
	 *
	 * @param string $message    The text for this entry.
	 * @param string $url        The URL this entry is assigned to.
	 * @param string $state      The state for this entry.
	 * @param int    $level      The former log level of this entry.
	 * @param string $identifier The identifier for this entry.
	 * @param string $category   The given category for this entry.
	 * @param bool   $is_summary Whether this is the summary of a run.
	 *
	 * @return void
	 */
	private function add_entry( string $message, string $url, string $state, int $level, string $identifier, string $category, bool $is_summary ): void {
		global $wpdb;

		// errors with level 0 and summaries are logged in any case.
		$is_error = 'error' === $state && 0 === $level;

		// the context is detected only if it is needed, as entries, which are not saved, are the most entries.
		$context = null;

		if ( $this->is_debug() ) {
			// get the context of this entry.
			$context = $this->get_context( $category );

			// get the categories to debug.
			$debug_categories = $this->get_debug_categories();

			// check if we should log this entry: all, if no categories are chosen, otherwise only the chosen ones.
			$should_log = $is_error || $is_summary || empty( $debug_categories ) || ! empty( array_intersect( $debug_categories, $this->get_context_keys( $context ) ) );

			/**
			 * Filter whether a log entry should be saved, if the debug mode is enabled.
			 *
			 * @since 6.1.0 Available since 6.1.0.
			 * @param bool              $should_log Whether the entry should be saved.
			 * @param array<int,string> $categories The categories of this entry.
			 * @param string            $service    The name of the service of this entry (could be empty).
			 * @param string            $state      The state of this entry.
			 * @param string            $message    The text of this entry.
			 * @param int               $level      The former log level of this entry.
			 */
			$should_log = (bool) apply_filters( 'efml_log_with_debug', $should_log, $context['categories'], $context['service'], $state, $message, $level );
		} else {
			// log only errors with level 0 and summaries.
			$should_log = $is_error || $is_summary;

			// only detect the context, if it is needed.
			if ( $should_log || has_filter( 'efml_log_without_debug' ) ) {
				$context = $this->get_context( $category );

				/**
				 * Filter whether a log entry should be saved, if the debug mode is disabled.
				 *
				 * @since 6.1.0 Available since 6.1.0.
				 * @param bool              $should_log Whether the entry should be saved.
				 * @param array<int,string> $categories The categories of this entry.
				 * @param string            $service    The name of the service of this entry (could be empty).
				 * @param string            $state      The state of this entry.
				 * @param string            $message    The text of this entry.
				 * @param int               $level      The former log level of this entry.
				 */
				$should_log = (bool) apply_filters( 'efml_log_without_debug', $should_log, $context['categories'], $context['service'], $state, $message, $level );
			}
		}

		// bail if this entry should not be logged.
		if ( ! $should_log ) {
			return;
		}

		// bail if the table does not exist for the actual website (e.g. after switching to another website in a multisite).
		if ( ! Helper::is_table_available( 'eml_logs' ) ) {
			return;
		}

		// collect the data of the entry. The message is reduced to the HTML we use ourselves, as it can contain data
		// from external servers. Credentials in URLs (e.g. "ftp://user:password@example.com/") are removed.
		$data = array(
			'time'       => gmdate( 'Y-m-d H:i:s' ),
			'log'        => Helper::mask_credentials_in_text( Helper::kses_log( $message ) ),
			'url'        => Helper::mask_credentials_in_url( $url ),
			'state'      => $state,
			'identifier' => $identifier,
		);

		// add the category and the service, if the table has their columns.
		if ( $this->has_category_columns() ) {
			$data['category'] = substr( implode( ',', $context['categories'] ), 0, 255 );
			$data['service']  = substr( $context['service'], 0, 100 );
		}

		// add log entry.
		$result = $wpdb->insert( $wpdb->prefix . 'eml_logs', $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

		// forget the cached list of used categories and the counted amounts of new errors, and remember the ID of the
		// last error.
		wp_cache_delete( 'efml_log_used_categories', 'efml' );
		if ( 'error' === $state ) {
			$this->unseen_error_counts = array();
			if ( false !== $result && $wpdb->insert_id > 0 ) {
				update_option( self::OPTION_LAST_ERROR, absint( $wpdb->insert_id ), true );
			}
		}

		// clean the log, at most once per hour.
		$this->maybe_clean_log();
	}

	/**
	 * Clean the log, if its last cleanup is at least one hour ago.
	 *
	 * @return void
	 */
	private function maybe_clean_log(): void {
		// bail if the log has been cleaned within the last hour.
		if ( absint( Helper::get_autoloaded_option( self::OPTION_LAST_CLEANUP, 0 ) ) > time() - HOUR_IN_SECONDS ) {
			return;
		}

		// save the time before the cleanup, so further entries during it do not start it again.
		update_option( self::OPTION_LAST_CLEANUP, time(), true );

		// clean the log.
		$this->clean_log();
	}

	/**
	 * Return whether the debug mode is enabled.
	 *
	 * Disables the debug mode, if its time is over.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return bool
	 */
	public function is_debug(): bool {
		// bail if the debug mode is disabled.
		if ( 1 !== absint( get_option( self::OPTION_DEBUG, Helper::is_development_mode() ? 1 : 0 ) ) ) {
			return false;
		}

		// bail if the debug mode is disabled automatically right now.
		if ( $this->auto_off_running ) {
			return false;
		}

		// get the duration of the debug mode.
		$duration = $this->get_auto_off_duration();

		// bail if the debug mode should not be disabled automatically.
		if ( 0 === $duration ) {
			// forget the start in development mode, so the time starts, if the website does not use it anymore.
			if ( Helper::is_development_mode() && false !== get_option( self::OPTION_SINCE, false ) ) {
				delete_option( self::OPTION_SINCE );
			}
			return true;
		}

		// get the start of the debug mode.
		$since = absint( get_option( self::OPTION_SINCE, 0 ) );

		// start the time now, if it is not set (e.g. after the website has left the development mode).
		if ( 0 === $since ) {
			update_option( self::OPTION_SINCE, time(), true );
			return true;
		}

		// bail if the time is not over.
		if ( $since + $duration > time() ) {
			return true;
		}

		// disable the debug mode.
		$this->auto_off_running = true;
		update_option( self::OPTION_DEBUG, 0 );

		// log this event.
		/* translators: %1$s will be replaced by a duration (e.g. "24 hours"). */
		$this->create_summary( sprintf( __( 'The debug mode has been disabled automatically after %1$s.', 'external-files-in-media-library' ), human_time_diff( $since, $since + $duration ) ), '', 'info', '', 'system' );
		$this->auto_off_running = false;

		// return that the debug mode is disabled.
		return false;
	}

	/**
	 * Return whether the automatic disabling of the debug mode is used.
	 *
	 * It is not used in the development mode of WordPress.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return bool
	 */
	public function is_auto_off_used(): bool {
		return 0 !== $this->get_auto_off_duration();
	}

	/**
	 * Return the duration of the debug mode in seconds (0 = unlimited).
	 *
	 * @return int
	 */
	private function get_auto_off_duration(): int {
		// the development mode never disables the debug mode.
		if ( Helper::is_development_mode() ) {
			return 0;
		}

		// return the configured hours in seconds.
		return absint( get_option( self::OPTION_AUTO_OFF, 24 ) ) * HOUR_IN_SECONDS;
	}

	/**
	 * Return the time, when the debug mode will be disabled automatically (0 = never).
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return int
	 */
	public function get_auto_off_time(): int {
		// get the duration.
		$duration = $this->get_auto_off_duration();

		// bail if the debug mode is not disabled automatically.
		if ( 0 === $duration || ! $this->is_debug() ) {
			return 0;
		}

		// return the time.
		return absint( get_option( self::OPTION_SINCE, time() ) ) + $duration;
	}

	/**
	 * Return the options for the automatic disabling of the debug mode (hours with their labels).
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return array<int,string>
	 */
	public function get_auto_off_options(): array {
		return array(
			1   => __( 'after 1 hour', 'external-files-in-media-library' ),
			24  => __( 'after 24 hours', 'external-files-in-media-library' ),
			168 => __( 'after 7 days', 'external-files-in-media-library' ),
			0   => __( 'never', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Save the start of the debug mode, if it is enabled for the first time.
	 *
	 * @param string $option The name of the option.
	 * @param mixed  $value  The value.
	 *
	 * @return void
	 */
	public function debug_added( string $option, mixed $value ): void {
		$this->debug_changed( 0, $value );
	}

	/**
	 * Save the start of the debug mode, if it is enabled, and delete it, if it is disabled.
	 *
	 * @param mixed $old_value The old value.
	 * @param mixed $value     The new value.
	 *
	 * @return void
	 */
	public function debug_changed( mixed $old_value, mixed $value ): void {
		// delete the start, if the debug mode has been disabled or the development mode is used.
		// In development mode the time starts, as soon as the website does not use it anymore (see is_debug()).
		if ( 1 !== absint( $value ) || Helper::is_development_mode() ) {
			delete_option( self::OPTION_SINCE );
			return;
		}

		// bail if the debug mode has been active before.
		if ( 1 === absint( $old_value ) ) {
			return;
		}

		// save the start.
		update_option( self::OPTION_SINCE, time(), true );
	}

	/**
	 * Use the former log mode, if it is added by code.
	 *
	 * @param string $option The name of the option.
	 * @param mixed  $value  The value.
	 *
	 * @return void
	 */
	public function legacy_log_mode_added( string $option, mixed $value ): void {
		$this->legacy_log_mode_changed( 0, $value );
	}

	/**
	 * Use the former log mode, if it is changed by code: "log all" (2) enables the debug mode, the other values
	 * disable it.
	 *
	 * @param mixed $old_value The old value.
	 * @param mixed $value     The new value.
	 *
	 * @return void
	 */
	public function legacy_log_mode_changed( mixed $old_value, mixed $value ): void {
		update_option( self::OPTION_DEBUG, 2 === absint( $value ) ? 1 : 0 );
	}

	/**
	 * Return the chosen categories to debug.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return array<int,string>
	 */
	public function get_debug_categories(): array {
		// get the setting.
		$categories = get_option( self::OPTION_CATEGORIES, array() );

		// bail if it is not an array.
		if ( ! is_array( $categories ) ) {
			return array();
		}

		// return the list as strings.
		return array_values( array_filter( array_map( 'strval', $categories ) ) );
	}

	/**
	 * Return the list of categories with their internal names and their labels.
	 *
	 * Contains the processes (e.g. "import") and the services (e.g. "service_dropbox").
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return array<string,string>
	 */
	public function get_categories(): array {
		// add the processes.
		$list = array(
			'import'            => __( 'Import', 'external-files-in-media-library' ),
			'synchronization'   => __( 'Synchronization', 'external-files-in-media-library' ),
			'export'            => __( 'Export', 'external-files-in-media-library' ),
			'restore'           => __( 'Restore', 'external-files-in-media-library' ),
			'delivery'          => __( 'Delivery and proxy', 'external-files-in-media-library' ),
			'availability'      => __( 'Checks of the availability', 'external-files-in-media-library' ),
			'images'            => __( 'Image sizes and working copies', 'external-files-in-media-library' ),
			'queue'             => __( 'Queue', 'external-files-in-media-library' ),
			'directory_listing' => __( 'Directory listing', 'external-files-in-media-library' ),
			'connection_test'   => __( 'Connection tests', 'external-files-in-media-library' ),
			'migration'         => __( 'Migration from other plugins', 'external-files-in-media-library' ),
			'interfaces'        => __( 'REST API, abilities and WP-CLI', 'external-files-in-media-library' ),
			'third_party'       => __( 'Integrations of other plugins', 'external-files-in-media-library' ),
			'network'           => __( 'Network', 'external-files-in-media-library' ),
			'schedules'         => __( 'Schedules', 'external-files-in-media-library' ),
			'system'            => __( 'System and settings', 'external-files-in-media-library' ),
		);

		// add the services (also the ones of extensions).
		foreach ( $this->get_service_labels() as $name => $label ) {
			/* translators: %1$s will be replaced by the name of a service (e.g. "Dropbox"). */
			$list[ self::SERVICE_PREFIX . $name ] = sprintf( __( 'Service: %1$s', 'external-files-in-media-library' ), $label );
		}

		/**
		 * Filter the list of categories for the log.
		 *
		 * Categories of services use the prefix "service_" followed by the name of the service.
		 *
		 * @since 6.1.0 Available since 6.1.0.
		 * @param array<string,string> $list List of categories with their labels.
		 */
		return apply_filters( 'efml_log_categories', $list );
	}

	/**
	 * Return the names of the usable services (also the ones of extensions) with their labels.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return array<string,string>
	 */
	public function get_service_labels(): array {
		$list = array();
		foreach ( Services::get_instance()->get_services_as_objects() as $service_obj ) {
			// bail if this is not a usable service (e.g. a hint for a plugin, which is not installed).
			if ( ! $service_obj instanceof Service_Base || $service_obj instanceof Service_Plugin_Base ) {
				continue;
			}

			// get the label, with the name as fallback (some labels are translated later).
			$label = wp_strip_all_tags( $service_obj->get_label() );
			if ( empty( $label ) ) {
				$label = $this->get_name_as_label( $service_obj->get_name() );
			}

			// add it to the list.
			$list[ $service_obj->get_name() ] = $label;
		}

		// return the list.
		return $list;
	}

	/**
	 * Return the label of a service by its name, without the prefix "Service:" (e.g. for an own column).
	 *
	 * Protocols (e.g. "file" for local files) and services of removed extensions are not in the list of services,
	 * so their name is used.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @param string                    $name   The name of the service.
	 * @param array<string,string>|null $labels The list of services with their labels (loaded if not given).
	 *
	 * @return string
	 */
	public function get_service_label( string $name, ?array $labels = null ): string {
		// get the labels.
		if ( is_null( $labels ) ) {
			$labels = $this->get_service_labels();
		}

		// return the label or the name.
		return $labels[ $name ] ?? $this->get_name_as_label( $name );
	}

	/**
	 * Return the internal name of a service as readable label (e.g. "google-drive" as "Google Drive").
	 *
	 * @param string $name The name.
	 *
	 * @return string
	 */
	private function get_name_as_label( string $name ): string {
		return ucwords( str_replace( array( '-', '_' ), ' ', $name ) );
	}

	/**
	 * Return the classes with the categories their log entries get.
	 *
	 * A class matches also with its child classes. A name ending with a backslash matches all classes of this
	 * namespace. The first matching entry is used, so more specific classes are listed first.
	 *
	 * @return array<string,string>
	 */
	private function get_class_categories(): array {
		$list = array(
			'ExternalFilesInMediaLibrary\Plugin\Schedules\Synchronization' => 'synchronization',
			'ExternalFilesInMediaLibrary\Plugin\Schedules\Queue' => 'queue',
			'ExternalFilesInMediaLibrary\Plugin\Schedules\Check_Files' => 'availability',
			'ExternalFilesInMediaLibrary\Plugin\Schedules_Base' => 'schedules',
			'ExternalFilesInMediaLibrary\ExternalFiles\Import' => 'import',
			'ExternalFilesInMediaLibrary\ExternalFiles\ImportDialog' => 'import',
			'ExternalFilesInMediaLibrary\ExternalFiles\Forms' => 'import',
			'ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Queue' => 'queue',
			'ExternalFilesInMediaLibrary\ExternalFiles\Synchronization' => 'synchronization',
			'ExternalFilesInMediaLibrary\ExternalFiles\SynchronizationDialog' => 'synchronization',
			'ExternalFilesInMediaLibrary\ExternalFiles\Export' => 'export',
			'ExternalFilesInMediaLibrary\ExternalFiles\ExportDialog' => 'export',
			'ExternalFilesInMediaLibrary\ExternalFiles\Export_Base' => 'export',
			'ExternalFilesInMediaLibrary\ExternalFiles\Client_Uploads' => 'export',
			'ExternalFilesInMediaLibrary\ExternalFiles\Delayed_Uploads' => 'export',
			'ExternalFilesInMediaLibrary\ExternalFiles\New_Uploads' => 'export',
			'ExternalFilesInMediaLibrary\ExternalFiles\Upload_Directories' => 'export',
			'ExternalFilesInMediaLibrary\ExternalFiles\Local_Copies' => 'export',
			'ExternalFilesInMediaLibrary\ExternalFiles\Restore' => 'restore',
			'ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Revert' => 'restore',
			'ExternalFilesInMediaLibrary\ExternalFiles\Proxy' => 'delivery',
			'ExternalFilesInMediaLibrary\ExternalFiles\Private_Files' => 'delivery',
			'ExternalFilesInMediaLibrary\ExternalFiles\Local_Urls' => 'delivery',
			'ExternalFilesInMediaLibrary\ExternalFiles\Former_Proxy_Urls' => 'delivery',
			'ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Availability' => 'availability',
			'ExternalFilesInMediaLibrary\ExternalFiles\Sizes' => 'images',
			'ExternalFilesInMediaLibrary\ExternalFiles\Variants' => 'images',
			'ExternalFilesInMediaLibrary\ExternalFiles\Working_Copies' => 'images',
			'ExternalFilesInMediaLibrary\ExternalFiles\Migrations' => 'migration',
			'ExternalFilesInMediaLibrary\ExternalFiles\Migrations\\' => 'migration',
			'ExternalFilesInMediaLibrary\ExternalFiles\Rest' => 'interfaces',
			'ExternalFilesInMediaLibrary\ExternalFiles\Abilities' => 'interfaces',
			'ExternalFilesInMediaLibrary\Plugin\Cli'       => 'interfaces',
			'ExternalFilesInMediaLibrary\ThirdParty\Cli\\' => 'interfaces',
			'ExternalFilesInMediaLibrary\ThirdParty\ThirdParty_Base' => 'third_party',
			'ExternalFilesInMediaLibrary\Plugin\Network\\' => 'network',
			'ExternalFilesInMediaLibrary\Plugin\Connection_Test' => 'connection_test',
			'ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing' => 'directory_listing',
			'ExternalFilesInMediaLibrary\Plugin\Settings'  => 'system',
			'ExternalFilesInMediaLibrary\Plugin\Setup'     => 'system',
			'ExternalFilesInMediaLibrary\Plugin\Site_Copy' => 'system',
			'ExternalFilesInMediaLibrary\Plugin\Install'   => 'system',
			'ExternalFilesInMediaLibrary\Plugin\Update'    => 'system',
		);

		/**
		 * Filter the classes with the categories their log entries get.
		 *
		 * @since 6.1.0 Available since 6.1.0.
		 * @param array<string,string> $list List of class names (or namespaces ending with a backslash) with their categories.
		 */
		return apply_filters( 'efml_log_class_categories', $list );
	}

	/**
	 * Return the categories and the service of a new entry, detected by the objects which have created it.
	 *
	 * @param string $category The category given for this entry.
	 *
	 * @return array{categories: array<int,string>, service: string}
	 */
	private function get_context( string $category ): array {
		// get the classes, which have been called until now, from the outer to the inner ones.
		$trace = array_reverse( debug_backtrace( DEBUG_BACKTRACE_PROVIDE_OBJECT | DEBUG_BACKTRACE_IGNORE_ARGS ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace

		// get the classes with their categories.
		$class_categories = $this->get_class_categories();

		// collect the categories and the service.
		$categories = array();
		$service    = '';
		foreach ( $trace as $frame ) {
			// bail if no class is called.
			if ( empty( $frame['class'] ) ) {
				continue;
			}

			// get the name of the class of the object, otherwise of the called class.
			$object     = $frame['object'] ?? null;
			$class_name = ! is_null( $object ) ? get_class( $object ) : $frame['class'];

			// bail on this object.
			if ( self::class === $class_name ) {
				continue;
			}

			// get the category of this class.
			foreach ( $class_categories as $category_class_name => $class_category ) {
				if ( $this->is_class_matching( $class_name, $category_class_name ) ) {
					$categories[] = $class_category;
					break;
				}
			}

			// bail if this is not an object.
			if ( is_null( $object ) ) {
				continue;
			}

			// get the service of this object (the inner one is used).
			$object_service = $this->get_service_of_object( $object );
			if ( ! empty( $object_service ) ) {
				$service = $object_service;
			}
		}

		// use the service of the external source, which is processed, if no object of a service has been called
		// (e.g. for the results of a synchronization).
		if ( empty( $service ) ) {
			$service = $this->get_service_of_source();
		}

		// add the given category.
		if ( ! empty( $category ) ) {
			$categories[] = $category;
		}

		// use "system" if no category has been found.
		if ( empty( $categories ) ) {
			$categories[] = 'system';
		}

		// return the result.
		return array(
			'categories' => array_values( array_unique( $categories ) ),
			'service'    => $service,
		);
	}

	/**
	 * Return the categories and services, which are used by the entries in the log.
	 *
	 * Services are returned with the prefix of services (e.g. "service_dropbox"), like in get_categories().
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return array<int,string>
	 */
	public function get_used_categories(): array {
		global $wpdb;

		// bail if the table has no categories.
		if ( ! $this->has_category_columns() || ! Helper::is_table_available( 'eml_logs' ) ) {
			return array();
		}

		// get the cached list.
		$list = wp_cache_get( 'efml_log_used_categories', 'efml' );
		if ( is_array( $list ) ) {
			return $list;
		}

		// collect the categories: an entry could have more than one, separated by commas.
		$list = array();
		foreach ( (array) $wpdb->get_col( 'SELECT DISTINCT `category` FROM ' . $wpdb->prefix . "eml_logs WHERE `category` != ''" ) as $categories ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			foreach ( explode( ',', (string) $categories ) as $category ) {
				$list[] = $category;
			}
		}

		// add the services.
		foreach ( (array) $wpdb->get_col( 'SELECT DISTINCT `service` FROM ' . $wpdb->prefix . "eml_logs WHERE `service` != ''" ) as $service ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$list[] = self::SERVICE_PREFIX . $service;
		}

		// remove duplicates and empty values.
		$list = array_values( array_unique( array_filter( $list ) ) );

		// cache the list.
		wp_cache_set( 'efml_log_used_categories', $list, 'efml', MINUTE_IN_SECONDS );

		// return the list.
		return $list;
	}

	/**
	 * Return the label of a category or service (with the prefix of services).
	 *
	 * Protocols (e.g. "file" for local files) and services of removed extensions are not in the list of categories,
	 * so their name is used.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @param string                    $key        The key of the category.
	 * @param array<string,string>|null $categories The list of categories (loaded if not given).
	 *
	 * @return string
	 */
	public function get_category_label( string $key, ?array $categories = null ): string {
		// get the categories with their labels.
		if ( is_null( $categories ) ) {
			$categories = $this->get_categories();
		}

		// return the known label.
		if ( isset( $categories[ $key ] ) ) {
			return $categories[ $key ];
		}

		// bail if this is not a service.
		if ( ! str_starts_with( $key, self::SERVICE_PREFIX ) ) {
			return $key;
		}

		/* translators: %1$s will be replaced by the name of a service (e.g. "Dropbox"). */
		return sprintf( __( 'Service: %1$s', 'external-files-in-media-library' ), $this->get_name_as_label( substr( $key, strlen( self::SERVICE_PREFIX ) ) ) );
	}

	/**
	 * Return the arguments for get_entries() from the filters of the actual request (like in the log table).
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return array<string,mixed>
	 */
	public function get_filter_args_from_request(): array {
		// get the requested category: a service is requested with the prefix of services.
		$category = sanitize_key( (string) Request::get( INPUT_GET, 'category', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		$service  = sanitize_key( (string) Request::get( INPUT_GET, 'service', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		if ( str_starts_with( $category, self::SERVICE_PREFIX ) ) {
			$service  = substr( $category, strlen( self::SERVICE_PREFIX ) );
			$category = '';
		}

		// return the arguments.
		return array(
			'state'      => 1 === absint( Request::get( INPUT_GET, 'errors', FILTER_SANITIZE_NUMBER_INT ) ) ? 'error' : '',
			'url'        => (string) Request::get( INPUT_GET, 's', FILTER_SANITIZE_FULL_SPECIAL_CHARS ),
			'url_like'   => true,
			'identifier' => (string) Request::get( INPUT_GET, 'identifier', FILTER_SANITIZE_FULL_SPECIAL_CHARS ),
			'category'   => $category,
			'service'    => $service,
			'orderby'    => (string) Request::get( INPUT_GET, 'orderby', FILTER_SANITIZE_FULL_SPECIAL_CHARS ),
			'order'      => (string) Request::get( INPUT_GET, 'order', FILTER_SANITIZE_FULL_SPECIAL_CHARS ),
		);
	}

	/**
	 * Write the entries matching the given arguments as CSV into the given stream.
	 *
	 * The entries are loaded in parts, so large logs do not need much memory. The text of the entries is saved
	 * without HTML.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @param resource            $handle The stream to write into (e.g. php://output).
	 * @param array<string,mixed> $args   The arguments, see get_entries().
	 *
	 * @return int The amount of written entries.
	 */
	public function write_csv( $handle, array $args ): int {
		/**
		 * Filter the separator of the columns in the CSV-file of the log.
		 *
		 * @since 6.1.0 Available since 6.1.0.
		 * @param string $separator The separator.
		 */
		$separator = (string) apply_filters( 'efml_log_csv_separator', ',' );
		if ( 1 !== strlen( $separator ) ) {
			$separator = ',';
		}

		// add the byte order mark, so spreadsheets detect UTF-8.
		fwrite( $handle, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

		// write the header.
		fputcsv(
			$handle,
			array(
				__( 'Date', 'external-files-in-media-library' ),
				__( 'State', 'external-files-in-media-library' ),
				__( 'URL', 'external-files-in-media-library' ),
				__( 'Category', 'external-files-in-media-library' ),
				__( 'Service', 'external-files-in-media-library' ),
				__( 'Log', 'external-files-in-media-library' ),
			),
			$separator,
			'"',
			''
		);

		// get the labels of the categories and services one time.
		$categories     = $this->get_categories();
		$service_labels = $this->get_service_labels();

		// write the entries in parts.
		$args['limit'] = 500;
		$offset        = 0;
		$count         = 0;
		do {
			// get the next part.
			$args['offset'] = $offset;
			$entries        = $this->get_entries( $args );

			// write each entry.
			foreach ( $entries as $entry ) {
				// get the labels of the categories.
				$labels = array();
				foreach ( array_filter( explode( ',', (string) ( $entry['category'] ?? '' ) ) ) as $category ) {
					$labels[] = $this->get_category_label( $category, $categories );
				}

				// get the label of the service (without "Service:", as it has its own column).
				$service = (string) ( $entry['service'] ?? '' );
				if ( ! empty( $service ) ) {
					$service = $this->get_service_label( $service, $service_labels );
				}

				// write the row.
				fputcsv(
					$handle,
					array_map(
						array( $this, 'get_csv_value' ),
						array(
							get_date_from_gmt( (string) $entry['date'] ),
							(string) $entry['state'],
							html_entity_decode( (string) $entry['url'], ENT_QUOTES | ENT_HTML5 ),
							implode( ', ', $labels ),
							$service,
							trim( html_entity_decode( wp_strip_all_tags( (string) $entry['log'] ), ENT_QUOTES | ENT_HTML5 ) ),
						)
					),
					$separator,
					'"',
					''
				);
				++$count;
			}

			// get the next part, if this part has been complete.
			$offset += $args['limit'];
			$loaded  = count( $entries );
		} while ( $loaded === $args['limit'] );

		// return the amount.
		return $count;
	}

	/**
	 * Return a value for the CSV-file, which spreadsheets do not run as formula.
	 *
	 * @param string $value The value.
	 *
	 * @return string
	 */
	private function get_csv_value( string $value ): string {
		// prefix values, which spreadsheets would interpret as formula.
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}

		// return the value.
		return $value;
	}

	/**
	 * Set the external source, whose service is used for the following entries without a detected service.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @param int $term_id The ID of the external source (0 to reset it).
	 *
	 * @return int The ID of the previous external source, to restore it afterward.
	 */
	public function set_source( int $term_id ): int {
		$previous_term_id     = $this->source_term_id;
		$this->source_term_id = $term_id;
		return $previous_term_id;
	}

	/**
	 * Return the name of the service of the external source, which is processed right now.
	 *
	 * Uses the source set via set_source(), otherwise the source of a running synchronization or import.
	 *
	 * @return string
	 */
	private function get_service_of_source(): string {
		// collect the possible external sources.
		$term_ids = array(
			$this->source_term_id,
			Synchronization::get_instance()->get_running_term_id(),
			Import::get_instance()->get_term_id(),
		);

		// use the service of the first known external source.
		foreach ( $term_ids as $term_id ) {
			// bail if no source is set.
			if ( 0 === $term_id ) {
				continue;
			}

			// get the type, which is the name of the service.
			$type = get_term_meta( $term_id, 'type', true );
			if ( is_string( $type ) && ! empty( $type ) ) {
				return $type;
			}
		}

		// return nothing.
		return '';
	}

	/**
	 * Return the categories and the service of a context as keys of the categories to debug.
	 *
	 * @param array{categories: array<int,string>, service: string} $context The context.
	 *
	 * @return array<int,string>
	 */
	private function get_context_keys( array $context ): array {
		// get the categories.
		$keys = $context['categories'];

		// add the service.
		if ( ! empty( $context['service'] ) ) {
			$keys[] = self::SERVICE_PREFIX . $context['service'];
		}

		// return the list.
		return $keys;
	}

	/**
	 * Return whether the given class matches the class or namespace of a category.
	 *
	 * @param string $class_name          The name of the class.
	 * @param string $category_class_name The name of the class or namespace (ending with a backslash) of the category.
	 *
	 * @return bool
	 */
	private function is_class_matching( string $class_name, string $category_class_name ): bool {
		// check the namespace.
		if ( str_ends_with( $category_class_name, '\\' ) ) {
			return str_starts_with( $class_name, $category_class_name );
		}

		// check the class and its parents.
		return $class_name === $category_class_name || is_a( $class_name, $category_class_name, true );
	}

	/**
	 * Return the name of the service of the given object.
	 *
	 * @param object $obj The object.
	 *
	 * @return string
	 */
	private function get_service_of_object( object $obj ): string {
		// use the name of a protocol or a service.
		if ( $obj instanceof Protocol_Base || $obj instanceof Service_Base ) {
			return $obj->get_name();
		}

		// bail if this is not an export object.
		if ( ! $obj instanceof Export_Base ) {
			return '';
		}

		// get the services of the export objects one time.
		if ( is_null( $this->export_services ) ) {
			// set the list before loading the services, as they could log something.
			$this->export_services = array();

			// collect the services with their export object.
			$export_services = array();
			foreach ( Services::get_instance()->get_services_as_objects() as $service_obj ) {
				// bail if this is not a service.
				if ( ! $service_obj instanceof Service_Base ) {
					continue;
				}

				// get the export object.
				$export_obj = $service_obj->get_export_object();

				// bail if the service does not support exports.
				if ( ! $export_obj instanceof Export_Base ) {
					continue;
				}

				// add it to the list.
				$export_services[ get_class( $export_obj ) ] = $service_obj->get_name();
			}

			// save the list.
			$this->export_services = $export_services;
		}

		// return the name of the service.
		return $this->export_services[ get_class( $obj ) ] ?? '';
	}

	/**
	 * Return log entries.
	 *
	 * @param array<string,mixed> $args {
	 *     Optional. Arguments to filter the entries.
	 *
	 *     @type string $url        Filter by URL. Empty string for no filter.
	 *     @type bool   $url_like   Whether the URL should be matched partially. Default false.
	 *     @type string $state      Filter by state. Empty string for no filter.
	 *     @type string $identifier Filter by import identifier. Empty string for no filter.
	 *     @type string $category   Filter by category (since 6.1.0). Empty string for no filter.
	 *     @type string $service    Filter by service (since 6.1.0). Empty string for no filter.
	 *     @type string $orderby    Column to order by: 'date', 'state' or 'url'. Default 'date'.
	 *     @type string $order      'ASC' or 'DESC'. Default 'DESC'.
	 *     @type int    $limit      Max amount of entries. 0 for no limit. Default 0.
	 *     @type int    $offset     Amount of entries to skip. Default 0.
	 * }
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_entries( array $args = array() ): array {
		global $wpdb;

		// get the WHERE-part with its values.
		list( $where, $values ) = $this->get_where( $args );

		// get the ORDER BY-part from a whitelist to never interpolate user input.
		$columns = array(
			'date'  => '`time`',
			'state' => '`state`',
			'url'   => '`url`',
		);
		$orderby = $columns[ $args['orderby'] ?? 'date' ] ?? '`time`';
		$order   = 'ASC' === strtoupper( (string) ( $args['order'] ?? '' ) ) ? 'ASC' : 'DESC';

		// get the columns: category and service only, if the table has them.
		$select = '`id`, `state`, `time` AS `date`, `log`, `url`';
		if ( $this->has_category_columns() ) {
			$select .= ', `category`, `service`';
		}

		// build the query.
		$sql = 'SELECT ' . $select . ' FROM ' . $wpdb->prefix . 'eml_logs WHERE ' . implode( ' AND ', $where ) . ' ORDER BY ' . $orderby . ' ' . $order . ', `id` ' . $order;

		// add the limit, if requested.
		$limit = absint( $args['limit'] ?? 0 );
		if ( $limit > 0 ) {
			$sql     .= ' LIMIT %d OFFSET %d';
			$values[] = $limit;
			$values[] = absint( $args['offset'] ?? 0 );
		}

		// run the query.
		$results = $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

		// return an empty list if the query returned nothing usable.
		if ( ! is_array( $results ) ) {
			return array();
		}

		// remove credentials in URLs of entries, which have been saved before they were removed during the saving
		// (e.g. for the table and the CSV-file, until the update has changed them in the database).
		foreach ( $results as $index => $entry ) {
			$results[ $index ]['url'] = Helper::mask_credentials_in_url( (string) $entry['url'] );
			$results[ $index ]['log'] = Helper::mask_credentials_in_text( (string) $entry['log'] );
		}

		// return the entries.
		return $results;
	}

	/**
	 * Return the amount of log entries matching the given arguments.
	 *
	 * The value is cached within WordPress-own system.
	 *
	 * @param array<string,mixed> $args The arguments, see get_entries().
	 *
	 * @return int
	 */
	public function get_entry_count( array $args = array() ): int {
		global $wpdb;

		// get the WHERE-part with its values.
		list( $where, $values ) = $this->get_where( $args );

		// build the query.
		$sql = 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'eml_logs WHERE ' . implode( ' AND ', $where );

		// get cache entities.
		$cache_key = 'efml_log_count_' . md5( Helper::get_json( $args ) );
		$count     = wp_cache_get( $cache_key, 'efml' );

		// cache the result after running the prepared query.
		if ( false === $count ) {
			$count = absint( $wpdb->get_var( $wpdb->prepare( $sql, $values ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Statement is concat above.
			wp_cache_set( $cache_key, $count, 'efml', MINUTE_IN_SECONDS );
		}

		// return the resulting count.
		return absint( $count );
	}

	/**
	 * Return the WHERE-conditions and their values for the given arguments.
	 *
	 * @param array<string,mixed> $args The arguments, see get_entries().
	 *
	 * @return array{0:array<int,string>,1:array<int,mixed>}
	 */
	private function get_where( array $args ): array {
		global $wpdb;

		// start with a neutral condition so the list is never empty.
		$where  = array( '1 = %d' );
		$values = array( 1 );

		// filter by URL: without its credentials, as they are not saved.
		if ( ! empty( $args['url'] ) ) {
			$args['url'] = Helper::mask_credentials_in_url( (string) $args['url'] );
			if ( ! empty( $args['url_like'] ) ) {
				// search for the given value and for its variant with decoded entities, as the requested value
				// could be entity-encoded by the sanitizing of the request (e.g. "&amp;" instead of "&").
				$variants   = array_unique( array( (string) $args['url'], html_entity_decode( (string) $args['url'], ENT_QUOTES | ENT_HTML5 ) ) );
				$conditions = array();
				foreach ( $variants as $variant ) {
					$conditions[] = '`url` LIKE %s';
					$values[]     = '%' . $wpdb->esc_like( $variant ) . '%';
				}
				$where[] = '( ' . implode( ' OR ', $conditions ) . ' )';
			} else {
				$where[]  = '`url` = %s';
				$values[] = (string) $args['url'];
			}
		}

		// filter by state.
		if ( ! empty( $args['state'] ) ) {
			$where[]  = '`state` = %s';
			$values[] = (string) $args['state'];
		}

		// filter by identifier.
		if ( ! empty( $args['identifier'] ) ) {
			$where[]  = '`identifier` = %s';
			$values[] = (string) $args['identifier'];
		}

		// filter by category and service, if the table has their columns.
		if ( $this->has_category_columns() ) {
			if ( ! empty( $args['category'] ) ) {
				$where[]  = 'FIND_IN_SET( %s, `category` ) > 0';
				$values[] = (string) $args['category'];
			}
			if ( ! empty( $args['service'] ) ) {
				$where[]  = '`service` = %s';
				$values[] = (string) $args['service'];
			}
		}

		// filter by the minimal ID.
		if ( ! empty( $args['min_id'] ) ) {
			$where[]  = '`id` > %d';
			$values[] = absint( $args['min_id'] );
		}

		return array( $where, $values );
	}

	/**
	 * Return logs.
	 *
	 * @deprecated 5.4.0 Use get_entries() instead.
	 *
	 * @param string $url The URL to filter for (optional).
	 * @param string $state The requested state (optional).
	 * @param string $identifier The identifier (optional).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_logs( string $url = '', string $state = '', string $identifier = '' ): array {
		return $this->get_entries(
			array(
				'url'        => $url,
				'state'      => $state,
				'identifier' => $identifier,
			)
		);
	}

	/**
	 * Cleanup log from old entries.
	 *
	 * @return void
	 * @noinspection SqlResolve
	 */
	private function clean_log(): void {
		// prevent re-entry: on a log-table error create() calls clean_log() again → infinite loop.
		static $is_running = false;
		if ( $is_running ) {
			return;
		}

		// bail on uninstalling.
		if ( defined( 'EFML_DEINSTALLATION_RUNNING' ) ) {
			return;
		}

		global $wpdb;

		// mark as running.
		$is_running = true;

		// get the max age in days, fall back to 50.
		$max_age_in_days = absint( get_option( 'efml_max_age_log_entries', 50 ) );
		if ( 0 === $max_age_in_days ) {
			$max_age_in_days = 50;
		}

		// create the cutoff in UTC, as the entries are saved in UTC too.
		$max_age = gmdate( 'Y-m-d H:i:s', (int) strtotime( '-' . $max_age_in_days . ' days' ) );

		// run the deletion.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $wpdb->prefix . 'eml_logs WHERE `time` < %s LIMIT 10000', array( $max_age ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// log if any error occurred.
		if ( ! empty( $wpdb->last_error ) ) {
			/* translators: %1$s will be replaced by a DB-error-message. */
			$this->create( sprintf( __( 'Database error: %1$s - This usually indicates that the database system of your hosting does not meet the minimum requirements of WordPress. Please contact your hosts support team for clarification.', 'external-files-in-media-library' ), '<code>' . esc_html( $wpdb->last_error ) . '</code>' ), '', 'error' );
		}

		// mark as not running anymore.
		$is_running = false;
	}

	/**
	 * Complete delete log.
	 *
	 * @return void
	 */
	public function truncate_log(): void {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . $wpdb->prefix . 'eml_logs' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

		// the IDs of new entries start at 1 again: reset the ID of the last error and the seen errors of all users, so
		// new errors are counted.
		update_option( self::OPTION_LAST_ERROR, 0, true );
		$user_ids = get_users(
			array(
				'meta_key' => $wpdb->get_blog_prefix() . self::USER_OPTION_LAST_SEEN, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'fields'   => 'ID',
			)
		);
		foreach ( $user_ids as $user_id ) {
			update_user_option( absint( $user_id ), self::USER_OPTION_LAST_SEEN, 0 );
		}
		$this->unseen_error_counts = array();
	}

	/**
	 * Delete single log entry.
	 *
	 * @param int $id The ID of the entry to delete.
	 *
	 * @return void
	 */
	public function delete_log( int $id ): void {
		// bail if id is not given.
		if ( 0 === $id ) {
			return;
		}

		// delete the entry.
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $wpdb->prefix . 'eml_logs WHERE `id` = %d', array( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Return the amount of errors in the log, which the actual user has not seen yet.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return int
	 */
	public function get_unseen_error_count(): int {
		// return the amount, if it has already been counted in this request (e.g. for the menu and the tabs).
		$user_id = get_current_user_id();
		if ( isset( $this->unseen_error_counts[ $user_id ] ) ) {
			return $this->unseen_error_counts[ $user_id ];
		}

		// count it.
		$this->unseen_error_counts[ $user_id ] = $this->count_unseen_errors();

		// return the amount.
		return $this->unseen_error_counts[ $user_id ];
	}

	/**
	 * Count the errors in the log, which the actual user has not seen yet.
	 *
	 * @return int
	 */
	private function count_unseen_errors(): int {
		// bail if no user is logged in.
		$user_id = get_current_user_id();
		if ( 0 === $user_id ) {
			return 0;
		}

		// get the ID of the last seen error (from the loaded data of the user).
		$last_seen = get_user_option( self::USER_OPTION_LAST_SEEN, $user_id );

		// start with the actual entries, if the user has never seen the log, so older errors are not counted.
		if ( false === $last_seen ) {
			$this->mark_errors_as_seen();
			return 0;
		}

		// bail without any query, if there is no newer error (e.g. on each page of the backend).
		if ( $this->get_last_error_id() <= absint( $last_seen ) ) {
			return 0;
		}

		// bail if the table does not exist.
		if ( ! Helper::is_table_available( 'eml_logs' ) ) {
			return 0;
		}

		// return the amount of newer errors.
		return $this->get_entry_count(
			array(
				'state'  => 'error',
				'min_id' => absint( $last_seen ),
			)
		);
	}

	/**
	 * Mark all errors in the log as seen by the actual user.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return void
	 */
	public function mark_errors_as_seen(): void {
		// bail if no user is logged in.
		$user_id = get_current_user_id();
		if ( 0 === $user_id ) {
			return;
		}

		// save the ID of the last error for this user on this website.
		update_user_option( $user_id, self::USER_OPTION_LAST_SEEN, $this->get_last_error_id() );

		// forget the counted amounts.
		$this->unseen_error_counts = array();
	}

	/**
	 * Return the ID of the last error in the log.
	 *
	 * It is saved as autoloaded option, if an error is logged. For logs of former versions, it is loaded from the log
	 * once.
	 *
	 * @return int
	 */
	private function get_last_error_id(): int {
		global $wpdb;

		// return the saved ID.
		$last_error_id = get_option( self::OPTION_LAST_ERROR, false );
		if ( false !== $last_error_id ) {
			return absint( $last_error_id );
		}

		// get it from the log once.
		$last_error_id = 0;
		if ( Helper::is_table_available( 'eml_logs' ) ) {
			$last_error_id = absint( $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(`id`) FROM %i WHERE `state` = %s', $wpdb->prefix . 'eml_logs', 'error' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}

		// save it as autoloaded option, if possible.
		if ( ! defined( 'EFML_DEINSTALLATION_RUNNING' ) && ! wp_installing() ) {
			add_option( self::OPTION_LAST_ERROR, $last_error_id, '', true );
		}

		// return the ID.
		return $last_error_id;
	}

	/**
	 * Add the amount of unseen errors to the menu entry of the settings.
	 *
	 * @return void
	 */
	public function add_error_count_to_menu(): void {
		global $menu, $submenu;

		// bail if the user could not see the log.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// bail if no menu is set.
		if ( ! is_array( $submenu ) ) {
			return;
		}

		// get the amount.
		$count = $this->get_unseen_error_count();

		// bail if there are no new errors.
		if ( 0 === $count ) {
			return;
		}

		// search the menu entry of the settings.
		foreach ( $submenu as $parent => $entries ) {
			if ( ! is_array( $entries ) ) {
				continue;
			}
			foreach ( $entries as $index => $entry ) {
				if ( ! isset( $entry[0], $entry[2] ) || Settings::get_instance()->get_menu_slug() !== $entry[2] ) {
					continue;
				}

				// get the marker with the amount.
				/* translators: %1$d will be replaced by a number. */
				$marker = ' <span class="awaiting-mod" title="' . esc_attr( sprintf( _n( '%1$d new error in the log', '%1$d new errors in the log', $count, 'external-files-in-media-library' ), $count ) ) . '">' . absint( $count ) . '</span>';

				// add it to the menu entry of the settings.
				$submenu[ $parent ][ $index ][0] .= $marker; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

				// add it to the parent menu entry, so it is also visible if the menu is closed.
				if ( is_array( $menu ) ) {
					foreach ( $menu as $menu_index => $menu_entry ) {
						if ( isset( $menu_entry[0], $menu_entry[2] ) && $parent === $menu_entry[2] ) {
							$menu[ $menu_index ][0] .= $marker; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
							break;
						}
					}
				}
				return;
			}
		}
	}

	/**
	 * Mark the tabs of the settings, which lead to the log ("Status" and "Logs"), if there are new errors, so their
	 * amount is shown there too (see add_error_count_style()).
	 *
	 * @param string $tab_class The CSS class of the tab.
	 * @param Tab    $tab       The tab.
	 *
	 * @return string
	 */
	public function add_error_class_to_tabs( string $tab_class, Tab $tab ): string {
		// bail if this is not a tab to the log.
		if ( ! in_array( $tab->get_name(), array( 'eml_status', 'eml_logs' ), true ) ) {
			return $tab_class;
		}

		// bail if the user could not see the log or if there are no new errors.
		if ( ! current_user_can( 'manage_options' ) || 0 === $this->get_unseen_error_count() ) {
			return $tab_class;
		}

		// add our class.
		return trim( $tab_class . ' ' . self::NEW_ERRORS_CLASS );
	}

	/**
	 * Show the amount of new errors at the marked tabs of the settings, like the amount in the menu.
	 *
	 * The amount is added as element to the tabs via script, as the titles of tabs could not contain HTML and their
	 * pseudo-elements are used by the views of the settings (e.g. for the marker of the active tab in the DataView).
	 * The script also marks tabs, which the DataView renders later.
	 *
	 * @return void
	 */
	public function add_error_count_style(): void {
		// bail if this is not the settings page of this plugin.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof WP_Screen || ! str_ends_with( $screen->id, '_page_' . Settings::get_instance()->get_menu_slug() ) ) {
			return;
		}

		// bail if the user could not see the log.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// get the amount.
		$count = $this->get_unseen_error_count();

		// bail if there are no new errors.
		if ( 0 === $count ) {
			return;
		}

		// get the text for the title and for screen readers.
		/* translators: %1$d will be replaced by a number. */
		$label = sprintf( _n( '%1$d new error in the log', '%1$d new errors in the log', $count, 'external-files-in-media-library' ), $count );

		// output the style of the marker (the colors and the form of the marker in the menu) and the script, which adds it.
		?>
		<style>
			.efml-new-errors-count {
				display: inline-block;
				box-sizing: border-box;
				min-width: 18px;
				height: 18px;
				margin: 0 0 0 6px;
				padding: 0 5px;
				border-radius: 9px;
				background-color: #d63638;
				color: #fff;
				font-size: 11px;
				font-weight: 400;
				line-height: 18px;
				text-align: center;
				vertical-align: middle;
			}
		</style>
		<script>
			( function () {
				const count = <?php echo absint( $count ); ?>;
				const label = <?php echo wp_json_encode( $label ); ?>;
				const mark = function () {
					document.querySelectorAll( '.<?php echo esc_js( self::NEW_ERRORS_CLASS ); ?>' ).forEach( function ( tab ) {
						if ( tab.querySelector( '.efml-new-errors-count' ) ) {
							return;
						}
						const marker = document.createElement( 'span' );
						marker.className = 'efml-new-errors-count';
						marker.textContent = String( count );
						marker.title = label;
						marker.setAttribute( 'aria-label', label );
						( tab.querySelector( '.esfw-tab-title' ) || tab ).appendChild( marker );
					} );
				};
				document.addEventListener( 'DOMContentLoaded', function () {
					mark();
					new MutationObserver( mark ).observe( document.body, { childList: true, subtree: true } );
				} );
			} )();
		</script>
		<?php
	}

	/**
	 * Show the active debug mode in the admin bar.
	 *
	 * @param WP_Admin_Bar $admin_bar The admin bar object.
	 *
	 * @return void
	 */
	public function add_debug_to_admin_bar( WP_Admin_Bar $admin_bar ): void {
		// bail if the user could not see the log.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// bail if the debug mode is not active.
		if ( ! $this->is_debug() ) {
			return;
		}

		// get the title with the remaining time.
		$title    = __( 'External files: Debug', 'external-files-in-media-library' );
		$off_time = $this->get_auto_off_time();
		if ( $off_time > 0 ) {
			/* translators: %1$s will be replaced by a duration (e.g. "18 hours"). */
			$title .= ' (' . sprintf( __( 'still %1$s', 'external-files-in-media-library' ), human_time_diff( time(), $off_time ) ) . ')';
		}

		// add the entry.
		$admin_bar->add_menu(
			array(
				'id'     => 'efml-debug',
				'parent' => null,
				'group'  => null,
				'title'  => esc_html( $title ),
				'href'   => $this->get_debug_settings_url(),
				'meta'   => array(
					'title' => $this->get_status_text(),
				),
			)
		);

		// add the link to the log.
		$admin_bar->add_menu(
			array(
				'id'     => 'efml-debug-log',
				'parent' => 'efml-debug',
				'title'  => esc_html__( 'Show log', 'external-files-in-media-library' ),
				'href'   => Helper::get_log_url(),
			)
		);

		// add the link to the settings.
		$admin_bar->add_menu(
			array(
				'id'     => 'efml-debug-settings',
				'parent' => 'efml-debug',
				'title'  => esc_html__( 'Settings for the debug mode', 'external-files-in-media-library' ),
				'href'   => $this->get_debug_settings_url(),
			)
		);
	}

	/**
	 * Return the URL of the settings of the debug mode.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return string
	 */
	public function get_debug_settings_url(): string {
		return Settings::get_instance()->get_url( 'eml_advanced', 'eml_advanced_debug' );
	}

	/**
	 * Return the status of the debug mode as text.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return string
	 */
	public function get_status_text(): string {
		// show that only errors are logged, if the debug mode is disabled.
		if ( ! $this->is_debug() ) {
			return __( 'The debug mode is disabled: only errors and the results of imports, synchronizations and exports are logged.', 'external-files-in-media-library' );
		}

		// get the chosen categories with their labels.
		$debug_categories = $this->get_debug_categories();
		$labels           = array();
		if ( ! empty( $debug_categories ) ) {
			$categories = $this->get_categories();
			foreach ( $debug_categories as $category ) {
				$labels[] = $categories[ $category ] ?? $category;
			}
		}

		// create the text.
		$text = empty( $labels ) ? __( 'The debug mode is active: everything is logged.', 'external-files-in-media-library' ) : sprintf( /* translators: %1$s will be replaced by a list of categories. */ __( 'The debug mode is active for: %1$s. Errors are logged in any case.', 'external-files-in-media-library' ), implode( ', ', $labels ) );

		// add the time, when the debug mode will be disabled.
		$off_time = $this->get_auto_off_time();
		if ( $off_time > 0 ) {
			/* translators: %1$s will be replaced by a date and time. */
			$text .= ' ' . sprintf( __( 'It will be disabled automatically on %1$s.', 'external-files-in-media-library' ), Helper::get_format_date_time( gmdate( 'Y-m-d H:i:s', $off_time ) ) );
		} elseif ( Helper::is_development_mode() ) {
			$text .= ' ' . __( 'It is not disabled automatically, as WordPress uses the development mode.', 'external-files-in-media-library' );
		}

		// return the resulting text.
		return $text;
	}
}
