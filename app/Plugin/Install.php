<?php
/**
 * This file contains the install-handling for this plugin.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients;
use ExternalFilesInMediaLibrary\ExternalFiles\Extensions;
use ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs;
use ExternalFilesInMediaLibrary\ExternalFiles\Proxy;
use ExternalFilesInMediaLibrary\ExternalFiles\Tools;
use ExternalFilesInMediaLibrary\Plugin\Admin\Admin;
use ExternalFilesInMediaLibrary\Services\Services;

/**
 * Object, which handles the installation of this plugin.
 */
class Install {

	/**
	 * Instance of actual object.
	 *
	 * @var ?Install
	 */
	private static ?Install $instance = null;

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
	 * @return Install
	 */
	public static function get_instance(): Install {
		if ( is_null( self::$instance ) ) {
			self::$instance = new static();
		}

		return self::$instance;
	}

	/**
	 * Run during plugin activation.
	 *
	 * @return void
	 */
	public function activation(): void {
		// mark that activation is running.
		define( 'EFML_ACTIVATION_RUNNING', 1 );

		// disable requests to private networks for new installations (installations of older versions keep them).
		$this->disable_private_networks_for_new_installation();

		// add option for the version of this plugin.
		add_option( 'efmlVersion', '', '', true );

		// initialize database-table for logs.
		Log::get_instance()->install();

		// initialize environment.
		Services::get_instance()->init_settings();
		Services::get_instance()->init_services();
		Extensions::get_instance()->init_extensions();
		Tools::get_instance()->init_tools();

		// install settings.
		Settings::get_instance()->activation();

		// initialize the extensions.
		Extensions::get_instance()->install();

		// initialize the database-table for import runs.
		Import_Runs::get_instance()->install();

		// enable the settings.
		Settings::get_instance()->get_settings_obj()->activation();

		// flush rewrite rules.
		Proxy::get_instance()->wp_init();
		Proxy::get_instance()->set_refresh();
		Proxy::do_refresh();

		// install the schedules.
		Schedules::get_instance()->create_schedules();

		// set capability on roles.
		Roles::get_instance()->install();

		// get the transients object.
		Admin::get_instance()->configure_transients();
		$transients_obj = Transients::get_instance();

		// trigger a welcome message, if it is not hidden.
		if ( ! $transients_obj->get_transient_by_name( 'eml_welcome' )->is_dismissed() ) {
			// create the message.
			/* translators: %1$s will be replaced by the URL where user can add media files. */
			$message = sprintf( __( '<strong>You have installed <i>External files in media library</i> - great and thank you very much!</strong> Let us show you how it works or immediately add external URLs to your media library <a href="%1$s">here</a>.', 'external-files-in-media-library' ), esc_url( Helper::get_add_media_url() ) ) . '<br><br>';

			// add a button for the intro, if not already closed.
			if ( ! Intro::get_instance()->is_closed() ) {
				$message .= '<a href="#" class="button button-primary efml-intro-start">' . __( 'Show me how it works', 'external-files-in-media-library' ) . '</a>';
			}

			// add a button to go to "add new files".
			$url      = add_query_arg(
				array(
					'action'  => 'efml_hide_welcome',
					'forward' => rawurlencode( Helper::get_add_media_url() ),
					'nonce'   => wp_create_nonce( 'efml-hide-welcome' ),
				),
				get_admin_url() . 'admin.php'
			);
			$message .= '<a href="' . esc_url( $url ) . '" class="button button-primary">' . __( 'Add your first external file', 'external-files-in-media-library' ) . '</a>';

			// add a button to just hide this message and forward to media library.
			$url      = add_query_arg(
				array(
					'action'  => 'efml_hide_welcome',
					'forward' => rawurlencode( Helper::get_media_library_url() ),
					'nonce'   => wp_create_nonce( 'efml-hide-welcome' ),
				),
				get_admin_url() . 'admin.php'
			);
			$message .= '<a href="' . esc_url( $url ) . '" class="button button-secondary">' . __( 'Hide this message', 'external-files-in-media-library' ) . '</a>';

			$transient_obj = $transients_obj->add();
			$transient_obj->set_dismissible_days( 2 );
			$transient_obj->set_name( 'eml_welcome' );
			$transient_obj->set_message( $message );
			$transient_obj->set_type( 'success' );
			$transient_obj->set_prioritized( true );
			$transient_obj->save();
		}

		// add info about enabled complete logging if development mode is enabled.
		if ( Helper::is_development_mode() && ! $transients_obj->get_transient_by_name( 'eml_logging_hint' )->is_dismissed() ) {
			// trigger a welcome message.
			$transient_obj = $transients_obj->add();
			$transient_obj->set_dismissible_days( 2 );
			$transient_obj->set_name( 'eml_logging_hint' );
			/* translators: %1$s will be replaced by a URL. */
			$transient_obj->set_message( sprintf( __( 'The debug mode is enabled as this project is running in development mode. You can change this setting <a href="%1$s">here</a>.', 'external-files-in-media-library' ), Settings::get_instance()->get_url( 'eml_advanced', 'eml_advanced_debug' ) ) );
			$transient_obj->set_type( 'success' );
			$transient_obj->set_prioritized( true );
			$transient_obj->save();
		}

		// set flag to enable syncs later.
		update_option( 'efml_recreate_sync_schedules', 1, true );

		// set caching options.
		add_option( 'efml_directory_listing_used', 0, '', true );

		// plan the single events for tasks, which have been interrupted by a deactivation (e.g. delayed exports).
		Background_Events::get_instance()->resume();
	}

	/**
	 * Run during plugin deactivation.
	 *
	 * @return void
	 */
	public function deactivation(): void {
		if ( ! defined( 'EFML_DEACTIVATION_RUNNING' ) ) {
			define( 'EFML_DEACTIVATION_RUNNING', 1 );
		}

		// remove schedules.
		Schedules::get_instance()->delete_all();

		// remove the single events (e.g. delayed exports), their tasks are planned again after the activation.
		Background_Events::get_instance()->remove_all();
	}

	/**
	 * Disable requests to private networks for new installations.
	 *
	 * Installations of older versions (with a saved version of the plugin) keep the former behavior: the option
	 * stays missing, which means "allowed". Must be run before the version of the plugin is saved.
	 *
	 * @since 6.1.1 Available since 6.1.1.
	 *
	 * @return void
	 */
	public function disable_private_networks_for_new_installation(): void {
		// bail if this is not a new installation or the option exists (with an explicit default, as the settings would
		// return the default value of the setting for a missing option).
		if ( ! empty( get_option( 'efmlVersion', '' ) ) || null !== get_option( Helper::OPTION_PRIVATE_NETWORKS, null ) ) {
			return;
		}

		// disable the requests to private networks.
		update_option( Helper::OPTION_PRIVATE_NETWORKS, 0, true );
	}
}
