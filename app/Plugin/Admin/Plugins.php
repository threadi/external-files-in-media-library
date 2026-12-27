<?php
/**
 * File for an object to handle service plugins.
 *
 * Service plugins add support for other platforms to use as source for external files.
 * They will be hosted on GitHub or in the WordPress Repository.
 * This object handles their installation and activation after request from the user.
 *
 * The plugin can also be installed manually and be detected automatically.
 *
 * Each plugin is handled as normal WordPress plugin, this object is just a helper.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Admin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Knowledge_Base;
use easyDirectoryListingForWordPress\Directory_Listings;
use easySettingsForWordPress\Section;
use ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Request;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use ExternalFilesInMediaLibrary\Services\Service_Base;
use ExternalFilesInMediaLibrary\Services\Service_Plugin_Base;
use ExternalFilesInMediaLibrary\Services\Services;
use WP_Error;
use WP_Upgrader;

/**
 * Object to handle service plugins.
 */
class Plugins {
	/**
	 * Instance of this object.
	 *
	 * @var ?Plugins
	 */
	private static ?Plugins $instance = null;

	/**
	 * Constructor for Init-Handler.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning of this object.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Return the instance of this Singleton object.
	 */
	public static function get_instance(): Plugins {
		if ( is_null( self::$instance ) ) {
			self::$instance = new static();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		// add settings.
		add_action( 'init', array( $this, 'add_settings' ), 20 );

		// add actions.
		add_action( 'admin_action_efml_install_and_activate_plugin', array( $this, 'install_and_activate_plugin_by_request' ) );
		add_action( 'admin_action_efml_activate_plugin', array( $this, 'activate_plugin_by_request' ) );

		// add AJAX hooks.
		add_action( 'wp_ajax_efml_install_and_activate_plugin', array( $this, 'install_and_activate_plugin_by_ajax' ) );
		add_action( 'wp_ajax_efml_get_info_about_install_and_activate_service_plugin', array( $this, 'get_info_about_install_and_activate_service_plugin_via_ajax' ) );

		// add multisite support.
		add_action( 'network_admin_menu', array( $this, 'admin_multisite_menu' ) );
	}

	/**
	 * Add settings for the intro.
	 * *
	 *
	 * @return void
	 */
	public function add_settings(): void {
		// get settings object.
		$settings_obj = Settings::get_instance()->get_settings_obj();

		// get the hidden section.
		$hidden_section = Settings::get_instance()->get_hidden_section();

		// bail if hidden section could not be loaded.
		if ( ! $hidden_section instanceof Section ) {
			return;
		}

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_service_plugins_ia' );
		$setting->set_section( $hidden_section );
		$setting->set_type( 'integer' );
		$setting->set_default( 0 );
		$setting->prevent_export( true );

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_service_plugins_ia_count' );
		$setting->set_section( $hidden_section );
		$setting->set_type( 'integer' );
		$setting->set_default( 0 );
		$setting->prevent_export( true );

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_service_plugins_ia_max' );
		$setting->set_section( $hidden_section );
		$setting->set_type( 'integer' );
		$setting->set_default( 0 );
		$setting->prevent_export( true );

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_service_plugins_ia_title' );
		$setting->set_section( $hidden_section );
		$setting->set_type( 'string' );
		$setting->set_default( '' );
		$setting->prevent_export( true );

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_service_plugins_ia_result' );
		$setting->set_section( $hidden_section );
		$setting->set_type( 'array' );
		$setting->set_default( array() );
		$setting->set_show_in_rest( array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) );
		$setting->prevent_export( true );

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_service_plugins_ia_name' );
		$setting->set_section( $hidden_section );
		$setting->set_type( 'string' );
		$setting->set_default( '' );
		$setting->prevent_export( true );
	}

	/**
	 * Install a plugin by request.
	 *
	 * @return void
	 */
	public function install_and_activate_plugin_by_request(): void {
		// check nonce.
		check_admin_referer( 'efml-install-plugin', 'nonce' );

		// bail if user has not the required permissions.
		if ( ! current_user_can( 'install_plugins' ) || is_multisite() ) {
			wp_safe_redirect( wp_get_referer() );
			return;
		}

		// get the requested service name.
		$service_name = Request::get( INPUT_GET, 'name', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// get service object by this given name.
		$service_obj = $this->get_service_by_name( $service_name );

		// bail if the service could not be loaded.
		if ( ! $service_obj instanceof Service_Base ) {
			wp_safe_redirect( wp_get_referer() );
			return;
		}

		// get the source configuration for the plugin.
		$source_config = $service_obj->get_source_config();

		// select the handler for the given source.
		$source = false;
		foreach ( $this->get_source_types_as_object() as $plugin_source_type ) {
			// bail if it does not match.
			if ( $plugin_source_type->get_name() !== $source_config['type'] ) {
				continue;
			}

			// set this source type.
			$source = $plugin_source_type;
		}

		// bail if no source type could be found.
		if ( ! $source instanceof Plugin_Sources_Base ) {
			wp_safe_redirect( wp_get_referer() );
			return;
		}

		// get the file from the external source, save the absolute local path.
		$plugin_zip = $source->get_file( $source_config );

		// bail if no plugin zip could be loaded.
		if ( empty( $plugin_zip ) ) {
			// show the reason, if it is known.
			if ( '' !== $source->get_error() ) {
				$transient_obj = Transients::get_instance()->add();
				$transient_obj->set_type( 'error' );
				$transient_obj->set_name( 'efml_error_installing_plugin' );
				$transient_obj->set_message( '<strong>' . __( 'The plugin could not be installed and activated!', 'external-files-in-media-library' ) . '</strong> ' . esc_html( $source->get_error() ) );
				$transient_obj->save();
			}

			// forward user.
			wp_safe_redirect( wp_get_referer() );
			return;
		}

		// install it.
		$this->install_and_activate_plugin( $plugin_zip, $service_obj->get_plugin_slug(), $service_obj->get_plugin_main_file() );

		// trigger hint, if the installation was not successfully.
		if ( ! Helper::is_plugin_active( $service_obj->get_plugin_main_file() ) ) {
			// show ok message.
			$transient_obj = Transients::get_instance()->add();
			$transient_obj->set_type( 'error' );
			$transient_obj->set_name( 'efml_error_installing_plugin' );
			$transient_obj->set_message( '<strong>' . __( 'The plugin could not be installed and activated!', 'external-files-in-media-library' ) . '</strong>' );
			$transient_obj->save();

			// forward user.
			wp_safe_redirect( wp_get_referer() );
			return;
		}

		// forward user to the service page.
		wp_safe_redirect( $service_obj->get_forward_url() );
		exit;
	}

	/**
	 * Install and activate the plugin of the given service, e.g. from the quickstart.
	 *
	 * Uses the same steps as the installation via the list of services and logs the reason, if it fails.
	 *
	 * @param Service_Plugin_Base $service_obj The service object of the not installed plugin.
	 *
	 * @return true|WP_Error
	 */
	public function install_and_activate_service_plugin( Service_Plugin_Base $service_obj ): true|WP_Error {
		// get the label of the plugin for the messages.
		$label = $service_obj->get_plugin_label();

		// bail if the user is not allowed to install plugins.
		if ( ! current_user_can( 'install_plugins' ) ) {
			return new WP_Error( 'efml_plugin_not_allowed', __( 'You are not allowed to install plugins. Please contact your administrator.', 'external-files-in-media-library' ) );
		}

		// bail if this is a multisite: plugins could only be installed in the network.
		if ( is_multisite() ) {
			return new WP_Error( 'efml_plugin_multisite', __( 'In a multisite network, plugins could only be installed by the administrator of the network.', 'external-files-in-media-library' ) );
		}

		// bail if the plugin is already active.
		if ( Helper::is_plugin_active( $service_obj->get_plugin_main_file() ) ) {
			return true;
		}

		// get the source configuration for the plugin.
		$source_config = $service_obj->get_source_config();

		// get the source.
		$source = $this->get_source_by_name( $source_config['type'] ?? '' );

		// bail if the source is unknown.
		if ( ! $source instanceof Plugin_Sources_Base ) {
			return $this->get_installation_error( 'efml_plugin_source', __( 'The source of the plugin is unknown.', 'external-files-in-media-library' ), $label );
		}

		// load the release, if the plugin is not installed.
		$plugin_zip = '';
		if ( ! Helper::is_plugin_installed( $service_obj->get_plugin_main_file() ) ) {
			$plugin_zip = $source->get_file( $source_config );

			// bail if it could not be loaded.
			if ( empty( $plugin_zip ) ) {
				return $this->get_installation_error( 'efml_plugin_download', '' !== $source->get_error() ? $source->get_error() : __( 'The plugin could not be downloaded. Please check whether your server can reach GitHub, or install the plugin manually.', 'external-files-in-media-library' ), $label );
			}
		}

		// install and activate it.
		$this->install_and_activate_plugin( '' !== $plugin_zip ? $plugin_zip : $service_obj->get_plugin_main_file(), $service_obj->get_plugin_slug(), $service_obj->get_plugin_main_file() );

		// bail if it is not active (the installation changes the state, which PHPStan does not know).
		if ( ! Helper::is_plugin_active( $service_obj->get_plugin_main_file() ) ) { // @phpstan-ignore booleanNot.alwaysTrue
			return $this->get_installation_error( 'efml_plugin_activation', __( 'The plugin could not be installed or activated. Please check the write permissions of your plugin directory, or install the plugin manually.', 'external-files-in-media-library' ), $label );
		}

		// log the success.
		/* translators: %1$s will be replaced by the name of a plugin. */
		Log::get_instance()->create( sprintf( __( 'The plugin %1$s has been installed and activated.', 'external-files-in-media-library' ), $label ), '', 'success', 2 ); // @phpstan-ignore deadCode.unreachable

		// return true as the plugin is active.
		return true;
	}

	/**
	 * Log the error of an installation and return it.
	 *
	 * @param string $code    The code of the error.
	 * @param string $message The message.
	 * @param string $label   The name of the plugin.
	 *
	 * @return WP_Error
	 */
	private function get_installation_error( string $code, string $message, string $label ): WP_Error {
		/* translators: %1$s will be replaced by the name of a plugin. */
		Log::get_instance()->create( sprintf( __( 'The plugin %1$s could not be installed:', 'external-files-in-media-library' ), $label ) . ' ' . $message, '', 'error' );
		return new WP_Error( $code, $message );
	}

	/**
	 * Install and activate the given plugin by its absolute local path and slug.
	 *
	 * @param string $path        The absolute path to the plugin to install.
	 * @param string $plugin_slug The plugin slug.
	 * @param string $plugin_main_file The plugin main file.
	 *
	 * @return void
	 */
	private function install_and_activate_plugin( string $path, string $plugin_slug, string $plugin_main_file ): void {
		// bail if capability is not given.
		if ( ! current_user_can( 'install_plugins' ) ) {
			return;
		}

		// bail if any of these values are empty.
		if ( empty( $path ) || empty( $plugin_slug ) || empty( $plugin_main_file ) ) {
			return;
		}

		// set the plugin directory for this plugin.
		$plugin_dir = WP_PLUGIN_DIR . '/' . $plugin_slug;

		// bail if this directory does already exist.
		$wp_filesystem = Helper::get_wp_filesystem();
		if ( $wp_filesystem->exists( $plugin_dir ) ) {
			// check if it is active.
			if ( ! Helper::is_plugin_active( $plugin_main_file ) ) {
				// set the progress title.
				update_option( 'eml_service_plugins_ia_title', __( 'Activating the plugin', 'external-files-in-media-library' ) );

				// set the actual step.
				update_option( 'eml_service_plugins_ia_count', 4 );

				// activate the plugin.
				require_once ABSPATH . 'wp-admin/includes/admin.php';
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				activate_plugin( $plugin_main_file );
			}

			// do nothing more.
			return;
		}

		// set the progress title.
		update_option( 'eml_service_plugins_ia_title', __( 'Installing the plugin', 'external-files-in-media-library' ) );

		// set the actual step.
		update_option( 'eml_service_plugins_ia_count', 3 );

		// unpack this package in the plugin directory.
		include_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$upgrader = new WP_Upgrader( new Upgrader_Skin() );
		$upgrader->init();
		$install_result = $upgrader->run(
			array(
				'package'     => $path,
				'destination' => $plugin_dir,
			)
		);

		// bail if the unpacking was not successfully.
		if ( is_wp_error( $install_result ) ) {
			return;
		}

		// bail if the required plugin dir does not exist.
		if ( ! $wp_filesystem->exists( $plugin_dir ) ) { // @phpstan-ignore booleanNot.alwaysTrue
			return;
		}

		// set the progress title.
		update_option( 'eml_service_plugins_ia_title', __( 'Activating the plugin', 'external-files-in-media-library' ) ); // @phpstan-ignore deadCode.unreachable

		// set the actual step.
		update_option( 'eml_service_plugins_ia_count', 4 );

		// if we are in a multisite, do not enable it.
		if ( is_multisite() ) {
			return;
		}

		// activate the plugin.
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		activate_plugin( $plugin_main_file );
	}

	/**
	 * Return the list of possible plugin source types as array.
	 *
	 * @return array<int,Plugin_Sources_Base>
	 */
	private function get_source_types_as_object(): array {
		// create the list of objects.
		$list = array();

		// create an object for each type.
		foreach ( $this->get_source_types() as $source_type_name ) {
			// bail if class name does not exist.
			if ( ! class_exists( $source_type_name ) ) {
				continue;
			}

			// get the object.
			$obj = new $source_type_name();

			// bail if object is not "Schedules_Base".
			if ( ! $obj instanceof Plugin_Sources_Base ) {
				continue;
			}

			// add this object to the list.
			$list[] = $obj;
		}

		// return the resulting list.
		return $list;
	}

	/**
	 * Return list of possible plugin sources for services of this plugin.
	 *
	 * @return array<int,string>
	 */
	private function get_source_types(): array {
		$list = array(
			'\ExternalFilesInMediaLibrary\Plugin\Admin\Plugin_Sources\GitHub',
			'\ExternalFilesInMediaLibrary\Plugin\Admin\Plugin_Sources\WordPressRepository',
		);

		/**
		 * Filter the list of possible plugin sources for services of this plugin.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param array<int,string> $list List of plugin sources.
		 */
		return apply_filters( 'efml_plugin_sources', $list );
	}

	/**
	 * Activate a plugin by request.
	 *
	 * @return void
	 */
	public function activate_plugin_by_request(): void {
		// check nonce.
		check_admin_referer( 'efml-activate-plugin', 'nonce' );

		// bail if user has not the required permissions, or if we are in a multisite network.
		if ( ! current_user_can( 'install_plugins' ) || is_multisite() ) {
			wp_safe_redirect( wp_get_referer() );
			return;
		}

		// get the requested service name.
		$service_name = Request::get( INPUT_GET, 'name', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// get service object by this given name.
		$service_obj = $this->get_service_by_name( $service_name );

		// bail if the service could not be loaded.
		if ( ! $service_obj instanceof Service_Base ) {
			wp_safe_redirect( wp_get_referer() );
			return;
		}

		// get the source configuration for the plugin.
		$source_config = $service_obj->get_source_config();

		// bail if no plugin mail file is set.
		if ( empty( $source_config['plugin_main_file'] ) ) {
			wp_safe_redirect( wp_get_referer() );
			return;
		}

		// activate the plugin.
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		activate_plugin( $source_config['plugin_main_file'] );

		// trigger hint, if the activation was not successfully.
		if ( ! Helper::is_plugin_active( $service_obj->get_plugin_main_file() ) ) {
			// show ok message.
			$transient_obj = Transients::get_instance()->add();
			$transient_obj->set_type( 'error' );
			$transient_obj->set_name( 'efml_error_activation_plugin' );
			$transient_obj->set_message( '<strong>' . __( 'The plugin could not be activated!', 'external-files-in-media-library' ) . '</strong>' );
			$transient_obj->save();

			// forward user.
			wp_safe_redirect( wp_get_referer() );
			return;
		}

		// forward user to the service page.
		wp_safe_redirect( Directory_Listing::get_instance()->get_view_directory_url( $service_obj ) );
	}

	/**
	 * Return the service object by given name incl. check if it is a plugin object.
	 *
	 * @param mixed $service_name The given service name.
	 *
	 * @return Service_Base|false
	 */
	private function get_service_by_name( mixed $service_name ): Service_Base|false {
		// bail if given name is not a string.
		if ( ! is_string( $service_name ) ) {
			return false;
		}

		// get the service object.
		$service_obj = Services::get_instance()->get_service_by_name( $service_name );

		// bail if service could not be loaded.
		if ( ! $service_obj instanceof Service_Base ) {
			return false;
		}

		// bail if service is not a plugin.
		if ( ! $service_obj->is_plugin() ) {
			return false;
		}

		// return the service object.
		return $service_obj;
	}

	/**
	 * Installation and activate a service plugin by AJAX request.
	 *
	 * This also activated a service plugin that is already installed.
	 *
	 * @return void
	 */
	public function install_and_activate_plugin_by_ajax(): void {
		// check nonce.
		check_ajax_referer( 'efml-install-and-activate-plugin', 'nonce' );

		// mark as running.
		update_option( 'eml_service_plugins_ia', time() );

		// set max count of steps.
		update_option( 'eml_service_plugins_ia_max', 4 );

		// set the actual step.
		update_option( 'eml_service_plugins_ia_count', 1 );

		// reset the result.
		update_option( 'eml_service_plugins_ia_result', array() );

		// set the progress title.
		update_option( 'eml_service_plugins_ia_title', __( 'Checking environment', 'external-files-in-media-library' ) );

		// bail if user has not the capability to install plugins.
		if ( ! current_user_can( 'install_plugins' ) ) {
			// set the result.
			update_option(
				'eml_service_plugins_ia_result',
				array(
					'<p>' . __( 'You are not allowed to install plugins. Please contact your administrator.', 'external-files-in-media-library' ) . '</p>',
				)
			);

			// delete running marker.
			update_option( 'eml_service_plugins_ia', 0 );

			// send error.
			wp_send_json_error();
		}

		// get the requested service name.
		$service_name = Request::get( INPUT_POST, 'name', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// get service object by this given name.
		$service_obj = $this->get_service_by_name( $service_name );

		// bail if the service could not be loaded.
		if ( ! $service_obj instanceof Service_Base ) {
			// set the result.
			update_option(
				'eml_service_plugins_ia_result',
				array(
					'<p>' . __( 'The requested service is not valid.', 'external-files-in-media-library' ) . '</p>',
				)
			);

			// delete running marker.
			update_option( 'eml_service_plugins_ia', 0 );

			// send error.
			wp_send_json_error();
		}

		// get the source configuration for the plugin.
		$source_config = $service_obj->get_source_config();

		// secure the main plugin file name.
		$plugin_mail_file = $service_obj->get_plugin_main_file();
		update_option( 'eml_service_plugins_ia_name', $plugin_mail_file );

		// select the handler for the given source.
		$source = $this->get_source_by_name( $source_config['type'] );

		// bail if no source type could be found.
		if ( ! $source instanceof Plugin_Sources_Base ) {
			// set the result.
			update_option(
				'eml_service_plugins_ia_result',
				array(
					'<p>' . __( 'The requested source is unknown.', 'external-files-in-media-library' ) . '</p>',
				)
			);

			// delete running marker.
			update_option( 'eml_service_plugins_ia', 0 );

			// send error.
			wp_send_json_error();
		}

		// check if plugin is installed, but not activated.
		if ( ! Helper::is_plugin_installed( $source_config['plugin_main_file'] ) ) {

			// set the progress title.
			update_option( 'eml_service_plugins_ia_title', __( 'Downloading plugin release', 'external-files-in-media-library' ) );

			// set the actual step.
			update_option( 'eml_service_plugins_ia_count', 2 );

			// get the file from the external source, save the absolute local path.
			$plugin_zip = $source->get_file( $source_config );

			// bail if no plugin zip could be loaded.
			if ( empty( $plugin_zip ) ) {
				// set the result.
				update_option(
					'eml_service_plugins_ia_result',
					array(
						'<p>' . __( 'Could not download the plugin release.', 'external-files-in-media-library' ) . ' ' . esc_html( $source->get_error() ) . '</p>' . Knowledge_Base::get_instance()->get_hint( $source->get_error() ),
					)
				);

				// delete running marker.
				update_option( 'eml_service_plugins_ia', 0 );

				// send error.
				wp_send_json_error();
			}
		} else {
			// set the path to the installed, but not activated plugin file.
			$plugin_zip = WP_PLUGIN_DIR . '/' . $source_config['plugin_main_file'];
		}

		// install and activate it.
		$this->install_and_activate_plugin( $plugin_zip, $service_obj->get_plugin_slug(), $plugin_mail_file );

		// trigger hint, if the installation was not successfully.
		if ( ! is_multisite() && ! Helper::is_plugin_active( $plugin_mail_file ) ) {
			// set the result.
			update_option(
				'eml_service_plugins_ia_result',
				array(
					'<p>' . __( 'Could not activate the plugin.', 'external-files-in-media-library' ) . '</p>',
				)
			);

			// delete running marker.
			update_option( 'eml_service_plugins_ia', 0 );

			// send error.
			wp_send_json_error();
		}

		// delete running marker.
		update_option( 'eml_service_plugins_ia', 0 );

		// send ok.
		wp_send_json_success();
	}

	/**
	 * Return info about state of installing and activating a plugin via AJAX.
	 *
	 * @return void
	 */
	public function get_info_about_install_and_activate_service_plugin_via_ajax(): void {
		// check nonce.
		check_ajax_referer( 'efml-get-install-and-activate-plugin-info-nonce', 'nonce' );

		// check capability.
		if ( ! current_user_can( 'install_plugins' ) ) {
			return;
		}

		// get the running marker.
		$running = absint( get_option( 'eml_service_plugins_ia' ) );

		// if installation and activation is not running anymore, build the dialog for the response.
		$dialog = array();
		if ( 0 === $running ) {
			// set the plugin name for response.
			$plugin_name = '';

			// get the plugin data, if the plugin exists (e.g. not after a failed installation).
			$plugin_file = (string) get_option( 'eml_service_plugins_ia_name', '' );
			$plugin_data = '' !== $plugin_file && Helper::is_plugin_installed( $plugin_file ) ? get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_file, false, false ) : array();

			// get the plugin name from its data array.
			if ( ! empty( $plugin_data['Name'] ) ) {
				$plugin_name = $plugin_data['Name'];
			}

			// prepare the title.
			$title = __( 'Installation and activation has been executed', 'external-files-in-media-library' );

			// set default text.
			$texts = array(
				/* translators: %1$s will be replaced by the plugin name. */
				'<p>' . sprintf( __( 'The plugin %1$s has been installed and activated.', 'external-files-in-media-library' ), '<em>' . $plugin_name . '</em>' ) . '</p>',
			);

			// set default button.
			$buttons = array(
				array(
					'action'  => 'closeDialog();',
					'variant' => 'primary',
					'text'    => __( 'Done', 'external-files-in-media-library' ),
				),
			);

			// get the requested service name.
			$service_name = Request::get( INPUT_POST, 'name', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

			// Get the service object of the plugin, which has just been installed and activated.
			// It is now a normal service, not a plugin service anymore.
			$service_obj = Services::get_instance()->get_service_by_name( $service_name );

			// get the result, if set, and replace the default text with its contents.
			$result = get_option( 'eml_service_plugins_ia_result' );
			if ( is_array( $result ) && ! empty( $result ) ) {
				$texts = $result;
			}

			// set the button as link if service could be loaded.
			if ( empty( $result ) && $service_obj instanceof Service_Base ) {
				$buttons[0]['action'] = 'location.href="' . $service_obj->get_forward_url() . '"';
			}

			// show other text in multisite.
			if ( is_multisite() ) {
				$url   = add_query_arg(
					array(
						'service'       => 'External files',
						'plugin_status' => 'all',
					),
					get_admin_url() . 'network/plugins.php'
				);
				$title = __( 'Installation has been executed', 'external-files-in-media-library' );
				/* translators: %1$s will be replaced by the plugin name. */
				$texts[0]             = '<p>' . sprintf( __( 'The plugin %1$s has been installed. You can now activate it on the websites in your network.', 'external-files-in-media-library' ), '<em>' . $plugin_name . '</em>' ) . '</p>';
				$buttons[0]['action'] = 'location.href="' . $url . '";';
			}

			// create the dialog.
			$dialog = array(
				'detail' => array(
					'className' => 'efml',
					'title'     => $title,
					'texts'     => $texts,
					'buttons'   => $buttons,
				),
			);
		}

		// return import info.
		wp_send_json(
			array(
				absint( get_option( 'eml_service_plugins_ia_count', 0 ) ),
				absint( get_option( 'eml_service_plugins_ia_max', 0 ) ),
				$running,
				wp_kses_post( get_option( 'eml_service_plugins_ia_title', '' ) ),
				$dialog,
			)
		);
	}

	/**
	 * Return a plugin source by given name.
	 *
	 * @param string $name The given name.
	 *
	 * @return false|Plugin_Sources_Base
	 */
	public function get_source_by_name( string $name ): false|Plugin_Sources_Base {
		// prepare the resulting variable.
		$source = false;

		// get the source by its name.
		foreach ( $this->get_source_types_as_object() as $plugin_source_type ) {
			// bail if it does not match.
			if ( $plugin_source_type->get_name() !== $name ) {
				continue;
			}

			// set this source type.
			$source = $plugin_source_type;
		}

		// return the resulting source.
		return $source;
	}

	/**
	 * Add menu in multisite to show possible service plugins there.
	 *
	 * @return void
	 */
	public function admin_multisite_menu(): void {
		add_submenu_page(
			'plugins.php',
			__( 'External files sources', 'external-files-in-media-library' ),
			__( 'External files sources', 'external-files-in-media-library' ),
			'install_plugins',
			'efml_service_plugins',
			array( $this, 'admin_multisite_service_plugins' ),
			6
		);
	}

	/**
	 * Show list of service plugins in multisite.
	 *
	 * @return void
	 */
	public function admin_multisite_service_plugins(): void {
		// output.
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php echo esc_html__( 'Service plugins for External files in media library', 'external-files-in-media-library' ); ?></h1>
			<ul id="efml-directory-listing-services">
			<?php
			foreach ( Directory_Listings::get_instance()->get_directory_listings_objects() as $obj ) {
				// bail if this is not a service plugin.
				if ( ! $obj instanceof Service_Plugin_Base ) {
					continue;
				}

				// show it.
				?>
					<li class="efml-<?php echo esc_attr( sanitize_html_class( $obj->get_name() ) ); ?>"><span><?php echo esc_html( $obj->get_label() ); ?></span><?php echo wp_kses_post( $obj->get_description() ); ?></li>
					<?php
			}
			?>
			</ul>
		</div>
		<?php
	}
}
