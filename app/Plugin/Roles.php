<?php
/**
 * This file contains the object, which handles the capabilities for this plugin on the roles.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Directory_Listings;
use easySettingsForWordPress\Fields\MultiSelect;
use easySettingsForWordPress\Fields\TextInfo;
use easySettingsForWordPress\Page;
use easySettingsForWordPress\Setting;
use easySettingsForWordPress\Tab;
use ExternalFilesInMediaLibrary\ExternalFiles\Tools;
use ExternalFilesInMediaLibrary\Plugin\CapabilitySets\Standard;
use WP_Role;
use WP_User;

/**
 * Object, which handles the capabilities for this plugin on the roles.
 */
class Roles {
	/**
	 * Own instance
	 *
	 * @var Roles|null
	 */
	private static ?Roles $instance = null;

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
	 * @return Roles
	 */
	public static function get_instance(): Roles {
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
		add_action( 'init', array( $this, 'add_settings' ), 30 );
		add_filter( 'user_has_cap', array( $this, 'check_user_cap' ), 10, 4 );
	}

	/**
	 * Add the role settings.
	 *
	 * @return void
	 */
	public function add_settings(): void {
		// get the settings object.
		$settings_obj = Settings::get_instance()->get_settings_obj();

		// get the settings page.
		$settings_page = $settings_obj->get_page( 'eml_settings' );

		// bail if page could not be found.
		if ( ! $settings_page instanceof Page ) {
			return;
		}

		// get the permission tab (a sub-tab of the advanced tab).
		$permissions_tab = Settings::get_instance()->get_tab( 'eml_permissions' );

		// bail if tab could not be found.
		if ( ! $permissions_tab instanceof Tab ) {
			return;
		}

		// get user roles.
		$user_roles = array();
		if ( function_exists( 'wp_roles' ) && ! empty( wp_roles()->roles ) ) {
			foreach ( wp_roles()->roles as $slug => $role ) {
				$user_roles[ $slug ] = $role['name'];
			}
		}

		// add the files section.
		$permissions_tab_files = $permissions_tab->add_section( 'settings_section_add_files', 10 );
		$permissions_tab_files->set_title( __( 'Permissions for external files', 'external-files-in-media-library' ) );
		$permissions_tab_files->set_setting( $settings_obj );
		$permissions_tab_files->set_callback( array( $this, 'head_of_permission_section' ) );

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_allowed_roles' );
		$setting->set_section( $permissions_tab_files );
		$setting->set_type( 'array' );
		$setting->set_default( array( 'administrator', 'editor' ) );
		$setting->set_save_callback( array( $this, 'set_capabilities' ) );
		$setting->set_show_in_rest( array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) );
		$field = new MultiSelect( $settings_obj );
		$field->set_title( __( 'Add external files', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Select the roles that should be allowed to add external files.', 'external-files-in-media-library' ) );
		$field->set_options( $user_roles );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// get list of users for setting.
		$users_for_setting = $this->get_user_for_settings( true );

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_user_forbidden' );
		$setting->set_section( $permissions_tab_files );
		$setting->set_type( 'array' );
		$setting->set_show_in_rest( array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) );
		$setting->set_default( array() );
		if ( 0 === count( $users_for_setting ) ) {
			$field = new TextInfo( $settings_obj );
			$field->set_title( __( 'Prevent access for these users', 'external-files-in-media-library' ) );
			$field->set_description( '<p>' . __( 'No users can be configured here at this moment.', 'external-files-in-media-library' ) . '</p>' );
		} else {
			$field = new MultiSelect( $settings_obj );
			$field->set_title( __( 'Prevent access for these users', 'external-files-in-media-library' ) );
			$field->set_description( '<p>' . __( 'Users selected on this list are not allowed to use external files in media library regardless of their role.', 'external-files-in-media-library' ) . '</p>' );
			$field->set_options( $users_for_setting );
		}
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_user_settings_allowed_roles' );
		$setting->set_section( $permissions_tab_files );
		$setting->set_type( 'array' );
		$setting->set_default( array( 'administrator', 'editor' ) );
		$setting->set_show_in_rest( array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) );
		$field = new MultiSelect( $settings_obj );
		$field->set_title( __( 'Use custom settings', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Select roles, which should be allowed to use custom settings for the import of external URLs. Users with these role can edit their settings on their own profile page in WordPress backend.', 'external-files-in-media-library' ) );
		$field->set_options( $user_roles );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// add the tools section.
		$permissions_tab_tools = $permissions_tab->add_section( 'settings_section_tools', 20 );
		$permissions_tab_tools->set_title( __( 'Permissions for tools', 'external-files-in-media-library' ) );
		$permissions_tab_tools->set_setting( $settings_obj );
		$permissions_tab_tools->set_callback( array( $this, 'head_of_tools_section' ) );

		// add capability settings for main tools.
		foreach ( Tools::get_instance()->get_tools_as_objects() as $tools_obj ) {
			// bail if this extension does not require capabilities.
			if ( ! $tools_obj->has_capability() ) {
				continue;
			}

			// add setting.
			$setting = $settings_obj->add_setting( 'eml_tools_settings_tools_' . $tools_obj->get_name() . '_allowed_roles' );
			$setting->set_section( $permissions_tab_tools );
			$setting->set_type( 'array' );
			$setting->set_default( $tools_obj->get_capability_default() );
			$setting->set_save_callback( array( $this, 'save_capabilities_for_tools' ) );
			$setting->set_show_in_rest( array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) );
			$field = new MultiSelect( $settings_obj );
			$field->set_title( $tools_obj->get_title() );
			$field->set_description( $tools_obj->get_capability_description() );
			$field->set_options( $user_roles );
			$setting->set_field( $field );
			$setting->set_help( '<p>' . $field->get_description() . '</p>' );
		}

		// add the service section.
		$permissions_tab_source = $permissions_tab->add_section( 'settings_section_use_services', 30 );
		$permissions_tab_source->set_title( __( 'Permissions for external sources', 'external-files-in-media-library' ) );
		$permissions_tab_source->set_callback( array( $this, 'show_service_permission_hint' ) );
		$permissions_tab_source->set_setting( $settings_obj );

		// add settings for each service.
		foreach ( Directory_Listings::get_instance()->get_directory_listings_objects() as $service_obj ) {
			// bail if this plugin does not require any permissions.
			if ( method_exists( $service_obj, 'has_no_editable_permissions' ) && $service_obj->has_no_editable_permissions() ) {
				continue;
			}

			// add setting.
			$setting = $settings_obj->add_setting( 'eml_service_' . $service_obj->get_name() . '_allowed_roles' );
			$setting->set_section( $permissions_tab_source );
			$setting->set_type( 'array' );
			$setting->set_default( method_exists( $service_obj, 'get_default_roles' ) ? $service_obj->get_default_roles() : array( 'administrator', 'editor' ) );
			$setting->set_save_callback( array( $this, 'save_capabilities_for_service' ) );
			$setting->set_show_in_rest( array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) );
			$field = new MultiSelect( $settings_obj );
			$field->set_title( $service_obj->get_label() );
			$field->set_options( $user_roles );
			$setting->set_field( $field );
		}
	}

	/**
	 * Set capabilities during plugin activation.
	 *
	 * @return void
	 */
	public function install(): void {
		// the global setting.
		$this->set( $this->get_allowed_roles(), EFML_CAP_NAME );
	}

	/**
	 * Return the roles of the actual website, which could add external files: the setting or its default, if it has
	 * not been saved yet (e.g. in a new website of a network).
	 *
	 * @return array<int,string>
	 */
	public function get_allowed_roles(): array {
		// get the setting.
		$roles = get_option( 'eml_allowed_roles', array( 'administrator', 'editor' ) );

		// use the default, if it is not a list.
		if ( ! is_array( $roles ) ) {
			return array( 'administrator', 'editor' );
		}

		// return the roles.
		return array_values( array_map( 'strval', $roles ) );
	}

	/**
	 * Set the capability to add external files in the actual website for the roles of its setting again.
	 *
	 * @return void
	 */
	public function reset_capabilities(): void {
		$this->set_capabilities( $this->get_allowed_roles() );
	}

	/**
	 * Remove capabilities during plugin deinstallation.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		if ( ! ( function_exists( 'wp_roles' ) && ! empty( wp_roles()->roles ) ) ) {
			return;
		}

		// set the capability 'eml_manage_files' for the given roles.
		foreach ( wp_roles()->roles as $slug => $role ) {
			// get the role-object.
			$role_obj = get_role( $slug );

			// bail if role object could not be loaded.
			if ( ! $role_obj instanceof WP_Role ) {
				continue;
			}

			// remove the capabilities we set.
			$role_obj->remove_cap( EFML_CAP_NAME );

			// remove the caps for each service.
			foreach ( Directory_Listings::get_instance()->get_directory_listings_objects() as $service ) {
				$role_obj->remove_cap( 'efml_cap_' . $service->get_name() );
			}

			// remove the caps for each tool (they are saved as "efml_cap_tools_<name>", see save_capabilities_for_tools()).
			foreach ( Tools::get_instance()->get_tools_as_objects() as $tools_obj ) {
				$role_obj->remove_cap( 'efml_cap_' . $tools_obj->get_name() );
				$role_obj->remove_cap( 'efml_cap_tools_' . $tools_obj->get_name() );
			}

			// compatibility with < 5.0.0.
			$role_obj->remove_cap( 'efml_sync' );
		}
	}

	/**
	 * Set a given capability for the given roles.
	 *
	 * First remove the capability from all roles.
	 * Then set the capability on the list of given roles.
	 *
	 * @param array<string|int,mixed> $user_roles List of roles, which will get our capability.
	 * @param string                  $cap        The capability to set.
	 *
	 * @return void
	 */
	public function set( array $user_roles, string $cap ): void {
		if ( ! ( function_exists( 'wp_roles' ) && ! empty( wp_roles()->roles ) ) ) {
			return;
		}

		// set the given capability for the given roles.
		foreach ( wp_roles()->roles as $slug => $role ) {
			// get the role-object.
			$role_obj = get_role( $slug );

			// bail if role object could not be loaded.
			if ( ! $role_obj instanceof WP_Role ) {
				continue;
			}

			// check if given role is in list of the roles were we want to add the capability.
			if ( in_array( $slug, $user_roles, true ) ) {
				// add capability.
				$role_obj->add_cap( $cap );
			} else {
				// remove capability.
				$role_obj->remove_cap( $cap );
			}
		}

		// log this event.
		/* translators: %1$s will be replaced by a string. */
		Log::get_instance()->create( sprintf( __( 'Set capability %1$s for the following roles:', 'external-files-in-media-library' ) . ' <code>' . wp_json_encode( $user_roles ) . '</code>', '<em>' . $cap . '</em>' ), '', 'info', 2 );
	}

	/**
	 * Set the capabilities for the given roles.
	 *
	 * @param array<int,string>|null $roles_to_set The roles to set.
	 * @param array<int,string>      $old_value The old value.
	 * @param string                 $option The used option.
	 *
	 * @return array<int,string>
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function save_capabilities_for_service( array|null $roles_to_set, array $old_value, string $option ): array {
		// bail if null.
		if ( is_null( $roles_to_set ) ) {
			return array();
		}

		// get the service name from option name.
		$service = str_replace( array( 'eml_service_', '_allowed_roles' ), '', $option );

		// create the capability name.
		$capability = 'efml_cap_' . $service;

		// set the capability to the roles.
		$this->set( $roles_to_set, $capability );

		// return the settings.
		return $roles_to_set;
	}

	/**
	 * Set the capabilities for the given roles.
	 *
	 * @param array<int,string>|null $roles_to_set The roles to set.
	 * @param array<int,string>      $old_value The old value.
	 * @param string                 $option The used option.
	 *
	 * @return array<int,string>
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function save_capabilities_for_tools( array|null $roles_to_set, array $old_value, string $option ): array {
		// bail if null.
		if ( is_null( $roles_to_set ) ) {
			return array();
		}

		// get the tool name from option name.
		$tool = str_replace( array( 'eml_tools_settings_', '_allowed_roles' ), '', $option );

		// create the capability name.
		$capability = 'efml_cap_' . $tool;

		// set the capability to the roles.
		$this->set( $roles_to_set, $capability );

		// return the settings.
		return $roles_to_set;
	}

	/**
	 * Return list of users for settings.
	 *
	 * @param bool $ignore_actual_user True if the actual user should not be included in list.
	 *
	 * @return array<string,string>
	 */
	public function get_user_for_settings( bool $ignore_actual_user = false ): array {
		// load user-list only on specific requests (during the activation it is used to check the default values).
		if ( ! defined( 'EFML_ACTIVATION_RUNNING' ) && 'eml_settings' !== filter_input( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ) {
			return array();
		}

		// load the list only with the fields it uses (without the objects and the meta data of the users).
		$users = array();
		foreach ( get_users( array( 'fields' => array( 'ID', 'display_name' ) ) ) as $user ) {
			// bail if this is not an object with the fields.
			if ( ! is_object( $user ) || ! isset( $user->ID, $user->display_name ) ) {
				continue;
			}

			// bail if this is the actual user, it this is enabled.
			if ( $ignore_actual_user && get_current_user_id() === absint( $user->ID ) ) {
				continue;
			}

			// add to the list.
			$users[ (string) $user->ID ] = (string) $user->display_name;
		}

		// return list of users.
		return $users;
	}

	/**
	 * Check if current user it not on the forbidden list to access the external files.
	 *
	 * Users on this list are not allowed to use any function of this plugin: they lose the main capability and
	 * the capabilities of the services and tools.
	 *
	 * @param array<string,mixed> $allcaps List of all caps.
	 * @param array<string,mixed> $caps    List of requested caps.
	 * @param array<int,mixed>    $args    The arguments of the check (unused).
	 * @param WP_User|null        $user    The user to check (the actual user, if not given).
	 *
	 * @return array<string,mixed>
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function check_user_cap( array $allcaps, array $caps, array $args = array(), ?WP_User $user = null ): array {
		// bail if none of our caps is in caps list (the main capability, the capabilities of the services and tools).
		if ( empty( array_filter( $caps, array( $this, 'is_own_capability' ) ) ) ) {
			return $allcaps;
		}

		// get user, which should not have access to external files.
		$forbidden_users = get_option( 'eml_user_forbidden' );
		if ( ! is_array( $forbidden_users ) ) {
			$forbidden_users = array();
		}

		// bail if the user is not in this list.
		$user_id = $user instanceof WP_User ? $user->ID : get_current_user_id();
		if ( ! in_array( $user_id, array_map( 'absint', $forbidden_users ), true ) ) {
			return $allcaps;
		}

		// remove all our caps from list: the user is not allowed to use any function of this plugin.
		foreach ( array_keys( $allcaps ) as $cap ) {
			if ( $this->is_own_capability( $cap ) ) {
				unset( $allcaps[ $cap ] );
			}
		}

		// return the resulting list.
		return $allcaps;
	}

	/**
	 * Return whether the given capability is one of this plugin: the main capability or the capability of a
	 * service or tool ("efml_cap_*").
	 *
	 * @param mixed $cap The capability.
	 *
	 * @return bool
	 */
	public function is_own_capability( mixed $cap ): bool {
		return is_string( $cap ) && ( EFML_CAP_NAME === $cap || str_starts_with( $cap, 'efml_cap_' ) );
	}

	/**
	 * Set capabilities after saving settings.
	 *
	 * @param array<string>|null $values The setting.
	 *
	 * @return array<string>
	 * @noinspection PhpUnused
	 */
	public function set_capabilities( ?array $values ): array {
		// check if value is not an array.
		if ( ! is_array( $values ) ) {
			$values = array();
		}

		// set capabilities.
		$this->set( $values, EFML_CAP_NAME );

		// return given value.
		return $values;
	}

	/**
	 * Show hint for service permissions.
	 *
	 * @return void
	 */
	public function show_service_permission_hint(): void {
		echo esc_html__( 'Select roles, which should be allowed to use these services.', 'external-files-in-media-library' );
	}

	/**
	 * Trigger update of the used capabilities through running the Standard capability set.
	 *
	 * @return void
	 */
	public function trigger_update(): void {
		// set the standard settings for capabilities.
		$standard_capability_set = new Standard();
		$standard_capability_set->run();

		// get the settings object.
		$settings_obj = Settings::get_instance()->get_settings_obj();

		// set capabilities for each tool.
		foreach ( Tools::get_instance()->get_tools_as_objects() as $tools_obj ) {
			// bail if this extension does not require capabilities.
			if ( ! $tools_obj->has_capability() ) {
				continue;
			}

			// get the settings object.
			$setting_obj = $settings_obj->get_setting( 'eml_tools_settings_tools_' . $tools_obj->get_name() . '_allowed_roles' );

			// bail if setting object could not be loaded.
			if ( ! $setting_obj instanceof Setting ) {
				continue;
			}

			// set the default option.
			$this->save_capabilities_for_tools( $setting_obj->get_default(), array(), 'eml_tools_settings_tools_' . $tools_obj->get_name() . '_allowed_roles' );
		}

		// set capabilities for each service.
		foreach ( Directory_Listings::get_instance()->get_directory_listings_objects() as $service ) {
			// bail if this plugin does not require any permissions.
			if ( method_exists( $service, 'has_no_editable_permissions' ) && $service->has_no_editable_permissions() ) {
				continue;
			}

			// get the settings object.
			$setting_obj = $settings_obj->get_setting( 'eml_service_' . $service->get_name() . '_allowed_roles' );

			// bail if setting object could not be loaded.
			if ( ! $setting_obj instanceof Setting ) {
				continue;
			}

			// set the default option.
			$this->save_capabilities_for_service( $setting_obj->get_default(), array(), 'eml_service_' . $service->get_name() . '_allowed_roles' );
		}
	}

	/**
	 * Show a hint, and the list of capability-sets we use.
	 *
	 * @return void
	 */
	public function head_of_permission_section(): void {
		// show simple text hint.
		echo '<p><strong>' . esc_html__( 'Control, which WordPress users and roles have access to which features of the plugin.', 'external-files-in-media-library' ) . '</strong> ' . esc_html__( 'Use one of the following buttons for faster configuration:', 'external-files-in-media-library' ) . '</p>';

		// show the list of capability sets.
		CapabilitySets::get_instance()->show_list();
	}

	/**
	 * Show a hint, and the list of capability-sets we use.
	 *
	 * @return void
	 */
	public function head_of_tools_section(): void {
		// show simple text hint.
		echo '<p>' . esc_html__( 'Define, which roles should be able to use the tools.', 'external-files-in-media-library' ) . '</p>';
	}
}
