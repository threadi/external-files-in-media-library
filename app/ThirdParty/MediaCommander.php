<?php
/**
 * File to handle support for the plugin "MediaCommander".
 *
 * @source https://wordpress.org/plugins/mediacommander/
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ThirdParty;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Request;
use WP_Post;

/**
 * Object to handle support for this plugin.
 *
 * MediaCommander saves its folders and the files in them in own tables. Its functions to create folders and to move
 * files check the rights of the actual user, so they could not be used by synchronizations via cron. This
 * integration therefore uses the tables like MediaCommander itself does it:
 * - "folders": one row per folder with its parent, its type ("attachment" for the media library) and its owner (0 for
 *   common folders, the user ID for personal folders),
 * - "attachments": one row per file in a folder; "is_link" marks additional links of a file in further folders,
 * - "folder_types": the security profile per type (-1 for common folders, -2 for personal folders, otherwise an own
 *   profile with rights per user or role).
 *
 * @since 6.2.0 Available since 6.2.0.
 */
class MediaCommander extends ThirdParty_Base implements ThirdParty, Folder_Structure_Interface {
	/**
	 * The type of the folders for the media library.
	 */
	private const TYPE = 'attachment';

	/**
	 * The security profile of MediaCommander for common folders.
	 */
	private const COMMON_FOLDERS = -1;

	/**
	 * The security profile of MediaCommander for personal folders.
	 */
	private const PERSONAL_FOLDERS = -2;

	/**
	 * The name of the setting for the chosen folder (term meta and field).
	 */
	private const SETTING = 'mediacommander_folder';

	/**
	 * The term ID used in a sync.
	 *
	 * @var int
	 */
	private int $term_id = 0;

	/**
	 * Instance of actual object.
	 *
	 * @var ?MediaCommander
	 */
	private static ?MediaCommander $instance = null;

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
	 * @return MediaCommander
	 */
	public static function get_instance(): MediaCommander {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Return the plugin files of the supported plugin.
	 *
	 * @return array<int,string>
	 */
	public function get_plugin_files(): array {
		return array( 'mediacommander/mediacommander.php', 'mediacommander-pro/mediacommander.php' );
	}

	/**
	 * Return whether MediaCommander is active.
	 *
	 * @return bool
	 */
	private function is_active(): bool {
		foreach ( $this->get_plugin_files() as $plugin_file ) {
			if ( Helper::is_plugin_active( $plugin_file ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		// bail if plugin is not enabled.
		if ( ! $this->is_active() ) {
			return;
		}

		// remove the replacement of files of MediaCommander for external files.
		add_filter( 'attachment_fields_to_edit', array( $this, 'remove_replace_media' ), 20, 2 );

		// take over the structure of subdirectories during synchronizations.
		add_filter( 'efml_folder_structure_integrations', array( $this, 'add_folder_structure_integration' ) );

		// add hooks.
		add_filter( 'efml_sync_configure_form', array( $this, 'add_folder_selection' ), 10, 2 );
		add_action( 'efml_sync_save_config', array( $this, 'save_sync_settings' ) );
		add_action( 'efml_before_sync', array( $this, 'add_action_before_sync' ), 10, 3 );
		add_filter( 'efml_add_dialog', array( $this, 'add_option_for_folder_import' ) );
		add_action( 'efml_after_file_save', array( $this, 'save_url_in_folder' ) );
	}

	/**
	 * Return the name of the given table of MediaCommander.
	 *
	 * @param string $table The table: "folders", "attachments" or "folder_types".
	 *
	 * @return string
	 */
	private function get_table( string $table ): string {
		global $wpdb;
		return $wpdb->prefix . 'mediacommander_' . $table;
	}

	/**
	 * Return the security profile of the folders of the media library, null if they are not enabled.
	 *
	 * @return int|null
	 */
	private function get_security_profile(): ?int {
		global $wpdb;

		// get the profile of the enabled type.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$profile = $wpdb->get_var( $wpdb->prepare( 'SELECT security_profile FROM %i WHERE type = %s AND enabled = 1', $this->get_table( 'folder_types' ), self::TYPE ) );

		// return the profile, if it is set.
		return empty( $profile ) ? null : (int) $profile;
	}

	/**
	 * Return the owner of the folders, which the actual user uses: 0 for common folders, the user ID for personal
	 * folders. Returns null, if the actual user could not use the folders (e.g. personal folders without user).
	 *
	 * @param string $right The right, which the user needs with an own security profile: "v" to view, "c" to create.
	 *
	 * @return int|null
	 */
	private function get_owner_of_actual_user( string $right ): ?int {
		// get the security profile.
		$access_type = $this->get_security_profile();

		// with an own security profile: get the rights of the user from MediaCommander.
		if ( ! is_null( $access_type ) && ! in_array( $access_type, array( self::COMMON_FOLDERS, self::PERSONAL_FOLDERS ), true ) ) {
			$callback    = array( 'Yalogica\\MediaCommander\\Models\\UserModel', 'getRights' );
			$rights      = is_callable( $callback ) ? call_user_func( $callback, self::TYPE ) : null;
			$access_type = is_array( $rights ) && ! empty( $rights['access_type'] ) && ! empty( $rights[ $right ] ) ? (int) $rights['access_type'] : null;
		}

		// common folders belong to nobody.
		if ( self::COMMON_FOLDERS === $access_type ) {
			return 0;
		}

		// personal folders belong to the actual user.
		if ( self::PERSONAL_FOLDERS === $access_type && get_current_user_id() > 0 ) {
			return get_current_user_id();
		}

		// otherwise the folders could not be used.
		return null;
	}

	/**
	 * Return the owner of the given folder, null if the folder does not exist.
	 *
	 * @param int $folder_id The ID of the folder.
	 *
	 * @return int|null
	 */
	private function get_owner_of_folder( int $folder_id ): ?int {
		global $wpdb;

		// bail without folder.
		if ( $folder_id <= 0 ) {
			return null;
		}

		// get the owner.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$owner = $wpdb->get_var( $wpdb->prepare( 'SELECT owner FROM %i WHERE id = %d AND type = %s', $this->get_table( 'folders' ), $folder_id, self::TYPE ) );

		// return the owner, if the folder exists.
		return is_null( $owner ) ? null : (int) $owner;
	}

	/**
	 * Return the folders, which the actual user could use, sorted as tree with their level.
	 *
	 * @return array<int,array{id: int, title: string, level: int}>
	 */
	private function get_folders_of_actual_user(): array {
		global $wpdb;

		// bail if the user could not view the folders.
		$owner = $this->get_owner_of_actual_user( 'v' );
		if ( is_null( $owner ) ) {
			return array();
		}

		// get the folders like MediaCommander sorts them.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_results( $wpdb->prepare( 'SELECT id, parent, title FROM %i WHERE type = %s AND owner = %d ORDER BY ord, created', $this->get_table( 'folders' ), self::TYPE, $owner ), ARRAY_A );

		// group them by their parent.
		$children = array();
		foreach ( (array) $results as $folder ) {
			$children[ absint( $folder['parent'] ) ][] = $folder;
		}

		// return them as tree.
		return $this->get_tree( $children, 0, 0 );
	}

	/**
	 * Return the folders below the given parent as flat list in the order of the tree.
	 *
	 * @param array<int,array<int,array<string,mixed>>> $children  The folders grouped by their parent.
	 * @param int                                       $parent_id The ID of the parent.
	 * @param int                                       $level     The level of the folders below the parent.
	 *
	 * @return array<int,array{id: int, title: string, level: int}>
	 */
	private function get_tree( array $children, int $parent_id, int $level ): array {
		$list = array();
		foreach ( $children[ $parent_id ] ?? array() as $folder ) {
			$id     = absint( $folder['id'] );
			$list[] = array(
				'id'    => $id,
				'title' => (string) $folder['title'],
				'level' => $level,
			);

			// add its subfolders (with a limit against circular parents).
			if ( $level < 50 ) {
				$list = array_merge( $list, $this->get_tree( $children, $id, $level + 1 ) );
			}
		}
		return $list;
	}

	/**
	 * Return whether the actual user could use the given folder.
	 *
	 * @param int $folder_id The ID of the folder.
	 *
	 * @return bool
	 */
	private function is_folder_of_actual_user( int $folder_id ): bool {
		$owner = $this->get_owner_of_actual_user( 'v' );
		return ! is_null( $owner ) && $owner === $this->get_owner_of_folder( $folder_id );
	}

	/**
	 * Return the HTML-code for a folder selection.
	 *
	 * @param int $mark The folder to mark in the selection.
	 *
	 * @return string
	 */
	private function get_folder_selection( int $mark ): string {
		// get the folders.
		$folders = $this->get_folders_of_actual_user();

		// bail if there are no folders.
		if ( empty( $folders ) ) {
			return '';
		}

		// create the HTML-code.
		$form  = '<select id="' . esc_attr( self::SETTING ) . '" name="' . esc_attr( self::SETTING ) . '" class="eml-use-for-import">';
		$form .= '<option value="0">' . esc_html__( 'None', 'external-files-in-media-library' ) . '</option>';
		foreach ( $folders as $folder ) {
			$form .= '<option value="' . absint( $folder['id'] ) . '"' . selected( $mark, $folder['id'], false ) . '>' . esc_html( str_repeat( '— ', $folder['level'] ) . $folder['title'] ) . '</option>';
		}
		$form .= '</select>';

		// return the resulting HTML-code.
		return $form;
	}

	/**
	 * Add folder selection to the configuration of the synchronization of an external source.
	 *
	 * @param string $form The HTML-code of the form.
	 * @param int    $term_id The term ID.
	 *
	 * @return string
	 */
	public function add_folder_selection( string $form, int $term_id ): string {
		// get the selection with the actual setting.
		$selection = $this->get_folder_selection( absint( get_term_meta( $term_id, self::SETTING, true ) ) );

		// bail if there are no folders.
		if ( '' === $selection ) {
			return $form;
		}

		// add the HTML-code.
		return $form . '<div><label for="' . esc_attr( self::SETTING ) . '">' . esc_html__( 'Choose a folder of plugin MediaCommander:', 'external-files-in-media-library' ) . '</label>' . $selection . '</div>';
	}

	/**
	 * Save the folder of the configuration of the synchronization of an external source.
	 *
	 * @param array<string,string> $fields List of fields.
	 *
	 * @return void
	 */
	public function save_sync_settings( array $fields ): void {
		// bail if term ID or our own setting is not given.
		if ( ! isset( $fields[ self::SETTING ] ) || empty( $fields['term_id'] ) ) {
			return;
		}

		// get the term ID and the folder.
		$term_id   = absint( $fields['term_id'] );
		$folder_id = absint( $fields[ self::SETTING ] );

		// remove the setting, if no folder or a folder, which the user could not use, is chosen.
		if ( 0 === $folder_id || ! $this->is_folder_of_actual_user( $folder_id ) ) {
			delete_term_meta( $term_id, self::SETTING );
			return;
		}

		// save the setting.
		update_term_meta( $term_id, self::SETTING, $folder_id );
	}

	/**
	 * Add action to move files in a folder before sync is running.
	 *
	 * @param string               $url The used URL.
	 * @param array<string,string> $term_data The term data.
	 * @param int                  $term_id The term ID.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function add_action_before_sync( string $url, array $term_data, int $term_id ): void {
		// save term ID in object.
		$this->term_id = $term_id;

		// add hooks.
		add_action( 'efml_after_file_save', array( $this, 'move_file_to_folder' ) );
	}

	/**
	 * Move the external file to the configured folder after sync.
	 *
	 * @param File $external_file_obj The external file object.
	 *
	 * @return void
	 */
	public function move_file_to_folder( File $external_file_obj ): void {
		// bail if term ID is missing.
		if ( 0 === $this->term_id ) {
			return;
		}

		// get the folder setting from this term ID.
		$folder_id = absint( get_term_meta( $this->term_id, self::SETTING, true ) );

		// bail if no folder is set or it does not exist anymore.
		if ( ! $this->folder_exists( $folder_id ) ) {
			return;
		}

		// move the file to the given folder.
		$this->assign_file( $external_file_obj->get_id(), $folder_id );
	}

	/**
	 * Save the external file in the folder, which has been chosen in the dialog of the import.
	 *
	 * @param File $external_file_obj The external files object.
	 *
	 * @return void
	 */
	public function save_url_in_folder( File $external_file_obj ): void {
		// get the chosen folder.
		$folder_id = absint( Request::get( INPUT_POST, self::SETTING, FILTER_SANITIZE_NUMBER_INT ) );

		// bail if no folder is chosen or the user could not use it.
		if ( 0 === $folder_id || ! $this->is_folder_of_actual_user( $folder_id ) ) {
			return;
		}

		// move the file to the given folder.
		$this->assign_file( $external_file_obj->get_id(), $folder_id );
	}

	/**
	 * Add option to import in a folder of MediaCommander.
	 *
	 * @param array<string,mixed> $dialog The dialog.
	 *
	 * @return array<string,mixed>
	 */
	public function add_option_for_folder_import( array $dialog ): array {
		// get the selection.
		$selection = $this->get_folder_selection( 0 );

		// bail if there are no folders.
		if ( '' === $selection ) {
			return $dialog;
		}

		// add the selection.
		$dialog['texts'][] = '<details><summary>' . esc_html__( 'Import in a specific folder of MediaCommander', 'external-files-in-media-library' ) . '</summary><div><label for="' . esc_attr( self::SETTING ) . '">' . esc_html__( 'Choose a folder:', 'external-files-in-media-library' ) . '</label>' . $selection . '</div></details>';
		return $dialog;
	}

	/**
	 * Remove the button of MediaCommander to replace the file for external files.
	 *
	 * MediaCommander overwrites the local file of the attachment, which external files do not have or which is only
	 * a copy of the external file.
	 *
	 * @param array<string,mixed> $fields The fields of the attachment.
	 * @param WP_Post             $post   The attachment.
	 *
	 * @return array<string,mixed>
	 */
	public function remove_replace_media( array $fields, WP_Post $post ): array {
		// bail if the field is not set.
		if ( ! isset( $fields['mediacommander-replace-media'] ) ) {
			return $fields;
		}

		// bail if this is not an external file.
		if ( ! Files::get_instance()->get_file( $post->ID )->is_valid() ) {
			return $fields;
		}

		// remove the field.
		unset( $fields['mediacommander-replace-media'] );

		// return the resulting fields.
		return $fields;
	}

	/**
	 * Add this integration to the list of folder plugins, which could take over the structure of subdirectories.
	 *
	 * @param array<int,mixed> $integrations List of integrations.
	 *
	 * @return array<int,mixed>
	 */
	public function add_folder_structure_integration( array $integrations ): array {
		$integrations[] = $this;
		return $integrations;
	}

	/**
	 * Return the internal name of this integration.
	 *
	 * @return string
	 */
	public function get_folder_structure_name(): string {
		return 'mediacommander';
	}

	/**
	 * Return the title of the folder plugin.
	 *
	 * @return string
	 */
	public function get_folder_structure_title(): string {
		return 'MediaCommander';
	}

	/**
	 * Return whether the plugin is active and the folders for the media library are enabled.
	 *
	 * @return bool
	 */
	public function is_folder_structure_available(): bool {
		return $this->is_active() && ! is_null( $this->get_security_profile() );
	}

	/**
	 * Return the folder of the given external source, under which the structure is created.
	 *
	 * Without chosen folder the structure is created on the top level of the folders of the actual user. This is not
	 * possible, if the folders are personal and no user is logged in (e.g. during a synchronization via cron).
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return int
	 */
	public function get_target_folder( int $term_id ): int {
		// use the chosen folder.
		$folder_id = absint( get_term_meta( $term_id, self::SETTING, true ) );
		if ( $folder_id > 0 ) {
			return $this->folder_exists( $folder_id ) ? $folder_id : -1;
		}

		// use the top level, if the actual user could create folders there.
		return is_null( $this->get_owner_of_actual_user( 'c' ) ) ? -1 : 0;
	}

	/**
	 * Return the ID of the folder with the given name in the given parent folder; the folder is created, if it does not
	 * exist.
	 *
	 * Subfolders get the owner of their parent folder, folders on the top level the owner of the actual user.
	 *
	 * @param int    $parent_id The ID of the parent folder (0 for the top level).
	 * @param string $name      The name of the folder.
	 *
	 * @return int The ID of the folder, 0 on errors.
	 */
	public function get_or_create_folder( int $parent_id, string $name ): int {
		global $wpdb;

		// get the owner.
		$owner = $parent_id > 0 ? $this->get_owner_of_folder( $parent_id ) : $this->get_owner_of_actual_user( 'c' );

		// bail without owner or name.
		if ( is_null( $owner ) || '' === $name ) {
			return 0;
		}

		// return the existing folder.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$folder_id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE type = %s AND owner = %d AND parent = %d AND title = %s ORDER BY id LIMIT 1', $this->get_table( 'folders' ), self::TYPE, $owner, $parent_id, $name ) );
		if ( ! is_null( $folder_id ) ) {
			return absint( $folder_id );
		}

		// create the folder like MediaCommander does it (at the end of its parent).
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$result = $wpdb->insert(
			$this->get_table( 'folders' ),
			array(
				'parent'      => $parent_id,
				'type'        => self::TYPE,
				'owner'       => $owner,
				'title'       => $name,
				'color'       => '',
				'ord'         => PHP_INT_MAX,
				'count'       => 0,
				'created_by'  => get_current_user_id(),
				'modified_by' => get_current_user_id(),
				'created'     => $now,
				'modified'    => $now,
			),
			array( '%d', '%s', '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s' )
		);

		// return its ID.
		return false === $result ? 0 : absint( $wpdb->insert_id );
	}

	/**
	 * Return whether the folder with the given ID exists.
	 *
	 * @param int $folder_id The ID of the folder.
	 *
	 * @return bool
	 */
	public function folder_exists( int $folder_id ): bool {
		return ! is_null( $this->get_owner_of_folder( $folder_id ) );
	}

	/**
	 * Assign the given file to the given folder (only to this folder).
	 *
	 * Like moving a file in MediaCommander: the file leaves its folder of the same owner, links of the file in further
	 * folders are kept.
	 *
	 * @param int $attachment_id The ID of the attachment.
	 * @param int $folder_id     The ID of the folder.
	 *
	 * @return void
	 */
	public function assign_file( int $attachment_id, int $folder_id ): void {
		global $wpdb;

		// bail if the folder does not exist.
		$owner = $this->get_owner_of_folder( $folder_id );
		if ( is_null( $owner ) || $attachment_id <= 0 ) {
			return;
		}

		// get the folders of this owner, in which the file is saved (not as link) or which is the target.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$folder_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT a.folder_id FROM %i AS a INNER JOIN %i AS f ON f.id = a.folder_id WHERE a.attachment_id = %d AND f.type = %s AND f.owner = %d AND ( a.is_link = 0 OR a.folder_id = %d )', $this->get_table( 'attachments' ), $this->get_table( 'folders' ), $attachment_id, self::TYPE, $owner, $folder_id ) );
		$folder_ids = array_map( 'absint', $folder_ids );

		// bail if the file is already only in this folder.
		if ( array( $folder_id ) === $folder_ids ) {
			return;
		}

		// remove the file from these folders.
		foreach ( $folder_ids as $old_folder_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete(
				$this->get_table( 'attachments' ),
				array(
					'folder_id'     => $old_folder_id,
					'attachment_id' => $attachment_id,
				),
				array( '%d', '%d' )
			);
		}

		// add the file to the folder.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$this->get_table( 'attachments' ),
			array(
				'folder_id'     => $folder_id,
				'attachment_id' => $attachment_id,
				'is_link'       => 0,
			),
			array( '%d', '%d', '%d' )
		);

		// update the counters of the changed folders like MediaCommander does it.
		foreach ( array_unique( array_merge( $folder_ids, array( $folder_id ) ) ) as $changed_folder_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$count = absint( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE folder_id = %d', $this->get_table( 'attachments' ), $changed_folder_id ) ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $this->get_table( 'folders' ), array( 'count' => $count ), array( 'id' => $changed_folder_id ), array( '%d' ), array( '%d' ) );
		}
	}
}
