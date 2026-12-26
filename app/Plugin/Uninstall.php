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
use ExternalFilesInMediaLibrary\ExternalFiles\Sync_Preview;
use ExternalFilesInMediaLibrary\ExternalFiles\Tools;
use ExternalFilesInMediaLibrary\Plugin\Admin\Services_DataView;
use ExternalFilesInMediaLibrary\Services\Services;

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
	 * Name of the parameter of the request, which deletes the plugin nevertheless (with a nonce as value).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 */
	public const FORCE_PARAMETER = 'efml_force_uninstall';

	/**
	 * Run uninstallation of this plugin.
	 *
	 * Hint:
	 * First set all settings as if the plugin is active.
	 * Then delete all these settings from DB and disable all.
	 *
	 * The exported files are restored first (and the external files switched to local hosting, if enabled) on all
	 * websites. If this is not possible for all of them in this request, the uninstallation is aborted before any
	 * data is deleted, unless the user deletes the plugin nevertheless (see abort()). So no file is lost.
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

		// get the time until which the files could be restored: one budget for all websites.
		$deadline = Import_Runs::get_instance()->get_deadline();

		// restore the exported files and switch the external files to local hosting on all websites.
		$remaining = 0;
		foreach ( $this->get_site_ids() as $blog_id ) {
			$this->switch_to_site( $blog_id );
			try {
				$remaining += $this->prepare_site( $deadline );
			} finally {
				$this->restore_site( $blog_id );
			}
		}

		// abort, if files are left, which would not work without this plugin (not, if forced by the user).
		if ( $remaining > 0 && ! $this->is_forced() ) {
			$this->abort( $remaining );
			return;
		}

		// remove the data of this plugin on all websites.
		foreach ( $this->get_site_ids() as $blog_id ) {
			$this->switch_to_site( $blog_id );
			try {
				$this->run_for_site();
			} finally {
				$this->restore_site( $blog_id );
			}
		}
	}

	/**
	 * Return the IDs of the websites, on which the uninstallation runs: each website of a multisite has its own data.
	 *
	 * @return array<int,int>
	 */
	private function get_site_ids(): array {
		// return the actual website, if this is not a multisite.
		if ( ! is_multisite() ) {
			return array( get_current_blog_id() );
		}

		// return all websites.
		return array_map(
			'absint',
			get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			)
		);
	}

	/**
	 * Switch to the given website in a multisite.
	 *
	 * @param int $blog_id The ID of the website.
	 *
	 * @return void
	 */
	private function switch_to_site( int $blog_id ): void {
		if ( is_multisite() ) {
			switch_to_blog( $blog_id );
		}
	}

	/**
	 * Switch back from the given website in a multisite.
	 *
	 * @param int $blog_id The ID of the website.
	 *
	 * @return void
	 */
	private function restore_site( int $blog_id ): void {
		if ( is_multisite() && $blog_id > 0 ) {
			restore_current_blog();
		}
	}

	/**
	 * Restore the exported files of the actual website and switch its external files to local hosting (if enabled),
	 * as far as the time allows, and return the number of files, which are left.
	 *
	 * Files, which are left, stay as they are: nothing is deleted on the external sources.
	 *
	 * @since 6.2.0 Available since 6.2.0 (before part of run_for_site()).
	 *
	 * @param float $deadline The time until which the files could be restored.
	 *
	 * @return int
	 */
	private function prepare_site( float $deadline ): int {
		// restore the exported files as local files at their original path.
		$remaining = \ExternalFilesInMediaLibrary\ExternalFiles\Restore::get_instance()->restore_until( $deadline );

		// bail if the external files should not be switched to local hosting. If they should be deleted, this takes
		// precedence (as described in the settings).
		if ( 1 === absint( get_option( 'eml_delete_on_deinstallation' ) ) || 1 !== absint( get_option( 'eml_switch_on_uninstallation' ) ) ) {
			return $remaining;
		}

		// switch the external files to local hosting, in blocks.
		$after_id = 0;
		do {
			$ids = $this->get_file_ids( $after_id );
			foreach ( $ids as $attachment_id ) {
				$after_id = $attachment_id;

				// get the external file object.
				$external_file_obj = Files::get_instance()->get_file( $attachment_id );

				// bail if it is not valid or already local hosted.
				if ( ! $external_file_obj->is_valid() || $external_file_obj->is_locally_saved() ) {
					continue;
				}

				// bail if this is a file of the media library, which could not be restored at its original path:
				// it stays an exported file, as the switch would save it at another path (it is counted above).
				if ( $this->is_media_library_file( $attachment_id ) ) {
					continue;
				}

				// count it as left, if the time is over or the switch fails.
				if ( microtime( true ) >= $deadline || ! $external_file_obj->switch_to_local() ) {
					++$remaining;
				}
			}
		} while ( ! empty( $ids ) );

		// return the number of files, which are left.
		return $remaining;
	}

	/**
	 * Return whether the user deletes the plugin nevertheless, although not all files could be restored.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @return bool
	 */
	private function is_forced(): bool {
		// get the nonce from the request (it is verified below).
		$nonce = isset( $_GET[ self::FORCE_PARAMETER ] ) && is_string( $_GET[ self::FORCE_PARAMETER ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::FORCE_PARAMETER ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// return whether it is valid for a user, who could delete plugins.
		return '' !== $nonce && false !== wp_verify_nonce( $nonce, self::FORCE_PARAMETER ) && current_user_can( 'delete_plugins' );
	}

	/**
	 * Abort the uninstallation, as not all files could be restored, and show the reason with the options of the user.
	 *
	 * Nothing has been deleted until now: the plugin stays installed (and deactivated). The files, which have been
	 * restored, stay restored, so each try continues the work. The user could also delete the plugin nevertheless.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param int $remaining The number of files, which are left.
	 *
	 * @return void
	 */
	private function abort( int $remaining ): void {
		// get the plugin file.
		$plugin = defined( 'WP_UNINSTALL_PLUGIN' ) && is_string( WP_UNINSTALL_PLUGIN ) ? WP_UNINSTALL_PLUGIN : Helper::get_plugin_slug();

		// create the message.
		/* translators: %1$d will be replaced by a number. */
		$message = sprintf( _n( 'The plugin has not been deleted: %1$d file could not be restored as local file or switched to local hosting in the available time.', 'The plugin has not been deleted: %1$d files could not be restored as local files or switched to local hosting in the available time.', $remaining, 'external-files-in-media-library' ), $remaining ) . ' ';

		// show the way via WP CLI.
		if ( Helper::is_cli() ) {
			$message .= __( 'Activate the plugin and restore the exported files with "wp eml localize", then delete the plugin again. To delete it nevertheless, use "Delete" in the list of plugins in the backend.', 'external-files-in-media-library' );
			\WP_CLI::error( $message );
			return;
		}

		// create the URL to delete the plugin nevertheless (without the confirmation of WordPress, as the user has confirmed it before).
		$url = add_query_arg(
			array(
				'action'              => 'delete-selected',
				'verify-delete'       => 1,
				'checked'             => array( $plugin ),
				'_wpnonce'            => wp_create_nonce( 'bulk-plugins' ),
				self::FORCE_PARAMETER => wp_create_nonce( self::FORCE_PARAMETER ),
			),
			is_multisite() ? network_admin_url( 'plugins.php' ) : admin_url( 'plugins.php' )
		);

		// add the options of the user.
		$message .= __( 'Delete the plugin again to restore further files, or activate it and restore the exported files in the settings of the export first.', 'external-files-in-media-library' );
		/* translators: %1$s will be replaced by a URL. */
		$message .= ' ' . sprintf( __( 'You can also <a href="%1$s">delete it nevertheless</a>: files, which have not been restored, are then delivered from their external sources without this plugin. Private files and their local URLs in your contents will not work anymore.', 'external-files-in-media-library' ), esc_url( $url ) );

		// return the error to the list of plugins, which deletes the plugin via AJAX: WordPress shows it at the plugin.
		if ( wp_doing_ajax() ) {
			$plugin_file = WP_PLUGIN_DIR . '/' . $plugin;
			wp_send_json_error(
				array(
					'delete'       => 'plugin',
					'slug'         => dirname( $plugin ),
					'plugin'       => $plugin,
					'pluginName'   => file_exists( $plugin_file ) ? get_plugin_data( $plugin_file, false, false )['Name'] : $plugin,
					'errorMessage' => wp_kses_post( $message ),
				)
			);
		}

		// otherwise show it on its own page.
		wp_die( wp_kses_post( $message ), esc_html__( 'The plugin has not been deleted', 'external-files-in-media-library' ), array( 'back_link' => true ) );
	}

	/**
	 * Remove the data of this plugin on the actual website.
	 *
	 * @since 6.2.0 Available since 6.2.0 (before only for the actual website in the method run()).
	 *
	 * @return void
	 */
	private function run_for_site(): void {
		global $wpdb;

		// move protected files back to the uploads directory and remove the rules for the access.
		\ExternalFilesInMediaLibrary\ExternalFiles\Protected_Files::get_instance()->uninstall();
		\ExternalFilesInMediaLibrary\ExternalFiles\Access_Rules::get_instance()->uninstall();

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

		// delete files managed by this plugin, if option is enabled for it, in blocks.
		if ( 1 === absint( get_option( 'eml_delete_on_deinstallation' ) ) ) {
			$after_id = 0;
			do {
				$ids = $this->get_file_ids( $after_id );
				foreach ( $ids as $attachment_id ) {
					$after_id = $attachment_id;

					// bail if this is a file of the media library, which has been exported or taken over from another
					// offload plugin: it is not an external file from the user's view and must never be deleted.
					if ( $this->is_media_library_file( $attachment_id ) ) {
						continue;
					}

					// get the external file object.
					$external_file_obj = $external_files_obj->get_file( $attachment_id );

					// delete it, if it is valid.
					if ( $external_file_obj->is_valid() ) {
						$external_file_obj->delete();
					}
				}
			} while ( ! empty( $ids ) );
		}

		// remove user-specific settings.
		$this->delete_user_settings();

		// clean the managed settings.
		$settings_obj->delete_settings();
		Notifications::get_instance()->unregister_settings();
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
			Notifications::OPTION_STATES,
			Update::OPTION_METADATA_FILE,
			Update::OPTION_LOG_CREDENTIALS,
			Update::OPTION_PROXY_NAMES,
			Update::OPTION_OLD_CREDENTIALS,
		);
		foreach ( $options as $option ) {
			delete_option( $option );
		}

		// delete the locks of the synchronizations (one per external source) and of the sizes of the proxy (one per
		// image, e.g. after a timeout).
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE `option_name` LIKE %s', $wpdb->options, $wpdb->esc_like( \ExternalFilesInMediaLibrary\ExternalFiles\Synchronization::LOCK_OPTION ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE `option_name` LIKE %s', $wpdb->options, $wpdb->esc_like( \ExternalFilesInMediaLibrary\ExternalFiles\Files::SIZES_LOCK_OPTION ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// delete the cached statistics.
		Statistics::get_instance()->clear_sizes_per_service_cache();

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

		// remove the data of the files in contents. Their original URLs are used again.
		\ExternalFilesInMediaLibrary\ExternalFiles\Content_Scan::get_instance()->uninstall();
		\ExternalFilesInMediaLibrary\ExternalFiles\Content_Css::get_instance()->uninstall();
		\ExternalFilesInMediaLibrary\ExternalFiles\Content_Index::get_instance()->uninstall();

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
		delete_post_meta_by_key( \ExternalFilesInMediaLibrary\ExternalFiles\Sizes::KEPT_ORIGINAL_META );

		// remove the values of the last import of the metadata of the files from their source.
		\ExternalFilesInMediaLibrary\ExternalFiles\Source_Metadata::get_instance()->uninstall();

		// remove the markers of translations of WPML, which are copies of external files.
		delete_post_meta_by_key( \ExternalFilesInMediaLibrary\ThirdParty\Wpml::META_COPY_OF );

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
	 * Delete the settings of all users, which this plugin has saved: their user meta and the options with their ID.
	 *
	 * Runs one query per setting instead of queries for each user, so it does not depend on the number of users.
	 *
	 * @since 6.2.0 Available since 6.2.0 (before part of run_for_site()).
	 *
	 * @return void
	 */
	private function delete_user_settings(): void {
		global $wpdb;

		// collect the user meta: the settings of the extensions and services, the "hide_dialog", the copyright
		// setting and the last job ID.
		$meta_keys = array( 'efml_hide_dialog', 'efml_no_privacy_hint', 'efml_last_job_id', Sync_Preview::USER_META );
		foreach ( Extensions::get_instance()->get_extensions_as_objects() as $extension_obj ) {
			$meta_keys[] = 'efml_' . $extension_obj->get_name();
		}
		foreach ( Services::get_instance()->get_services_as_objects() as $service_obj ) {
			foreach ( array_keys( $service_obj->get_user_settings() ) as $user_setting_name ) {
				$meta_keys[] = 'efml_' . $user_setting_name;
			}
		}

		// delete them for all users.
		foreach ( array_unique( $meta_keys ) as $meta_key ) {
			delete_metadata( 'user', 0, $meta_key, '', true );
		}

		// delete the settings of the users for the view of the services.
		Services_DataView::get_instance()->uninstall();

		// delete the options with the ID of a user (only these, so other options with the same beginning are kept).
		$prefixes = array(
			'eml_import_running_',
			'eml_import_token_',
			'eml_import_title_',
			'eml_import_url_count_',
			'eml_import_url_max_',
			'eml_import_url_loading_more_',
			'efml_import_results_',
		);
		foreach ( $prefixes as $prefix ) {
			$option_names = $wpdb->get_col( $wpdb->prepare( 'SELECT `option_name` FROM %i WHERE `option_name` LIKE %s', $wpdb->options, $wpdb->esc_like( $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $option_names as $option_name ) {
				$user_id = substr( (string) $option_name, strlen( $prefix ) );
				if ( '' !== $user_id && ctype_digit( $user_id ) ) {
					delete_option( (string) $option_name );
				}
			}
		}
	}

	/**
	 * Return the IDs of the next external files after the given ID (100 at most), so they are processed in blocks
	 * instead of loading all of them at once.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param int $after_id The ID after which the files are returned.
	 *
	 * @return array<int,int>
	 */
	private function get_file_ids( int $after_id ): array {
		global $wpdb;

		return array_map( 'absint', $wpdb->get_col( $wpdb->prepare( 'SELECT p.`ID` FROM %i AS p INNER JOIN %i AS m ON m.`post_id` = p.`ID` AND m.`meta_key` = %s WHERE p.`post_type` = %s AND p.`ID` > %d ORDER BY p.`ID` ASC LIMIT %d', $wpdb->posts, $wpdb->postmeta, EFML_POST_META_URL, 'attachment', $after_id, 100 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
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
