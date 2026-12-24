<?php
/**
 * File to handle the rules, which define who could load external files via this website.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Taxonomy;
use easySettingsForWordPress\Fields\MultiSelect;
use easySettingsForWordPress\Fields\Select;
use easySettingsForWordPress\Settings;
use easySettingsForWordPress\Tab;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Roles;
use WP_Term;
use WP_User;

/**
 * Object to handle the rules, which define who could load external files via this website.
 *
 * A rule could be set for a single file, for an external source and for the whole website. The rule of a file is
 * used before the rule of its external source, which is used before the rule of the website. By default, all files
 * are public.
 *
 * The rules are checked by the proxy. Therefore, files with a rule are always delivered via the proxy. Files, which are
 * saved locally, are moved in a protected directory for this (see Protected_Files).
 *
 * This is independent of the sharing of external sources (see Source_Sharing): that defines who could use an external
 * source in the backend.
 *
 * @since 6.3.0 Available since 6.3.0.
 */
class Access_Rules extends Tools_Base {
	/**
	 * The name of the post meta and the term meta with the rule.
	 */
	public const META = 'efml_access';

	/**
	 * The name of the option with the mode for the website. The names of the options with the roles and users start with it.
	 */
	public const OPTION = 'eml_proxy_access';

	/**
	 * The name of the option, which marks that external sources have rules. This prevents queries without them.
	 */
	private const SOURCES_OPTION = 'efml_access_sources';

	/**
	 * The mode for public files.
	 */
	public const MODE_PUBLIC = 'public';

	/**
	 * The mode for all logged-in users.
	 */
	public const MODE_USERS = 'users';

	/**
	 * The mode for selected roles and users.
	 */
	public const MODE_SELECTED = 'selected';

	/**
	 * The name of this tool (its capability is "efml_cap_tools_access").
	 *
	 * @var string
	 */
	protected string $name = 'access';

	/**
	 * Instance of actual object.
	 *
	 * @var ?Access_Rules
	 */
	private static ?Access_Rules $instance = null;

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
	 * @return Access_Rules
	 */
	public static function get_instance(): Access_Rules {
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
		// check the rules before other checks, so custom rules via this hook are used last.
		add_filter( 'efml_proxy_allow_delivery', array( $this, 'check_delivery' ), 5, 2 );

		// keep the rule for the files of a deleted external source (after the files have been deleted, if this is enabled).
		add_action( 'pre_delete_term', array( $this, 'keep_rule_of_deleted_source' ), 100, 2 );
	}

	/**
	 * Return the title of this tool, used for its permission in the settings.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Set access to files', 'external-files-in-media-library' );
	}

	/**
	 * Return whether this tool requires a capability.
	 *
	 * @return bool
	 */
	public function has_capability(): bool {
		return true;
	}

	/**
	 * Return the roles, which could use this tool by default.
	 *
	 * @return array<int,string>
	 */
	public function get_capability_default(): array {
		return array( 'administrator' );
	}

	/**
	 * Return the description for the capability settings.
	 *
	 * @return string
	 */
	public function get_capability_description(): string {
		return __( 'Select roles, which could define for external sources and single files who is allowed to load the files via your website. They can also make protected files public.', 'external-files-in-media-library' );
	}

	/**
	 * Return whether the actual user could set rules.
	 *
	 * @return bool
	 */
	public function is_allowed(): bool {
		// bail if the user could not use external files.
		if ( ! current_user_can( EFML_CAP_NAME ) ) {
			return false;
		}

		// use the setting, if the roles do not have the capability yet (e.g. after an update).
		$roles = get_option( 'eml_tools_settings_tools_' . $this->get_name() . '_allowed_roles', $this->get_capability_default() );

		// return whether the user has the capability or one of the roles.
		return current_user_can( 'efml_cap_tools_' . $this->get_name() ) || ( is_array( $roles ) && ! empty( array_intersect( wp_get_current_user()->roles, $roles ) ) );
	}

	/**
	 * Add the settings for the rule of the website.
	 *
	 * It must not be named "add_settings", as Tools::init_tools() calls a method with this name without parameters
	 * during the activation of the plugin.
	 *
	 * @param Settings $settings_obj The settings object.
	 * @param Tab      $tab          The tab to use.
	 *
	 * @return void
	 */
	public function add_access_settings( Settings $settings_obj, Tab $tab ): void {
		// add the section.
		$section = $tab->add_section( 'settings_section_proxy_access', 5 );
		$section->set_title( __( 'Access to files', 'external-files-in-media-library' ) );
		$section->set_setting( $settings_obj );

		// add setting.
		$mode_setting = $settings_obj->add_setting( self::OPTION );
		$mode_setting->set_section( $section );
		$mode_setting->set_type( 'string' );
		$mode_setting->set_default( self::MODE_PUBLIC );
		$field = new Select( $settings_obj );
		$field->set_title( __( 'Who can load external files', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Applies to all external files including files exported from your media library, e.g. also to a logo. You can choose another setting for each external source and each file. Administrators and users, who are allowed to edit a file, can always load it. All others get the message that the file was not found.', 'external-files-in-media-library' ) );
		$field->set_options( $this->get_modes() );
		$mode_setting->set_field( $field );
		$mode_setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// add setting.
		$setting = $settings_obj->add_setting( self::OPTION . '_roles' );
		$setting->set_section( $section );
		$setting->set_type( 'array' );
		$setting->set_default( array() );
		$setting->set_show_in_rest( array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) );
		$field = new MultiSelect( $settings_obj );
		$field->set_title( __( 'Allowed roles', 'external-files-in-media-library' ) );
		$field->set_options( $this->get_available_roles() );
		$field->add_depend( $mode_setting, self::MODE_SELECTED );
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( self::OPTION . '_users' );
		$setting->set_section( $section );
		$setting->set_type( 'array' );
		$setting->set_default( array() );
		$setting->set_show_in_rest( array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) );
		$field = new MultiSelect( $settings_obj );
		$field->set_title( __( 'Allowed users', 'external-files-in-media-library' ) );
		$field->set_options( Roles::get_instance()->get_user_for_settings() );
		$field->set_sanitize_callback( array( $this, 'sanitize_users' ) );
		$field->add_depend( $mode_setting, self::MODE_SELECTED );
		$setting->set_field( $field );
	}

	/**
	 * Sanitize the list of users in the settings: only the IDs of existing users.
	 *
	 * The list of the field could not be used for this, as it is only filled on the settings page.
	 *
	 * @param mixed $value The given value.
	 *
	 * @return array<int,string>
	 */
	public function sanitize_users( mixed $value ): array {
		return array_map( 'strval', $this->get_existing_users( is_array( $value ) ? $value : array() ) );
	}

	/**
	 * Return the IDs of the existing users in the given list.
	 *
	 * @param array<int|string,mixed> $user_ids The list of IDs.
	 *
	 * @return array<int,int>
	 */
	private function get_existing_users( array $user_ids ): array {
		$list = array();
		foreach ( $user_ids as $user_id ) {
			if ( is_numeric( $user_id ) && get_userdata( absint( $user_id ) ) instanceof WP_User ) {
				$list[] = absint( $user_id );
			}
		}
		return array_values( array_unique( $list ) );
	}

	/**
	 * Return the labels of the modes.
	 *
	 * @return array<string,string>
	 */
	public function get_modes(): array {
		return array(
			self::MODE_PUBLIC   => __( 'Public', 'external-files-in-media-library' ),
			self::MODE_USERS    => __( 'Logged-in users', 'external-files-in-media-library' ),
			self::MODE_SELECTED => __( 'Selected roles and users', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return the roles, which could be chosen (without administrators, as they could load every file).
	 *
	 * @return array<string,string>
	 */
	public function get_available_roles(): array {
		$roles = wp_roles()->role_names;
		unset( $roles['administrator'] );
		return array_map( 'translate_user_role', $roles );
	}

	/**
	 * Return a valid rule from the given value or an empty array, if it is no rule.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array{mode: string, roles: array<int,string>, users: array<int,int>}|array{}
	 */
	private function get_valid_rule( mixed $value ): array {
		// bail if this is no rule.
		if ( ! is_array( $value ) || ! isset( $value['mode'] ) || ! is_string( $value['mode'] ) ) {
			return array();
		}

		// protect the files, if the mode is unknown (e.g. from a newer version).
		$is_known = array_key_exists( $value['mode'], $this->get_modes() );

		// return the rule.
		return array(
			'mode'  => $is_known ? $value['mode'] : self::MODE_SELECTED,
			'roles' => isset( $value['roles'] ) && is_array( $value['roles'] ) ? array_values( array_filter( $value['roles'], 'is_string' ) ) : array(),
			'users' => isset( $value['users'] ) && is_array( $value['users'] ) ? array_values( array_filter( array_map( 'absint', $value['users'] ) ) ) : array(),
		);
	}

	/**
	 * Return the rule of the website.
	 *
	 * @return array{mode: string, roles: array<int,string>, users: array<int,int>}
	 */
	public function get_global_rule(): array {
		// get the mode.
		$mode = get_option( self::OPTION, self::MODE_PUBLIC );

		// get the rule.
		$rule = $this->get_valid_rule(
			array(
				'mode'  => is_string( $mode ) && '' !== $mode ? $mode : self::MODE_PUBLIC,
				'roles' => get_option( self::OPTION . '_roles', array() ),
				'users' => get_option( self::OPTION . '_users', array() ),
			)
		);

		// return the rule.
		return ! empty( $rule ) ? $rule : array(
			'mode'  => self::MODE_PUBLIC,
			'roles' => array(),
			'users' => array(),
		);
	}

	/**
	 * Return the own rule of an external source (an empty array, if it uses the rule of the website).
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return array{mode: string, roles: array<int,string>, users: array<int,int>}|array{}
	 */
	public function get_source_rule( int $term_id ): array {
		return $this->get_valid_rule( get_term_meta( $term_id, self::META, true ) );
	}

	/**
	 * Return the own rule of a file (an empty array, if it uses the rule of its external source or of the website).
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return array{mode: string, roles: array<int,string>, users: array<int,int>}|array{}
	 */
	public function get_file_rule( int $attachment_id ): array {
		return $this->get_valid_rule( get_post_meta( $this->get_original_id( $attachment_id ), self::META, true ) );
	}

	/**
	 * Save the rule of an external source.
	 *
	 * @param int               $term_id The ID of the external source.
	 * @param string            $mode    The mode (empty to use the rule of the website).
	 * @param array<int,string> $roles   The roles.
	 * @param array<int,int>    $users   The IDs of the users.
	 *
	 * @return void
	 */
	public function set_source_rule( int $term_id, string $mode, array $roles = array(), array $users = array() ): void {
		// save the rule.
		$rule = $this->create_rule( $mode, $roles, $users );
		if ( empty( $rule ) ) {
			delete_term_meta( $term_id, self::META );
		} else {
			update_term_meta( $term_id, self::META, $rule );
			update_option( self::SOURCES_OPTION, 1, true );
		}

		// log this event.
		Log::get_instance()->create( __( 'The access to the files of an external source has been changed:', 'external-files-in-media-library' ) . ' ' . esc_html( $this->get_description( $rule ) ), (string) get_term_meta( $term_id, 'path', true ), 'info', 2 );

		// move locally saved files.
		Protected_Files::get_instance()->check_all();
	}

	/**
	 * Save the rule of a file.
	 *
	 * @param int               $attachment_id The attachment ID.
	 * @param string            $mode          The mode (empty to use the rule of the external source or website).
	 * @param array<int,string> $roles         The roles.
	 * @param array<int,int>    $users         The IDs of the users.
	 *
	 * @return void
	 */
	public function set_file_rule( int $attachment_id, string $mode, array $roles = array(), array $users = array() ): void {
		// save the rule.
		$rule = $this->create_rule( $mode, $roles, $users );
		if ( empty( $rule ) ) {
			delete_post_meta( $this->get_original_id( $attachment_id ), self::META );
		} else {
			update_post_meta( $this->get_original_id( $attachment_id ), self::META, $rule );
		}

		// log this event.
		Log::get_instance()->create( __( 'The access to a file has been changed:', 'external-files-in-media-library' ) . ' ' . esc_html( $this->get_description( $rule ) ), Files::get_instance()->get_file( $attachment_id )->get_url( true ), 'info', 2 );

		// move it, if it is locally saved.
		Protected_Files::get_instance()->check( $attachment_id );
	}

	/**
	 * Return a rule from the given values (an empty array, if the mode is unknown).
	 *
	 * @param string            $mode  The mode.
	 * @param array<int,string> $roles The roles.
	 * @param array<int,int>    $users The IDs of the users.
	 *
	 * @return array{mode: string, roles: array<int,string>, users: array<int,int>}|array{}
	 */
	private function create_rule( string $mode, array $roles, array $users ): array {
		// bail if the mode is unknown.
		if ( ! array_key_exists( $mode, $this->get_modes() ) ) {
			return array();
		}

		// return the rule. Roles and users are only necessary, if they are used.
		return array(
			'mode'  => $mode,
			'roles' => self::MODE_SELECTED === $mode ? array_values( array_intersect( array_keys( $this->get_available_roles() ), $roles ) ) : array(),
			'users' => self::MODE_SELECTED === $mode ? $this->get_existing_users( $users ) : array(),
		);
	}

	/**
	 * Return the ID of the original of a translated file: translations are own attachments for the same external file and
	 * must not have another rule.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return int
	 */
	private function get_original_id( int $attachment_id ): int {
		// bail if files are not translated.
		if ( ! defined( 'ICL_SITEPRESS_VERSION' ) && ! defined( 'POLYLANG_VERSION' ) ) {
			return $attachment_id;
		}

		// get the first attachment with the same URL.
		$original_id = Url_Index::get_instance()->find( (string) get_post_meta( $attachment_id, EFML_POST_META_URL, true ) );

		// return its ID.
		return $original_id > 0 ? $original_id : $attachment_id;
	}

	/**
	 * Return whether any external source has a rule.
	 *
	 * @return bool
	 */
	private function has_source_rules(): bool {
		global $wpdb;

		// get the marker.
		$marker = get_option( self::SOURCES_OPTION );

		// restore the marker, if it is missing (e.g. after resetting the plugin).
		if ( false === $marker ) {
			$marker = null !== $wpdb->get_var( $wpdb->prepare( 'SELECT `meta_id` FROM %i WHERE `meta_key` = %s LIMIT 1', $wpdb->termmeta, self::META ) ) ? 1 : 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
			update_option( self::SOURCES_OPTION, $marker, true );
		}

		// return the result.
		return absint( $marker ) > 0;
	}

	/**
	 * Return the rules of the external sources of a file.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return array<int,array{mode: string, roles: array<int,string>, users: array<int,int>}> The ID of the external source as index.
	 */
	private function get_rules_of_sources( int $attachment_id ): array {
		// bail if no external source has a rule.
		if ( ! $this->has_source_rules() ) {
			return array();
		}

		// get the external sources of all users. Do not use get_the_terms(), as its cache could have been filled in the
		// backend, where users do not see the external sources of others.
		$term_ids = wp_get_object_terms(
			$this->get_original_id( $attachment_id ),
			Taxonomy::get_instance()->get_name(),
			array(
				'fields'            => 'ids',
				Tables::ALL_SOURCES => true,
			)
		);

		// collect their rules.
		$rules = array();
		foreach ( is_array( $term_ids ) ? $term_ids : array() as $term_id ) {
			$rule = $this->get_source_rule( absint( $term_id ) );
			if ( ! empty( $rule ) ) {
				$rules[ absint( $term_id ) ] = $rule;
			}
		}

		// return the list.
		return $rules;
	}

	/**
	 * Return the rules, which apply to a file. A user must match all of them.
	 *
	 * This is only one rule. Only if a file belongs to several external sources with rules, it could be more.
	 *
	 * @param int  $attachment_id The attachment ID.
	 * @param bool $ignore_own    True to ignore the own rule of the file.
	 *
	 * @return array{origin: string, rules: array<int,array{mode: string, roles: array<int,string>, users: array<int,int>}>}
	 */
	public function get_rules( int $attachment_id, bool $ignore_own = false ): array {
		// get the own rule of the file, otherwise the rules of its external sources, otherwise the rule of the website.
		$rule             = $ignore_own ? array() : $this->get_file_rule( $attachment_id );
		$rules_of_sources = empty( $rule ) ? $this->get_rules_of_sources( $attachment_id ) : array();
		if ( ! empty( $rule ) ) {
			$result = array(
				'origin' => 'file',
				'rules'  => array( $rule ),
			);
		} elseif ( ! empty( $rules_of_sources ) ) {
			$result = array(
				'origin' => 'source',
				'rules'  => array_values( $rules_of_sources ),
			);
		} else {
			$result = array(
				'origin' => 'global',
				'rules'  => array( $this->get_global_rule() ),
			);
		}

		/**
		 * Filter the rules, which define who could load an external file via this website.
		 *
		 * Each rule has a mode ("public", "users" or "selected"), a list of roles and a list of user IDs. A user must
		 * match all rules. Use the hook "efml_file_access_allowed" to check other conditions.
		 *
		 * @since 6.3.0 Available since 6.3.0.
		 * @param array{origin: string, rules: array<int,array{mode: string, roles: array<int,string>, users: array<int,int>}>} $result The rules and their origin ("file", "source" or "global").
		 * @param int  $attachment_id The attachment ID.
		 * @param bool $ignore_own    True, if the own rule of the file is ignored.
		 */
		return apply_filters( 'efml_file_access_rules', $result, $attachment_id, $ignore_own );
	}

	/**
	 * Return whether not everyone could load the given file.
	 *
	 * Does not check whether this is an external file.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return bool
	 */
	public function is_restricted( int $attachment_id ): bool {
		foreach ( $this->get_rules( $attachment_id )['rules'] as $rule ) {
			if ( self::MODE_PUBLIC !== $rule['mode'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Return whether a user could load the given file.
	 *
	 * @param int $attachment_id The attachment ID.
	 * @param int $user_id       The ID of the user (0 for visitors, who are not logged in).
	 *
	 * @return bool
	 */
	public function is_access_allowed( int $attachment_id, int $user_id ): bool {
		// get the user.
		$user = $user_id > 0 ? get_userdata( $user_id ) : false;

		// check each rule.
		$allowed = true;
		foreach ( $this->get_rules( $attachment_id )['rules'] as $rule ) {
			$allowed = $allowed && $this->is_rule_matching( $rule, $user );
		}

		// administrators and users, who could edit the file, are always allowed to load it.
		if ( ! $allowed && $user instanceof WP_User ) {
			$allowed = user_can( $user, 'manage_options' ) || user_can( $user, 'edit_post', $attachment_id );
		}

		/**
		 * Filter whether a user is allowed to load an external file via this website.
		 *
		 * Could be used for own conditions, e.g. an active membership. This is only used for files with a rule: public
		 * files are not checked.
		 *
		 * @since 6.3.0 Available since 6.3.0.
		 * @param bool $allowed       True if the user is allowed to load it.
		 * @param int  $attachment_id The attachment ID.
		 * @param int  $user_id       The ID of the user (0 for visitors, who are not logged in).
		 */
		return (bool) apply_filters( 'efml_file_access_allowed', $allowed, $attachment_id, $user_id );
	}

	/**
	 * Return whether a user matches a rule.
	 *
	 * @param array{mode: string, roles: array<int,string>, users: array<int,int>} $rule The rule.
	 * @param WP_User|false                                                        $user The user or false for visitors.
	 *
	 * @return bool
	 */
	private function is_rule_matching( array $rule, WP_User|false $user ): bool {
		// everyone could load public files.
		if ( self::MODE_PUBLIC === $rule['mode'] ) {
			return true;
		}

		// bail if the user is not logged in or does not belong to this website of a network.
		if ( ! $user instanceof WP_User || ( is_multisite() && ! is_user_member_of_blog( $user->ID ) && ! is_super_admin( $user->ID ) ) ) {
			return false;
		}

		// check the user.
		return self::MODE_USERS === $rule['mode'] || in_array( $user->ID, $rule['users'], true ) || ! empty( array_intersect( $user->roles, $rule['roles'] ) );
	}

	/**
	 * Prevent the delivery of a file by the proxy, if the actual user is not allowed to load it.
	 *
	 * @param bool $allowed           Whether the delivery is allowed.
	 * @param File $external_file_obj The external file object.
	 *
	 * @return bool
	 */
	public function check_delivery( bool $allowed, File $external_file_obj ): bool {
		// bail if the delivery is already prevented or if the file is public.
		if ( ! $allowed || ! $this->is_restricted( $external_file_obj->get_id() ) ) {
			return $allowed;
		}

		// prevent that plugins cache the response for all visitors.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
		}

		// check the user.
		return $this->is_access_allowed( $external_file_obj->get_id(), get_current_user_id() );
	}

	/**
	 * Save the rule of an external source, which will be deleted, on its files. Otherwise, they would become public.
	 *
	 * @param int    $term_id  The ID of the term.
	 * @param string $taxonomy The taxonomy.
	 *
	 * @return void
	 */
	public function keep_rule_of_deleted_source( int $term_id, string $taxonomy ): void {
		// bail if this is not an external source.
		if ( Taxonomy::get_instance()->get_name() !== $taxonomy ) {
			return;
		}

		// bail if it has no rule.
		$rule = $this->get_source_rule( $term_id );
		if ( empty( $rule ) ) {
			return;
		}

		// save it on each file, which has no own rule and no other external source with a rule.
		$attachment_ids = get_objects_in_term( $term_id, $taxonomy );
		foreach ( is_array( $attachment_ids ) ? $attachment_ids : array() as $attachment_id ) {
			$attachment_id = absint( $attachment_id );
			if ( empty( $this->get_file_rule( $attachment_id ) ) && 1 === count( $this->get_rules_of_sources( $attachment_id ) ) ) {
				update_post_meta( $attachment_id, self::META, $rule );
			}
		}
	}

	/**
	 * Return the description of a rule.
	 *
	 * @param array{mode: string, roles: array<int,string>, users: array<int,int>}|array{} $rule The rule.
	 *
	 * @return string
	 */
	public function get_description( array $rule ): string {
		// bail if there is no rule.
		if ( empty( $rule ) ) {
			return __( 'Use default', 'external-files-in-media-library' );
		}

		// use the label of the mode.
		if ( self::MODE_SELECTED !== $rule['mode'] ) {
			return $this->get_modes()[ $rule['mode'] ] ?? '';
		}

		// collect the names of the roles and users.
		$names = array_values( array_intersect_key( $this->get_available_roles(), array_flip( $rule['roles'] ) ) );
		foreach ( $rule['users'] as $user_id ) {
			$user = get_userdata( $user_id );
			if ( $user instanceof WP_User ) {
				$names[] = $user->display_name;
			}
		}

		// show if nobody is selected (e.g. as the user has been deleted).
		return empty( $names ) ? __( 'Administrators and editors of the file', 'external-files-in-media-library' ) : implode( ', ', $names );
	}

	/**
	 * Return the description of the rules, which apply to a file, with their origin.
	 *
	 * @param int  $attachment_id The attachment ID.
	 * @param bool $ignore_own    True to ignore the own rule of the file.
	 *
	 * @return string
	 */
	public function get_description_of_file( int $attachment_id, bool $ignore_own = false ): string {
		// get the rules.
		$result      = $this->get_rules( $attachment_id, $ignore_own );
		$description = implode( ' + ', array_unique( array_map( array( $this, 'get_description' ), $result['rules'] ) ) );

		// add the origin.
		switch ( $result['origin'] ) {
			case 'source':
				/* translators: %1$s will be replaced by a description, e.g. "Logged-in users". */
				return sprintf( __( '%1$s (from the external source)', 'external-files-in-media-library' ), $description );
			case 'global':
				/* translators: %1$s will be replaced by a description, e.g. "Logged-in users". */
				return sprintf( __( '%1$s (from the settings)', 'external-files-in-media-library' ), $description );
			default:
				return $description;
		}
	}

	/**
	 * Return hints, why a file with a rule is not completely protected.
	 *
	 * @param File $external_file_obj The external file object.
	 *
	 * @return array<int,string>
	 */
	public function get_warnings( File $external_file_obj ): array {
		// bail if everyone could load it.
		if ( ! $this->is_restricted( $external_file_obj->get_id() ) ) {
			return array();
		}

		// check locally saved files.
		if ( $external_file_obj->is_locally_saved() ) {
			return Protected_Files::get_instance()->is_stored( $external_file_obj->get_id() ) ? array() : array( __( 'This file is not protected yet, as it could not be moved to the protected directory. See the log for details.', 'external-files-in-media-library' ) );
		}

		// check whether the proxy delivers it (not possible e.g. for videos from YouTube).
		if ( ! str_contains( $external_file_obj->get_url(), Proxy::get_instance()->get_slug() ) ) {
			return array( __( 'This file is not protected, as your website could not deliver it by itself.', 'external-files-in-media-library' ) );
		}

		// show a hint, if the file is probably public on its source.
		if ( ! $external_file_obj->is_private() && str_starts_with( $external_file_obj->get_url( true ), 'http' ) ) {
			return array( __( 'Your website protects this file. But anyone, who knows its address at the external source, might be able to load it there.', 'external-files-in-media-library' ) );
		}

		// return an empty list.
		return array();
	}

	/**
	 * Remove the data during the uninstallation. The settings and the post meta are removed with the others.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		delete_metadata( 'term', 0, self::META, '', true );
		delete_option( self::SOURCES_OPTION );
	}
}
