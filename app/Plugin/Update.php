<?php
/**
 * File for handling updates of this plugin.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Crypt;
use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\ExportDialog;
use ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Queue;
use ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Sync_Subdirectories;
use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\File_Types;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\ImportDialog;
use ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs;
use ExternalFilesInMediaLibrary\ExternalFiles\Media_Dialog;
use ExternalFilesInMediaLibrary\ExternalFiles\Proxy;
use ExternalFilesInMediaLibrary\ExternalFiles\Sync_Preview;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing;
use ExternalFilesInMediaLibrary\Plugin\Schedules\Check_Files;
use ExternalFilesInMediaLibrary\Services\DropBox;
use ExternalFilesInMediaLibrary\Services\Services;
use WP_Term_Query;

/**
 * Helper-function for updates of this plugin.
 */
class Update {
	/**
	 * Name of the event in WP-Cron, which continues the migration of the metadata of external files.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 */
	public const CRON_METADATA_FILE = 'efml_update_metadata_file';

	/**
	 * Name of the option with the last attachment ID, whose metadata has been migrated (only while it runs).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 */
	public const OPTION_METADATA_FILE = 'efml_update_metadata_file_last_id';

	/**
	 * Name of the event in WP-Cron, which continues the removal of credentials in URLs of the log.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 */
	public const CRON_LOG_CREDENTIALS = 'efml_update_log_credentials';

	/**
	 * Name of the option with the last ID of a log entry, whose URLs have been checked (only while it runs).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 */
	public const OPTION_LOG_CREDENTIALS = 'efml_update_log_credentials_last_id';

	/**
	 * Name of the event in WP-Cron, which continues the search for external files with the same name.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 */
	public const CRON_PROXY_NAMES = 'efml_update_proxy_names';

	/**
	 * Name of the option with the last attachment ID, whose name has been checked (only while it runs).
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 */
	public const OPTION_PROXY_NAMES = 'efml_update_proxy_names_last_id';

	/**
	 * Name of the event in WP-Cron, which continues the conversion of the credentials of version 4.0.0 or older.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 */
	public const CRON_OLD_CREDENTIALS = 'efml_update_old_credentials';

	/**
	 * Name of the option with the last attachment ID, whose old credentials have been checked (only while it runs).
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 */
	public const OPTION_OLD_CREDENTIALS = 'efml_update_old_credentials_last_id';

	/**
	 * Instance of this object.
	 *
	 * @var ?Update
	 */
	private static ?Update $instance = null;

	/**
	 * Constructor for Init-Handler.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning of this object.
	 *
	 * @return void
	 */
	private function __clone() { }

	/**
	 * Return instance of this object as singleton.
	 *
	 * @return Update
	 */
	public static function get_instance(): Update {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize the Updater.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'init', array( $this, 'run' ), 20 );
		add_action( self::CRON_METADATA_FILE, array( $this, 'continue_metadata_file_migration' ) );
		add_action( self::CRON_LOG_CREDENTIALS, array( $this, 'continue_log_credentials_removal' ) );
		add_action( self::CRON_PROXY_NAMES, array( $this, 'continue_proxy_names_check' ) );
		add_action( self::CRON_OLD_CREDENTIALS, array( $this, 'continue_old_credentials_conversion' ) );
	}

	/**
	 * Run check for updates.
	 *
	 * The hook "init" calls it without a version: then the version of the actual files of this plugin is used. Tests
	 * give the version, as the files of the repository have no version number.
	 *
	 * @param string $installed_plugin_version The installed version (optional, only for tests).
	 *
	 * @return void
	 */
	public function run( string $installed_plugin_version = '' ): void {
		// bail during uninstallation.
		if ( defined( 'EFML_DEINSTALLATION_RUNNING' ) ) {
			return;
		}

		// get installed plugin-version (version of the actual files in this plugin).
		if ( '' === $installed_plugin_version ) {
			$installed_plugin_version = EFML_PLUGIN_VERSION;
		}

		// get db-version (version, which was last installed).
		$db_plugin_version = get_option( 'efmlVersion', '1.0.0' );

		// bail if version is not a string.
		if ( ! is_string( $db_plugin_version ) ) {
			return;
		}

		// compare version if we are not in development-mode.
		if ( ! Helper::is_development_mode() && version_compare( $installed_plugin_version, $db_plugin_version, '>' ) ) {
			if ( ! defined( 'EFML_UPDATE_RUNNING' ) ) {
				define( 'EFML_UPDATE_RUNNING', 1 );
			}

			// save the setting for requests to private networks for a website, on which this plugin runs for the first
			// time (e.g. a website of a multisite, where it is active for the network), before the settings get their
			// default values below.
			Install::get_instance()->disable_private_networks_for_new_installation();

			if ( version_compare( $db_plugin_version, '2.0.0', '<' ) ) {
				$this->version200();
			}
			if ( version_compare( $db_plugin_version, '2.0.1', '<' ) ) {
				$this->version201();
			}
			if ( version_compare( $db_plugin_version, '3.0.0', '<' ) ) {
				$this->version300();
			}
			if ( version_compare( $db_plugin_version, '4.0.0', '<' ) ) {
				$this->version400();
			}
			if ( version_compare( $db_plugin_version, '5.0.0', '<' ) ) {
				$this->version500();
			}
			if ( version_compare( $db_plugin_version, '5.2.0', '<' ) ) {
				$this->version520();
			}
			if ( version_compare( $db_plugin_version, '5.2.3', '<' ) ) {
				$this->version523();
			}
			if ( version_compare( $db_plugin_version, '5.4.0', '<' ) ) {
				$this->version540();
			}
			if ( version_compare( $db_plugin_version, '5.5.1', '<' ) ) {
				$this->version551();
			}
			if ( version_compare( $db_plugin_version, '6.0.0', '<' ) ) {
				$this->version570();
			}
			if ( version_compare( $db_plugin_version, '6.1.0', '<' ) ) {
				$this->version610();
			}
			if ( version_compare( $db_plugin_version, '6.2.0', '<' ) ) {
				$this->version620();
			}
			if ( version_compare( $db_plugin_version, '7.0.0', '<' ) ) {
				$this->version700();
			}

			// install the schedules, which are new in this version (or have been missing).
			Schedules::get_instance()->create_schedules();

			// save new plugin-version in the DB.
			update_option( 'efmlVersion', $installed_plugin_version );
		}
	}

	/**
	 * To run on the update to version 2.0.0 or newer.
	 *
	 * @return void
	 */
	private function version200(): void {
		if ( ! get_option( 'efmlVersion', false ) ) {
			// add option for the version of this plugin.
			add_option( 'efmlVersion', '', '', true );
		}

		// run the same tasks for all settings as if we activate the plugin.
		Settings::get_instance()->activation();
	}

	/**
	 * To run on the update to version 2.0.1 or newer.
	 *
	 * @return void
	 */
	private function version201(): void {
		// get the configured roles.
		$roles = get_option( 'eml_allowed_roles' );

		// check for an array.
		if ( ! is_array( $roles ) ) {
			$roles = array();
		}

		// if list is empty, set the defaults.
		if ( empty( $roles ) ) {
			$roles = array( 'administrator', 'editor' );
			update_option( 'eml_allowed_roles', $roles );
		}

		// set capabilities.
		Roles::get_instance()->set( $roles, EFML_CAP_NAME );
	}

	/**
	 * To run on the update to version 3.0.0 or newer.
	 *
	 * @return void
	 */
	private function version300(): void {
		// update database-table for logs.
		Log::get_instance()->install();

		// update database-table for queues.
		Queue::get_instance()->install();

		// set the proxy marker for all files where proxy is enabled.
		foreach ( Files::get_instance()->get_files() as $external_file_obj ) {
			// bail if proxy is not enabled for this file.
			if ( ! $external_file_obj->get_file_type_obj()->is_proxy_enabled() ) {
				continue;
			}

			// add the post meta for proxy time.
			update_post_meta( $external_file_obj->get_id(), 'eml_proxied', time() );
		}

		// flush rewrite rules.
		Proxy::get_instance()->set_refresh();
	}

	/**
	 * To run on the update to version 4.0.0 or newer.
	 *
	 * @return void
	 */
	private function version400(): void {
		/**
		 * Update the interval name for file check.
		 */
		// get the file check schedule object.
		$file_check_event_obj = new Check_Files();

		// get the new interval name.
		$interval_name = Helper::map_old_to_new_interval( $file_check_event_obj->get_interval() );

		// save it in setting.
		update_option( 'eml_check_interval', $interval_name );

		// set the new interval.
		$file_check_event_obj->set_interval( $interval_name );

		// reinstall the event.
		$file_check_event_obj->reset();

		/**
		 * Update the interval name for the queue.
		 */
		// get the queue schedule object.
		$queue_event_obj = new Schedules\Queue();

		// get the new interval name.
		$interval_name = Helper::map_old_to_new_interval( $queue_event_obj->get_interval() );

		// save it in setting.
		update_option( 'eml_queue_interval', $interval_name );

		// set the new interval.
		$queue_event_obj->set_interval( $interval_name );

		// reinstall the event.
		$queue_event_obj->reset();
	}

	/**
	 * To run on the update to version 5.0.0 or newer.
	 *
	 * @return void
	 */
	public function version500(): void {
		// convert the credentials of the external sources, before anything reads them with the new key.
		$this->convert_old_credentials_of_sources();

		// enable file hiding.
		update_option( 'eml_directory_listing_hide_not_supported_file_types', 1 );

		// remove not used options.
		delete_option( 'eml_import_errors' );
		delete_option( 'eml_import_files' );
		delete_option( 'eml_import_url_count' );
		delete_option( 'eml_import_url_max' );
		delete_option( 'eml_import_running' );
		delete_option( 'eml_import_title' );

		// update database-table for logs.
		Log::get_instance()->install();

		// update database-table for queues.
		Queue::get_instance()->install();

		// set new options.
		update_option( 'eml_user_settings', 1 );
		update_option( 'eml_import_extensions', ImportDialog::get_instance()->get_default_extensions() );
		update_option( 'eml_export_extensions', ExportDialog::get_instance()->get_default_extensions() );

		// migrate the image proxy setting.
		update_option( 'eml_images_proxy', get_option( 'eml_proxy' ) );
		update_option( 'eml_images_proxy_max_age', get_option( 'eml_proxy_max_age' ) );

		// loop through all saved external sources and add their path meta.
		foreach ( Directory_Listing::get_instance()->get_external_sources() as $term ) {
			update_term_meta( $term->term_id, 'path', $term->name );
		}

		// init the main settings.
		Settings::get_instance()->add_settings();

		// initiate the services.
		Services::get_instance()->init_services();

		// initiate the settings for roles.
		Roles::get_instance()->add_settings();

		// initiate the directory listing settings.
		Directory_Listing::get_instance()->add_settings();

		// add the file types settings.
		File_Types::get_instance()->add_settings();

		// trigger the capability settings.
		Roles::get_instance()->trigger_update();

		// set configured capabilities.
		Roles::get_instance()->install();

		// flush rewrite rules.
		Proxy::get_instance()->set_refresh();

		// run the same tasks for all settings as if we activate the plugin.
		Settings::get_instance()->activation();

		// set caching options.
		add_option( 'efml_directory_listing_used', 0, '', true );
	}

	/**
	 * To run on the update to version 5.2.0 or newer.
	 *
	 * @return void
	 */
	private function version520(): void {
		// get the proxy object.
		$proxy = Proxy::get_instance();

		// get the proxy cache path.
		$path = $proxy->get_cache_directory();

		// secure it.
		$proxy->secure_cache_directory( $path );
	}

	/**
	 * To run on the update to version 5.2.3 or newer.
	 *
	 * @return void
	 */
	private function version523(): void {
		// get the global Dropbox token.
		$data = get_option( 'efml_dropbox_access_tokens', array() );

		// bail if it is not saved as array, as versions before 5.2.3 have done it: it is empty or encrypted already
		// (e.g. if this update has run before, but the request has ended before the new version has been saved).
		if ( empty( $data ) || ! is_array( $data ) ) {
			return;
		}

		// encrypt it.
		update_option( 'efml_dropbox_access_tokens', Crypt::get_instance()->encrypt( Helper::get_json( $data ), DropBox::ACCESS_TOKENS_OPTION_CONTEXT ) );
	}

	/**
	 * To run on the update to version 5.4.0 or newer.
	 *
	 * @return void
	 */
	private function version540(): void {
		global $wpdb;

		// update the table structure.
		Log::get_instance()->install();

		// remove the obsolete unique key on the primary column, if it still exists.
		$index = $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM ' . $wpdb->prefix . 'eml_logs WHERE Key_name = %s', array( 'id' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( ! is_null( $index ) ) {
			$wpdb->query( 'ALTER TABLE ' . $wpdb->prefix . 'eml_logs DROP INDEX `id`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}

		// get the terms with set interval as < 5.4.0 has it done.
		$query      = array(
			'taxonomy'     => Taxonomy::get_instance()->get_name(),
			'hide_empty'   => false,
			'count'        => false,
			'meta_key'     => 'interval', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Filter for meta.
			'meta_compare' => 'EXISTS',
			'fields'       => 'ids',
		);
		$sync_terms = new WP_Term_Query( $query );

		// bail if no terms could be loaded.
		if ( is_array( $sync_terms->terms ) ) { // @phpstan-ignore function.alreadyNarrowedType
			// update their settings.
			foreach ( $sync_terms->terms as $term_id ) {
				// get the schedule object for this term.
				$schedule_obj = Synchronization::get_instance()->get_schedule_by_term_id( $term_id );

				// bail if this term does not have a schedule.
				if ( ! $schedule_obj instanceof Schedules\Synchronization ) {
					continue;
				}

				// set the new state.
				update_term_meta( $term_id, 'sync', 1 );
			}
		}
	}

	/**
	 * To run on the update to version 5.5.1 or newer.
	 *
	 * @return void
	 */
	private function version551(): void {
		global $wpdb;

		// get all queue entries, which contain HTML entities.
		$entries = $wpdb->get_results( $wpdb->prepare( 'SELECT `id`, `url` FROM %i WHERE `url` LIKE %s', array( $wpdb->prefix . 'eml_queue', '%&%;%' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// bail if no entries found.
		if ( empty( $entries ) ) {
			return;
		}

		foreach ( $entries as $entry ) {
			// only change URLs with real HTML entities like "&auml;", "&#039;" or "&#x27;".
			if ( ! preg_match( '/&(#\d+|#x[0-9a-f]+|[a-z][a-z0-9]+);/i', $entry['url'] ) ) {
				continue;
			}

			// decode the URL.
			$url = html_entity_decode( $entry['url'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );

			// bail if nothing changed.
			if ( $url === $entry['url'] ) {
				continue;
			}

			// if the decoded URL is already in the queue, remove the broken entry.
			$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT `id` FROM %i WHERE `url` = %s', array( $wpdb->prefix . 'eml_queue', $url ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $exists ) {
				$wpdb->delete( $wpdb->prefix . 'eml_queue', array( 'id' => absint( $entry['id'] ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				continue;
			}

			// save the decoded URL and give it a new chance (also entries with state "error").
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prefix . 'eml_queue',
				array(
					'url'   => $url,
					'state' => 'new',
				),
				array( 'id' => absint( $entry['id'] ) )
			);
		}
	}

	/**
	 * To run on the update to version 6.0.0 or newer.
	 *
	 * @return void
	 */
	private function version570(): void {
		// update the table structure of the queue for the export of files and the import runs.
		Queue::get_instance()->install();

		// install the table for the import runs.
		Import_Runs::get_instance()->install();
	}

	/**
	 * To run on the update to version 6.1.0 or newer.
	 *
	 * @return void
	 */
	private function version610(): void {
		// save the central media library of older versions as first group of the network.
		if ( is_multisite() && false === get_site_option( \ExternalFilesInMediaLibrary\Plugin\Network\Media_Library::OPTION_GROUPS, false ) ) {
			$groups = \ExternalFilesInMediaLibrary\Plugin\Network\Media_Library::get_instance()->get_groups();
			if ( ! empty( $groups ) ) {
				\ExternalFilesInMediaLibrary\Plugin\Network\Media_Library::get_instance()->set_groups( $groups );
			}
		}

		// save the origin of the files in the central media library of the network, which have been exported before.
		// It runs once for the whole network and is continued via cron, if necessary.
		if ( is_multisite() && ( 0 === absint( get_site_option( 'efml_network_origins_migrated', 0 ) ) || 0 === absint( get_site_option( 'efml_network_file_info_migrated', 0 ) ) ) ) {
			\ExternalFilesInMediaLibrary\Plugin\Network\Propagation::get_instance()->run_migration( 5 );
		}

		// save the use of subdirectories on the external sources, whose service has used them since ever.
		$this->migrate_subdirectories_setting();

		// give the roles the capability for the functions in the media dialog (new in this version).
		$this->add_media_dialog_capability();

		// add the columns for the category and the service to the log.
		Log::get_instance()->install();

		// use the former log mode for the new debug mode.
		$this->migrate_log_mode();

		// keep the export of a central media library disabled, as it has not been used before this version.
		$this->keep_export_of_central_media_library();
	}

	/**
	 * To run on the update to version 6.2.0 or newer.
	 *
	 * @return void
	 */
	private function version620(): void {
		// remove the URLs on the external sources from the metadata of external files (continued via WP-Cron, if
		// it does not fit into this request).
		$this->migrate_metadata_file( 10 );

		// remove the credentials in URLs of the log (continued via WP-Cron, if it does not fit into this request).
		$this->remove_credentials_from_log( 5 );

		// use the address of the existing file for uploads of this website, which have been linked to a file with the
		// same content in the central media library: they got the address in the subdirectory of this website.
		$this->fix_addresses_of_linked_uploads();

		// give the roles the capabilities of their settings for external sources: they have been set only, if the
		// settings have been saved once (e.g. the default roles could not delete external sources).
		foreach ( Directory_Listing::SOURCE_PERMISSION_SETTINGS as $option ) {
			$roles = get_option( $option );
			if ( is_array( $roles ) ) {
				Directory_Listing::get_instance()->set_capabilities( array_values( array_map( 'strval', $roles ) ), array(), $option );
			}
		}
	}

	/**
	 * To run on the update to version 7.0.0 or newer.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @return void
	 */
	private function version700(): void {
		// create the rewrite rules again with the changed rule of the proxy: WordPress does it, when it needs them.
		delete_option( 'rewrite_rules' );

		// use own directories in the URLs of the proxy for files with the same name (continued via WP-Cron, if it does
		// not fit into this request).
		$this->check_proxy_names( 10 );

		// convert the credentials saved by version 4.0.0 or older, also on websites, which have already been updated
		// from these versions (continued via WP-Cron, if it does not fit into this request).
		$this->convert_old_credentials_of_sources();
		$this->convert_old_credentials_of_files( 10 );

		// add the capability for the preview of synchronizations.
		$this->add_sync_preview_capability();

		// keep the export of external sources as JSON, which was always available before, if nothing is chosen yet.
		if ( false === get_option( Directory_Listing::OPTION_ACTIONS, false ) ) {
			update_option( Directory_Listing::OPTION_ACTIONS, array( 'export' => 1 ) );
		}

		// use the settings for emails after synchronizations as notifications.
		$this->convert_sync_email();
	}

	/**
	 * Use the email address, which has been saved for synchronizations, for the notifications.
	 *
	 * Without a saved address, emails are still only sent to the addresses of single external sources.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @return void
	 */
	private function convert_sync_email(): void {
		// get the saved address.
		$email = get_option( 'email_sync_email', '' );

		// use it, if it is valid.
		if ( is_string( $email ) && is_email( $email ) ) {
			update_option( Notifications::OPTION_EMAIL, $email );

			// enable the emails, if they have been enabled.
			if ( in_array( 'email', (array) get_option( 'eml_sync_extensions', array() ), true ) ) {
				update_option( Notifications::get_instance()->get_option_name( 'sync_completed', 'email' ), 1 );
			}
		}

		// remove the old setting.
		delete_option( 'email_sync_email' );
	}

	/**
	 * Use an own directory in the URL of the proxy for external files, whose name is already used by an older file.
	 *
	 * If the time is not sufficient, the check is continued via WP-Cron. It could run again at any time.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $time_limit The time in seconds for this part.
	 *
	 * @return bool True if the check is complete.
	 */
	public function check_proxy_names( int $time_limit = 20 ): bool {
		global $wpdb;

		// get the time until which this part could run.
		$deadline = microtime( true ) + $time_limit;

		// get the last checked attachment ID.
		$last_id = absint( get_option( self::OPTION_PROXY_NAMES, 0 ) );

		// get the files, whose name is also used by an older file with another URL.
		$limit = 500;
		do {
			$rows = Helper::get_db_results( $wpdb->get_results( $wpdb->prepare( 'SELECT p.`ID`, u.`meta_value` AS `url`, f.`meta_value` AS `first_url` FROM %i AS p INNER JOIN %i AS u ON u.`post_id` = p.`ID` AND u.`meta_key` = %s INNER JOIN ( SELECT MD5( n.`post_title` ) AS `hash`, MIN( n.`ID` ) AS `first_id` FROM %i AS n INNER JOIN %i AS m ON m.`post_id` = n.`ID` AND m.`meta_key` = %s WHERE n.`post_type` = %s AND n.`post_title` <> %s GROUP BY MD5( n.`post_title` ) HAVING COUNT(*) > 1 ) AS g ON g.`hash` = MD5( p.`post_title` ) INNER JOIN %i AS f ON f.`post_id` = g.`first_id` AND f.`meta_key` = %s WHERE p.`post_type` = %s AND p.`ID` > %d AND p.`ID` <> g.`first_id` ORDER BY p.`ID` ASC LIMIT %d', array( $wpdb->posts, $wpdb->postmeta, EFML_POST_META_URL, $wpdb->posts, $wpdb->postmeta, EFML_POST_META_URL, 'attachment', '', $wpdb->postmeta, EFML_POST_META_URL, 'attachment', $last_id, $limit ) ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

			foreach ( $rows as $row ) {
				// continue later, if the time is over.
				if ( microtime( true ) >= $deadline ) {
					update_option( self::OPTION_PROXY_NAMES, $last_id, false );
					if ( ! wp_next_scheduled( self::CRON_PROXY_NAMES ) ) {
						wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_PROXY_NAMES );
					}
					return false;
				}

				// remember the position.
				$last_id = absint( $row['ID'] );

				// use the directory, if both files are not the same external file (e.g. as translation).
				if ( $row['url'] !== $row['first_url'] && ! Proxy::get_instance()->has_directory( $last_id ) ) {
					Proxy::get_instance()->add_directory( $last_id );
				}
			}
			$found = count( $rows );
		} while ( $limit === $found );

		// the check is complete.
		delete_option( self::OPTION_PROXY_NAMES );
		wp_clear_scheduled_hook( self::CRON_PROXY_NAMES );
		return true;
	}

	/**
	 * Continue the check of the names of external files via WP-Cron.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @return void
	 */
	public function continue_proxy_names_check(): void {
		$this->check_proxy_names();
	}

	/**
	 * Use the address of the existing file in the central media library for the uploads of the actual website, which
	 * have been linked to it as file with the same content.
	 *
	 * Versions before 6.2.0 used the address of wp_get_attachment_url() for them, which is the address in the
	 * subdirectory of the website for files of the main website (e.g. "/website/wp-content/uploads/…"): the websites
	 * could not load these files.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @return void
	 */
	private function fix_addresses_of_linked_uploads(): void {
		global $wpdb;

		// bail if this is not a website, which uses a central media library.
		if ( ! is_multisite() ) {
			return;
		}
		$media_library = \ExternalFilesInMediaLibrary\Plugin\Network\Media_Library::get_instance();
		$blog_id       = get_current_blog_id();
		$central       = $media_library->get_central_for( $blog_id );
		if ( 0 === $central || $central === $blog_id ) {
			return;
		}

		// get the linked uploads with the ID of their file in the central media library.
		$rows = Helper::get_db_results( $wpdb->get_results( $wpdb->prepare( 'SELECT l.`post_id`, c.`meta_value` AS `central_id` FROM %i AS l INNER JOIN %i AS c ON c.`post_id` = l.`post_id` AND c.`meta_key` = %s WHERE l.`meta_key` = %s AND l.`meta_value` = %s', array( $wpdb->postmeta, $wpdb->postmeta, $media_library::META_CENTRAL_ID, $media_library::META_LINKED, '1' ) ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// bail without linked uploads.
		if ( empty( $rows ) ) {
			return;
		}

		// get the addresses of their files in the central media library.
		$urls = array();
		switch_to_blog( $central );
		foreach ( $rows as $row ) {
			$central_id = absint( $row['central_id'] );
			if ( ! isset( $urls[ $central_id ] ) && 'attachment' === get_post_type( $central_id ) ) {
				$urls[ $central_id ] = $media_library->get_file_url( $central_id );
			}
		}
		restore_current_blog();

		// use them (the copies with the actual address stay unchanged).
		foreach ( $rows as $row ) {
			$central_id = absint( $row['central_id'] );
			if ( ! empty( $urls[ $central_id ] ) ) {
				$media_library->repoint_copy( absint( $row['post_id'] ), $central_id, $central_id, $urls[ $central_id ] );
			}
		}
	}

	/**
	 * Remove the credentials in the URLs of the saved log entries (e.g. "ftp://user:password@example.com/").
	 *
	 * Versions before 6.2.0 saved them in the log. If the time is not sufficient, the removal is continued via
	 * WP-Cron. It could run again at any time, entries without credentials stay unchanged.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param int $time_limit The time in seconds for this part.
	 *
	 * @return bool True if the removal is complete.
	 */
	public function remove_credentials_from_log( int $time_limit = 20 ): bool {
		global $wpdb;

		// bail if the table of the log does not exist.
		if ( ! Helper::is_table_available( 'eml_logs' ) ) {
			delete_option( self::OPTION_LOG_CREDENTIALS );
			wp_clear_scheduled_hook( self::CRON_LOG_CREDENTIALS );
			return true;
		}

		// get the time until which this part could run.
		$deadline = microtime( true ) + $time_limit;

		// get the last checked ID.
		$last_id = absint( get_option( self::OPTION_LOG_CREDENTIALS, 0 ) );

		// search the entries, which could contain a URL with credentials (checked exactly below).
		$pattern = '%' . $wpdb->esc_like( '://' ) . '%' . $wpdb->esc_like( '@' ) . '%';
		$limit   = 100;
		do {
			$entries = $wpdb->get_results( $wpdb->prepare( 'SELECT `id`, `log`, `url` FROM %i WHERE `id` > %d AND ( `url` LIKE %s OR `log` LIKE %s ) ORDER BY `id` ASC LIMIT %d', array( $wpdb->prefix . 'eml_logs', $last_id, $pattern, $pattern, $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( ! is_array( $entries ) ) {
				$entries = array();
			}

			foreach ( $entries as $entry ) {
				// continue later, if the time is over.
				if ( microtime( true ) >= $deadline ) {
					update_option( self::OPTION_LOG_CREDENTIALS, $last_id, false );
					if ( ! wp_next_scheduled( self::CRON_LOG_CREDENTIALS ) ) {
						wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_LOG_CREDENTIALS );
					}
					return false;
				}

				// remember the position.
				$last_id = absint( $entry['id'] );

				// remove the credentials and save the entry, if it has been changed.
				$data = array(
					'url' => Helper::mask_credentials_in_url( (string) $entry['url'] ),
					'log' => Helper::mask_credentials_in_text( (string) $entry['log'] ),
				);
				if ( $data['url'] !== $entry['url'] || $data['log'] !== $entry['log'] ) {
					$wpdb->update( $wpdb->prefix . 'eml_logs', $data, array( 'id' => $last_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				}
			}
			$found = count( $entries );
		} while ( $limit === $found );

		// the removal is complete.
		delete_option( self::OPTION_LOG_CREDENTIALS );
		wp_clear_scheduled_hook( self::CRON_LOG_CREDENTIALS );
		return true;
	}

	/**
	 * Continue the removal of credentials in URLs of the log via WP-Cron.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @return void
	 */
	public function continue_log_credentials_removal(): void {
		$this->remove_credentials_from_log();
	}

	/**
	 * Replace the URL on the external source in the entry "file" of the metadata of external files by the URL,
	 * which this website uses for them (e.g. the URL of the proxy).
	 *
	 * Versions before 6.2.0 saved the URL on the external source there, which is part of public outputs (e.g.
	 * "media_details" in the REST API). Until the migration is complete, the metadata is changed during its output
	 * (see Files::get_attachment_metadata()). The metadata is saved without the hooks of WordPress, as nothing else
	 * changes for the file. If the time is not sufficient, the migration is continued via WP-Cron.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param int $time_limit The time in seconds for this part of the migration.
	 *
	 * @return bool True if the migration is complete.
	 */
	public function migrate_metadata_file( int $time_limit = 20 ): bool {
		global $wpdb;

		// get the time until which this part could run.
		$deadline = microtime( true ) + $time_limit;

		// get the last migrated attachment ID.
		$last_id = absint( get_option( self::OPTION_METADATA_FILE, 0 ) );

		// get the files object.
		$files_obj = Files::get_instance();

		// search the metadata of external files with a URL (also in their sizes, the URL is checked below).
		$pattern = '%' . $wpdb->esc_like( '"file";s:' ) . '%' . $wpdb->esc_like( '://' ) . '%';
		$limit   = 100;
		do {
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT m.`post_id` FROM %i m INNER JOIN %i u ON u.`post_id` = m.`post_id` AND u.`meta_key` = %s WHERE m.`meta_key` = %s AND m.`post_id` > %d AND m.`meta_value` LIKE %s ORDER BY m.`post_id` ASC LIMIT %d', array( $wpdb->postmeta, $wpdb->postmeta, EFML_POST_META_URL, '_wp_attachment_metadata', $last_id, $pattern, $limit ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

			foreach ( $ids as $attachment_id ) {
				// continue later, if the time is over.
				if ( microtime( true ) >= $deadline ) {
					update_option( self::OPTION_METADATA_FILE, $last_id, false );
					if ( ! wp_next_scheduled( self::CRON_METADATA_FILE ) ) {
						wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_METADATA_FILE );
					}
					return false;
				}

				// remember the position.
				$last_id = absint( $attachment_id );

				// get the saved metadata.
				$metadata = get_post_meta( $last_id, '_wp_attachment_metadata', true );
				if ( ! is_array( $metadata ) ) {
					continue;
				}

				// replace the URL and save the changed metadata.
				$changed = $files_obj->replace_external_url_in_metadata( $metadata, $last_id );
				if ( $changed !== $metadata ) {
					update_post_meta( $last_id, '_wp_attachment_metadata', $changed );
				}
			}
			$found = count( $ids );
		} while ( $limit === $found );

		// the migration is complete.
		delete_option( self::OPTION_METADATA_FILE );
		wp_clear_scheduled_hook( self::CRON_METADATA_FILE );
		return true;
	}

	/**
	 * Continue the migration of the metadata of external files via WP-Cron.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @return void
	 */
	public function continue_metadata_file_migration(): void {
		$this->migrate_metadata_file();
	}

	/**
	 * Plan the events to continue the migration of the metadata and the removal of credentials in URLs of the log
	 * again, if they are not complete (e.g. after the activation of this plugin).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @return void
	 */
	public function resume_metadata_file_migration(): void {
		// plan the event of the removal of credentials in URLs of the log, if it waits.
		if ( false !== get_option( self::OPTION_LOG_CREDENTIALS, false ) && ! wp_next_scheduled( self::CRON_LOG_CREDENTIALS ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_LOG_CREDENTIALS );
		}

		// plan the event of the check of the names in the proxy, if it waits.
		if ( false !== get_option( self::OPTION_PROXY_NAMES, false ) && ! wp_next_scheduled( self::CRON_PROXY_NAMES ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_PROXY_NAMES );
		}

		// plan the conversion of the old credentials.
		if ( false !== get_option( self::OPTION_OLD_CREDENTIALS, false ) && ! wp_next_scheduled( self::CRON_OLD_CREDENTIALS ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_OLD_CREDENTIALS );
		}

		// bail if no migration waits.
		if ( false === get_option( self::OPTION_METADATA_FILE, false ) ) {
			return;
		}

		// plan the event.
		if ( ! wp_next_scheduled( self::CRON_METADATA_FILE ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_METADATA_FILE );
		}
	}

	/**
	 * Disable the export of a central media library of the network, which has been enabled in its settings.
	 *
	 * Before version 6.1.0, the files of a central media library have not been exported, also if this was enabled in
	 * its settings. Since 6.1.0 this setting is used: it is disabled once, so nothing is exported unexpectedly after
	 * the update. It could be enabled again in the settings of the central media library.
	 *
	 * @return void
	 */
	public function keep_export_of_central_media_library(): void {
		// bail if this is not a central media library or if its export is not enabled.
		if ( ! is_multisite() || ! \ExternalFilesInMediaLibrary\Plugin\Network\Media_Library::get_instance()->is_central() || 1 !== absint( get_option( 'eml_export' ) ) ) {
			return;
		}

		// disable it.
		update_option( 'eml_export', 0 );

		// log this event, also without the debug mode.
		Log::get_instance()->create_summary( __( 'The export of this central media library has been disabled, as its files have not been exported before. Enable it in the settings of the export, if the files should be exported to your external sources.', 'external-files-in-media-library' ), '', 'info' );
	}

	/**
	 * Use the former setting for the log mode for the debug mode, which replaces it.
	 *
	 * "log all" enables the debug mode (and starts the time for its automatic disabling), "normal" and "log warnings"
	 * disable it, as without the debug mode all errors are logged.
	 *
	 * @return void
	 */
	public function migrate_log_mode(): void {
		// get the former setting.
		$log_mode = get_option( 'eml_log_mode', false );

		// bail if it is not set.
		if ( false === $log_mode ) {
			return;
		}

		// save the debug mode.
		update_option( Log::OPTION_DEBUG, 2 === absint( $log_mode ) ? 1 : 0 );

		// delete the former setting.
		delete_option( 'eml_log_mode' );
	}

	/**
	 * Give the roles the capability for the functions in the media dialog.
	 *
	 * Uses the saved roles, otherwise the default roles. The option is saved, if it is missing.
	 *
	 * @return void
	 */
	public function add_media_dialog_capability(): void {
		// get the option and the default roles.
		$option  = 'eml_tools_settings_tools_' . Media_Dialog::get_instance()->get_name() . '_allowed_roles';
		$default = Media_Dialog::get_instance()->get_capability_default();

		// save the default roles, if the option is missing.
		if ( false === get_option( $option, false ) ) {
			add_option( $option, $default, '', true );
		}

		// get the roles.
		$roles = get_option( $option, $default );
		if ( ! is_array( $roles ) ) {
			$roles = $default;
		}

		// set the capability.
		Roles::get_instance()->set( array_map( 'strval', $roles ), Media_Dialog::CAPABILITY );
	}
	/**
	 * Add the capability to see the preview of synchronizations to its default roles.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @return void
	 */
	public function add_sync_preview_capability(): void {
		// get the option and the default roles.
		$option  = 'eml_tools_settings_tools_' . Sync_Preview::get_instance()->get_name() . '_allowed_roles';
		$default = Sync_Preview::get_instance()->get_capability_default();

		// save the default roles, if the option is missing.
		if ( false === get_option( $option, false ) ) {
			add_option( $option, $default, '', true );
		}

		// get the roles.
		$roles = get_option( $option, $default );
		if ( ! is_array( $roles ) ) {
			$roles = $default;
		}

		// set the capability.
		Roles::get_instance()->set( array_map( 'strval', $roles ), 'efml_cap_tools_' . Sync_Preview::get_instance()->get_name() );
	}

	/**
	 * Save the setting to synchronize subdirectories on each external source, whose service uses them by default.
	 *
	 * Services like DropBox or archives have always synchronized the files of subdirectories. Their external sources
	 * keep this as their own setting, so they are not changed by the global setting for subdirectories.
	 *
	 * @return void
	 */
	public function migrate_subdirectories_setting(): void {
		// get all external sources.
		$query = array(
			'taxonomy'   => Taxonomy::get_instance()->get_name(),
			'hide_empty' => false,
			'fields'     => 'ids',
		);
		$terms = new WP_Term_Query( $query );

		// bail if no external sources exist.
		if ( empty( $terms->terms ) ) {
			return;
		}

		// check each external source.
		foreach ( $terms->terms as $term_id ) {
			$term_id = absint( $term_id );

			// bail if a setting is already saved.
			if ( '' !== (string) get_term_meta( $term_id, Sync_Subdirectories::SETTING, true ) ) {
				continue;
			}

			// bail if the service of this external source does not use subdirectories by default.
			if ( ! Synchronization::get_instance()->get_subdirectories_default( $term_id ) ) {
				continue;
			}

			// save the setting.
			update_term_meta( $term_id, Sync_Subdirectories::SETTING, Sync_Subdirectories::YES );
		}
	}

	/**
	 * Decrypt a value, which has been encrypted by version 4.0.0 or older.
	 *
	 * @param string $encrypted_text The encrypted text.
	 * @param mixed  $key            The key.
	 *
	 * @return string|null The decrypted text or null, if it could not be decrypted with this key.
	 */
	private function decrypt_old_value( string $encrypted_text, mixed $key ): ?string {
		// bail if no key is given or OpenSSL is not available.
		if ( ! is_string( $key ) || '' === $key || ! function_exists( 'openssl_decrypt' ) ) {
			return null;
		}

		// split the value in its two parts.
		$parts = explode( ':', (string) base64_decode( $encrypted_text, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( 2 !== count( $parts ) ) {
			return null;
		}
		$iv   = (string) base64_decode( $parts[0], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$data = (string) base64_decode( $parts[1], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

		// bail if the parts are not complete.
		if ( 16 !== strlen( $iv ) || strlen( $data ) <= 32 ) {
			return null;
		}

		// bail if the value has not been encrypted with this key.
		$text = substr( $data, 32 );
		if ( ! hash_equals( hash_hmac( 'sha256', $text, $key, true ), substr( $data, 0, 32 ) ) ) {
			return null;
		}

		// return the decrypted value.
		$plain_text = openssl_decrypt( $text, 'AES-128-CBC', $key, OPENSSL_RAW_DATA, $iv );
		return is_string( $plain_text ) ? $plain_text : null;
	}

	/**
	 * Return the old credentials of a single object, decrypted.
	 *
	 * Version 4.0.0 and older used one key for the external sources and another one for the files, both saved in the
	 * database. The versions 5.0.0 to 5.1.0 moved the key of the external sources to the constant EDLFW_HASH.
	 *
	 * @param array<string,mixed> $values      The saved values.
	 * @param string              $option_name The name of the option with the key.
	 *
	 * @return array<string,string>|null The credentials or null, if at least one of them could not be decrypted.
	 */
	private function get_old_credentials( array $values, string $option_name ): ?array {
		$credentials = array();
		foreach ( $values as $name => $value ) {
			// an empty value has never been encrypted.
			if ( ! is_string( $value ) || '' === $value ) {
				$credentials[ $name ] = '';
				continue;
			}

			// bail if this value could not be decrypted.
			$plain_text = $this->decrypt_old_value( $value, get_option( $option_name, '' ) ) ?? $this->decrypt_old_value( $value, defined( 'EDLFW_HASH' ) ? EDLFW_HASH : '' );
			if ( null === $plain_text ) {
				return null;
			}
			$credentials[ $name ] = $plain_text;
		}

		// return the credentials.
		return $credentials;
	}

	/**
	 * Convert the credentials of external sources, which have been saved by version 4.0.0 or older, to fields.
	 *
	 * This also repairs websites, which have already been updated from these versions: the old values are still saved
	 * there, but could not be decrypted with the actual key. Values, which could not be converted, are not changed.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @return void
	 */
	public function convert_old_credentials_of_sources(): void {
		global $wpdb;

		// get the sources with old credentials directly from the database, as the actual user might not see all of them.
		$sources = $wpdb->get_results( $wpdb->prepare( 'SELECT DISTINCT t.`term_id`, t.`name` FROM %i t INNER JOIN %i tt ON tt.`term_id` = t.`term_id` INNER JOIN %i m ON m.`term_id` = t.`term_id` WHERE tt.`taxonomy` = %s AND m.`meta_key` IN ( "login", "password", "api_key" )', array( $wpdb->terms, $wpdb->term_taxonomy, $wpdb->termmeta, 'edlfw_archive' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		foreach ( $sources as $source ) {
			$term_id = absint( $source->term_id );

			// the name of the source is its directory.
			$directory = (string) $source->name;

			// set the path, if it is missing.
			if ( '' === (string) get_term_meta( $term_id, 'path', true ) ) {
				update_term_meta( $term_id, 'path', wp_slash( $directory ) );
			}

			// bail if this source already has fields. An array is the result of a former conversion without credentials.
			$saved_fields = get_term_meta( $term_id, 'fields', true );
			if ( is_string( $saved_fields ) && '' !== $saved_fields ) {
				continue;
			}

			// get the old credentials.
			$credentials = $this->get_old_credentials(
				array(
					'login'    => get_term_meta( $term_id, 'login', true ),
					'password' => get_term_meta( $term_id, 'password', true ),
					'api_key'  => get_term_meta( $term_id, 'api_key', true ),
				),
				'edlfw_hash'
			);

			// bail if they could not be decrypted.
			if ( null === $credentials ) {
				continue;
			}

			// save the credentials as fields, if there are any.
			if ( '' !== implode( '', $credentials ) ) {
				// create the fields.
				if ( 'youtube' === get_term_meta( $term_id, 'type', true ) ) {
					$fields = array(
						'channel_id' => array( 'value' => $directory ),
						'api_key'    => array( 'value' => $credentials['api_key'] ),
					);
				} else {
					$fields = array(
						'server'   => array( 'value' => $directory ),
						'login'    => array( 'value' => $credentials['login'] ),
						'password' => array( 'value' => $credentials['password'] ),
					);
				}

				// bail if they could not be encrypted.
				$encrypted_fields = Crypt::get_instance()->encrypt( Helper::get_json( $fields ), Taxonomy::FIELDS_CONTEXT );
				if ( '' === $encrypted_fields ) {
					continue;
				}

				// save the fields.
				update_term_meta( $term_id, 'fields', $encrypted_fields );
			}

			// remove the old values.
			delete_term_meta( $term_id, 'login' );
			delete_term_meta( $term_id, 'password' );
			delete_term_meta( $term_id, 'api_key' );
		}
	}

	/**
	 * Convert the credentials of external files, which have been saved by version 4.0.0 or older, to fields.
	 *
	 * Values, which could not be converted, are not changed.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $time_limit The time in seconds, after which it is continued via WP-Cron.
	 *
	 * @return bool True if the conversion is complete.
	 */
	public function convert_old_credentials_of_files( int $time_limit = 20 ): bool {
		global $wpdb;

		// get the time until which this part could run.
		$deadline = microtime( true ) + $time_limit;

		// get the last checked attachment ID.
		$last_id = absint( get_option( self::OPTION_OLD_CREDENTIALS, 0 ) );

		$limit = 100;
		do {
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT `post_id` FROM %i WHERE `meta_key` IN ( "eml_login", "eml_password" ) AND `post_id` > %d ORDER BY `post_id` ASC LIMIT %d', array( $wpdb->postmeta, $last_id, $limit ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

			foreach ( $ids as $attachment_id ) {
				// continue later, if the time is over.
				if ( microtime( true ) >= $deadline ) {
					update_option( self::OPTION_OLD_CREDENTIALS, $last_id, false );
					if ( ! wp_next_scheduled( self::CRON_OLD_CREDENTIALS ) ) {
						wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_OLD_CREDENTIALS );
					}
					return false;
				}

				// remember the position.
				$last_id = absint( $attachment_id );

				// bail if this file already has fields.
				if ( ! empty( get_post_meta( $last_id, 'eml_fields', true ) ) ) {
					continue;
				}

				// get the old credentials.
				$credentials = $this->get_old_credentials(
					array(
						'login'    => get_post_meta( $last_id, 'eml_login', true ),
						'password' => get_post_meta( $last_id, 'eml_password', true ),
					),
					'eml_hash'
				);

				// bail if they could not be decrypted.
				if ( null === $credentials ) {
					continue;
				}

				// encrypt them as fields.
				$fields           = array(
					'login'    => array( 'value' => $credentials['login'] ),
					'password' => array( 'value' => $credentials['password'] ),
				);
				$encrypted_fields = Crypt::get_instance()->encrypt( Helper::get_json( $fields ), File::FIELDS_CONTEXT );

				// bail if they could not be encrypted.
				if ( '' === $encrypted_fields ) {
					continue;
				}

				// save the fields and remove the old values.
				update_post_meta( $last_id, 'eml_fields', $encrypted_fields );
				delete_post_meta( $last_id, 'eml_login' );
				delete_post_meta( $last_id, 'eml_password' );
			}
			$found = count( $ids );
		} while ( $limit === $found );

		// the conversion is complete.
		delete_option( self::OPTION_OLD_CREDENTIALS );
		wp_clear_scheduled_hook( self::CRON_OLD_CREDENTIALS );
		return true;
	}

	/**
	 * Continue the conversion of the old credentials of external files via WP-Cron.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @return void
	 */
	public function continue_old_credentials_conversion(): void {
		$this->convert_old_credentials_of_files();
	}
}
