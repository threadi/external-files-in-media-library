<?php
/**
 * This file contains the uninstall-handling for this plugin.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transient;
use ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients;
use ExternalFilesInMediaLibrary\ExternalFiles\Extensions;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs;
use ExternalFilesInMediaLibrary\ExternalFiles\Proxy;
use ExternalFilesInMediaLibrary\ExternalFiles\Tools;
use ExternalFilesInMediaLibrary\Services\Services;
use WP_User;

/**
 * Handle the uninstallation of this plugin.
 */
class Uninstall {

	/**
	 * Instance of actual object.
	 *
	 * @var ?Uninstall
	 */
	private static ?Uninstall $instance = null;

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
	 * @return Uninstall
	 */
	public static function get_instance(): Uninstall {
		if ( is_null( self::$instance ) ) {
			self::$instance = new static();
		}

		return self::$instance;
	}

	/**
	 * Run uninstallation of this plugin.
	 *
	 * Hint:
	 * First set all settings as if the plugin is active.
	 * Then delete all these settings from DB and disable all.
	 *
	 * @return void
	 */
	public function run(): void {
		if ( ! defined( 'EFML_DEINSTALLATION_RUNNING' ) ) {
			define( 'EFML_DEINSTALLATION_RUNNING', 1 );
		}

		// initialize the plugin.
		Init::get_instance()->init();

		// initialize environment.
		Services::get_instance()->init_settings();
		Services::get_instance()->init_services();
		Extensions::get_instance()->init_extensions();
		Tools::get_instance()->init_tools();

		// enable the settings.
		$settings_obj = Settings::get_instance()->get_settings_obj();
		$settings_obj->activation();

		// get the time until which exported files could be restored: one budget for all websites.
		$deadline = Import_Runs::get_instance()->get_deadline();

		// run the uninstallation for this website, if this is not a multisite.
		if ( ! is_multisite() ) {
			$this->run_for_site( $deadline );
			return;
		}

		// run it for each website of the multisite, as each website has its own data.
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $blog_id ) {
			switch_to_blog( absint( $blog_id ) );
			try {
				$this->run_for_site( $deadline );
			} finally {
				restore_current_blog();
			}
		}
	}

	/**
	 * Run the uninstallation for the actual website.
	 *
	 * @since 6.1.1 Available since 6.1.1 (before only for the actual website in the method run()).
	 *
	 * @param float $deadline The time until which exported files could be restored.
	 *
	 * @return void
	 */
	private function run_for_site( float $deadline ): void {
		global $wpdb;

		// get the settings object.
		$settings_obj = Settings::get_instance()->get_settings_obj();

		// remove schedules.
		Schedules::get_instance()->delete_all();

		// get external files object.
		$external_files_obj = Files::get_instance();

		// delete transients.
		foreach ( Transients::get_instance()->get_transients( false, true ) as $transient_obj ) {
			// bail if the object is not ours.
			if ( ! $transient_obj instanceof Transient ) { // @phpstan-ignore instanceof.alwaysTrue
				continue;
			}

			// delete transient-data.
			$transient_obj->delete();
			$transient_obj->delete_dismiss();

			// backward-compatibility to < 2.0.0.
			delete_option( 'pi-dismissed-' . md5( $transient_obj->get_name() ) );
		}

		// delete the markers of all hints, also of hints, which are not saved anymore.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE `option_name` LIKE %s', $wpdb->options, $wpdb->esc_like( Transients::get_instance()->get_slug() . '-dismissed-' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( 'alloptions', 'options' );

		// restore the exported files as local files at their original path, as far as the time allows: the others
		// stay exported files, nothing is deleted on the external sources.
		\ExternalFilesInMediaLibrary\ExternalFiles\Restore::get_instance()->restore_until( $deadline );

		// delete files managed by this plugin, if option is enabled for it.
		if ( 1 === absint( get_option( 'eml_delete_on_deinstallation' ) ) ) {
			foreach ( $external_files_obj->get_files() as $external_file_obj ) {
				// bail if this is a file of the media library, which has been exported or taken over from another
				// offload plugin: it is not an external file from the user's view and must never be deleted.
				if ( $this->is_media_library_file( $external_file_obj->get_id() ) ) {
					continue;
				}

				$external_file_obj->delete();
			}
		} elseif ( 1 === absint( get_option( 'eml_switch_on_uninstallation' ) ) ) {
			// switch hosting of files to local if option is enabled for it.
			foreach ( $external_files_obj->get_files() as $external_file_obj ) {
				// bail if file is already local hosted.
				if ( $external_file_obj->is_locally_saved() ) {
					continue;
				}

				// bail if this is a file of the media library, which could not be restored at its original path:
				// it stays an exported file, as the switch would save it at another path.
				if ( $this->is_media_library_file( $external_file_obj->get_id() ) ) {
					continue;
				}

				// switch the hosting of this file to local.
				$external_file_obj->switch_to_local();
			}
		}

		// remove user-specific settings.
		$users = get_users();
		foreach ( $users as $user ) {
			// bail if user is not a "WP_User" object.
			if ( ! $user instanceof WP_User ) { // @phpstan-ignore instanceof.alwaysTrue
				continue;
			}

			// loop through all extension and remove their settings.
			foreach ( Extensions::get_instance()->get_extensions_as_objects() as $extension_obj ) {
				delete_user_meta( $user->ID, 'efml_' . $extension_obj->get_name() );
			}

			// loop through all services and remove their settings.
			foreach ( Services::get_instance()->get_services_as_objects() as $service_obj ) {
				foreach ( $service_obj->get_user_settings() as $user_setting_name => $user_setting ) {
					delete_user_meta( $user->ID, 'efml_' . $user_setting_name );
				}
			}

			// and also the "hide_dialog", the copyright setting, and the last job ID.
			delete_user_meta( $user->ID, 'efml_hide_dialog' );
			delete_user_meta( $user->ID, 'efml_no_privacy_hint' );
			delete_user_meta( $user->ID, 'efml_last_job_id' );
			delete_option( 'eml_import_running_' . $user->ID );
			delete_option( 'eml_import_token_' . $user->ID );
			delete_option( 'eml_import_title_' . $user->ID );
			delete_option( 'eml_import_url_count_' . $user->ID );
			delete_option( 'eml_import_url_max_' . $user->ID );
			delete_option( 'eml_import_url_loading_more_' . $user->ID );
			delete_option( 'efml_import_results_' . $user->ID );
		}

		// clean the managed settings.
		$settings_obj->delete_settings();
		delete_option( Settings::DEFAULTS_OPTION );

		// delete options this plugin has used.
		$options = array(
			'eml_sync_url_count',
			'eml_sync_url_max',
			'eml_sync_running',
			'eml_sync_title',
			'eml_sync_errors',
			'eml_delete_synced_files_running',
			'eml_delete_synced_files_count',
			'eml_delete_synced_files_max',
			'eml_delete_synced_files_title',
			'eml_transients',
			'efmlVersion',
			'eml_schedules',
			'efml_admin_id',
			Update::OPTION_METADATA_FILE,
		);
		foreach ( $options as $option ) {
			delete_option( $option );
		}

		// remove capability from roles.
		Roles::get_instance()->uninstall();

		// run the uninstallation tasks for each file handling extension.
		Extensions::get_instance()->uninstall();

		// remove the import runs.
		Import_Runs::get_instance()->uninstall();

		// remove the data of the migrations.
		\ExternalFilesInMediaLibrary\ExternalFiles\Migrations::get_instance()->uninstall();

		// remove the data of the replacement of local URLs.
		\ExternalFilesInMediaLibrary\ExternalFiles\Local_Urls::get_instance()->uninstall();

		// remove the index of the URLs of external files.
		\ExternalFilesInMediaLibrary\ExternalFiles\Url_Index::get_instance()->uninstall();

		// remove the names of former external files in the proxy.
		\ExternalFilesInMediaLibrary\ExternalFiles\Former_Proxy_Urls::get_instance()->uninstall();

		// remove the data of uploads with sizes created in the browser.
		\ExternalFilesInMediaLibrary\ExternalFiles\Client_Uploads::get_instance()->uninstall();

		// remove the data of delayed exports of uploads and of attempts to export sizes again.
		\ExternalFilesInMediaLibrary\ExternalFiles\Delayed_Uploads::get_instance()->uninstall();
		wp_unschedule_hook( \ExternalFilesInMediaLibrary\ExternalFiles\Sizes::RETRY_HOOK );
		\ExternalFilesInMediaLibrary\ExternalFiles\Attachment_Tasks::get_instance()->uninstall();
		\ExternalFilesInMediaLibrary\Plugin\Background_Events::get_instance()->remove_all();
		delete_option( 'efml_export_queue_lock' );
		delete_post_meta_by_key( \ExternalFilesInMediaLibrary\ExternalFiles\Sizes::RETRY_META );

		// remove the cached state of local copies of exported files.
		\ExternalFilesInMediaLibrary\ExternalFiles\Local_Copies::get_instance()->reset_cache();

		// run the uninstallation tasks for each service.
		Services::get_instance()->uninstall();

		// remove the data of the setup.
		Setup::get_instance()->uninstall();

		// cleanup own cache.
		Proxy::get_instance()->delete_cache_directory();

		// cleanup saved external sources.
		Taxonomy::get_instance()->uninstall();

		// reset the intro.
		Intro::get_instance()->reset_intro();

		// delete Log-database-table.
		Log::get_instance()->uninstall();
	}

	/**
	 * Return whether the given attachment is a file of the media library, which has been exported
	 * or taken over from another offload plugin (and not an external file added via its URL).
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return bool
	 */
	private function is_media_library_file( int $attachment_id ): bool {
		return absint( get_post_meta( $attachment_id, 'eml_exported_file', true ) ) > 0 || ! empty( get_post_meta( $attachment_id, \ExternalFilesInMediaLibrary\ExternalFiles\Migrations::BACKUP_META, true ) );
	}
}
