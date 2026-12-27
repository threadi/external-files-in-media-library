<?php
/**
 * File to handle which parts of the settings are shown at first glance.
 *
 * Users, who only want to use a few files via their URL, should not have to look through the settings of all services
 * and file types. This only changes the output of the settings page: no value and no setting is removed, everything is
 * still available via the overview of the services, the search, the command palette and direct links.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easySettingsForWordPress\Fields\TextInfo;
use easySettingsForWordPress\Section;
use easySettingsForWordPress\Setting;
use easySettingsForWordPress\Tab;
use ExternalFilesInMediaLibrary\ExternalFiles\File_Types;
use ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing;
use ExternalFilesInMediaLibrary\Services\Service_Base;
use ExternalFilesInMediaLibrary\Services\Services;

/**
 * Object to handle which parts of the settings are shown at first glance.
 */
class Settings_Visibility {
	/**
	 * The names of the services, which are used by external sources or files.
	 *
	 * @var array<int,string>|null
	 */
	private ?array $used_service_names = null;

	/**
	 * Instance of actual object.
	 *
	 * @var ?Settings_Visibility
	 */
	private static ?Settings_Visibility $instance = null;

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
	 * @return Settings_Visibility
	 */
	public static function get_instance(): Settings_Visibility {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		// run after all settings have been added (on "init") and before they are registered in WordPress.
		add_action( 'admin_init', array( $this, 'prepare' ), 5 );
	}

	/**
	 * Prepare the settings, if their page is requested.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @return void
	 */
	public function prepare(): void {
		// bail if this is not the page with the settings.
		if ( Settings::get_instance()->get_menu_slug() !== Request::get( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ) {
			return;
		}

		// reset the cached names.
		$this->used_service_names = null;

		// prepare the settings.
		$this->hide_unused_services();
		$this->collapse_sections();
	}

	/**
	 * Hide the sub-tabs of services, which are not used, in the navigation.
	 *
	 * Their settings are still reachable via the overview of the services.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @return void
	 */
	public function hide_unused_services(): void {
		// get the requested sub-tab.
		$sub_tab = Request::get( INPUT_GET, 'subtab', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// check each service.
		foreach ( Services::get_instance()->get_services_for_overview() as $service_obj ) {
			// get its tab.
			$tab = $service_obj->get_settings_tab();

			// bail if the service has no tab, its tab is requested or the service is used.
			if ( ! $tab instanceof Tab || $tab->get_name() === $sub_tab || $this->is_service_used( $service_obj ) ) {
				continue;
			}

			// hide it: tabs with this class are not visible in any view of the settings.
			$tab->set_tab_class( trim( $tab->get_tab_class() . ' hidden' ) );
		}
	}

	/**
	 * Collapse the sections with the settings for each file type and with the permissions for each service.
	 *
	 * Sections with changed settings and the section of a setting, which is requested via the search, stay open.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @return void
	 */
	public function collapse_sections(): void {
		// get the setting, which should be highlighted.
		$highlight = Request::get( INPUT_GET, 'esfw_highlight', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// collect the sections of the file types.
		$file_types_tab = Settings::get_instance()->get_tab( File_Types::SETTINGS_TAB );
		$sections       = array();
		if ( $file_types_tab instanceof Tab ) {
			foreach ( File_Types::get_instance()->get_file_types_as_objects() as $file_type_obj ) {
				$sections[] = $file_types_tab->get_section( 'settings_section_' . strtolower( $file_type_obj->get_name() ) );
			}
		}

		// prepare them.
		foreach ( $sections as $section ) {
			// bail if the section does not exist.
			if ( ! $section instanceof Section ) {
				continue;
			}

			// mark changed file types.
			$changed = $this->is_section_changed( $section );
			if ( $changed ) {
				/* translators: %1$s will be replaced by the title of a section in the settings (e.g. "PDFs settings"). */
				$section->set_title( sprintf( __( '%1$s (customized)', 'external-files-in-media-library' ), $section->get_title() ) );
			}

			// images are the most used file type.
			$section->set_collapsible( true );
			$section->set_collapsed( ! $changed && 'settings_section_images' !== $section->get_name() && ! $this->has_section_setting( $section, $highlight ) );
		}

		// collapse the permissions for each service.
		$permissions_tab = Settings::get_instance()->get_tab( 'eml_permissions' );
		$section         = $permissions_tab instanceof Tab ? $permissions_tab->get_section( 'settings_section_use_services' ) : false;
		if ( $section instanceof Section ) {
			$section->set_collapsible( true );
			$section->set_collapsed( ! $this->is_section_changed( $section ) && ! $this->has_section_setting( $section, $highlight ) );
		}
	}

	/**
	 * Return whether the given service is used in this website.
	 *
	 * This is the case if at least one external source or external file uses it, if its credentials are defined via
	 * constants or if one of its settings has been changed.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param Service_Base $service_obj The service.
	 *
	 * @return bool
	 */
	public function is_service_used( Service_Base $service_obj ): bool {
		$used = in_array( $service_obj->get_name(), $this->get_used_service_names(), true ) || $service_obj->is_mode_forced_by_constants() || $this->is_tab_changed( $service_obj->get_settings_tab() );

		/**
		 * Filter whether a service is used in this website. The settings of services, which are not used, are not part
		 * of the navigation in the settings, but still available via the overview of the services.
		 *
		 * @since 7.0.0 Available since 7.0.0.
		 *
		 * @param bool         $used        True if the service is used.
		 * @param Service_Base $service_obj The service.
		 */
		return (bool) apply_filters( 'efml_service_is_used', $used, $service_obj );
	}

	/**
	 * Return the names of the services, which are used by external sources or external files.
	 *
	 * @return array<int,string>
	 */
	private function get_used_service_names(): array {
		// return the already loaded names.
		if ( is_array( $this->used_service_names ) ) {
			return $this->used_service_names;
		}

		// get the services of the external sources.
		$names = array();
		foreach ( Directory_Listing::get_instance()->get_external_sources() as $term ) {
			$names[] = (string) get_term_meta( $term->term_id, 'type', true );
		}

		// get the services of the external files.
		global $wpdb;
		$names = array_merge( $names, array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT `meta_value` FROM %i WHERE `meta_key` = %s', $wpdb->postmeta, 'eml_service' ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- only used on the settings page.

		// save and return the list.
		$this->used_service_names = array_values( array_unique( array_filter( $names ) ) );
		return $this->used_service_names;
	}

	/**
	 * Return whether at least one setting of the given tab has been changed.
	 *
	 * @param Tab|false $tab The tab.
	 *
	 * @return bool
	 */
	private function is_tab_changed( Tab|false $tab ): bool {
		// bail if no tab is given.
		if ( ! $tab instanceof Tab ) {
			return false;
		}

		// check each section.
		foreach ( $tab->get_sections() as $section ) {
			if ( $this->is_section_changed( $section ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Return whether at least one setting of the given section has been changed.
	 *
	 * @param Section $section The section.
	 *
	 * @return bool
	 */
	private function is_section_changed( Section $section ): bool {
		foreach ( $this->get_settings_of_section( $section ) as $setting ) {
			if ( $this->is_setting_changed( $setting ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Return whether the given section contains the setting with the given name.
	 *
	 * @param Section $section The section.
	 * @param mixed   $name    The name of the setting.
	 *
	 * @return bool
	 */
	private function has_section_setting( Section $section, mixed $name ): bool {
		foreach ( $this->get_settings_of_section( $section ) as $setting ) {
			if ( $setting->get_name() === $name ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Return the settings of the given section.
	 *
	 * @param Section $section The section.
	 *
	 * @return array<int,Setting>
	 */
	private function get_settings_of_section( Section $section ): array {
		return array_values(
			array_filter(
				Settings::get_instance()->get_settings_obj()->get_settings(),
				static function ( Setting $setting ) use ( $section ): bool {
					return $setting->get_section() === $section;
				}
			)
		);
	}

	/**
	 * Return whether the value of the given setting is not its default value.
	 *
	 * @param Setting $setting The setting.
	 *
	 * @return bool
	 */
	private function is_setting_changed( Setting $setting ): bool {
		// bail if this is only a text.
		if ( $setting->get_field() instanceof TextInfo ) {
			return false;
		}

		// compare the values.
		$default = $setting->get_default();
		return $this->normalize_value( get_option( $setting->get_name(), $default ) ) !== $this->normalize_value( $default );
	}

	/**
	 * Return the given value in a form, which could be compared: WordPress returns saved numbers as strings, and the
	 * order of the entries in a list (e.g. of roles) has no meaning.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private function normalize_value( mixed $value ): string {
		// sort lists.
		if ( is_array( $value ) ) {
			$value = array_map( array( $this, 'normalize_value' ), $value );
			if ( array_values( $value ) === $value ) {
				sort( $value );
			}
			return empty( $value ) ? '' : (string) wp_json_encode( $value );
		}

		// return other values as string.
		return is_scalar( $value ) ? (string) $value : '';
	}
}
