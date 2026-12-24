<?php
/**
 * This file defines the settings of this plugin.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easySettingsForWordPress\Fields\Button;
use easySettingsForWordPress\Fields\Checkbox;
use easySettingsForWordPress\Fields\MultiSelect;
use easySettingsForWordPress\Fields\Number;
use easySettingsForWordPress\Fields\Select;
use easySettingsForWordPress\Fields\Text;
use easySettingsForWordPress\Fields\TextInfo;
use easySettingsForWordPress\Page;
use easySettingsForWordPress\Section;
use easySettingsForWordPress\Tab;
use ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients;
use ExternalFilesInMediaLibrary\ExternalFiles\Abilities;
use ExternalFilesInMediaLibrary\ExternalFiles\Access_Rules;
use ExternalFilesInMediaLibrary\ExternalFiles\Extension_Types;
use ExternalFilesInMediaLibrary\ExternalFiles\ImportDialog;
use ExternalFilesInMediaLibrary\ExternalFiles\Proxy;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\Plugin\Tables\Logs;
use ExternalFilesInMediaLibrary\Services\Services;
use ExternalFilesInMediaLibrary\ThirdParty\ThirdPartySupport;

/**
 * Object, which handles the settings of this plugin.
 */
class Settings {
	/**
	 * Name of the option with the names of the settings, whose default values have been saved.
	 */
	public const DEFAULTS_OPTION = 'efml_saved_defaults';

	/**
	 * Version of the check of the settings in save_missing_defaults() (raise it to check all settings again).
	 */
	private const DEFAULTS_CHECK_VERSION = 2;

	/**
	 * The settings object.
	 *
	 * @var ?\easySettingsForWordPress\Settings
	 */
	private ?\easySettingsForWordPress\Settings $settings_obj = null;

	/**
	 * Instance of actual object.
	 *
	 * @var ?Settings
	 */
	private static ?Settings $instance = null;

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
	 * @return Settings
	 */
	public static function get_instance(): Settings {
		if ( is_null( self::$instance ) ) {
			self::$instance = new static();
		}

		return self::$instance;
	}

	/**
	 * Initialize the settings.
	 *
	 * @return void
	 */
	public function init(): void {
		// set all settings for this plugin.
		add_action( 'init', array( $this, 'add_settings' ) );

		// save the default values of settings, which are not saved yet (after all settings have been added).
		add_action( 'wp_loaded', array( $this, 'save_missing_defaults' ), PHP_INT_MAX );

		// misc.
		add_filter( 'efml_help_tabs', array( $this, 'add_help' ) );

		// set actions.
		add_action( 'admin_action_eml_disable_gprd_hint', array( $this, 'disable_gprd_hint_by_request' ) );
		add_action( 'admin_action_efml_reset', array( $this, 'reset_plugin_by_request' ) );

		// forward requests for tabs, which have been moved into other tabs.
		add_action( 'admin_init', array( $this, 'forward_moved_tabs' ) );
	}



	/**
	 * Return whether the settings of this plugin are shown or saved in this request.
	 *
	 * Settings, whose fields need queries (e.g. lists or buttons depending on the files), are only needed there.
	 *
	 * @return bool
	 */
	public function is_settings_request(): bool {
		// check the page of the settings and the saving of settings via options.php.
		$is_settings_request = is_admin() && ( $this->get_menu_slug() === Request::get( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) || ( isset( $GLOBALS['pagenow'] ) && 'options.php' === $GLOBALS['pagenow'] ) );

		/**
		 * Filter whether the settings of this plugin are shown or saved in this request.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 * @param bool $is_settings_request True, if the settings are shown or saved.
		 */
		return (bool) apply_filters( 'efml_is_settings_request', $is_settings_request );
	}
	/**
	 * Save the default values of all settings, which have not been saved yet, as autoloaded options, and change saved
	 * settings, which should be autoloaded, to autoloaded.
	 *
	 * WordPress reads each option, which is not saved or not autoloaded, with an own query in every request. Settings
	 * are only saved during the activation, if they are added at this time, and if they are saved in the settings.
	 * Each setting is checked only once: the names of the checked settings are saved in an autoloaded option.
	 *
	 * @return void
	 */
	public function save_missing_defaults(): void {
		// bail during installation or uninstallation.
		if ( defined( 'EFML_DEINSTALLATION_RUNNING' ) || wp_installing() ) {
			return;
		}

		// get the names of the checked settings (with the version of the check: 2 includes the check of the autoload).
		$checked = Helper::get_autoloaded_option( self::DEFAULTS_OPTION, array() );
		if ( ! is_array( $checked ) ) {
			$checked = array();
		}

		// collect the autoloaded settings, which have not been checked yet.
		$settings = array();
		foreach ( $this->get_settings_obj()->get_settings() as $setting ) {
			// bail if it has been checked.
			if ( isset( $checked[ $setting->get_name() ] ) && absint( $checked[ $setting->get_name() ] ) >= self::DEFAULTS_CHECK_VERSION ) {
				continue;
			}

			// bail if it is not autoloaded (it would be read with an own query anyway).
			if ( ! $setting->is_autoloaded() ) {
				continue;
			}

			// add it to the list.
			$settings[] = $setting;
		}

		// bail if all settings have been checked.
		if ( empty( $settings ) ) {
			return;
		}

		// get the autoloaded options.
		$autoloaded = wp_load_alloptions();

		// check each setting.
		$missing = 'efml_missing_option';
		foreach ( $settings as $setting ) {
			// mark it as checked.
			$checked[ $setting->get_name() ] = self::DEFAULTS_CHECK_VERSION;

			// bail if it is autoloaded.
			if ( array_key_exists( $setting->get_name(), $autoloaded ) ) {
				continue;
			}

			// get the saved value.
			$value = get_option( $setting->get_name(), $missing );

			// save the default value, if it is missing and set.
			if ( $missing === $value ) {
				if ( $setting->is_default_set() ) {
					// use the value for this website for requests to private networks (e.g. disabled for a new website).
					$default = Helper::OPTION_PRIVATE_NETWORKS === $setting->get_name() ? Install::get_instance()->get_private_networks_default() : $setting->get_default();
					add_option( $setting->get_name(), $default, '', true );
					$this->set_tool_capabilities( $setting->get_name(), $default );
				}
				continue;
			}

			// change the saved setting to autoloaded, if it is not too large for this (e.g. saved so by an older version).
			if ( function_exists( 'wp_set_option_autoload' ) && strlen( (string) maybe_serialize( $value ) ) <= 150000 ) {
				wp_set_option_autoload( $setting->get_name(), true );
			}
		}

		// save the list of checked settings.
		update_option( self::DEFAULTS_OPTION, $checked, true );
	}

	/**
	 * Return the hint about the files during the uninstallation of this plugin.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @return string
	 */
	private function get_uninstallation_hint(): string {
		return __( 'Exported files are always restored as local files at their original path during the uninstallation, their copies on the external sources are kept. If not all files could be restored or switched in the available time, the plugin is not deleted: delete it again to continue, or delete it nevertheless.', 'external-files-in-media-library' );
	}

	/**
	 * Give the roles the capability of a tool or of the external sources, whose setting with its roles has been saved
	 * with its default value.
	 *
	 * The save callback of these settings sets the capabilities, but add_option() does not use it. Without this, the
	 * settings would show the roles as chosen, but they would not have the capability (e.g. for a new tool, if no
	 * update routine runs as in development mode).
	 *
	 * @param string $option The name of the setting.
	 * @param mixed  $roles  The roles.
	 *
	 * @return void
	 */
	private function set_tool_capabilities( string $option, mixed $roles ): void {
		// bail if no roles are given.
		if ( ! is_array( $roles ) ) {
			return;
		}

		// set the capabilities for the external sources (manage, read and delete them) for the roles.
		if ( in_array( $option, \ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing::SOURCE_PERMISSION_SETTINGS, true ) ) {
			\ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing::get_instance()->set_capabilities( array_values( array_map( 'strval', $roles ) ), array(), $option );
			return;
		}

		// bail if this is not the setting with the roles of a tool.
		if ( 1 !== preg_match( '/^eml_tools_settings_.+_allowed_roles$/', $option ) ) {
			return;
		}

		// set the capability for the roles.
		Roles::get_instance()->save_capabilities_for_tools( array_values( array_map( 'strval', $roles ) ), array(), $option );
	}

	/**
	 * Return the menu slug for the settings.
	 *
	 * @return string
	 */
	public function get_menu_slug(): string {
		return 'eml_settings';
	}

	/**
	 * Return the PHP page the settings will be using.
	 *
	 * @return string
	 */
	private function get_php_page(): string {
		return 'options-general.php';
	}

	/**
	 * Return the link to the settings.
	 *
	 * @param string $tab The tab.
	 * @param string $sub_tab The sub tab.
	 * @param string $url The URL to filter for.
	 *
	 * @return string
	 */
	public function get_url( string $tab = '', string $sub_tab = '', string $url = '' ): string {
		// define base array.
		$array = array(
			'page' => $this->get_menu_slug(),
		);

		// use the parent tab, if the requested tab is a sub-tab of another tab (e.g. the logs in "Status").
		$moved_tabs = $this->get_moved_tabs();
		if ( empty( $sub_tab ) && isset( $moved_tabs[ $tab ] ) ) {
			$sub_tab = $tab;
			$tab     = $moved_tabs[ $tab ];
		}

		// add a tab, if set.
		if ( ! empty( $tab ) ) {
			$array['tab'] = $tab;
		}

		// add a sub-tab, if set.
		if ( ! empty( $sub_tab ) ) {
			$array['subtab'] = $sub_tab;
		}

		// add URL, if set.
		if ( ! empty( $url ) ) {
			// encode the value as add_query_arg() does not do this and the URL could contain any character.
			$array['s'] = rawurlencode( $url );
		}

		// return the URL.
		return add_query_arg(
			$array,
			get_admin_url() . $this->get_php_page()
		);
	}

	/**
	 * Return the link to a single setting: the settings page opens its tab, scrolls to the setting and highlights it.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param string $setting The name of the setting.
	 * @param string $tab     The tab of the setting.
	 * @param string $sub_tab The sub tab of the setting (optional).
	 *
	 * @return string
	 */
	public function get_setting_url( string $setting, string $tab, string $sub_tab = '' ): string {
		return add_query_arg( 'esfw_highlight', rawurlencode( $setting ), $this->get_url( $tab, $sub_tab ) );
	}

	/**
	 * Return the tabs, which are sub-tabs of other tabs since 6.0.0, with the names of their parent tabs.
	 *
	 * URLs for these tabs are created with their parent tab (see @get_url()) and requests with their old URLs
	 * are forwarded (see @forward_moved_tabs()).
	 *
	 * @return array<string,string>
	 */
	public function get_moved_tabs(): array {
		$list = array(
			'eml_proxy'       => 'eml_file_types',
			'eml_permissions' => 'eml_advanced',
			'eml_logs'        => 'eml_status',
			'eml_queue_table' => 'eml_status',
			'eml_statistics'  => 'eml_status',
			'polylang'        => 'eml_integrations',
			'woocommerce'     => 'eml_integrations',
			'instant_images'  => 'eml_integrations',
		);

		/**
		 * Filter the list of tabs, which are sub-tabs of other tabs, with the names of their parent tabs.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 * @param array<string,string> $list List of tab names (key) with the names of their parent tabs (value).
		 */
		return apply_filters( 'efml_settings_moved_tabs', $list );
	}

	/**
	 * Return the definitions of the tabs, which group other tabs (e.g. "Status" for logs, queue and statistics).
	 *
	 * @return array<string,array{title: string, position: int}>
	 */
	private function get_group_tabs(): array {
		return array(
			'eml_file_types'   => array(
				'title'    => __( 'Delivery', 'external-files-in-media-library' ),
				'position' => 30,
			),
			'eml_advanced'     => array(
				'title'    => __( 'Advanced', 'external-files-in-media-library' ),
				'position' => 90,
			),
			'eml_status'       => array(
				'title'    => __( 'Status', 'external-files-in-media-library' ),
				'position' => 100,
			),
			'eml_integrations' => array(
				'title'    => __( 'Integrations', 'external-files-in-media-library' ),
				'position' => 120,
			),
		);
	}

	/**
	 * Return the tab, which groups other tabs. It is added, if it does not exist yet.
	 *
	 * @param string $name The name of the tab (e.g. "eml_status").
	 *
	 * @return Tab|false
	 */
	public function get_group_tab( string $name ): Tab|false {
		// get the settings page.
		$settings_page = $this->get_settings_obj()->get_page( $this->get_menu_slug() );

		// bail if page does not exist.
		if ( ! $settings_page instanceof Page ) {
			return false;
		}

		// return the tab, if it exists.
		$tab = $settings_page->get_tab( $name );
		if ( $tab instanceof Tab ) {
			return $tab;
		}

		// get the definitions.
		$groups = $this->get_group_tabs();

		// bail if this is not a group tab.
		if ( ! isset( $groups[ $name ] ) ) {
			return false;
		}

		// add the tab.
		$tab = $settings_page->add_tab( $name, $groups[ $name ]['position'] );
		$tab->set_title( $groups[ $name ]['title'] );

		// return the tab.
		return $tab;
	}

	/**
	 * Add a sub-tab to a tab, which groups other tabs, and use the sub-tab with the lowest position as default.
	 *
	 * The group tab is added, if it does not exist yet.
	 *
	 * @param string $group    The name of the group tab (e.g. "eml_status").
	 * @param string $name     The name of the sub-tab.
	 * @param int    $position The position of the sub-tab.
	 *
	 * @return Tab|false
	 */
	public function add_sub_tab( string $group, string $name, int $position ): Tab|false {
		// get the group tab.
		$group_tab = $this->get_group_tab( $group );

		// bail if the group tab could not be loaded.
		if ( ! $group_tab instanceof Tab ) {
			return false;
		}

		// add the sub-tab.
		$tab = $group_tab->add_tab( $name, $position );

		// use the sub-tab with the lowest position as default (a group could change this afterward).
		$sub_tabs = $group_tab->get_tabs();
		$first    = reset( $sub_tabs );
		if ( $first instanceof Tab ) {
			$group_tab->set_default_tab( $first );
		}

		// return the sub-tab.
		return $tab;
	}

	/**
	 * Return a tab of the settings page by its name, also if it is a sub-tab of another tab.
	 *
	 * @param string $name The name of the tab.
	 *
	 * @return Tab|false
	 */
	public function get_tab( string $name ): Tab|false {
		// get the settings page.
		$settings_page = $this->get_settings_obj()->get_page( $this->get_menu_slug() );

		// bail if page does not exist.
		if ( ! $settings_page instanceof Page ) {
			return false;
		}

		// search in the tabs and their sub-tabs.
		foreach ( $settings_page->get_tabs() as $tab ) {
			// return the tab, if the name matches.
			if ( $tab->get_name() === $name ) {
				return $tab;
			}

			// search in its sub-tabs.
			$sub_tab = $tab->get_tab( $name );
			if ( $sub_tab instanceof Tab ) {
				return $sub_tab;
			}
		}

		// return false, as the tab could not be found.
		return false;
	}

	/**
	 * Forward requests for tabs, which are sub-tabs of other tabs since 6.0.0, to their new URLs.
	 *
	 * This keeps bookmarks and links in older hints or documentations working.
	 *
	 * @return void
	 */
	public function forward_moved_tabs(): void {
		// bail if this is not our settings page.
		if ( $this->get_menu_slug() !== Request::get( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ) {
			return;
		}

		// bail if a sub-tab is requested.
		if ( ! is_null( Request::get( INPUT_GET, 'subtab', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ) ) {
			return;
		}

		// get the requested tab.
		$tab = Request::get( INPUT_GET, 'tab', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// get the moved tabs.
		$moved_tabs = $this->get_moved_tabs();

		// bail if the requested tab has not been moved.
		if ( ! is_string( $tab ) || ! isset( $moved_tabs[ $tab ] ) ) {
			return;
		}

		// forward to the new URL with all other parameters of the request.
		wp_safe_redirect( $this->get_forward_url_for_moved_tab( $tab ) );
		exit;
	}

	/**
	 * Return the URL of the actual request for a tab, which has been moved into the given parent tab.
	 *
	 * @param string $tab The name of the moved tab.
	 *
	 * @return string
	 */
	public function get_forward_url_for_moved_tab( string $tab ): string {
		// get the moved tabs.
		$moved_tabs = $this->get_moved_tabs();

		// bail if the tab has not been moved.
		if ( ! isset( $moved_tabs[ $tab ] ) ) {
			return $this->get_url( $tab );
		}

		// return the URL of the request with the parent tab and the sub-tab.
		return add_query_arg(
			array(
				'tab'    => $moved_tabs[ $tab ],
				'subtab' => $tab,
			)
		);
	}

	/**
	 * Add our custom settings for this plugin.
	 *
	 * @return void
	 */
	public function add_settings(): void {
		/**
		 * Configure the basic settings object.
		 */
		$this->settings_obj = $this->get_settings_obj();
		$this->settings_obj->set_slug( 'efml' );
		$this->settings_obj->set_plugin_slug( EFML_PLUGIN );
		$this->settings_obj->set_menu_title( __( 'External files in Media Library', 'external-files-in-media-library' ) );
		$this->settings_obj->set_title( __( 'Settings for External files in Media Library', 'external-files-in-media-library' ) );
		$this->settings_obj->set_menu_slug( $this->get_menu_slug() );
		$this->settings_obj->set_menu_parent_slug( $this->get_php_page() );
		$this->settings_obj->set_capability( $this->is_disabled() ? 'god' : 'manage_options' );
		$this->settings_obj->set_translations(
			array(
				'title_settings_import_file_missing' => __( 'A required file is missing', 'external-files-in-media-library' ),
				'text_settings_import_file_missing'  => __( 'Please choose a JSON-file with settings to import.', 'external-files-in-media-library' ),
				'lbl_ok'                             => __( 'OK', 'external-files-in-media-library' ),
				'lbl_cancel'                         => __( 'Cancel', 'external-files-in-media-library' ),
				'import_title'                       => __( 'Import', 'external-files-in-media-library' ),
				'dialog_import_title'                => __( 'Import plugin settings', 'external-files-in-media-library' ),
				'dialog_import_text'                 => __( 'Click on the button below to choose your JSON-file with the settings.', 'external-files-in-media-library' ),
				'dialog_import_button'               => __( 'Import now', 'external-files-in-media-library' ),
				'dialog_import_error_title'          => __( 'Error during import', 'external-files-in-media-library' ),
				'dialog_import_error_text'           => __( 'The file could not be imported!', 'external-files-in-media-library' ),
				'dialog_import_error_no_file'        => __( 'No file was uploaded.', 'external-files-in-media-library' ),
				'dialog_import_error_no_size'        => __( 'The uploaded file is no size.', 'external-files-in-media-library' ),
				'dialog_import_error_no_json'        => __( 'The uploaded file is not a valid JSON-file.', 'external-files-in-media-library' ),
				'dialog_import_error_no_json_ext'    => __( 'The uploaded file does not have the file extension <i>.json</i>.', 'external-files-in-media-library' ),
				'dialog_import_error_not_saved'      => __( 'The uploaded file could not be saved. Contact your hoster about this problem.', 'external-files-in-media-library' ),
				'dialog_import_error_not_our_json'   => __( 'The uploaded file is not a valid JSON-file with settings for this plugin.', 'external-files-in-media-library' ),
				'dialog_import_success_title'        => __( 'Settings have been imported', 'external-files-in-media-library' ),
				'dialog_import_success_text'         => __( 'Import has been run successfully.', 'external-files-in-media-library' ),
				'dialog_import_success_text_2'       => __( 'The new settings are now active. Click on the button below to reload the page and see the settings.', 'external-files-in-media-library' ),
				'export_title'                       => __( 'Export', 'external-files-in-media-library' ),
				'dialog_export_title'                => __( 'Export plugin settings', 'external-files-in-media-library' ),
				'dialog_export_text'                 => __( 'Click on the button below to export the actual settings.', 'external-files-in-media-library' ),
				'dialog_export_text_2'               => __( 'You can import this JSON-file in other projects using this WordPress plugin or theme.', 'external-files-in-media-library' ),
				'dialog_export_button'               => __( 'Export now', 'external-files-in-media-library' ),
				'table_options'                      => __( 'Options', 'external-files-in-media-library' ),
				'table_entry'                        => __( 'Entry', 'external-files-in-media-library' ),
				'table_no_entries'                   => __( 'No entries found.', 'external-files-in-media-library' ),
				'plugin_settings_title'              => __( 'Settings', 'external-files-in-media-library' ),
				'file_add_file'                      => __( 'Add file', 'external-files-in-media-library' ),
				'file_choose_file'                   => __( 'Choose file', 'external-files-in-media-library' ),
				'file_choose_image'                  => __( 'Upload or choose image', 'external-files-in-media-library' ),
				'drag_n_drop'                        => __( 'Hold to drag & drop', 'external-files-in-media-library' ),
				'search_placeholder'                 => __( 'Search settings', 'external-files-in-media-library' ),
				'search_label'                       => __( 'Search settings', 'external-files-in-media-library' ),
				'search_no_results'                  => __( 'No setting found.', 'external-files-in-media-library' ),
				'search_no_results_tab'              => __( 'No matches in this tab.', 'external-files-in-media-library' ),
				/* translators: %1$d will be replaced by a number. */
				'search_other_results'               => __( 'Matches in other tabs (%1$d)', 'external-files-in-media-library' ),
				/* translators: %1$d will be replaced by a number. */
				'search_results'                     => __( 'Search results (%1$d)', 'external-files-in-media-library' ),
				/* translators: %1$s will be replaced by the title of a setting. */
				'search_depends'                     => __( 'Only visible if "%1$s" is set accordingly.', 'external-files-in-media-library' ),
				/* translators: %1$s will be replaced by the title of a setting. */
				'search_depends_enabled'             => __( 'Only visible if "%1$s" is enabled.', 'external-files-in-media-library' ),
				/* translators: %1$s will be replaced by the title of a setting. */
				'search_go_to'                       => __( 'Go to "%1$s"', 'external-files-in-media-library' ),
				'search_open_tab'                    => __( 'Open tab', 'external-files-in-media-library' ),
				/* translators: %1$s will be replaced by the title of a setting. */
				'search_command_label'               => __( 'External files settings: %1$s', 'external-files-in-media-library' ),
			)
		);
		if ( method_exists( $this->settings_obj, 'set_view' ) ) { // @phpstan-ignore function.alreadyNarrowedType
			$this->settings_obj->set_view( get_option( 'eml_setting_view', 'classic' ) );
		}

		// enable the search in the settings (requires easy-settings-for-wordpress 3.10.0). The command palette of this
		// plugin finds the settings via its own command loader (see Commands), so the one of the library is not used.
		if ( method_exists( $this->settings_obj, 'set_search' ) ) { // @phpstan-ignore function.alreadyNarrowedType
			$this->settings_obj->set_search( true );
		}
		if ( method_exists( $this->settings_obj, 'set_update_version' ) ) { // @phpstan-ignore function.alreadyNarrowedType
			$this->settings_obj->set_update_version( EFML_PLUGIN_VERSION );
		}

		/**
		 * Get the settings page.
		 */
		$settings_page = $this->settings_obj->get_page( $this->get_menu_slug() );
		if ( ! $settings_page instanceof Page ) {
			return;
		}

		/**
		 * Configure all tabs for this object.
		 */
		// the general tab.
		$general_tab = $settings_page->add_tab( 'eml_general', 10 );
		$general_tab->set_name( 'eml_general' );
		$general_tab->set_title( __( 'General Settings', 'external-files-in-media-library' ) );

		// the proxy tab as sub-tab of the tab for the delivery of files.
		$proxy_tab = $this->add_sub_tab( 'eml_file_types', 'eml_proxy', 900 );
		if ( ! $proxy_tab instanceof Tab ) {
			return;
		}
		$proxy_tab->set_title( __( 'Proxy', 'external-files-in-media-library' ) );

		// the advanced tab.
		$advanced_tab = $this->get_group_tab( 'eml_advanced' );
		if ( ! $advanced_tab instanceof Tab ) {
			return;
		}

		// the sub-tab for the file handling in advanced tab.
		$advanced_files_tab = $advanced_tab->add_tab( 'eml_advanced_files', 10 );
		$advanced_files_tab->set_title( __( 'Files', 'external-files-in-media-library' ) );
		$advanced_tab->set_default_tab( $advanced_files_tab );

		// the sub-tab for the plugin handling in advanced tab.
		$advanced_plugin_tab = $advanced_tab->add_tab( 'eml_advanced_plugin', 20 );
		$advanced_plugin_tab->set_title( __( 'Plugin', 'external-files-in-media-library' ) );

		// the sub-tab for the abilities in advanced tab.
		$advanced_abilities_tab = $advanced_tab->add_tab( 'eml_advanced_abilities', 30 );
		$advanced_abilities_tab->set_title( __( 'Abilities', 'external-files-in-media-library' ) );

		// the sub-tab for any other advanced settings.
		$advanced_misc_tab = $advanced_tab->add_tab( 'eml_advanced_misc', 40 );
		$advanced_misc_tab->set_title( __( 'Miscellaneous', 'external-files-in-media-library' ) );

		// the permissions tab as sub-tab of the advanced tab.
		$permissions_tab = $advanced_tab->add_tab( 'eml_permissions', 50 );
		$permissions_tab->set_title( __( 'Permissions', 'external-files-in-media-library' ) );

		// the sub-tab for the debug mode in advanced tab.
		$advanced_debug_tab = $advanced_tab->add_tab( 'eml_advanced_debug', 60 );
		$advanced_debug_tab->set_title( __( 'Debug', 'external-files-in-media-library' ) );

		// the logs tab as sub-tab of the status tab.
		$logs_tab = $this->add_sub_tab( 'eml_status', 'eml_logs', 10 );
		if ( ! $logs_tab instanceof Tab ) {
			return;
		}
		$logs_tab->set_title( __( 'Logs', 'external-files-in-media-library' ) );
		$logs_tab->set_callback( array( $this, 'show_logs' ) );
		$logs_tab->set_hide_save( true );

		// the copyright tab.
		$copyright_tab = $settings_page->add_tab( 'copyright', 900 );
		$copyright_tab->set_title( ' ' );
		$copyright_tab->set_tab_class( 'copyright' );
		$copyright_tab->set_hide_save( true );
		$copyright_tab->set_callback( array( $this, 'show_copyright' ) );

		// the helper tab.
		$helper_tab = $settings_page->add_tab( 'eml_helper', 1000 );
		$helper_tab->set_title( ' ' );
		$helper_tab->set_url( Helper::get_plugin_support_url() );
		$helper_tab->set_url_target( '_blank' );
		$helper_tab->set_tab_class( 'nav-tab-help dashicons dashicons-editor-help' );

		// set the default tab.
		$settings_page->set_default_tab( $general_tab );

		/**
		 * Configure all sections for this settings object.
		 */
		// the main section.
		$general_tab_main = $general_tab->add_section( 'settings_section_main', 10 );
		$general_tab_main->set_title( __( 'General Settings', 'external-files-in-media-library' ) );
		$general_tab_main->set_setting( $this->get_settings_obj() );

		// the dialog section.
		$general_tab_dialog = $general_tab->add_section( 'settings_section_dialog', 20 );
		$general_tab_dialog->set_title( __( 'Options for saving external files', 'external-files-in-media-library' ) );
		$general_tab_dialog->set_setting( $this->get_settings_obj() );

		// the section for the access to the files.
		Access_Rules::get_instance()->add_access_settings( $this->get_settings_obj(), $proxy_tab );

		// the proxy section.
		$proxy_tab_proxy = $proxy_tab->add_section( 'settings_section_proxy', 10 );
		$proxy_tab_proxy->set_title( __( 'Proxy settings', 'external-files-in-media-library' ) );
		$proxy_tab_proxy->set_setting( $this->get_settings_obj() );

		// the intro section in the plugin sub-tab.
		$advanced_intro = $advanced_plugin_tab->add_section( 'settings_section_advanced_intro', 10 );
		$advanced_intro->set_title( __( 'Intro', 'external-files-in-media-library' ) );
		$advanced_intro->set_setting( $this->get_settings_obj() );

		// the import/export section for the settings in the plugin sub-tab.
		$import_export_section = $advanced_plugin_tab->add_section( 'efml_import_export_section', 20 );
		$import_export_section->set_title( __( 'Secure settings', 'external-files-in-media-library' ) );
		$import_export_section->set_setting( $this->get_settings_obj() );

		// the section to manage the plugin in the plugin sub-tab.
		$advanced_plugin = $advanced_plugin_tab->add_section( 'settings_section_advanced_importexport', 30 );
		$advanced_plugin->set_title( __( 'Plugin handling', 'external-files-in-media-library' ) );
		$advanced_plugin->set_setting( $this->get_settings_obj() );

		// the section for the file handling in the files sub-tab.
		$advanced_files = $advanced_files_tab->add_section( 'settings_section_advanced_files', 10 );
		$advanced_files->set_title( __( 'Settings for the file handling', 'external-files-in-media-library' ) );
		$advanced_files->set_setting( $this->get_settings_obj() );

		// the section for the settings of the abilities in the abilities sub-tab.
		$advanced_abilities = $advanced_abilities_tab->add_section( 'settings_section_advanced_abilities', 10 );
		$advanced_abilities->set_title( __( 'Abilities for AI', 'external-files-in-media-library' ) );
		$advanced_abilities->set_callback( array( Abilities::get_instance(), 'show_settings_hint' ) );
		$advanced_abilities->set_setting( $this->get_settings_obj() );

		// the section for the status of the abilities in the abilities sub-tab.
		$advanced_abilities_status = $advanced_abilities_tab->add_section( 'settings_section_advanced_abilities_status', 20 );
		$advanced_abilities_status->set_title( __( 'Status', 'external-files-in-media-library' ) );
		$advanced_abilities_status->set_callback( array( Abilities::get_instance(), 'show_status' ) );
		$advanced_abilities_status->set_setting( $this->get_settings_obj() );

		// the section for the debug mode in the debug sub-tab.
		$advanced_debug = $advanced_debug_tab->add_section( 'settings_section_advanced_debug', 10 );
		$advanced_debug->set_title( __( 'Debug mode', 'external-files-in-media-library' ) );
		$advanced_debug->set_callback( array( $this, 'show_debug_status' ) );
		$advanced_debug->set_setting( $this->get_settings_obj() );

		// the section for any other advanced settings in the misc sub-tab.
		// hint: the name "settings_section_advanced" is kept for compatibility with extensions using it.
		$advanced_tab_advanced = $advanced_misc_tab->add_section( 'settings_section_advanced', 10 );
		$advanced_tab_advanced->set_title( __( 'Miscellaneous settings', 'external-files-in-media-library' ) );
		$advanced_tab_advanced->set_setting( $this->get_settings_obj() );

		/**
		 * Add the settings to the settings object.
		 */
		// set description for disabling the attachment pages.
		$description = __( 'Each file in media library has an attachment page, which could be called in the frontend. With this option you can disable this attachment page for files with URLs.', 'external-files-in-media-library' );

		// show deprecated warning for the old hook name.
		$description = apply_filters_deprecated( 'eml_setting_description_attachment_pages', array( $description ), '5.0.0', 'efml_setting_description_attachment_pages' );

		/**
		 * Filter the description to setting to disable the attachment pages.
		 *
		 * @since 2.0.0 Available since 2.0.0.
		 * @param string $description The description.
		 */
		$description = apply_filters( 'efml_setting_description_attachment_pages', $description );

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_disable_attachment_pages' );
		$setting->set_section( $advanced_files );
		$setting->set_default( 0 );
		$setting->set_help( '<p>' . $description . '</p>' );
		$field = new Checkbox( $this->get_settings_obj() );
		$field->set_title( __( 'Disable the attachment page for URL-files', 'external-files-in-media-library' ) );
		$field->set_description( $description );
		$field->set_setting( $setting );
		$setting->set_field( $field );

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_modes' );
		$setting->set_section( $general_tab_main );
		$setting->prevent_export( true );
		$field = new TextInfo( $this->get_settings_obj() );
		$field->set_title( __( 'Choose configuration', 'external-files-in-media-library' ) );
		$field->set_description( $this->show_modes() );
		$setting->set_field( $field );

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_allowed_mime_types' );
		$setting->set_section( $general_tab_main );
		$setting->set_type( 'array' );
		$setting->set_default( array( 'application/pdf', 'image/jpeg', 'image/png' ) );
		$setting->set_show_in_rest( array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) );
		$field = new MultiSelect( $this->get_settings_obj() );
		$field->set_title( __( 'Select allowed mime-types', 'external-files-in-media-library' ) );
		/* translators: %1$s will be replaced by the external hook-documentation-URL */
		$field->set_description( sprintf( __( 'Select the MIME types that you want to allow as external URLs. Changing this setting does not affect the accessibility of external files already in use in the frontend. If you miss a MIME type, take a look <a href="%1$s" target="_blank">at our hooks%2$s</a>.', 'external-files-in-media-library' ), esc_url( Helper::get_mimetypes_doc_url() ), Helper::get_a11n_window_hint() ) );
		$field->set_options( Helper::get_possible_mime_types_for_settings() );
		$field->set_sanitize_callback( array( $this, 'validate_allowed_mime_types' ) );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// add setting.
		$setting     = $this->get_settings_obj()->add_setting( 'eml_delete_on_deinstallation' );
		$description = __( 'If this option is enabled, all external files are deleted from the media library during the uninstallation of this plugin. Files of your media library, which have been exported or taken over from another offload plugin, are never deleted. The settings, the logs and the external sources of this plugin are always deleted during the uninstallation, also if this option is disabled.', 'external-files-in-media-library' ) . ' ' . $this->get_uninstallation_hint();
		$setting->set_section( $advanced_plugin );
		$setting->set_field(
			array(
				'type'        => 'Checkbox',
				'title'       => __( 'Delete external files on uninstallation', 'external-files-in-media-library' ),
				'description' => $description,
			)
		);
		$setting->set_default( 1 );
		$setting->set_help( '<p>' . $description . '</p>' );

		// add setting.
		$setting     = $this->get_settings_obj()->add_setting( 'eml_switch_on_uninstallation' );
		$description = __( 'If this option is enabled, all external files are saved as local files during the uninstallation of this plugin. This option is only used, if the option "Delete external files on uninstallation" is disabled: otherwise the external files are deleted.', 'external-files-in-media-library' ) . ' ' . $this->get_uninstallation_hint();
		$setting->set_section( $advanced_plugin );
		$setting->set_field(
			array(
				'type'        => 'Checkbox',
				'title'       => __( 'Switch external files to local hosting during uninstallation', 'external-files-in-media-library' ),
				'description' => $description,
			)
		);
		$setting->set_default( 0 );
		$setting->set_help( '<p>' . $description . '</p>' );

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_mark_supported_plugins' );
		$setting->set_section( $advanced_plugin );
		$setting->set_type( 'integer' );
		$setting->set_field(
			array(
				'type'        => 'Checkbox',
				'title'       => __( 'Mark supported plugins', 'external-files-in-media-library' ),
				'description' => __( 'If this option is enabled, the list of plugins shows a hint for each plugin, which this plugin supports with external files.', 'external-files-in-media-library' ),
			)
		);
		$setting->set_default( 1 );

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_directory_listing_hide_preview' );
		$setting->set_section( $advanced_files );
		$setting->set_field(
			array(
				'type'        => 'Checkbox',
				'title'       => __( 'Disable file preview in directory listings', 'external-files-in-media-library' ),
				'description' => __( 'If this option is enabled the file preview in directory listings will not be used. This might increase the loading speed of directory listings.', 'external-files-in-media-library' ),
			)
		);
		$setting->set_default( 0 );

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_directory_listing_hide_not_supported_file_types' );
		$setting->set_section( $advanced_files );
		$setting->set_field(
			array(
				'type'        => 'Checkbox',
				'title'       => __( 'Hide not supported file types in directory listings', 'external-files-in-media-library' ),
				'description' => __( 'If this option is enabled not supported file types will not be visible in directory listings. Disable this option will not allow you to import these files.', 'external-files-in-media-library' ),
			)
		);
		$setting->set_default( 1 );

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_add_user_agent' );
		$setting->set_default( 1 );
		$setting->set_section( $advanced_files );
		$setting->set_field(
			array(
				'type'        => 'Checkbox',
				'title'       => __( 'Add plugin name on User Agent', 'external-files-in-media-library' ),
				'description' => __( 'If this option is enabled the name of this plugin will be added to the User Agent on each outgoing request.', 'external-files-in-media-library' ),
			)
		);

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_show_all_external_sources' );
		$setting->set_default( 0 );
		$setting->set_section( $advanced_files );
		$setting->set_field(
			array(
				'type'        => 'Checkbox',
				'title'       => __( 'Show all external sources', 'external-files-in-media-library' ),
				'description' => __( 'If enabled all saved external sources from each user will be visible to each other user. If disabled only administrators see all saved external sources.', 'external-files-in-media-library' ),
			)
		);

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_play_sound' );
		$setting->set_default( 1 );
		$setting->set_section( $advanced_tab_advanced );
		$setting->set_field(
			array(
				'type'        => 'Checkbox',
				'title'       => __( 'Play sound', 'external-files-in-media-library' ),
				'description' => __( 'If enabled a sound is played if an import is finished.', 'external-files-in-media-library' ),
			)
		);

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_hide_begging_for_review' );
		$setting->set_default( 0 );
		$setting->set_section( $advanced_tab_advanced );
		$setting->set_field(
			array(
				'type'        => 'Checkbox',
				'title'       => __( 'Hide begging for review', 'external-files-in-media-library' ),
				/* translators: %1$s will be replaced by a URL. */
				'description' => sprintf( __( 'When activated, you will no longer see any references to reviews for this plugin. However, you are still welcome <a href="%1$s" target="_blank">to leave them%2$s</a> :)', 'external-files-in-media-library' ), Helper::get_plugin_review_url(), Helper::get_a11n_window_hint() ),
			)
		);

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_user_assign' );
		$setting->set_section( $advanced_files );
		$setting->set_type( 'integer' );
		$setting->set_default( Users::get_instance()->get_first_administrator_user() );
		$field = new Select( $this->get_settings_obj() );
		$field->set_title( __( 'Assign new files to this user', 'external-files-in-media-library' ) );
		$field->set_description( __( 'This is only a fallback if the actual user is not available (e.g., via WP CLI import or synchronisation). New files are normally assigned to the user who adds them.', 'external-files-in-media-library' ) );
		$field->set_options( Roles::get_instance()->get_user_for_settings() );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_timeout' );
		$setting->set_section( $advanced_files );
		$setting->set_type( 'integer' );
		$setting->set_default( 30 );
		$setting->set_field(
			array(
				'type'        => 'Number',
				'title'       => __( 'Max. Timeout in seconds', 'external-files-in-media-library' ),
				'description' => __( 'Sets the maximum timeout for all external requests for files.', 'external-files-in-media-library' ),
			)
		);
		$setting->set_help( '<p>' . __( 'Sets the maximum timeout for all external requests for files.', 'external-files-in-media-library' ) . '</p>' );

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( Helper::OPTION_PRIVATE_NETWORKS );
		$setting->set_section( $advanced_files );
		$setting->set_type( 'integer' );
		$setting->set_default( 1 );
		$field = new Checkbox( $this->get_settings_obj() );
		$field->set_title( __( 'Allow files from private networks', 'external-files-in-media-library' ) );
		$field->set_description( __( 'If enabled, the proxy, the image sizes and the REST API of other WordPress websites could load files from addresses in private or reserved networks (e.g. 192.168.x.x or localhost). Enable it only if your external sources are located in such a network. Addresses of this website are always allowed. New installations have this option disabled.', 'external-files-in-media-library' ) );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_max_execution_check' );
		$setting->set_section( $advanced_files );
		$setting->set_default( 0 );
		$field = new Checkbox( $this->get_settings_obj() );
		$field->set_title( __( 'Enable max execution check', 'external-files-in-media-library' ) );
		$field->set_description( __( 'If enabled after every URL during import the max execution of the PHP-processes is checked regarding the PHP-<i>max_execution_time</i>-setting in your hosting.', 'external-files-in-media-library' ) );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_job_show_link' );
		$setting->set_section( $advanced_files );
		$setting->set_default( 0 );
		$field = new Checkbox( $this->get_settings_obj() );
		$field->set_title( __( 'Show job link on each imported file', 'external-files-in-media-library' ) );
		$field->set_description( __( 'When enabled, a link is displayed for each external file in the media library, which can be used to filter all files from the same import. This allows you to find them more quickly and delete them again if necessary.', 'external-files-in-media-library' ) );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// add setting for the debug mode.
		$debug_setting = $this->get_settings_obj()->add_setting( Log::OPTION_DEBUG );
		$debug_setting->set_section( $advanced_debug );
		$debug_setting->set_type( 'integer' );
		$debug_setting->set_default( Helper::is_development_mode() ? 1 : 0 );
		$field = new Checkbox( $this->get_settings_obj() );
		$field->set_title( __( 'Enable debug mode', 'external-files-in-media-library' ) );
		/* translators: %1$s will be replaced by a URL. */
		$field->set_description( sprintf( __( 'If enabled, the plugin logs all processes. You can see them <a href="%1$s">in the log</a>. Without the debug mode only errors and the results of imports, synchronizations and exports are logged. <strong>We do not recommend using this mode permanently in a productive system.</strong>', 'external-files-in-media-library' ), esc_url( Helper::get_log_url() ) ) );
		$debug_setting->set_field( $field );
		$debug_setting->set_help( '<p>' . $field->get_description() . '</p>' );
		if ( method_exists( $debug_setting, 'set_reload_on_save' ) ) { // @phpstan-ignore function.alreadyNarrowedType
			$debug_setting->set_reload_on_save( true );
		}

		// add setting for the categories to debug.
		$setting = $this->get_settings_obj()->add_setting( Log::OPTION_CATEGORIES );
		$setting->set_section( $advanced_debug );
		$setting->set_type( 'array' );
		$setting->set_default( array() );
		$setting->set_show_in_rest( array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) );
		$field = new MultiSelect( $this->get_settings_obj() );
		$field->set_title( __( 'Categories to debug', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Choose the processes or services you want to investigate. If nothing is chosen, everything is logged. Errors are logged in any case.', 'external-files-in-media-library' ) );
		$field->set_options( Log::get_instance()->get_categories() );
		$field->add_depend( $debug_setting, 1 );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// add setting for the automatic disabling of the debug mode.
		$setting = $this->get_settings_obj()->add_setting( Log::OPTION_AUTO_OFF );
		$setting->set_section( $advanced_debug );
		$setting->set_type( 'integer' );
		$setting->set_default( 24 );
		$field = new Select( $this->get_settings_obj() );
		$field->set_title( __( 'Disable debug mode automatically', 'external-files-in-media-library' ) );
		$field->set_options( Log::get_instance()->get_auto_off_options() );
		if ( Helper::is_development_mode() ) {
			$field->set_description( __( 'This is not used, as WordPress uses the development mode. The debug mode stays enabled there. If the website does not use the development mode anymore (e.g. a copy as productive website), the time starts then.', 'external-files-in-media-library' ) );
			$field->set_readonly( true );
		} else {
			$field->set_description( __( 'The debug mode is disabled automatically after this time, so it does not log everything permanently.', 'external-files-in-media-library' ) );
		}
		$field->add_depend( $debug_setting, 1 );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// add setting for the max age of log entries.
		$setting = $this->get_settings_obj()->add_setting( 'efml_max_age_log_entries' );
		$setting->set_section( $advanced_debug );
		$setting->set_type( 'integer' );
		$setting->set_default( 50 );
		$field = new Number( $this->get_settings_obj() );
		$field->set_title( __( 'Max. Age for log entries in days', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Older entries are deleted automatically, also the errors, which are logged without the debug mode.', 'external-files-in-media-library' ) );
		$field->add_depend( $debug_setting, 1 );
		$setting->set_field( $field );

		// add setting.
		$abilities_enabled_setting = $this->get_settings_obj()->add_setting( 'efml_abilities_enabled' );
		$abilities_enabled_setting->set_section( $advanced_abilities );
		$abilities_enabled_setting->set_default( 1 );
		$field = new Checkbox( $this->get_settings_obj() );
		$field->set_title( __( 'Enable abilities', 'external-files-in-media-library' ) );
		$field->set_description( __( 'If enabled this plugin provides its functions as abilities via the Abilities API of WordPress. AI agents can use them to manage external files in your media library. Each ability still checks the permissions of the user who uses it.', 'external-files-in-media-library' ) );
		$abilities_enabled_setting->set_field( $field );
		$abilities_enabled_setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'efml_abilities_mode' );
		$setting->set_section( $advanced_abilities );
		$setting->set_type( 'string' );
		$setting->set_default( 'read' );
		$field = new Select( $this->get_settings_obj() );
		$field->set_title( __( 'Mode for abilities', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Choose which abilities are provided. With "read only" AI agents can only read data, e.g., list files, check their availability or read the log. With "all" they are also able to add, change and delete files, external sources, synchronizations and the queue. Only enable this if you trust the AI agents you are using.', 'external-files-in-media-library' ) );
		$field->set_options(
			array(
				'read' => __( 'read only', 'external-files-in-media-library' ),
				'all'  => __( 'all (read, change and delete)', 'external-files-in-media-library' ),
			)
		);
		$field->add_depend( $abilities_enabled_setting, 1 );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );
		if ( method_exists( $setting, 'set_soft_reload_on_save' ) ) { // @phpstan-ignore function.alreadyNarrowedType
			$setting->set_soft_reload_on_save( true );
		}

		// add setting.
		$gprd_hint_setting = $this->get_settings_obj()->add_setting( 'eml_disable_gprd_warning' );
		$gprd_hint_setting->set_section( $advanced_tab_advanced );
		$gprd_hint_setting->set_default( 0 );
		$field = new Checkbox( $this->get_settings_obj() );
		$field->set_title( __( 'Disable GPRD-hint', 'external-files-in-media-library' ) );
		$field->set_description( __( 'If disabled we will not warn you about the GPRD regulations regarding external files in websites.', 'external-files-in-media-library' ) );
		$gprd_hint_setting->set_field( $field );

		// add setting.
		$gprd_hint_setting = $this->get_settings_obj()->add_setting( 'eml_disable_plugin_hints' );
		$gprd_hint_setting->set_section( $advanced_tab_advanced );
		$gprd_hint_setting->set_default( 0 );
		$field = new Checkbox( $this->get_settings_obj() );
		$field->set_title( __( 'Disable hints for plugins', 'external-files-in-media-library' ) );
		$field->set_description( __( 'If disabled we will not show you any hint for additional service plugins.', 'external-files-in-media-library' ) );
		$gprd_hint_setting->set_field( $field );

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_setting_view' );
		$setting->set_section( $advanced_plugin );
		$setting->set_type( 'string' );
		$setting->set_default( 'classic' );
		$field = new Select( $this->get_settings_obj() );
		$field->set_title( __( 'Settings view', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Choose the view for the settings of this plugin. DataView is only available for WordPress 7 or newer.', 'external-files-in-media-library' ) );
		$field->set_options(
			array(
				'classic'  => __( 'Classic', 'external-files-in-media-library' ),
				'dataview' => __( 'DataView', 'external-files-in-media-library' ),
			)
		);
		if ( method_exists( $setting, 'set_reload_on_save' ) ) { // @phpstan-ignore function.alreadyNarrowedType
			$setting->set_reload_on_save( true );
		}
		$setting->set_field( $field );

		// add setting to change the proxy path.
		$proxy_path_setting = $this->get_settings_obj()->add_setting( 'eml_proxy_path' );
		$proxy_path_setting->set_section( $proxy_tab_proxy );
		$proxy_path_setting->set_type( 'string' );
		$proxy_path_setting->set_default( 'cache/eml/' );
		$proxy_path_setting->set_save_callback( array( $this, 'save_proxy_path' ) );
		$field = new Text( $this->get_settings_obj() );
		$field->set_title( __( 'Proxy path', 'external-files-in-media-library' ) );
		$field->set_description( __( 'This is the path on the filesystem of your WordPress relative to the <i>wp-content</i> directory. If you change it, the new directory should not exist. All cached files will be copied to the new path.', 'external-files-in-media-library' ) );
		$proxy_path_setting->set_field( $field );

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_proxy_clear' );
		$setting->set_section( $proxy_tab_proxy );
		$setting->set_autoload( false );
		$setting->prevent_export( true );
		$field = new Button( $this->get_settings_obj() );
		$field->set_title( __( 'Reset proxy cache', 'external-files-in-media-library' ) );
		$field->set_button_title( __( 'Reset now', 'external-files-in-media-library' ) );
		$field->add_class( 'easy-dialog-for-wordpress' );
		$field->add_data( 'dialog', $this->get_proxy_reset_dialog() );
		$setting->set_field( $field );

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_user_settings' );
		$setting->set_section( $general_tab_dialog );
		$setting->set_field(
			array(
				'type'        => 'Checkbox',
				'title'       => __( 'User-specific settings', 'external-files-in-media-library' ),
				/* translators: %1$s will be replaced by a URL. */
				'description' => sprintf( __( 'If this option is enabled WordPress-user can choose their own settings for import of external URLs. Choose in <a href="%1$s">permissions</a> the roles, which could use it.', 'external-files-in-media-library' ), esc_url( $this->get_url( 'eml_permissions' ) ) ),
			)
		);
		$setting->set_default( 1 );

		// get the available extensions for import.
		$extensions = array();
		foreach ( Extension_Types::get_instance()->get_extensions_for_type( 'import_dialog' ) as $extension_obj ) {
			$extensions[ $extension_obj->get_name() ] = $extension_obj->get_title();
		}

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_import_extensions' );
		$setting->set_section( $general_tab_dialog );
		$setting->set_type( 'array' );
		$setting->set_default( ImportDialog::get_instance()->get_default_extensions() );
		$setting->set_show_in_rest( array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) );
		$field = new MultiSelect( $this->get_settings_obj() );
		$field->set_title( __( 'Options for import', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Select the options you want to have available in your import dialog. You will be able to enable or disable these settings before you add external files.', 'external-files-in-media-library' ) );
		$field->set_options( $extensions );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// create import dialog.
		$dialog = array(
			'title'   => __( 'Import settings', 'external-files-in-media-library' ),
			'texts'   => array(
				'<p><strong>' . __( 'Choose the JSON-file with the settings.', 'external-files-in-media-library' ) . '</strong></p>',
				'<input type="file" accept="application/json" name="import_settings_file" id="import_settings_file">',
			),
			'buttons' => array(
				array(
					'action'  => 'settings_import_file();',
					'variant' => 'primary',
					'text'    => __( 'Import now', 'external-files-in-media-library' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'secondary',
					'text'    => __( 'Cancel', 'external-files-in-media-library' ),
				),
			),
		);

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'import_settings' );
		$setting->set_section( $import_export_section );
		$setting->set_autoload( false );
		$setting->prevent_export( true );
		$field = new Button( $this->get_settings_obj() );
		$field->set_title( __( 'Import', 'external-files-in-media-library' ) );
		$field->set_button_title( __( 'Import now', 'external-files-in-media-library' ) );
		$field->add_class( 'easy-dialog-for-wordpress' );
		$field->add_data( 'dialog', (string) wp_json_encode( $dialog ) );
		$setting->set_field( $field );

		// create export dialog.
		$dialog = array(
			'title'   => __( 'Export settings', 'external-files-in-media-library' ),
			'texts'   => array(
				'<p><strong>' . __( 'Click on the following button to download the settings as JSON-file.', 'external-files-in-media-library' ) . '</strong></p>',
				'<p>' . __( 'You can import this JSON-file in other projects using this WordPress plugin or theme.', 'external-files-in-media-library' ) . '</p>',
			),
			'buttons' => array(
				array(
					'action'  => 'closeDialog();location.href="' . $this->get_settings_obj()->get_export_obj()->get_download_url() . '";',
					'variant' => 'primary',
					'text'    => __( 'Export now', 'external-files-in-media-library' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'secondary',
					'text'    => __( 'Cancel', 'external-files-in-media-library' ),
				),
			),
		);

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'export_settings' );
		$setting->set_section( $import_export_section );
		$setting->set_autoload( false );
		$setting->prevent_export( true );
		$field = new Button( $this->get_settings_obj() );
		$field->set_title( __( 'Export', 'external-files-in-media-library' ) );
		$field->set_button_title( __( 'Export now', 'external-files-in-media-library' ) );
		$field->set_button_url( $this->get_settings_obj()->get_export_obj()->get_download_url() );
		$field->add_class( 'easy-dialog-for-wordpress' );
		$field->add_data( 'dialog', (string) wp_json_encode( $dialog ) );
		$setting->set_field( $field );

		// create reset URL.
		$reset_url = add_query_arg(
			array(
				'action' => 'efml_reset',
				'nonce'  => wp_create_nonce( 'external-files-in-media-library-reset' ),
			),
			get_admin_url() . 'admin.php'
		);

		// create the dialog.
		$reset_dialog = array(
			'className' => 'efml',
			'title'     => __( 'Reset plugin', 'external-files-in-media-library' ),
			'texts'     => array(
				/* translators: %1$s will be replaced by the plugin name. */
				'<p><strong>' . sprintf( __( 'Are you sure you want to reset all settings and data for the plugin %1$s?', 'external-files-in-media-library' ), Helper::get_plugin_name() ) . '</strong></p>',
				'<p>' . __( 'This will reset all settings and all external files in your media library.', 'external-files-in-media-library' ) . '</p>',
				'<p>' . __( 'Exported files are restored as local files at their original path before. If this takes too long, the reset is cancelled, the files are restored in the background and you can reset the plugin again afterward.', 'external-files-in-media-library' ) . '</p>',
				'<p><strong>' . __( 'We recommend creating a backup before resetting the plugin.', 'external-files-in-media-library' ) . '</strong></p>',
			),
			'buttons'   => array(
				array(
					'action'  => 'location.href="' . $reset_url . '";',
					'variant' => 'primary',
					'text'    => __( 'Yes, reset it', 'external-files-in-media-library' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'primary',
					'text'    => __( 'Cancel', 'external-files-in-media-library' ),
				),
			),
		);

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'eml_reset' );
		$setting->set_section( $advanced_plugin );
		$setting->prevent_export( true );
		$field = new Button( $this->get_settings_obj() );
		$field->set_title( __( 'Reset plugin', 'external-files-in-media-library' ) );
		$field->set_button_title( __( 'Reset plugin', 'external-files-in-media-library' ) );
		$field->set_button_url( $reset_url );
		$field->add_data( 'dialog', Helper::get_json( $reset_dialog ) );
		$field->add_class( 'easy-dialog-for-wordpress' );
		$setting->set_field( $field );

		// create reset URL.
		$download_url = add_query_arg(
			array(
				'action' => 'efml_download_key',
				'nonce'  => wp_create_nonce( 'efml-download-key' ),
			),
			get_admin_url() . 'admin.php'
		);

		// create the dialog.
		$download_dialog = array(
			'title'   => __( 'Download installation key', 'external-files-in-media-library' ),
			'texts'   => array(
				'<p><strong>' . __( 'Do you real want to download the installation key?', 'external-files-in-media-library' ) . '</strong></p>',
				'<p>' . __( 'The installation key is used to encrypt the plugin data. Without it, you would no longer be able to access this encrypted content.', 'external-files-in-media-library' ) . '</p>',
				'<p>' . __( 'Keep this file in a safe place.', 'external-files-in-media-library' ) . '</p>',
			),
			'buttons' => array(
				array(
					'action'  => 'location.href="' . $download_url . '";',
					'variant' => 'primary',
					'text'    => __( 'Yes, download it', 'external-files-in-media-library' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'primary',
					'text'    => __( 'Cancel', 'external-files-in-media-library' ),
				),
			),
		);

		// add setting.
		$setting = $this->get_settings_obj()->add_setting( 'efmlDownloadKey' );
		$setting->set_section( $advanced_plugin );
		$setting->prevent_export( true );
		$field = new Button( $this->get_settings_obj() );
		$field->set_title( __( 'Download installation key', 'external-files-in-media-library' ) );
		$field->set_button_title( __( 'Download key', 'external-files-in-media-library' ) );
		$field->set_button_url( $download_url );
		$field->add_data( 'dialog', Helper::get_json( $download_dialog ) );
		$field->add_class( 'easy-dialog-for-wordpress' );
		$setting->set_field( $field );

		// create a hidden page for hidden settings.
		$hidden_page = $this->get_settings_obj()->add_page( 'hidden_page' );

		// create a hidden tab on this page.
		$hidden_tab = $hidden_page->add_tab( 'hidden_tab', 10 );

		// the hidden section for any not visible settings.
		$hidden = $hidden_tab->add_section( 'hidden_section', 20 );
		$hidden->set_setting( $this->get_settings_obj() );

		// initialize this settings object.
		$this->get_settings_obj()->init();

		// the library adds the scripts for dialogs on every page in the backend: we add them only where they are used.
		remove_action( 'admin_enqueue_scripts', array( $this->get_settings_obj(), 'add_dialog' ) );
	}

	/**
	 * Validate allowed mime-types.
	 *
	 * @param ?array<string> $values List of mime-types to check.
	 *
	 * @return       array<string>
	 */
	public function validate_allowed_mime_types( ?array $values ): array {
		// check if value is null.
		if ( is_null( $values ) ) {
			$values = array();
		}

		// get the possible mime-types.
		$mime_types = Helper::get_possible_mime_types();

		// check if all mimes in the request are allowed.
		$error = false;
		foreach ( $values as $key => $value ) {
			if ( ! isset( $mime_types[ $value ] ) ) {
				$error = true;
				unset( $values[ $key ] );
			}
		}

		// show error of a not supported mime-type is set.
		if ( $error ) {
			add_settings_error( 'eml_allowed_mime_types', 'eml_allowed_mime_types', __( 'The given mime-type is not supported. Setting will not be saved.', 'external-files-in-media-library' ) );
		}

		// if list is not empty, remove any notification about it.
		if ( ! empty( $values ) ) {
			Helper::delete_hint( 'eml_missing_mime_types' );
		}

		// return resulting list.
		return $values;
	}

	/**
	 * Show the logs.
	 *
	 * @return void
	 */
	public function show_logs(): void {
		// if WP_List_Table is not loaded automatically, we need to load it.
		if ( ! class_exists( 'WP_List_Table' ) ) {
			include_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php'; // @phpstan-ignore includeOnce.fileNotFound
		}
		$log = new Logs();
		$log->prepare_items();

		// get the link to the settings of the debug mode.
		$debug_link = Log::get_instance()->is_debug() ? __( 'Change debug mode', 'external-files-in-media-library' ) : __( 'Enable debug mode', 'external-files-in-media-library' );
		?>
		<h2><?php echo esc_html__( 'Logs', 'external-files-in-media-library' ); ?></h2>
		<div class="wrap eml-log-table">
			<div class="notice notice-<?php echo Log::get_instance()->is_debug() ? 'warning' : 'info'; ?> inline efml-log-debug-state"><p><?php echo esc_html( Log::get_instance()->get_status_text() ); ?> <a href="<?php echo esc_url( Log::get_instance()->get_debug_settings_url() ); ?>"><?php echo esc_html( $debug_link ); ?></a></p></div>
			<form method="get">
				<input type="hidden" name="page" value="eml_settings">
				<input type="hidden" name="tab" value="eml_status">
				<input type="hidden" name="subtab" value="eml_logs">
				<?php
				$log->search_box( __( 'Search for URL', 'external-files-in-media-library' ), 'link' );
				$log->views();
				$log->display();
				?>
			</form>
		</div>
		<?php

		// mark the errors as seen by the actual user.
		Log::get_instance()->mark_errors_as_seen();
	}

	/**
	 * Show the status of the debug mode in its section, if it is enabled.
	 *
	 * @return void
	 */
	public function show_debug_status(): void {
		// bail if the debug mode is disabled, so only its checkbox is visible.
		if ( ! Log::get_instance()->is_debug() ) {
			return;
		}

		// show the status.
		echo '<p>' . esc_html( Log::get_instance()->get_status_text() ) . ' <a href="' . esc_url( Helper::get_log_url() ) . '">' . esc_html__( 'Show log', 'external-files-in-media-library' ) . '</a></p>';
	}

	/**
	 * Run during plugin activation.
	 *
	 * @return void
	 */
	public function activation(): void {
		// run activations on Services.
		Services::get_instance()->activation();

		// run activations on ThirdParty-support.
		ThirdPartySupport::get_instance()->activation();

		// run activation of Synchronization support.
		Synchronization::get_instance()->activation();

		// add all plugin specific settings.
		$this->add_settings();

		// run the installation of them.
		$this->get_settings_obj()->activation();
	}

	/**
	 * Show protocol hint for images and videos.
	 *
	 * @return void
	 */
	public function show_protocol_hint(): void {
		echo wp_kses_post( __( 'These settings only apply to files that are provided via <code>HTTP</code>. Files from other protocols (such as <code>FTP</code>) are generally only saved locally without a proxy.', 'external-files-in-media-library' ) );
	}

	/**
	 * Add help for the settings of this plugin.
	 *
	 * @param array<array<string,string>> $help_list List of help tabs.
	 *
	 * @return array<array<string,string>>
	 */
	public function add_help( array $help_list ): array {
		$content = '<h1>' . __( 'Settings for External Files in Media Library', 'external-files-in-media-library' ) . '</h1>';
		/* translators: %1$s will be replaced by a URL. */
		$content .= '<p>' . sprintf( __( 'You can adjust the behavior of the plugin to your own requirements in many places via <a href="%1$s">the settings</a>. The possible settings are described in more detail below.', 'external-files-in-media-library' ), esc_url( $this->get_url() ) ) . '</p>';

		// get help texts from each setting, which have one.
		foreach ( $this->get_settings_obj()->get_settings() as $setting_obj ) {
			// bail if setting has no help text.
			if ( ! $setting_obj->has_help() ) {
				continue;
			}

			// get the field.
			$field = $setting_obj->get_field();

			// bail if field could not be found.
			if ( ! $field ) {
				continue;
			}

			// add this setting to the help page.
			$content .= '<h3>' . $field->get_title() . '</h3>' . $setting_obj->get_help();
		}

		// add help for the settings of this plugin.
		$help_list[] = array(
			'id'      => 'eml-setting',
			'title'   => __( 'External Media Files Settings', 'external-files-in-media-library' ),
			'content' => $content,
		);

		// return list of help.
		return $help_list;
	}

	/**
	 * Return the link to disable the GPRD-warning.
	 *
	 * @return string
	 */
	public function disable_gprd_hint_url(): string {
		return add_query_arg(
			array(
				'action' => 'eml_disable_gprd_hint',
				'nonce'  => wp_create_nonce( 'eml-disable-gprd-hint' ),
			),
			get_admin_url() . 'admin.php'
		);
	}

	/**
	 * Disable GPRD-hint by request.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function disable_gprd_hint_by_request(): void {
		// check referer.
		check_admin_referer( 'eml-disable-gprd-hint', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( self::get_instance()->get_settings_obj()->get_capability() ) ) {
			return;
		}

		// set the option.
		update_option( 'eml_disable_gprd_warning', 1 );

		// forward user.
		wp_safe_redirect( wp_get_referer() );
		exit;
	}

	/**
	 * Validate and apply the new proxy path.
	 *
	 * @param string $new_value The new value.
	 * @param string $old_value The old value.
	 *
	 * @return string
	 */
	public function save_proxy_path( string $new_value, string $old_value ): string {
		// bail if value has not been changed.
		if ( $new_value === $old_value ) {
			return $old_value;
		}

		// normalize the value: no slashes at the beginning, exactly one at the end.
		$new_value = trailingslashit( ltrim( wp_normalize_path( trim( $new_value ) ), '/' ) );

		// bail if the value is empty - this would use the content directory itself.
		if ( '/' === $new_value ) {
			add_settings_error( 'eml_proxy_path', 'eml_proxy_path', __( 'The proxy path must not be empty.', 'external-files-in-media-library' ) );
			return $old_value;
		}

		// build the absolute paths.
		$content_path   = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
		$new_value_path = $content_path . $new_value;
		$old_value_path = $content_path . trailingslashit( ltrim( wp_normalize_path( $old_value ), '/' ) );

		// bail if the resulting path would leave the content directory.
		if ( ! str_starts_with( $new_value_path, $content_path ) || str_contains( $new_value, '../' ) ) {
			add_settings_error( 'eml_proxy_path', 'eml_proxy_path', __( 'The proxy path must be located inside the wp-content directory.', 'external-files-in-media-library' ) );
			return $old_value;
		}

		// get WP Filesystem-handler.
		$wp_filesystem = Helper::get_wp_filesystem();

		// bail if new path already exists - we would not know what else is stored there.
		if ( $wp_filesystem->exists( $new_value_path ) ) {
			add_settings_error( 'eml_proxy_path', 'eml_proxy_path', __( 'The given proxy path already exists. Please choose a directory which does not exist yet.', 'external-files-in-media-library' ) );
			return $old_value;
		}

		// just create the new directory if the old one does not exist (e.g. after a manual deletion).
		if ( ! $wp_filesystem->exists( $old_value_path ) ) {
			if ( ! Helper::create_directory( $new_value_path ) ) {
				add_settings_error( 'eml_proxy_path', 'eml_proxy_path', __( 'The new proxy directory could not be created. Please check the file permissions of your wp-content directory.', 'external-files-in-media-library' ) );
				return $old_value;
			}

			// secure the new directory.
			Proxy::get_instance()->secure_cache_directory( $new_value_path );

			// return the value with the new path.
			return $new_value;
		}

		// create the parent directory of the new path, as the move fails without it.
		if ( ! Helper::create_directory( dirname( untrailingslashit( $new_value_path ) ) ) ) {
			add_settings_error( 'eml_proxy_path', 'eml_proxy_path', __( 'The new proxy directory could not be created. Please check the file permissions of your wp-content directory.', 'external-files-in-media-library' ) );
			return $old_value;
		}

		// move all files from old to new directory.
		if ( false === $wp_filesystem->move( $old_value_path, $new_value_path ) ) {
			add_settings_error( 'eml_proxy_path', 'eml_proxy_path', __( 'The cached files could not be moved to the new proxy directory. The setting has not been changed.', 'external-files-in-media-library' ) );
			return $old_value;
		}

		// secure the new directory, as the protection files might not have been moved.
		Proxy::get_instance()->secure_cache_directory( $new_value_path );

		// log this event.
		/* translators: %1$s will be replaced by the old path, %2$s by the new path. */
		Log::get_instance()->create( sprintf( __( 'Proxy path has been changed from %1$s to %2$s.', 'external-files-in-media-library' ), '<code>' . $old_value . '</code>', '<code>' . $new_value . '</code>' ), '', 'info', 2 );

		// return the new value.
		return $new_value;
	}

	/**
	 * Return the proxy reset dialog configuration.
	 *
	 * @return string
	 */
	public function get_proxy_reset_dialog(): string {
		$dialog_config = array(
			'className' => 'efml',
			'title'     => __( 'Reset proxy cache', 'external-files-in-media-library' ),
			'texts'     => array(
				'<p><strong>' . __( 'Click on the following button to reset the proxy cache.', 'external-files-in-media-library' ) . '</strong></p>',
				'<p>' . __( 'This will remove all files in the cache, including all generated images.', 'external-files-in-media-library' ) . '</p>',
			),
			'buttons'   => array(
				array(
					'action'  => 'efml_reset_proxy();',
					'variant' => 'primary',
					'text'    => __( 'Reset now', 'external-files-in-media-library' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'secondary',
					'text'    => __( 'Cancel', 'external-files-in-media-library' ),
				),
			),
		);
		$dialog        = wp_json_encode( $dialog_config );
		if ( ! $dialog ) {
			return '';
		}
		return $dialog;
	}

	/**
	 * Restore the exported files before the reset of the plugin and return whether all of them have been restored.
	 *
	 * The files are restored as far as the time of this request allows. If files are left, the reset is cancelled:
	 * the other files are restored in the background and a hint asks to reset the plugin again afterward.
	 *
	 * @return bool
	 */
	private function restore_files_before_reset(): bool {
		// get the restore object.
		$restore_obj = \ExternalFilesInMediaLibrary\ExternalFiles\Restore::get_instance();

		// bail if no exported files exist.
		if ( ! $restore_obj->has_files() ) {
			return true;
		}

		// restore as many files as possible.
		$remaining = $restore_obj->restore_until( \ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs::get_instance()->get_deadline() );

		// bail if all files have been restored.
		if ( 0 === $remaining ) {
			return true;
		}

		// restore the other files in the background.
		\ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs::get_instance()->start_localize();

		// create the URL to reset the plugin nevertheless.
		$force_url = add_query_arg(
			array(
				'action' => 'efml_reset',
				'force'  => 1,
				'nonce'  => wp_create_nonce( 'external-files-in-media-library-reset' ),
			),
			get_admin_url() . 'admin.php'
		);

		// show a hint.
		$transient_obj = Transients::get_instance()->add();
		$transient_obj->set_name( 'efml_reset_cancelled' );
		$transient_obj->set_type( 'error' );
		/* translators: %1$d will be replaced by a number, %2$s by a URL. */
		$message = sprintf( _n( '%1$d exported file is restored at its original path in the background first, so it is not lost. Reset the plugin again afterward. If a file could not be restored, the reason is listed in the <a href="%2$s">log</a>.', '%1$d exported files are restored at their original path in the background first, so they are not lost. Reset the plugin again afterward. If a file could not be restored, the reason is listed in the <a href="%2$s">log</a>.', $remaining, 'external-files-in-media-library' ), $remaining, esc_url( Helper::get_log_url() ) );
		/* translators: %1$s will be replaced by a URL. */
		$message .= ' ' . sprintf( __( 'If files could not be restored, you can also <a href="%1$s">reset the plugin nevertheless</a>: they stay exported files and their copies on the external sources are kept.', 'external-files-in-media-library' ), esc_url( $force_url ) );
		$transient_obj->set_message( '<strong>' . __( 'The plugin has not been reset yet.', 'external-files-in-media-library' ) . '</strong> ' . $message );
		$transient_obj->save();

		// return false as files are left.
		return false;
	}

	/**
	 * Reset the plugin by request.
	 *
	 * @return void
	 */
	public function reset_plugin_by_request(): void {
		// check nonce.
		check_admin_referer( 'external-files-in-media-library-reset', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( self::get_instance()->get_settings_obj()->get_capability() ) ) {
			return;
		}

		// restore the exported files first: bail, if not all of them could be restored in this request (not, if the reset is forced).
		if ( 1 !== absint( Request::get( INPUT_GET, 'force', FILTER_SANITIZE_NUMBER_INT ) ) && ! $this->restore_files_before_reset() ) {
			wp_safe_redirect( (string) wp_get_referer() );
			exit;
		}

		// uninstall all.
		Uninstall::get_instance()->run();

		// run installer tasks.
		Install::get_instance()->activation();

		// forward user to dashboard.
		wp_safe_redirect( get_admin_url() );
	}

	/**
	 * Show copyright hints.
	 *
	 * @return void
	 */
	public function show_copyright(): void {
		?>
		<div class="wrap">
			<table class="form-table" role="presentation">
				<tr>
					<th><img src="<?php echo esc_url( Helper::get_plugin_url() . 'gfx/dropbox_icon.svg' ); ?>" alt=""></th>
					<td>
						<?php
							/* translators: %1$s will be replaced by a URL. */
							echo wp_kses_post( sprintf( __( 'The DropBox logo is a trademark of <a href="%1$s" target="_blank">DropBox International Unlimited Company%2$s</a>.', 'external-files-in-media-library' ), 'https://www.dropbox.com/official-teams-page', Helper::get_a11n_window_hint() ) );
						?>
					</td>
				</tr>
				<tr>
					<th><span class="dashicons dashicons-google"></span></th>
					<td>
						<?php
						/* translators: %1$s will be replaced by a URL. */
						echo wp_kses_post( sprintf( __( 'The Google logo is a trademark of <a href="%1$s" target="_blank">Alphabet Inc.%2$s</a>.', 'external-files-in-media-library' ), 'https://abc.xyz', Helper::get_a11n_window_hint() ) );
						?>
					</td>
				</tr>
				<tr>
					<th><span class="dashicons dashicons-amazon"></span></th>
					<td>
						<?php
						/* translators: %1$s will be replaced by a URL. */
						echo wp_kses_post( sprintf( __( 'The Amazon logo is a trademark of <a href="%1$s" target="_blank">Amazon.com, Inc.%2$s</a>.', 'external-files-in-media-library' ), 'https://www.amazon.com', Helper::get_a11n_window_hint() ) );
						?>
					</td>
				</tr>
				<tr>
					<th><span class="dashicons dashicons-youtube"></span></th>
					<td>
						<?php
						/* translators: %1$s will be replaced by a URL. */
						echo wp_kses_post( sprintf( __( 'The YouTube logo is a trademark of <a href="%1$s" target="_blank">Alphabet Inc.%2$s</a>.', 'external-files-in-media-library' ), 'https://abc.xyz', Helper::get_a11n_window_hint() ) );
						?>
					</td>
				</tr>
			</table>
		</div>
		<?php
	}

	/**
	 * Return the hidden section of the settings object.
	 *
	 * @return false|Section
	 */
	public function get_hidden_section(): Section|false {
		// create a hidden page for hidden settings.
		$hidden_page = $this->get_settings_obj()->get_page( 'hidden_page' );

		// bail if page could not be found.
		if ( ! $hidden_page instanceof Page ) {
			return false;
		}

		// create a hidden tab on this page.
		$hidden_tab = $hidden_page->get_tab( 'hidden_tab' );

		// bail if tab could not be found.
		if ( ! $hidden_tab instanceof Tab ) {
			return false;
		}

		// the hidden section for any not visible settings.
		$hidden_section = $hidden_tab->get_section( 'hidden_section' );

		// bail if section could not be found.
		if ( ! $hidden_section instanceof Section ) {
			return false;
		}

		// return the hidden section object.
		return $hidden_section;
	}

	/**
	 * Return a section of a sub-tab in the advanced tab of our main settings page.
	 *
	 * @param string $sub_tab_name The name of the sub-tab (e.g., "eml_advanced_files").
	 * @param string $section_name The name of the section (e.g., "settings_section_advanced_files").
	 *
	 * @return false|Section
	 */
	public function get_advanced_section( string $sub_tab_name, string $section_name ): Section|false {
		// get the main settings page.
		$settings_page = $this->get_settings_obj()->get_page( $this->get_menu_slug() );

		// bail if page could not be found.
		if ( ! $settings_page instanceof Page ) {
			return false;
		}

		// get the advanced tab.
		$advanced_tab = $settings_page->get_tab( 'eml_advanced' );

		// bail if tab could not be found.
		if ( ! $advanced_tab instanceof Tab ) {
			return false;
		}

		// get the sub-tab.
		$sub_tab = $advanced_tab->get_tab( $sub_tab_name );

		// bail if sub-tab could not be found.
		if ( ! $sub_tab instanceof Tab ) {
			return false;
		}

		// return the section.
		return $sub_tab->get_section( $section_name );
	}

	/**
	 * Return "true" if this is a site in a network and this is not the site for the main media library.
	 *
	 * Otherwise, return "false".
	 *
	 * @return bool
	 */
	private function is_disabled(): bool {
		// bail if this is not a multisite.
		if ( ! is_multisite() ) {
			return false;
		}

		// get the configured site ID for the main media library.
		$efml_media_library_site_id = \ExternalFilesInMediaLibrary\Plugin\Network\Settings::get_instance()->get_main_media_library_site_id();

		// bail if no main site is set for media library.
		if ( 0 === $efml_media_library_site_id ) {
			return false;
		}

		// return true if this is NOT the main media library site to enable the export.
		return get_current_blog_id() !== $efml_media_library_site_id;
	}

	/**
	 * Return list of available plugins modes.
	 *
	 * @return string
	 */
	public function show_modes(): string {
		ob_start();
		Configurations::get_instance()->show_list();
		$content = ob_get_clean();
		if ( ! $content ) {
			return '';
		}
		return $content;
	}

	/**
	 * Return the configured settings object.
	 *
	 * @return \easySettingsForWordPress\Settings
	 */
	public function get_settings_obj(): \easySettingsForWordPress\Settings {
		/**
		 * Get the object one time.
		 */
		if ( null === $this->settings_obj ) {
			$this->settings_obj = new \easySettingsForWordPress\Settings( EFML_PLUGIN );
		}

		// return it.
		return $this->settings_obj;
	}
}
