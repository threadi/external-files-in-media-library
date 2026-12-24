<?php
/**
 * This file contains the handling of services we provide.
 *
 * This could be an external file platform we adapt.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Services;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Directory_Listing_Base;
use easyDirectoryListingForWordPress\Directory_Listings;
use easyDirectoryListingForWordPress\Taxonomy;
use easySettingsForWordPress\Page;
use ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing;
use ExternalFilesInMediaLibrary\Plugin\Admin\Source_Sharing;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Request;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use WP_REST_Request;
use WP_REST_Server;
use WP_Term;

/**
 * Object to handle support for specific services.
 */
class Services {

	/**
	 * Instance of actual object.
	 *
	 * @var ?Services
	 */
	private static ?Services $instance = null;

	/**
	 * Marker whether the services have been initialized in this request.
	 *
	 * @var bool
	 */
	private bool $initialized = false;

	/**
	 * Constructor, not used as this a Singleton object.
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
	 * @return Services
	 */
	public static function get_instance(): Services {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Run activation tasks on each supported ThirdParty-plugin.
	 *
	 * @return void
	 */
	public function activation(): void {
		foreach ( $this->get_services_as_objects() as $obj ) {
			$obj->activation();
		}
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		// use our own hooks.
		add_filter( 'efml_help_tabs', array( $this, 'add_help' ), 20 );
		add_filter( 'efml_dialog_settings', array( $this, 'set_dialog_settings_for_services' ) );
		add_filter( 'efml_add_dialog', array( $this, 'add_service_in_form' ), 10, 2 );
		add_filter( 'efml_add_dialog', array( $this, 'add_service_hint_in_form' ), 30, 2 );

		// mark external sources, which are not usable as the credentials of their service are defined via constants.
		add_filter( 'manage_' . Taxonomy::get_instance()->get_name() . '_custom_column', array( $this, 'show_blocked_source_in_column' ), 20, 3 );
		add_filter( 'efml_directory_listing_item_actions', array( $this, 'remove_actions_of_blocked_source' ), 100, 2 );

		// add actions.
		add_action( 'admin_action_efml_export_external_source', array( $this, 'export_external_source' ), 10, 0 );
		add_action( 'wp_ajax_import_external_source_json', array( $this, 'import_external_source_json_via_ajax' ) );

		// misc.
		add_action( 'init', array( $this, 'init_settings' ), 15 );
		add_action( 'init', array( $this, 'init_services' ) );
		add_action( 'cli_init', array( $this, 'init_services' ) );
		add_action( 'rest_api_init', array( $this, 'init_services' ) );
		add_action( 'rest_api_init', array( $this, 'register_endpoints' ) );
	}

	/**
	 * Initialize the settings.
	 *
	 * @return void
	 */
	public function init_settings(): void {
		// get the settings page.
		$settings_page = Settings::get_instance()->get_settings_obj()->get_page( Settings::get_instance()->get_menu_slug() );

		// bail if page does not exist.
		if ( ! $settings_page instanceof Page ) {
			return;
		}

		// add a new tab for services.
		$tab = $settings_page->add_tab( 'services', 20 );
		$tab->set_title( __( 'Services', 'external-files-in-media-library' ) );

		// add a tab for the hint.
		$main_services_tab = $tab->add_tab( 'services', 0 );
		$main_services_tab->set_title( __( 'Services', 'external-files-in-media-library' ) );
		$main_services_tab->set_hide_save( true );
		$main_services_tab->set_callback( array( $this, 'show_settings_services_hint' ) );
		$tab->set_default_tab( $main_services_tab );
	}

	/**
	 * Initialize all services.
	 *
	 * @return void
	 */
	public function init_services(): void {
		foreach ( $this->get_services_as_objects() as $obj ) {
			// initialize this object.
			$obj->init();
			if ( defined( 'EFML_ACTIVATION_RUNNING' ) && method_exists( $obj, 'add_settings' ) ) {
				$obj->add_settings();
			}
		}

		// mark the services as initialized.
		$this->initialized = true;
	}

	/**
	 * Return whether the services have been initialized in this request.
	 *
	 * Before that, no service is known. Checks for the availability of a service must not
	 * run before, otherwise every service would be missing.
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @return bool
	 */
	public function is_initialized(): bool {
		return $this->initialized;
	}

	/**
	 * Return the hint, that the service with the given name is not available.
	 *
	 * Names the extension, which provides the service, if it is known.
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @param string $name The name of the service (the type of the external source).
	 *
	 * @return string
	 */
	public function get_missing_service_hint( string $name ): string {
		// search the extension, which provides this service.
		foreach ( Directory_Listing::get_instance()->get_service_plugins() as $plugin_obj ) {
			// get the services of this extension.
			$services = $plugin_obj->get_provided_services();

			// bail if this extension does not provide the service.
			if ( ! isset( $services[ $name ] ) ) {
				continue;
			}

			// get the label of the extension.
			$plugin_label = $plugin_obj->get_plugin_label();
			if ( '' === $plugin_label ) {
				$plugin_label = $plugin_obj->get_label();
			}

			/* translators: %1$s will be replaced by the service title (e.g. Cloudflare R2), %2$s by the name of the extension. */
			return sprintf( __( 'The service %1$s is not available, because the extension %2$s is not active.', 'external-files-in-media-library' ), $services[ $name ], $plugin_label );
		}

		/* translators: %1$s will be replaced by the name of the service. */
		return sprintf( __( 'The service %1$s is not available. Maybe the plugin, which provides it, is not active.', 'external-files-in-media-library' ), $name );
	}

	/**
	 * Register our custom REST endpoints.
	 *
	 * @return void
	 */
	public function register_endpoints(): void {
		// register endpoint to return the possible services.
		register_rest_route(
			'external-files-in-media-library/v1',
			'/services/',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_services_via_rest' ),
				'permission_callback' => function () {
					return current_user_can( EFML_CAP_NAME );
				},
			)
		);

		// register endpoint to return the external sources.
		register_rest_route(
			'external-files-in-media-library/v1',
			'/sources/',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_sources_via_rest' ),
				'permission_callback' => function () {
					return current_user_can( EFML_CAP_NAME );
				},
			)
		);
	}

	/**
	 * Return list of services support we implement.
	 *
	 * @return array<int,string>
	 */
	private function get_services(): array {
		$list = array(
			'ExternalFilesInMediaLibrary\Services\Csv',
			'ExternalFilesInMediaLibrary\Services\DropBox',
			'ExternalFilesInMediaLibrary\Services\Ftp',
			'ExternalFilesInMediaLibrary\Services\Imgur',
			'ExternalFilesInMediaLibrary\Services\Local',
			'ExternalFilesInMediaLibrary\Services\Multisite',
			'ExternalFilesInMediaLibrary\Services\Rest',
			'ExternalFilesInMediaLibrary\Services\Vimeo',
			'ExternalFilesInMediaLibrary\Services\WebDav',
			'ExternalFilesInMediaLibrary\Services\Xml',
			'ExternalFilesInMediaLibrary\Services\Youtube',
			'ExternalFilesInMediaLibrary\Services\Zip',
		);

		// show deprecated warning for the old hook name.
		$list = apply_filters_deprecated( 'eml_services_support', array( $list ), '5.0.0', 'efml_services_support' );

		/**
		 * Filter the list of third party support.
		 *
		 * @since 3.0.0 Available since 3.0.0.
		 * @param array<int,string> $list List of third party support.
		 */
		return apply_filters( 'efml_services_support', $list );
	}

	/**
	 * Return all supported services as objects.
	 *
	 * @return array<int,Service>
	 */
	public function get_services_as_objects(): array {
		// create the list.
		$services = array();

		// initiate each supported service.
		foreach ( $this->get_services() as $service_class_name ) {
			// bail if class does not exist.
			if ( ! class_exists( $service_class_name ) ) {
				continue;
			}

			// get class name with method.
			$class_name = $service_class_name . '::get_instance';

			// bail if it is not callable.
			if ( ! is_callable( $class_name ) ) {
				continue;
			}

			// initiate object.
			$obj = $class_name();

			// bail if object is not a service object.
			if ( ! $obj instanceof Service ) {
				continue;
			}

			// add the object to the list.
			$services[] = $obj;
		}

		// return the resulting list.
		return $services;
	}

	/**
	 * Add help for the settings of this plugin.
	 *
	 * @param array<array<string>> $help_list List of help tabs.
	 *
	 * @return array<array<string>>
	 */
	public function add_help( array $help_list ): array {
		$content  = '<h1>' . __( 'Get files from external sources', 'external-files-in-media-library' ) . '</h1>';
		$content .= '<p>' . __( 'The plugin allows you to integrate files from different external sources into your media library.', 'external-files-in-media-library' ) . '</p>';
		$content .= '<h3>' . __( 'How to use', 'external-files-in-media-library' ) . '</h3>';
		/* translators: %1$s will be replaced by a URL. */
		$content .= '<ol><li>' . sprintf( __( 'Go to Media > <a href="%1$s">Add External Files</a>.', 'external-files-in-media-library' ), esc_url( Directory_Listing::get_instance()->get_view_directory_url( false ) ) ) . '</li>';
		$content .= '<li>' . __( 'Choose the external source you want to use.', 'external-files-in-media-library' ) . '</li>';
		$content .= '<li>' . __( 'Enter your credentials to use the service for your external directory, if requested.', 'external-files-in-media-library' ) . '</li>';
		$content .= '<li>' . __( 'Choose the files you want to import into your media library.', 'external-files-in-media-library' ) . '</li>';
		$content .= '</ol>';

		// add help for the settings of this plugin.
		$help_list[] = array(
			'id'      => 'eml-directory',
			'title'   => __( 'Using external sources', 'external-files-in-media-library' ),
			'content' => $content,
		);

		// return list of help.
		return $help_list;
	}

	/**
	 * Return service by its name.
	 *
	 * @param string $method The name of the method.
	 *
	 * @return Directory_Listing_Base|false
	 */
	public function get_service_by_name( string $method ): Directory_Listing_Base|false {
		$directory_listing_obj = false;
		foreach ( Directory_Listings::get_instance()->get_directory_listings_objects() as $obj ) {
			// bail if name does not match.
			if ( $method !== $obj->get_name() ) {
				continue;
			}

			$directory_listing_obj = $obj;
		}

		// return resulting object.
		return $directory_listing_obj;
	}

	/**
	 * Return whether the given external source could not be used, because the credentials of its service
	 * are defined via constants for another server.
	 *
	 * The external source and its settings are kept, so it could be used again after removing the constants.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	public function is_source_blocked_by_constants( int $term_id ): bool {
		// bail if no ID is given.
		if ( $term_id <= 0 ) {
			return false;
		}

		// get the service of this external source.
		$service_obj = $this->get_service_by_name( (string) get_term_meta( $term_id, 'type', true ) );

		// bail if this is not a service object.
		if ( ! $service_obj instanceof Service_Base ) {
			return false;
		}

		// get the fields of this source.
		$entry  = Taxonomy::get_instance()->get_entry( $term_id );
		$fields = isset( $entry['fields'] ) && is_array( $entry['fields'] ) ? $entry['fields'] : array();

		// return whether the path or the fields of this source are blocked.
		$result = $service_obj->is_target_blocked_by_constants( (string) get_term_meta( $term_id, 'path', true ), $fields );

		/**
		 * Filter whether an external source is not usable, because the credentials of its service
		 * are defined via constants for another server.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 * @param bool $result True if the source is not usable.
		 * @param int $term_id The ID of the external source.
		 */
		return apply_filters( 'efml_source_blocked_by_constants', $result, $term_id );
	}

	/**
	 * Return the hint for an external source, which is not usable because of constants.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return string
	 */
	public function get_blocked_source_hint( int $term_id ): string {
		// get the service object.
		$service_obj = $this->get_service_by_name( (string) get_term_meta( $term_id, 'type', true ) );

		// get its label.
		$label = $service_obj instanceof Directory_Listing_Base ? $service_obj->get_label() : (string) get_term_meta( $term_id, 'type', true );

		/* translators: %1$s will be replaced by the service title (e.g. FTP). */
		return sprintf( __( 'Not usable, as long as the access data for %1$s are defined as constants for another server, e.g. in your wp-config.php.', 'external-files-in-media-library' ), $label );
	}

	/**
	 * Log that the given external source could not be used because of constants.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return void
	 */
	public function log_blocked_source( int $term_id ): void {
		Log::get_instance()->create( $this->get_blocked_source_hint( $term_id ), (string) get_term_meta( $term_id, 'path', true ), 'error' );
	}

	/**
	 * Show the hint in the column "connect" of the list of external sources, if the source is not usable.
	 *
	 * @param string $content     The content.
	 * @param string $column_name The column name.
	 * @param int    $term_id     The ID of the external source.
	 *
	 * @return string
	 */
	public function show_blocked_source_in_column( string $content, string $column_name, int $term_id ): string {
		// bail if this is not the column to connect.
		if ( 'connect' !== $column_name ) {
			return $content;
		}

		// bail if the source is usable.
		if ( ! $this->is_source_blocked_by_constants( $term_id ) ) {
			return $content;
		}

		// return the hint.
		return '<em>' . esc_html( $this->get_blocked_source_hint( $term_id ) ) . '</em>';
	}

	/**
	 * Remove the actions to use an external source, if it is not usable. Only editing, renaming and deleting is kept.
	 *
	 * @param array<string,string> $actions List of actions.
	 * @param WP_Term              $term    The external source.
	 *
	 * @return array<string,string>
	 */
	public function remove_actions_of_blocked_source( array $actions, WP_Term $term ): array {
		// bail if the source is usable.
		if ( ! $this->is_source_blocked_by_constants( $term->term_id ) ) {
			return $actions;
		}

		// keep only the actions to edit, rename and delete the entry.
		return array_intersect_key( $actions, array_flip( array( 'edit', 'delete', 'rename' ) ) );
	}

	/**
	 * Return the names of the services, to which URLs of the given protocol belong.
	 *
	 * If the credentials of such a service are defined via constants, URLs of this protocol could only be used
	 * on the server of these constants. Protocols, which are used by other services only in parts (like HTTP
	 * by the REST API service), are not listed here.
	 *
	 * @param string $name The name of the protocol.
	 *
	 * @return array<int,string>
	 */
	public function get_service_names_for_blocking( string $name ): array {
		// list of protocols, which belong to services with other names.
		$mapping = array(
			'sftp' => array( 'ftp' ),
		);

		// create the list.
		$names = array( $name );
		if ( isset( $mapping[ $name ] ) ) {
			$names = array_merge( $names, $mapping[ $name ] );
		}

		/**
		 * Filter the names of the services, to which URLs of a protocol belong. If the credentials of such a
		 * service are defined via constants, URLs of this protocol could only be used on their server.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 * @param array<int,string> $names List of service names.
		 * @param string $name The name of the protocol.
		 */
		return apply_filters( 'efml_service_names_for_blocking', $names, $name );
	}

	/**
	 * Return the names of the services, whose constants could be used for the given service or protocol name.
	 *
	 * Some protocols are used by services with other names, e.g. the HTTP protocol by the REST API service.
	 *
	 * @param string $name The name of the service or protocol.
	 *
	 * @return array<int,string>
	 */
	public function get_service_names_for_constants( string $name ): array {
		// list of protocols, which are used by services with other names.
		$mapping = array(
			'sftp' => array( 'ftp' ),
			'http' => array( 'rest' ),
		);

		// create the list.
		$names = array( $name );
		if ( isset( $mapping[ $name ] ) ) {
			$names = array_merge( $names, $mapping[ $name ] );
		}

		/**
		 * Filter the names of the services, whose constants could be used for a service or protocol.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 * @param array<int,string> $names List of service names.
		 * @param string $name The name of the service or protocol.
		 */
		return apply_filters( 'efml_service_names_for_constants', $names, $name );
	}

	/**
	 * Replace the values of the given fields with the values of constants of the given services.
	 *
	 * @param array<string,mixed> $fields        List of fields.
	 * @param array<int,string>   $service_names List of service names.
	 * @param string              $url           The URL, which should be used with these fields.
	 *
	 * @return array<string,mixed>
	 */
	public function apply_constants_to_fields( array $fields, array $service_names, string $url ): array {
		foreach ( array_unique( $service_names ) as $service_name ) {
			// get the service object.
			$service_obj = $this->get_service_by_name( $service_name );

			// bail if this is not a service object.
			if ( ! $service_obj instanceof Service_Base ) {
				continue;
			}

			// apply its constants.
			$fields = $service_obj->apply_constants_to_fields( $fields, $url );
		}

		// return the resulting fields.
		return $fields;
	}

	/**
	 * Format the import dialog settings if "service" is given.
	 *
	 * This will prevent a visible dialog and start the import automatic.
	 *
	 * Exception: the user has configured to show this dialog.
	 *
	 * @param array<string,mixed> $settings The dialog settings.
	 *
	 * @return array<string,mixed>
	 */
	public function set_dialog_settings_for_services( array $settings ): array {
		// bail if "service" is not set.
		if ( ! isset( $settings['service'] ) ) {
			return $settings;
		}

		// set dialog settings for prevent a visible dialog with options.
		$settings['no_textarea']    = true;
		$settings['no_services']    = true;
		$settings['no_credentials'] = true;
		$settings['no_dialog']      = 1 === absint( get_user_meta( get_current_user_id(), 'efml_hide_dialog', true ) );

		// return the resulting dialog settings.
		return $settings;
	}

	/**
	 * Show hint on direct call of services tab under settings.
	 *
	 * @return void
	 */
	public function show_settings_services_hint(): void {
		echo '<h2>' . esc_html__( 'Settings for services', 'external-files-in-media-library' ) . '</h2>';

		// use the same wrapper as the tables for logs and queue, so the spacing is the same.
		echo '<div class="wrap eml-services-table">';
		echo '<p>' . esc_html__( 'Services help you access external data sources for files.', 'external-files-in-media-library' );
		echo '<br><strong>' . esc_html__( 'Select one of the services to access its settings.', 'external-files-in-media-library' ) . '</strong></p>';

		// show the list of all services.
		$this->show_services_overview();
		echo '</div>';
	}

	/**
	 * Return the definitions of the features of services, which are shown e.g. on the tiles to choose a service.
	 *
	 * Each feature has a label, the name of its SVG icon (WordPress 7.2 and newer) and a Dashicon as fallback.
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @return array<string,array{label: string, icon: string, dashicon: string}>
	 */
	public function get_feature_definitions(): array {
		$list = array(
			'sync'      => array(
				'label'    => __( 'Synchronization', 'external-files-in-media-library' ),
				'icon'     => 'core-admin/update',
				'dashicon' => 'dashicons-update',
			),
			'export'    => array(
				'label'    => __( 'Export', 'external-files-in-media-library' ),
				'icon'     => 'core-admin/upload',
				'dashicon' => 'dashicons-upload',
			),
			'private'   => array(
				'label'    => __( 'No direct access at the source', 'external-files-in-media-library' ),
				'icon'     => 'core-admin/shield',
				'dashicon' => 'dashicons-shield',
			),
			'constants' => array(
				'label'    => __( 'Access data via constants', 'external-files-in-media-library' ),
				'icon'     => 'core-admin/key',
				'dashicon' => 'dashicons-admin-network',
			),
		);

		/**
		 * Filter the definitions of the features of services.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 * @param array<string,array{label: string, icon: string, dashicon: string}> $list List of features.
		 */
		return apply_filters( 'efml_service_feature_definitions', $list );
	}

	/**
	 * Return the HTML code with the icons for the features of the given service.
	 *
	 * @param Directory_Listing_Base $obj The service object.
	 *
	 * @return string
	 */
	public function get_feature_icons( Directory_Listing_Base $obj ): string {
		// get the service object.
		$service_obj = $this->get_service_for_listing( $obj );

		// bail if this is not a service object.
		if ( ! $service_obj instanceof Service_Base ) {
			return '';
		}

		// get the features of this service.
		$features = $service_obj->get_features();

		// collect the icons.
		$icons = '';
		foreach ( $this->get_feature_definitions() as $name => $definition ) {
			// bail if the service does not support this feature.
			if ( empty( $features[ $name ] ) ) {
				continue;
			}

			// add the icon.
			$icons .= Helper::get_icon( $definition['icon'], $definition['dashicon'], $definition['label'], 18 );
		}

		// return the resulting icons.
		return $icons;
	}

	/**
	 * Return the names of the features of the given service, which it supports.
	 *
	 * @param Directory_Listing_Base $obj The service object.
	 *
	 * @return array<int,string>
	 */
	public function get_supported_features( Directory_Listing_Base $obj ): array {
		// get the service object.
		$service_obj = $this->get_service_for_listing( $obj );

		// bail if this is not a service object.
		if ( ! $service_obj instanceof Service_Base ) {
			return array();
		}

		// return the names of the supported features.
		return array_keys( array_filter( $service_obj->get_features() ) );
	}

	/**
	 * Return the service object for the given directory listing object.
	 *
	 * Some services extend directory listing objects of other libraries (e.g. "Local"), their features and
	 * search terms are defined by the service object with the same name.
	 *
	 * @param Directory_Listing_Base $obj The directory listing object.
	 *
	 * @return Service_Base|false
	 */
	public function get_service_for_listing( Directory_Listing_Base $obj ): Service_Base|false {
		// return the object, if it is a service object.
		if ( $obj instanceof Service_Base ) {
			return $obj;
		}

		// search for a service object with the same name.
		foreach ( $this->get_services_as_objects() as $service_obj ) {
			if ( $service_obj instanceof Service_Base && $service_obj->get_name() === $obj->get_name() ) {
				return $service_obj;
			}
		}

		// return false, as no service object could be found.
		return false;
	}

	/**
	 * Return the services for the overview in the settings, sorted by their labels.
	 *
	 * @return array<int,Service_Base>
	 */
	public function get_services_for_overview(): array {
		// collect the services.
		$services = array();
		foreach ( $this->get_services_as_objects() as $obj ) {
			// bail if this is not a service with settings.
			if ( ! $obj instanceof Service_Base ) {
				continue;
			}

			// bail if this service has no title.
			if ( '' === $obj->get_settings_title() ) {
				continue;
			}

			// add it to the list.
			$services[] = $obj;
		}

		// sort them by their labels.
		usort(
			$services,
			static function ( Service_Base $a, Service_Base $b ): int {
				return strnatcasecmp( $a->get_settings_title(), $b->get_settings_title() );
			}
		);

		$instance = $this;
		/**
		 * Filter the list of services for the overview in the settings.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 * @param array<int,Service_Base> $services List of services.
		 * @param Services $instance The services object.
		 */
		return apply_filters( 'efml_services_overview', $services, $instance );
	}

	/**
	 * Show the list of all services with their logos and links to their settings.
	 *
	 * The logos are set via CSS with the class "efml-" + name of the service, like in the directory listing.
	 * Services could set their logo on this element or on its child element.
	 *
	 * @return void
	 */
	public function show_services_overview(): void {
		// get the services.
		$services = $this->get_services_for_overview();

		// bail if no services are available.
		if ( empty( $services ) ) {
			return;
		}

		?>
		<table class="widefat striped efml-services-overview">
			<thead>
				<tr>
					<th scope="col" class="efml-services-overview-logo"><span class="screen-reader-text"><?php echo esc_html__( 'Logo', 'external-files-in-media-library' ); ?></span></th>
					<th scope="col"><?php echo esc_html__( 'Service', 'external-files-in-media-library' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $services as $obj ) {
					// get the URL of the settings.
					$url = $obj->get_settings_url();

					?>
					<tr>
						<td class="efml-services-overview-logo"><span class="efml-service-logo efml-<?php echo esc_attr( sanitize_html_class( $obj->get_name() ) ); ?>" aria-hidden="true"><span></span></span></td>
						<td>
							<?php
							if ( '' !== $url ) {
								?>
								<a href="<?php echo esc_url( $url ); ?>"><strong><?php echo esc_html( $obj->get_settings_title() ); ?></strong></a>
								<?php
							} else {
								?>
								<strong><?php echo esc_html( $obj->get_settings_title() ); ?></strong>
								<?php
							}
							?>
						</td>
					</tr>
					<?php
				}
				?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Add hidden field in dialog for used service.
	 *
	 * @param array<string,mixed> $dialog The dialog.
	 * @param array<string,mixed> $settings The requested settings.
	 *
	 * @return array<string,mixed>
	 */
	public function add_service_in_form( array $dialog, array $settings ): array {
		// bail if 'term' is not set in settings.
		if ( ! isset( $settings['service'] ) ) {
			return $dialog;
		}

		// add the hidden input for given service.
		$dialog['texts'][] = '<input type="hidden" name="service" value="' . esc_attr( $settings['service'] ) . '">';

		// return the resulting dialog.
		return $dialog;
	}

	/**
	 * Add option to import from any service.
	 *
	 * @param array<string,mixed> $dialog The dialog.
	 * @param array<string,mixed> $settings The requested settings.
	 *
	 * @return array<string,mixed>
	 */
	public function add_service_hint_in_form( array $dialog, array $settings ): array {
		// bail if block support does not exist.
		if ( ! Helper::is_block_support_enabled() ) {
			return $dialog;
		}

		// bail if "no_services" is set in settings.
		if ( isset( $settings['no_services'] ) ) {
			return $dialog;
		}

		// collect the possible services as list.
		$list = '';
		foreach ( Directory_Listings::get_instance()->get_directory_listings_objects() as $obj ) {
			// bail if it is disabled.
			if ( $obj->is_disabled() ) {
				continue;
			}

			// hide single import.
			if ( 'import' === $obj->get_name() ) {
				continue;
			}

			// add this service to the list.
			$list .= '<a href="' . Directory_Listing::get_instance()->get_view_directory_url( $obj ) . '" class="button button-secondary">' . esc_html( $obj->get_label() ) . '</a>';
		}

		// bail if list is empty.
		if ( empty( $list ) ) {
			return $dialog;
		}

		// add the hint for local import.
		$dialog['texts'][] = '<details><summary>' . __( 'Or use an external source', 'external-files-in-media-library' ) . '</summary><div class="eml_service_list">' . $list . '</div></details>';

		// return the resulting dialog.
		return $dialog;
	}

	/**
	 * Return a single service configuration as JSON.
	 *
	 * @return void
	 */
	public function export_external_source(): void {
		// check nonce.
		check_admin_referer( 'eml-export-external-source', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( Settings::get_instance()->get_settings_obj()->get_capability() ) ) {
			return;
		}

		// get the term ID.
		$term_id = absint( Request::get( INPUT_GET, 'term', FILTER_SANITIZE_NUMBER_INT ) );

		// bail if ID is not given or the actual user is not allowed to use this external source.
		if ( 0 === $term_id || ! Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term_id ) ) {
			wp_safe_redirect( (string) wp_get_referer() );
			exit;
		}

		// get the entry.
		$entry = Taxonomy::get_instance()->get_entry( $term_id );

		// add the type to the entry.
		$entry['type'] = get_term_meta( $term_id, 'type', true );

		// get the name.
		$name = get_term_field( 'name', $term_id, Taxonomy::get_instance()->get_name() );

		// bail if no name could be loaded.
		if ( ! is_string( $name ) ) {
			wp_safe_redirect( (string) wp_get_referer() );
			exit;
		}

		// create the filename for the JSON-download-file.
		$filename = gmdate( 'YmdHi' ) . '_' . get_option( 'blogname' ) . '_external_source_' . basename( $name ) . '.json'; // @phpstan-ignore argument.type
		/**
		 * File the filename for JSON-download of a service file.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 *
		 * @param string $filename The generated filename.
		 */
		$filename = apply_filters( 'efml_export_service_filename', $filename );

		// set header for response as JSON-download.
		header( 'Content-type: application/json' );
		header( 'Content-Disposition: attachment; filename=' . sanitize_file_name( $filename ) );
		echo wp_json_encode( $entry );
		exit;
	}

	/**
	 * Import a JSON for an external source service via AJAX.
	 *
	 * @return void
	 */
	public function import_external_source_json_via_ajax(): void {
		// check nonce.
		check_ajax_referer( 'efml-import-external-source', 'nonce' );

		// check capability.
		if ( ! current_user_can( EFML_CAP_NAME ) ) {
			return;
		}

		// create the dialog for response.
		$dialog = array(
			'detail' => array(
				'className' => 'efml',
				'title'     => __( 'Error', 'external-files-in-media-library' ),
				'texts'     => array(
					'<p><strong>' . __( 'An error occurred during the import of the JSON file.', 'external-files-in-media-library' ) . '</strong></p>',
				),
				'buttons'   => array(
					array(
						'action'  => 'closeDialog();',
						'variant' => 'primary',
						'text'    => __( 'OK', 'external-files-in-media-library' ),
					),
				),
			),
		);

		// bail if no file is given.
		if ( ! isset( $_FILES ) ) { // @phpstan-ignore isset.variable
			$dialog['detail']['texts'][1] = '<p>' . __( 'No file given.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( $dialog );
		}

		// bail if file has no size.
		if ( isset( $_FILES['file']['size'] ) && 0 === $_FILES['file']['size'] ) {
			$dialog['detail']['texts'][1] = '<p>' . __( 'The uploaded file does not have a size.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( $dialog );
		}

		// bail if file type is not JSON.
		if ( isset( $_FILES['file']['type'] ) && 'application/json' !== $_FILES['file']['type'] ) {
			$dialog['detail']['texts'][1] = '<p>' . __( 'The uploaded file is not a JSON.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( $dialog );
		}

		// allow JSON-files.
		add_filter( 'upload_mimes', array( $this, 'allow_json' ) );

		// bail if file type is not JSON.
		if ( isset( $_FILES['file']['name'] ) ) {
			$filetype = wp_check_filetype( sanitize_file_name( wp_unslash( $_FILES['file']['name'] ) ) );
			if ( 'json' !== $filetype['ext'] ) {
				$dialog['detail']['texts'][1] = '<p>' . __( 'The uploaded file is not a JSON.', 'external-files-in-media-library' ) . '</p>';
				wp_send_json( $dialog );
			}
		}

		// bail if no tmp_name is available.
		if ( ! isset( $_FILES['file']['tmp_name'] ) ) {
			$dialog['detail']['texts'][1] = '<p>' . __( 'The uploaded file could not be saved.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( $dialog );
		}

		// bail if uploaded file is not readable.
		if ( isset( $_FILES['file']['tmp_name'] ) && ! file_exists( sanitize_text_field( $_FILES['file']['tmp_name'] ) ) ) {
			$dialog['detail']['texts'][1] = '<p>' . __( 'The uploaded file is not readable.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( $dialog );
		}

		// get WP Filesystem-handler for read the file.
		$wp_filesystem = Helper::get_wp_filesystem();

		// get the content of the file.
		$file_content = (string) $wp_filesystem->get_contents( sanitize_text_field( wp_unslash( $_FILES['file']['tmp_name'] ) ) );

		// convert JSON to array.
		$settings_array = json_decode( $file_content, true );

		// bail if necessary entries are missing.
		if ( empty( $settings_array['type'] ) || empty( $settings_array['title'] ) || empty( $settings_array['directory'] ) || empty( $settings_array['fields'] ) ) {
			$dialog['detail']['texts'][1] = '<p>' . __( 'The uploaded file is not compatible with external sources.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( $dialog );
		}

		// add the external source.
		Taxonomy::get_instance()->add( $settings_array['type'], $settings_array['directory'], $settings_array['fields'] );

		// return the info about successfully import.
		$dialog['detail']['title']                = __( 'The external source has been added', 'external-files-in-media-library' );
		$dialog['detail']['texts'][0]             = '<p><strong>' . __( 'You will find the external source in the list.', 'external-files-in-media-library' ) . '</strong></p>';
		$dialog['detail']['buttons'][0]['action'] = 'location.reload();';
		wp_send_json( $dialog );
	}

	/**
	 * Allow SVG as file-type.
	 *
	 * @param array<string,string> $file_types List of file types.
	 *
	 * @return array<string,string>
	 */
	public function allow_json( array $file_types ): array {
		$new_filetypes         = array();
		$new_filetypes['json'] = 'application/json';
		return array_merge( $file_types, $new_filetypes );
	}

	/**
	 * Run the uninstallation routine for every service.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		foreach ( $this->get_services_as_objects() as $service ) {
			$service->uninstall();
		}
	}

	/**
	 * Return the services matching the search of the request, e.g. for the command palette.
	 *
	 * The search is compared with the name, the label and the search terms of each service. Service plugins,
	 * which are not installed, are included with the URL of the page to choose a service, where they could be installed.
	 *
	 * @param WP_REST_Request $data The REST API request data.
	 *
	 * @return array<int,array<string,int|string|bool>>
	 */
	public function get_services_via_rest( WP_REST_Request $data ): array {
		// get the search.
		$search = $data->get_param( 'search' );

		// bail if search is empty.
		if ( ! is_string( $search ) || '' === trim( $search ) ) {
			return array();
		}

		// prepare the list.
		$list = array();

		// add each service to the list.
		foreach ( Directory_Listings::get_instance()->get_directory_listings_objects() as $service ) {
			// bail if name or label are empty.
			if ( empty( $service->get_name() ) || empty( $service->get_label() ) ) {
				continue;
			}

			// bail if user is not allowed to use this service.
			if ( ! current_user_can( $service->get_permission_name() ) ) {
				continue;
			}

			// get the search terms of this service.
			$service_obj = $this->get_service_for_listing( $service );
			$keywords    = $service_obj instanceof Service_Base ? $service_obj->get_search_keywords() : array( $service->get_name(), $service->get_label() );

			// bail if search does not match.
			if ( ! Helper::is_search_matching( $search, $keywords ) ) {
				continue;
			}

			// get the URL.
			$is_extension = $service instanceof Service_Plugin_Base;
			$url          = $service->get_view_url();
			if ( empty( $url ) || $is_extension ) {
				$url = Directory_Listing::get_instance()->get_view_directory_url( $is_extension ? false : $service );
			}

			// add the service to the list.
			$list[] = array(
				'id'        => count( $list ) + 1,
				/* translators: %1$s will be replaced by the name of a service (e.g. "FTP"). */
				'label'     => $is_extension ? sprintf( __( '%1$s (available as extension)', 'external-files-in-media-library' ), wp_strip_all_tags( $service->get_label() ) ) : wp_strip_all_tags( $service->get_label() ),
				'value'     => $service->get_name(),
				'url'       => $url,
				'extension' => $is_extension,
			);
		}

		// return the list.
		return $list;
	}

	/**
	 * Return the external sources matching the search of the request, e.g. for the command palette.
	 *
	 * Only external sources, which the actual user is allowed to use, are returned
	 * (see Directory_Listing::is_source_allowed_for_current_user()).
	 *
	 * @param WP_REST_Request $data The REST API request data.
	 *
	 * @return array<int,array<string,int|string>>
	 */
	public function get_sources_via_rest( WP_REST_Request $data ): array {
		// get the search.
		$search = $data->get_param( 'search' );

		// bail if search is empty.
		if ( ! is_string( $search ) || '' === trim( $search ) ) {
			return array();
		}

		// get all terms of our listing taxonomy.
		$terms = get_terms(
			array(
				'taxonomy'   => Taxonomy::get_instance()->get_name(),
				'hide_empty' => false,
			)
		);

		// bail if no terms could be loaded.
		if ( ! is_array( $terms ) ) {
			return array();
		}

		// prepare the list.
		$list = array();

		// add each term to the list.
		foreach ( $terms as $term ) {
			// bail if the actual user is not allowed to use this external source or if it is not usable.
			if ( ! Source_Sharing::get_instance()->is_source_usable_for_current_user( $term->term_id ) || $this->is_source_blocked_by_constants( $term->term_id ) ) {
				continue;
			}

			// get the service of this source.
			$type        = (string) get_term_meta( $term->term_id, 'type', true );
			$service_obj = $this->get_service_by_name( $type );

			// bail if the service is unknown or the actual user is not allowed to use it.
			if ( ! $service_obj instanceof Directory_Listing_Base || ! current_user_can( $service_obj->get_permission_name() ) ) {
				continue;
			}

			// bail if search does not match the name of the source or of its service.
			if ( ! Helper::is_search_matching( $search, array( $term->name, $type, $service_obj->get_label() ) ) ) {
				continue;
			}

			// add the source to the list.
			$list[] = array(
				'id'     => count( $list ) + 1,
				/* translators: %1$s will be replaced by the name of an external source, %2$s by the name of a service (e.g. "FTP"). */
				'label'  => sprintf( __( '%1$s (external source via %2$s)', 'external-files-in-media-library' ), $term->name, wp_strip_all_tags( $service_obj->get_label() ) ),
				'value'  => $term->term_id,
				'method' => $type,
				'url'    => add_query_arg( array( 'term' => $term->term_id ), Directory_Listing::get_instance()->get_view_directory_url( $service_obj ) ),
			);
		}

		// return the resulting list.
		return $list;
	}
}
