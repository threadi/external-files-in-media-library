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
use ExternalFilesInMediaLibrary\ExternalFiles\Import;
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
			$transient_obj = $transients_obj->add();
			$transient_obj->set_dismissible_days( 2 );
			$transient_obj->set_name( 'eml_welcome' );
			$transient_obj->set_message( $this->get_welcome_message() );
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
	 * Return the message, which is shown after the installation: first the simple way, then the quickstart.
	 *
	 * It is created during the activation, which could also run without any user (e.g. via WP CLI). So it does not depend
	 * on the permissions of the actual user, the linked pages check them.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @return string
	 */
	public function get_welcome_message(): string {
		// create the message.
		$message  = '<strong>' . __( 'You have installed <i>External files in media library</i> - great and thank you very much!', 'external-files-in-media-library' ) . '</strong><br>';
		$message .= __( 'You only want to use a few files via their URL? Then start right away. You have more plans, e.g. to connect a cloud storage or FTP or to offload your media library? The quickstart sets this up with you.', 'external-files-in-media-library' ) . '<br><br>';

		// add a button to open the dialog for URLs.
		$message .= '<a href="' . esc_url( $this->get_welcome_url( add_query_arg( array( 'efml_add_urls' => 1 ), Import::get_instance()->get_view_url() ) ) ) . '" class="button button-primary">' . __( 'Add your first file by its URL', 'external-files-in-media-library' ) . '</a>';

		// add a button to open the quickstart.
		$message .= '<a href="' . esc_url( $this->get_welcome_url( Setup::get_instance()->get_url() ) ) . '" class="button button-primary">' . __( 'Open quickstart', 'external-files-in-media-library' ) . '</a>';

		// add a button for the intro, if not already closed.
		if ( ! Intro::get_instance()->is_closed() ) {
			$message .= '<a href="#" class="button button-secondary efml-intro-start">' . __( 'Show me how it works', 'external-files-in-media-library' ) . '</a>';
		}

		// add a button to just hide this message and forward to media library.
		$message .= '<a href="' . esc_url( $this->get_welcome_url( Helper::get_media_library_url() ) ) . '" class="button button-secondary">' . __( 'Hide this message', 'external-files-in-media-library' ) . '</a>';

		// return the resulting message.
		return $message;
	}

	/**
	 * Return the URL, which hides the welcome message and forwards to the given URL.
	 *
	 * @param string $forward The URL to forward to.
	 *
	 * @return string
	 */
	private function get_welcome_url( string $forward ): string {
		return add_query_arg(
			array(
				'action'  => 'efml_hide_welcome',
				'forward' => rawurlencode( $forward ),
				// this is replaced for each user if the message is shown, see Admin::refresh_welcome_nonce().
				'nonce'   => '0',
			),
			get_admin_url() . 'admin.php'
		);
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
	 * Also for each website of a multisite, on which this plugin runs for the first time (e.g. after its activation
	 * for the network or for a new website): it uses the setting of the main website (see
	 * get_private_networks_default_for_new_site()).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @return void
	 */
	public function disable_private_networks_for_new_installation(): void {
		// bail if this is not a new installation or the option exists (with an explicit default, as the settings would
		// return the default value of the setting for a missing option).
		if ( ! empty( get_option( 'efmlVersion', '' ) ) || null !== get_option( Helper::OPTION_PRIVATE_NETWORKS, null ) ) {
			return;
		}

		// save the setting for the new installation (via add_option(), as update_option() would not save the value
		// of the default of the setting for a missing option).
		add_option( Helper::OPTION_PRIVATE_NETWORKS, $this->get_private_networks_default_for_new_site(), '', true );
	}

	/**
	 * Return the value for the missing setting for requests to private networks of the actual website.
	 *
	 * Websites with a saved version of the plugin are installations of older versions: they keep the former behavior
	 * (allowed). Other websites are new installations.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @return int
	 */
	public function get_private_networks_default(): int {
		// installations of older versions allow them.
		if ( ! empty( get_option( 'efmlVersion', '' ) ) ) {
			return 1;
		}

		// return the value for new installations.
		return $this->get_private_networks_default_for_new_site();
	}

	/**
	 * Return the setting for requests to private networks for a website, on which this plugin runs for the first time.
	 *
	 * New installations have them disabled. A website of a multisite, which is not the main website, uses the setting
	 * of the main website: in a network, in which this plugin has been used before version 6.2.0, all websites keep
	 * the former behavior (also new websites), in a newer network they are disabled for all websites.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @return int
	 */
	public function get_private_networks_default_for_new_site(): int {
		// disable them for a single website and for the main website of a multisite.
		if ( ! is_multisite() || is_main_site() ) {
			return 0;
		}

		// use the saved setting of the main website.
		$main_site_id = get_main_site_id();
		$value        = get_blog_option( $main_site_id, Helper::OPTION_PRIVATE_NETWORKS, null );
		if ( null !== $value ) {
			return 1 === absint( $value ) ? 1 : 0;
		}

		// without a saved setting, the main website allows them, if it is an installation of an older version.
		return ! empty( get_blog_option( $main_site_id, 'efmlVersion', '' ) ) ? 1 : 0;
	}
}
