<?php
/**
 * This file contains a controller-object to handle the synchronization of files.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Directory_Listings;
use easyDirectoryListingForWordPress\Taxonomy;
use easySettingsForWordPress\Fields\Checkbox;
use easySettingsForWordPress\Fields\MultiSelect;
use easySettingsForWordPress\Fields\Select;
use easySettingsForWordPress\Page;
use easySettingsForWordPress\Section;
use ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Sync_Changed_Files;
use ExternalFilesInMediaLibrary\Plugin\Admin\Admin;
use ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing;
use ExternalFilesInMediaLibrary\Plugin\Admin\Sources_DataView;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Intervals;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Request;
use ExternalFilesInMediaLibrary\Plugin\Schedules;
use ExternalFilesInMediaLibrary\Plugin\Schedules_Base;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use ExternalFilesInMediaLibrary\Services\Service_Base;
use ExternalFilesInMediaLibrary\Services\Services;
use WP_Error;
use WP_Post;
use WP_Query;
use WP_Term;
use WP_Term_Query;

/**
 * Controller for synchronization of files.
 */
class Synchronization extends Tools_Base {
	/**
	 * Name of this object.
	 *
	 * @var string
	 */
	protected string $name = 'sync';

	/**
	 * Instance of actual object.
	 *
	 * @var Synchronization|null
	 */
	private static ?Synchronization $instance = null;

	/**
	 * The ID of the external source, which is actually synchronized by the call of sync().
	 *
	 * @var int
	 */
	private int $running_term_id = 0;

	/**
	 * The ID of the external source, whose synchronization (or a part of it) is actually running with its hooks.
	 *
	 * @var int
	 */
	private int $hooks_term_id = 0;

	/**
	 * The state of the file on the external source, which is synchronized at the moment.
	 *
	 * @var string
	 */
	private string $file_state = '';

	/**
	 * Name of the term meta with the URLs of the subdirectories, which have been skipped during the synchronization.
	 */
	public const SKIPPED_DIRECTORIES_META = 'efml_sync_skipped_directories';

	/**
	 * Name of the term meta with the time (with microseconds), when the actual or last synchronization of the external
	 * source started.
	 *
	 * Files, which have not been synchronized since then, are deleted at its end (if enabled).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 */
	public const STARTED_META = 'efml_sync_started';

	/**
	 * Name of the term meta with the reason, why the last synchronization of the external source failed.
	 *
	 * It does not exist, if the last synchronization was successful.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 */
	public const FAILURE_META = 'efml_sync_failure';

	/**
	 * Name of the post meta with the hash of the file on the external source, from which the local file has been created.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 */
	public const HASH_META = 'efml_sync_hash';

	/**
	 * Prefix of the option, which locks the start of a synchronization of an external source (with its ID).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 */
	public const LOCK_OPTION = 'efml_sync_lock_';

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
	 * @return Synchronization
	 */
	public static function get_instance(): Synchronization {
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
		// add setting.
		add_action( 'init', array( $this, 'add_settings' ), 20 );
		add_filter( 'efml_directory_listing_columns', array( $this, 'add_column_for_hint' ) );
		add_filter( 'efml_directory_listing_column', array( $this, 'add_column_hint_content' ), 10, 3 );

		// save the marker of synchronized files always with the time (also if another plugin saves it as "1").
		add_filter( 'sanitize_post_meta_eml_synced', array( $this, 'sanitize_sync_marker' ) );

		// bail if synchronization support is not enabled.
		if ( 1 !== absint( get_option( 'eml_sync' ) ) ) {
			return;
		}

		// take over the structure of subdirectories in folder plugins (if enabled for an external source).
		Folder_Structure::get_instance()->init();

		// show a preview before manual synchronizations.
		Sync_Preview::get_instance()->init();

		// use our own hooks.
		add_filter( 'efml_directory_listing_columns', array( $this, 'add_columns' ) );
		add_filter( 'efml_directory_listing_column', array( $this, 'add_column_content_files' ), 10, 3 );
		add_filter( 'efml_directory_listing_column', array( $this, 'add_column_content_synchronization' ), 10, 3 );
		add_action( 'efml_show_file_info', array( $this, 'show_sync_info' ) );
		add_action( 'efml_table_column_source', array( $this, 'show_sync_info_in_table' ) );
		add_action( 'efml_directory_listing_added', array( $this, 'added_new_directory' ) );
		add_filter( 'efml_table_column_file_source_dialog', array( $this, 'show_sync_info_in_dialog' ), 10, 2 );
		add_filter( 'efml_directory_listing_item_actions', array( $this, 'remove_listing_delete_action' ), 10, 2 );
		add_filter( 'efml_schedules', array( $this, 'add_schedule_obj' ) );
		add_filter( 'efml_site_health_endpoints', array( $this, 'add_site_health_endpoint' ) );

		// add AJAX endpoints.
		add_action( 'wp_ajax_efml_sync_from_directory', array( $this, 'sync_via_ajax' ), 10, 0 );
		add_action( 'wp_ajax_efml_get_sync_info', array( $this, 'sync_info' ), 10, 0 );
		add_action( 'wp_ajax_efml_delete_synced_from_directory', array( $this, 'delete_synced_via_ajax' ), 10, 0 );
		add_action( 'wp_ajax_efml_get_delete_synced_info', array( $this, 'delete_synced_info' ), 10, 0 );
		add_action( 'wp_ajax_efml_change_sync_state', array( $this, 'sync_state_change_via_ajax' ) );

		// add admin actions.
		add_action( 'admin_action_efml_delete_synced_files', array( $this, 'delete_synced_file_via_request' ) );
		add_action( 'admin_action_efml_create_sync_cron', array( $this, 'add_cron_by_request' ) );

		// misc.
		add_action( 'admin_enqueue_scripts', array( $this, 'add_styles_and_js_admin' ) );
		add_filter( 'admin_body_class', array( $this, 'add_sync_marker_on_edit_page' ) );
		add_filter( 'media_row_actions', array( $this, 'remove_delete_action' ), 10, 2 );
		add_filter( 'pre_delete_attachment', array( $this, 'prevent_deletion' ), 10, 2 );
		add_action( 'pre_delete_term', array( $this, 'delete_synced_files_on_term_deletion' ), 10, 2 );
		add_action( 'pre_delete_term', array( $this, 'delete_schedule' ), 10, 2 );
		add_action( 'init', array( $this, 'recreate_schedules' ), 20 );
	}

	/**
	 * Initialize the synchronization support.
	 *
	 * @return void
	 */
	public function add_settings(): void {
		// get settings object.
		$settings_obj = Settings::get_instance()->get_settings_obj();

		// get the settings page.
		$settings_page = $settings_obj->get_page( \ExternalFilesInMediaLibrary\Plugin\Settings::get_instance()->get_menu_slug() );

		// bail if page does not exist.
		if ( ! $settings_page instanceof Page ) {
			return;
		}

		// add settings tab for WooCommerce.
		$sync_settings_tab = $settings_page->add_tab( 'synchronization', 45 );
		$sync_settings_tab->set_title( __( 'Synchronization', 'external-files-in-media-library' ) );

		// add a section for WooCommerce settings.
		$sync_settings_section = $sync_settings_tab->add_section( 'eml_synchronisation_settings', 10 );
		$sync_settings_section->set_title( __( 'Synchronization', 'external-files-in-media-library' ) );
		$sync_settings_section->set_callback( array( $this, 'sync_description' ) );

		// add setting to enable sync support.
		$sync_settings_setting = $settings_obj->add_setting( 'eml_sync' );
		$sync_settings_setting->set_section( $sync_settings_section );
		$sync_settings_setting->set_default( 0 );
		$sync_settings_setting->set_field(
			array(
				'title'       => __( 'Enable support for synchronization', 'external-files-in-media-library' ),
				'description' => __( 'If enabled you can synchronize any supported external source with your media library.', 'external-files-in-media-library' ),
				'type'        => 'Checkbox',
			)
		);

		// get the available extensions for import.
		$extensions = array();
		foreach ( Extension_Types::get_instance()->get_extensions_for_type( 'sync_dialog' ) as $extension_obj ) {
			$extensions[ $extension_obj->get_name() ] = $extension_obj->get_title();
		}

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_sync_extensions' );
		$setting->set_section( $sync_settings_section );
		$setting->set_type( 'array' );
		$setting->set_default( SynchronizationDialog::get_instance()->get_default_extensions() );
		$setting->set_show_in_rest( array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) );
		if ( method_exists( $setting, 'set_soft_reload_on_save' ) ) { // @phpstan-ignore function.alreadyNarrowedType
			$setting->set_soft_reload_on_save( true );
		}
		$field = new MultiSelect( $settings_obj );
		$field->set_title( __( 'Options for synchronization', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Select the options you want to have available in your configuration dialog for each synchronization. You will be able to enable or disable these settings on each external source.', 'external-files-in-media-library' ) );
		$field->set_options( $extensions );
		$field->add_depend( $sync_settings_setting, 1 );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// add setting to enable automatic sync for every new external directory.
		$automatic_setting = $settings_obj->add_setting( 'eml_sync_set_automatic' );
		$automatic_setting->set_section( $sync_settings_section );
		$automatic_setting->set_default( 0 );
		$field = new Checkbox( $settings_obj );
		$field->set_title( __( 'Enable automatic synchronization', 'external-files-in-media-library' ) );
		$field->set_description( __( 'If enabled every new external source will automatically be synchronized.', 'external-files-in-media-library' ) );
		$field->add_depend( $sync_settings_setting, 1 );
		$automatic_setting->set_field( $field );

		// create interval setting.
		$setting = $settings_obj->add_setting( 'eml_sync_interval' );
		$setting->set_section( $sync_settings_section );
		$setting->set_type( 'string' );
		$setting->set_default( 'efml_hourly' );
		$field = new Select( $settings_obj );
		$field->set_title( __( 'Interval for synchronization', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Serves as a preset for new external sources. This setting can be changed on each external source.', 'external-files-in-media-library' ) );
		$field->set_options( Intervals::get_instance()->get_intervals_for_settings() );
		$field->set_sanitize_callback( array( $this, 'sanitize_interval_setting' ) );
		$field->add_depend( $automatic_setting, 1 );
		$setting->set_field( $field );

		// add setting for the preview.
		$setting = $settings_obj->add_setting( Sync_Preview::OPTION );
		$setting->set_section( $sync_settings_section );
		$setting->set_default( 1 );
		$field = new Checkbox( $settings_obj );
		$field->set_title( __( 'Show preview', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Shows before each manual synchronization how many files would be added, updated and removed. The user chooses which of these changes are made. Each user can hide the preview. Choose in the permissions, which roles see it.', 'external-files-in-media-library' ) );
		$field->add_depend( $sync_settings_setting, 1 );
		$setting->set_field( $field );

		// add setting for unused files after sync.
		$setting = $settings_obj->add_setting( 'eml_sync_delete_unused_files_after_sync' );
		$setting->set_section( $sync_settings_section );
		$setting->set_default( 1 );
		$field = new Checkbox( $settings_obj );
		$field->set_title( __( 'Delete unused files', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Delete files in the media library that are no longer in the external source after each synchronization.', 'external-files-in-media-library' ) );
		$field->add_depend( $sync_settings_setting, 1 );
		$setting->set_field( $field );

		// add setting to synchronize without processing in the background.
		$setting = $settings_obj->add_setting( 'eml_sync_without_background' );
		$setting->set_section( $sync_settings_section );
		$setting->set_default( 0 );
		$field = new Checkbox( $settings_obj );
		$field->set_title( __( 'Synchronize without background processing', 'external-files-in-media-library' ) );
		$field->set_description( __( 'If enabled, large synchronizations are not continued in the background. If you start a synchronization manually, keep its dialog open until it is finished. Scheduled synchronizations import all files in one request, which could be stopped by the time limit of your hosting for external sources with many files: use WP CLI for them.', 'external-files-in-media-library' ) );
		$field->add_depend( $sync_settings_setting, 1 );
		$setting->set_field( $field );

		// add setting for deletion of files on deletion of its archive.
		$setting = $settings_obj->add_setting( 'eml_sync_delete_file_on_archive_deletion' );
		$setting->set_section( $sync_settings_section );
		$setting->set_default( 1 );
		$field = new Checkbox( $settings_obj );
		$field->set_title( __( 'Delete synchronized files', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Delete files in media library belonging to an external source when the connection to the external source is deleted.', 'external-files-in-media-library' ) );
		$field->add_depend( $sync_settings_setting, 1 );
		$setting->set_field( $field );

		// get the hidden section.
		$hidden_section = Settings::get_instance()->get_hidden_section();

		// bail if hidden section could not be loaded.
		if ( ! $hidden_section instanceof Section ) {
			return;
		}

		// add setting.
		$setting = $settings_obj->add_setting( 'efml_recreate_sync_schedules' );
		$setting->set_section( $hidden_section );
		$setting->set_type( 'integer' );
		$setting->set_default( 0 );
		$setting->prevent_export( true );
	}

	/**
	 * Add CSS- and JS-files for the backend.
	 *
	 * @param string $hook The used hook.
	 *
	 * @return void
	 */
	public function add_styles_and_js_admin( string $hook ): void {
		if ( 'edit-tags.php' !== $hook || ! Admin::get_instance()->is_external_sources_page() ) {
			return;
		}

		// backend-JS.
		wp_enqueue_script(
			'eml-sync-admin',
			Helper::get_plugin_url() . 'admin/sync.js',
			array( 'jquery' ),
			Helper::get_file_version( Helper::get_plugin_dir() . 'admin/sync.js' ),
			true
		);

		// show deprecated hint for the old hook.
		$info_timeout = apply_filters_deprecated( 'eml_import_info_timeout', array( 200 ), '5.0.0', 'efml_import_info_timeout' );

		/**
		 * Filter the timeout for the AJAX-info-request.
		 *
		 * @since 2.0.0 Available since 2.0.0.
		 * @param int $info_timeout The timeout in ms (default 200ms).
		 */
		$info_timeout = apply_filters( 'efml_import_info_timeout', $info_timeout );

		// add php-vars to our js-script.
		wp_localize_script(
			'eml-sync-admin',
			'efmlJsSyncVars',
			array(
				'ajax_url'                   => admin_url( 'admin-ajax.php' ),
				'sync_nonce'                 => wp_create_nonce( 'efml-sync-nonce' ),
				'sync_config_nonce'          => wp_create_nonce( 'efml-sync-config-nonce' ),
				'get_info_sync_nonce'        => wp_create_nonce( 'efml-sync-info-nonce' ),
				'delete_sync_nonce'          => wp_create_nonce( 'efml-deleted-synced-nonce' ),
				'get_delete_sync_info_nonce' => wp_create_nonce( 'efml-deleted-synced-info-nonce' ),
				'sync_state_nonce'           => wp_create_nonce( 'efml-sync-state-nonce' ),
				'sync_save_config_nonce'     => wp_create_nonce( 'efml-sync-save-config-nonce' ),
				'title_sync_progress'        => __( 'Synchronization in progress', 'external-files-in-media-library' ),
				'info_timeout'               => $info_timeout,
				'title_loading'              => __( 'Loading ..', 'external-files-in-media-library' ),
				'text_loading'               => __( 'Please wait for a moment.', 'external-files-in-media-library' ),
				'text_invalid_response'      => __( 'The server did not answer as expected.', 'external-files-in-media-library' ),
			)
		);
	}

	/**
	 * Run during plugin activation.
	 *
	 * @return void
	 */
	public function activation(): void {
		$this->add_settings();
	}

	/**
	 * Add a column for hint if export is not enabled.
	 *
	 * @param array<string,string> $columns The columns.
	 *
	 * @return array<string,string>
	 */
	public function add_column_for_hint( array $columns ): array {
		// bail if user has not the capability.
		if ( ! current_user_can( 'efml_cap_tools_sync' ) ) {
			return $columns;
		}

		// bail if sync is enabled.
		if ( 1 === absint( get_option( 'eml_sync' ) ) ) {
			return $columns;
		}

		// add the column.
		$columns['efml_sync_hint'] = __( 'Synchronisation', 'external-files-in-media-library' );

		// return the list of columns.
		return $columns;
	}

	/**
	 * Add columns to handle synchronization.
	 *
	 * @param array<string,string> $columns The columns.
	 *
	 * @return array<string,string>
	 */
	public function add_columns( array $columns ): array {
		// bail if user has not the capability.
		if ( ! current_user_can( 'efml_cap_tools_sync' ) ) {
			return $columns;
		}

		// add the sync columns.
		$columns['synced_files']    = __( 'Synchronized files', 'external-files-in-media-library' );
		$columns['synchronization'] = __( 'Synchronization', 'external-files-in-media-library' );

		// return the resulting columns.
		return $columns;
	}

	/**
	 * Add the content for synced files.
	 *
	 * @param string $content The content.
	 * @param string $column_name The column name.
	 * @param int    $term_id The used term entry ID.
	 *
	 * @return string
	 */
	public function add_column_content_files( string $content, string $column_name, int $term_id ): string {
		// bail if this is not the "synchronization" column.
		if ( 'synced_files' !== $column_name ) {
			return $content;
		}

		// get the files, which are assigned to this term.
		$files = $this->get_synced_files_by_term( $term_id );

		// bail on no results.
		if ( empty( $files ) ) {
			return '0';
		}

		// get the type name.
		$type = get_term_meta( $term_id, 'type', true );

		// get the listing object by this name.
		$listing_obj = Directory_Listings::get_instance()->get_directory_listing_object_by_name( $type );

		// bail if listing object could not be loaded.
		if ( ! $listing_obj instanceof Service_Base ) {
			return '0';
		}

		// show count and link it to the media library and option to delete all of them.
		return implode( ' | ', $this->get_actions_for_files( $listing_obj, $term_id, count( $files ) ) );
	}

	/**
	 * Return the actions for the synchronized files of an external source as links: the first shows them, the second deletes them.
	 *
	 * @param Service_Base $listing_obj The service.
	 * @param int          $term_id The ID of the external source.
	 * @param int          $count The number of files.
	 *
	 * @return array<int,string>
	 */
	private function get_actions_for_files( Service_Base $listing_obj, int $term_id, int $count ): array {
		// create URL to show the list.
		$url = add_query_arg(
			array(
				'mode'                              => 'list',
				'admin_filter_media_external_files' => $term_id,
			),
			get_admin_url() . 'upload.php'
		);

		// create URL to delete them.
		$url_delete = add_query_arg(
			array(
				'action' => 'efml_delete_synced_files',
				'nonce'  => wp_create_nonce( 'efml-deleted-synced-files' ),
				'term'   => $term_id,
			),
			get_admin_url() . 'admin.php'
		);

		// create the dialog for the delete link.
		$dialog = array(
			'className' => 'efml',
			'title'     => __( 'Delete synchronized files?', 'external-files-in-media-library' ),
			'texts'     => array(
				'<p><strong>' . __( 'Are you sure you want to delete these synchronized files?', 'external-files-in-media-library' ) . '</strong></p>',
				'<p>' . __( 'The files will be deleted in your media library. The original files on the source will stay untouched.', 'external-files-in-media-library' ) . '</p>',
				'<p>' . __( 'If the files are used on the website, they are no longer visible and usable on the website.', 'external-files-in-media-library' ) . '</p>',
			),
			'buttons'   => array(
				array(
					'action'  => 'efml_delete_synced_from_directory("' . $listing_obj->get_name() . '", ' . $term_id . ');',
					'variant' => 'primary',
					'text'    => __( 'Yes, delete them', 'external-files-in-media-library' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'secondary',
					'text'    => __( 'Cancel', 'external-files-in-media-library' ),
				),
			),
		);

		// return the links.
		return array(
			'<a href="' . esc_url( $url ) . '">' . absint( $count ) . '</a>',
			'<a href="' . esc_url( $url_delete ) . '" class="easy-dialog-for-wordpress" data-dialog="' . esc_attr( Helper::get_json( $dialog ) ) . '">' . esc_html__( 'Delete', 'external-files-in-media-library' ) . '</a>',
		);
	}

	/**
	 * Show hint to enable sync.
	 *
	 * @param string $content     The column content.
	 * @param string $column_name The column name.
	 * @param int    $term_id The term ID.
	 *
	 * @return string
	 */
	public function add_column_hint_content( string $content, string $column_name, int $term_id ): string {
		// bail if column is not 'efml_sync_hint'.
		if ( 'efml_sync_hint' !== $column_name ) {
			return $content;
		}

		// get the listings object.
		$listing_obj = Directory_Listings::get_instance()->get_directory_listing_object_by_name( (string) get_term_meta( $term_id, 'type', true ) );

		// bail if no object could be found.
		if ( ! $listing_obj instanceof Service_Base || ! method_exists( $listing_obj, 'is_sync_disabled' ) || $listing_obj->is_sync_disabled() ) { // @phpstan-ignore function.alreadyNarrowedType
			return $this->get_not_supported_hint( $listing_obj );
		}

		// get the dialog.
		$dialog = $this->get_disabled_dialog();

		// show extended hint for all others.
		return '<a class="dashicons dashicons-editor-help easy-dialog-for-wordpress" data-dialog="' . esc_attr( Helper::get_json( $dialog ) ) . '" href="' . esc_url( \ExternalFilesInMediaLibrary\Plugin\Settings::get_instance()->get_url( 'synchronization' ) ) . '"></a>';
	}

	/**
	 * Return the dialog, which explains how to enable the synchronization.
	 *
	 * @return array<string,mixed>
	 */
	private function get_disabled_dialog(): array {
		// show a simple hint for users without capability to change settings.
		$dialog = array(
			'className' => 'efml',
			'title'     => __( 'Synchronize media files', 'external-files-in-media-library' ),
			'texts'     => array(
				'<p><strong>' . __( 'Get your files from this external source and have them updated automatically.', 'external-files-in-media-library' ) . '</strong></p>',
				'<p>' . __( 'Ask your website administrator about the possibility of activating this feature.', 'external-files-in-media-library' ) . '</p>',
			),
			'buttons'   => array(
				array(
					'action'  => 'closeDialog();',
					'variant' => 'primary',
					'text'    => __( 'OK', 'external-files-in-media-library' ),
				),
			),
		);
		// extend the hint for all others.
		if ( current_user_can( 'manage_options' ) ) {
			/* translators: %1$s will be replaced by a URL. */
			$dialog['texts'][1] = '<p>' . sprintf( __( 'Enable this option <a href="%1$s">in your settings</a>.', 'external-files-in-media-library' ), \ExternalFilesInMediaLibrary\Plugin\Settings::get_instance()->get_url( 'synchronization' ) ) . '</p>';
		}

		// return the resulting dialog.
		return $dialog;
	}

	/**
	 * Add the content for sync options.
	 *
	 * @param string $content The content.
	 * @param string $column_name The column name.
	 * @param int    $term_id The used term entry ID.
	 *
	 * @return string
	 */
	public function add_column_content_synchronization( string $content, string $column_name, int $term_id ): string {
		// bail if this is not the "synchronization" column.
		if ( 'synchronization' !== $column_name ) {
			return $content;
		}

		// get the type name.
		$type = get_term_meta( $term_id, 'type', true );

		// get the listing object by this name.
		$listing_obj = Directory_Listings::get_instance()->get_directory_listing_object_by_name( $type );

		// bail if object does not allow sync.
		if ( ! $listing_obj instanceof Service_Base || ! method_exists( $listing_obj, 'is_sync_disabled' ) || $listing_obj->is_sync_disabled() ) { // @phpstan-ignore function.alreadyNarrowedType
			return $this->get_not_supported_hint( $listing_obj );
		}

		// bail if listing object is disabled.
		if ( $listing_obj->is_disabled() ) {
			return $this->get_not_enabled_hint( $listing_obj );
		}

		// create the dialog for sync now.
		$dialog_sync_now = $this->get_sync_now_dialog( $listing_obj, $term_id );

		// get the marker whether this sync is active.
		$schedule_active = 1 === absint( get_term_meta( $term_id, 'sync', true ) );

		// define actions.
		$actions = array(
			'<div class="eml-switch-toggle"><input id="state-on-' . absint( $term_id ) . '" name="sync-states[' . absint( $term_id ) . ']" class="green" data-term-id="' . absint( $term_id ) . '" value="1" type="radio"' . ( $schedule_active ? ' checked' : '' ) . ' /><label for="state-on-' . absint( $term_id ) . '" class="green">' . __( 'On', 'external-files-in-media-library' ) . '</label><input id="state-off-' . absint( $term_id ) . '" name="sync-states[' . absint( $term_id ) . ']" class="red" type="radio" data-term-id="' . absint( $term_id ) . '" value="0"' . ( ! $schedule_active ? ' checked' : '' ) . ' /><label for="state-off-' . absint( $term_id ) . '" class="red">' . __( 'Off', 'external-files-in-media-library' ) . '</label></div>',
			'<a href="#" class="button button-secondary easy-dialog-for-wordpress" data-dialog="' . esc_attr( Helper::get_json( $dialog_sync_now ) ) . '">' . __( 'Now', 'external-files-in-media-library' ) . '</a>',
			'<span class="button button-secondary efml-sync" data-term-id="' . absint( $term_id ) . '">' . __( 'Configure', 'external-files-in-media-library' ) . '</span>',
		);

		// return the actions.
		return implode( ' ', $actions );
	}

	/**
	 * Return the dialog to synchronize an external source now.
	 *
	 * @param Service_Base $listing_obj The service.
	 * @param int          $term_id The ID of the external source.
	 *
	 * @return array<string,mixed>
	 */
	public function get_sync_now_dialog( Service_Base $listing_obj, int $term_id ): array {
		// use only the confirmation, if the user could not use the preview.
		$preview_obj = Sync_Preview::get_instance();
		if ( ! $preview_obj->is_available( $term_id ) ) {
			$hint = Sync_Changed_Files::get_instance()->is_confirmation_required( $term_id ) ? '<p>' . esc_html__( 'Changed files are not updated, as they must be confirmed by a user, who is allowed to see the preview.', 'external-files-in-media-library' ) . '</p>' : '';
			return $this->get_confirm_dialog( $listing_obj, $term_id, $hint );
		}

		// load the preview, if the user has not hidden it.
		if ( ! $preview_obj->is_hidden_by_user( $term_id ) ) {
			return $preview_obj->get_loading_dialog( $listing_obj, $term_id );
		}

		// add the button to show it again.
		$dialog              = $this->get_confirm_dialog( $listing_obj, $term_id );
		$dialog['buttons'][] = array(
			'action'  => 'efml_sync_set_preview("' . $listing_obj->get_name() . '", ' . $term_id . ', 0);',
			'variant' => 'tertiary',
			'text'    => __( 'Enable preview', 'external-files-in-media-library' ),
		);
		return $dialog;
	}

	/**
	 * Return the dialog to confirm the synchronization without a preview.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param Service_Base $listing_obj The service of the external source.
	 * @param int          $term_id     The ID of the external source.
	 * @param string       $hint        Additional hint as HTML.
	 *
	 * @return array<string,mixed>
	 */
	public function get_confirm_dialog( Service_Base $listing_obj, int $term_id, string $hint = '' ): array {
		return array(
			'className' => 'efml',
			'title'     => __( 'Synchronize now?', 'external-files-in-media-library' ),
			'texts'     => array(
				'<p><strong>' . __( 'Are you sure you want to synchronize files from this external source with your media library?', 'external-files-in-media-library' ) . '</strong></p>',
				'<p>' . __( 'During synchronization, files are synchronized between the source and the media library.', 'external-files-in-media-library' ) . '<br>' . __( 'New files are imported, existing files are retained, files that no longer exist in the source are deleted from the media library.', 'external-files-in-media-library' ) . '<br>' . __( 'Files that do not belong to this source remain untouched.', 'external-files-in-media-library' ) . '</p>',
				$hint . '<p>' . __( 'Synchronization may take some time.', 'external-files-in-media-library' ) . '</p>',
			),
			'buttons'   => array(
				array(
					'action'  => 'efml_sync_from_directory("' . $listing_obj->get_name() . '", ' . $term_id . ');',
					'variant' => 'primary',
					'text'    => __( 'Yes, synchronize now', 'external-files-in-media-library' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'secondary',
					'text'    => __( 'No', 'external-files-in-media-library' ),
				),
			),
		);
	}

	/**
	 * Return the state and the options of the synchronization of an external source for the DataView.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return array<string,mixed>
	 */
	public function get_dataview_cell( int $term_id ): array {
		// create the action to synchronize it, which could not be used until everything is checked.
		$action = array(
			'label'    => __( 'Synchronize', 'external-files-in-media-library' ),
			'primary'  => true,
			'disabled' => true,
		);

		// get the listing object.
		$listing_obj = Directory_Listings::get_instance()->get_directory_listing_object_by_name( (string) get_term_meta( $term_id, 'type', true ) );

		// bail if the service is unknown.
		if ( ! $listing_obj ) {
			return Sources_DataView::get_instance()->get_hint() + array( 'actions' => array( 'synchronize' => $action ) );
		}

		// bail if object does not allow sync.
		if ( ! $listing_obj instanceof Service_Base || $listing_obj->is_sync_disabled() ) {
			return Sources_DataView::get_instance()->get_hint( __( 'Not supported', 'external-files-in-media-library' ), $this->get_not_supported_dialog( $listing_obj->get_label() ) ) + array( 'actions' => array( 'synchronize' => $action ) );
		}

		// bail if synchronization is disabled in the settings.
		if ( 1 !== absint( get_option( 'eml_sync' ) ) ) {
			return Sources_DataView::get_instance()->get_hint( __( 'Not enabled', 'external-files-in-media-library' ), $this->get_disabled_dialog() ) + array( 'actions' => array( 'synchronize' => $action ) );
		}

		// bail if listing object is disabled.
		if ( $listing_obj->is_disabled() ) {
			return Sources_DataView::get_instance()->get_hint( __( 'Not enabled', 'external-files-in-media-library' ), $this->get_not_enabled_dialog( $listing_obj ) ) + array( 'actions' => array( 'synchronize' => $action ) );
		}

		// get the state with the interval, which is used if none is set yet.
		$interval = (string) get_term_meta( $term_id, 'interval', true );
		$label    = (string) ( wp_get_schedules()[ '' !== $interval ? $interval : 'efml_hourly' ]['display'] ?? '' );
		$cell     = Sources_DataView::get_instance()->get_state( 1 === absint( get_term_meta( $term_id, 'sync', true ) ), $label, 'efml_get_sync_config_dialog', 'efml-sync-config-nonce', $term_id );

		// enable the action.
		$action['disabled'] = false;
		$action['dialog']   = $this->get_sync_now_dialog( $listing_obj, $term_id );
		$cell['actions']    = array( 'synchronize' => $action );

		// return the resulting data.
		return $cell;
	}

	/**
	 * Return the links for the synchronized files of an external source for the DataView (empty, if there are none).
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return array<int,string>
	 */
	public function get_dataview_files( int $term_id ): array {
		// get the files and the listing object.
		$files       = $this->get_synced_files_by_term( $term_id );
		$listing_obj = Directory_Listings::get_instance()->get_directory_listing_object_by_name( (string) get_term_meta( $term_id, 'type', true ) );

		// bail if there are no files or the service is not available.
		if ( empty( $files ) || ! $listing_obj instanceof Service_Base ) {
			return array();
		}

		// return the links.
		return $this->get_actions_for_files( $listing_obj, $term_id, count( $files ) );
	}

	/**
	 * Run synchronization.
	 *
	 * @param string                                                         $url                   The URL to sync.
	 * @param array<string,mixed>                                            $term_data             The term data.
	 * @param int                                                            $term_id               The used term ID.
	 * @param array{changes: array<int,string>, remove: array<int,int>}|null $selection The changes chosen by the user in the preview, null for all changes.
	 *
	 * @return void
	 */
	public function sync( string $url, array $term_data, int $term_id, ?array $selection = null ): void {
		$false = false;
		/**
		 * Filter whether the given URL should be synchronized.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 *
		 * @param bool $false True for prevent the synchronization.
		 * @param string $url The URL to synchronize.
		 *
		 * @noinspection PhpConditionAlreadyCheckedInspection
		 */
		if ( apply_filters( 'efml_prevent_sync', $false, $url ) ) {
			// log this event.
			Log::get_instance()->create( __( 'Synchronization of file has been prevented.', 'external-files-in-media-library' ), $url, 'info', 2 );

			// do nothing more.
			return;
		}

		// bail if the external source is not usable, as the credentials of its service are defined via constants for another server.
		if ( Services::get_instance()->is_source_blocked_by_constants( $term_id ) ) {
			Services::get_instance()->log_blocked_source( $term_id );
			$this->report_failure( $url, $term_id, 'unavailable' );
			return;
		}

		// bail if a synchronization of this external source is already starting in another request.
		if ( ! $this->lock( $term_id ) ) {
			Log::get_instance()->create( $this->get_running_text(), $url, 'info', 1 );
			return;
		}

		// synchronize the external source, while no other request could start its synchronization.
		try {
			// bail if the synchronization of this external source is still running in the background.
			$run = Import_Runs::get_instance()->get_active_sync_run( $term_id );
			if ( ! empty( $run ) && ! Import_Runs::get_instance()->is_stale( $run ) ) {
				Log::get_instance()->create( $this->get_running_text(), $url, 'info', 1 );
				return;
			}

			// log a run, which is cancelled as it has not been processed for a long time.
			if ( ! empty( $run ) ) {
				Log::get_instance()->create( __( 'The former synchronization of this external source has not been continued for a long time. It is cancelled and the synchronization starts again.', 'external-files-in-media-library' ), $url, 'info', 1 );
				$this->report_failure( $url, $term_id, 'aborted' );
			}

			// run the synchronization.
			$this->sync_locked( $url, $term_data, $term_id, $selection );
		} finally {
			$this->unlock( $term_id );
		}
	}

	/**
	 * Run the synchronization of the given external source, while its start is locked for other requests.
	 *
	 * @since 6.2.0 Available since 6.2.0 (before part of sync()).
	 *
	 * @param string                                                         $url       The URL to sync.
	 * @param array<string,mixed>                                            $term_data The term data.
	 * @param int                                                            $term_id   The used term ID.
	 * @param array{changes: array<int,string>, remove: array<int,int>}|null $selection The changes chosen by the user in the preview, null for all changes.
	 *
	 * @return void
	 */
	private function sync_locked( string $url, array $term_data, int $term_id, ?array $selection = null ): void {
		// save the start of this synchronization: files, which are not synchronized since then, are deleted at its end
		// (the markers of the files are not reset, so a synchronization running in parallel could not delete files,
		// which this synchronization has marked).
		$started = microtime( true );
		update_term_meta( $term_id, self::STARTED_META, sprintf( '%.6F', $started ) );

		// forget the problem of the last synchronization.
		delete_term_meta( $term_id, self::FAILURE_META );

		// forget the subdirectories, which have been skipped during the last synchronization.
		delete_term_meta( $term_id, self::SKIPPED_DIRECTORIES_META );

		// save the changes chosen by the user, also for the parts in the background, or forget former ones.
		if ( is_null( $selection ) ) {
			delete_term_meta( $term_id, Sync_Preview::SELECTION_META );
		} else {
			update_term_meta( $term_id, Sync_Preview::SELECTION_META, $selection );
		}

		// add the hooks, which are only used during the synchronization (e.g. to disable the duplicate check).
		$this->add_sync_hooks( $term_id );

		/**
		 * Allow to add additional tasks before sync is running.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param string $url The used URL.
		 * @param array<string,string> $term_data The term data.
		 * @param int $term_id The used term ID.
		 */
		do_action( 'efml_before_sync', $url, $term_data, $term_id );

		// get the import object.
		$import = Import::get_instance();

		// save the actual credentials of the import object, to restore them after the synchronization.
		$previous_fields = $import->get_fields();

		// add the credentials.
		$import->set_fields( isset( $term_data['fields'] ) ? $term_data['fields'] : array() );
		$import->set_term_id( $term_id );

		// log this event.
		Log::get_instance()->create( __( 'Synchronization started.', 'external-files-in-media-library' ), $url, 'info', 1 );

		// mark the external source as actually synchronized (e.g. for the import runs).
		$this->running_term_id = $term_id;

		// and run the import of this directory: only a run of this import counts for it, not one of a previous
		// synchronization in this request (e.g. of another external source via WP-Cron).
		$import_runs = Import_Runs::get_instance();
		$import_runs->reset_started_run_id();
		try {
			$import_result = $import->add_url( $url );
			$run_id        = $import_runs->get_started_run_id();
		} finally {
			$this->running_term_id = 0;

			// remove the credentials and the external source from the import object, so following imports in this
			// request (e.g. further synchronizations via cron) do not use them.
			$import->set_fields( $previous_fields );
			$import->set_term_id( 0 );

			// remove the hooks of the synchronization, so following imports in this request are not changed by them.
			$this->remove_sync_hooks();
		}

		// handle a synchronization via import run: the files are imported one by one, maybe in the background.
		$run = $run_id > 0 ? $import_runs->get_run( $run_id ) : array();
		if ( ! empty( $run ) ) {
			// end this part of the synchronization, if the run is continued in the background.
			if ( ! $import_runs->is_finished( $run ) ) {
				if ( ! $import_runs->is_sync_continued_by_dialog( $term_id ) ) {
					Log::get_instance()->create( __( 'Synchronization continues in the background.', 'external-files-in-media-library' ), $url, 'info', 1 );
				}

				/** This action is documented in app/ExternalFiles/Synchronization.php */
				do_action( 'efml_after_sync', $url, $term_data, $term_id );
				return;
			}

			// complete the synchronization.
			$this->complete( $url, $term_id, $import_runs->is_listing_complete( $run ), $term_data, $started, $import_runs->get_problem_of_listing( $run ) );
			return;
		}

		/**
		 * Filter whether the files of the external source could be listed completely during the synchronization.
		 *
		 * Only then files, which are not in the list, are deleted. By default, this is the case if any file has been
		 * imported. Services, which skip unchanged files, use it to mark a complete list without imported files.
		 *
		 * @since 6.1.0 Available since 6.1.0.
		 * @param bool $import_result True if the files could be listed completely.
		 * @param string $url The URL of the external source.
		 * @param int $term_id The ID of the external source.
		 */
		$is_complete = (bool) apply_filters( 'efml_sync_listing_complete', $import_result, $url, $term_id );

		// complete the synchronization.
		$this->complete( $url, $term_id, $is_complete, $term_data, $started );
	}

	/**
	 * Return the ID of the external source, which is actually synchronized by the call of sync().
	 *
	 * @return int
	 */
	public function get_running_term_id(): int {
		return $this->running_term_id;
	}

	/**
	 * Return the time with microseconds, when the actual or last synchronization of the given external source
	 * started (0, if it is unknown, e.g. for synchronizations of versions before 6.2.0).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return float
	 */
	public function get_started( int $term_id ): float {
		$started = get_term_meta( $term_id, self::STARTED_META, true );
		return is_numeric( $started ) ? (float) $started : 0.0;
	}

	/**
	 * Return the reason, why the given external source could not be synchronized now, as its synchronization is
	 * running (empty string, if it could be synchronized).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return string
	 */
	public function get_running_problem( int $term_id ): string {
		// bail if another request starts its synchronization at the moment.
		if ( $this->is_locked( $term_id ) ) {
			return $this->get_running_text();
		}

		// bail if its synchronization runs in the background.
		$run = Import_Runs::get_instance()->get_active_sync_run( $term_id );
		if ( ! empty( $run ) && ! Import_Runs::get_instance()->is_stale( $run ) ) {
			return $this->get_running_text();
		}

		// return an empty string as it could be synchronized.
		return '';
	}

	/**
	 * Return the text for a synchronization, which is not started, as the synchronization of the external source is
	 * running.
	 *
	 * @return string
	 */
	private function get_running_text(): string {
		return __( 'The synchronization of this external source is already running. It is not started again, the running synchronization is continued.', 'external-files-in-media-library' );
	}

	/**
	 * Lock the start of a synchronization of the given external source for other requests.
	 *
	 * The lock is an option, which is added with a single INSERT: the database allows it only once, so only one
	 * request gets the lock (add_option() does not guarantee this, as it updates an existing option). An expired lock
	 * (e.g. after a timeout of its request) is taken over.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool True, if this request got the lock.
	 */
	private function lock( int $term_id ): bool {
		global $wpdb;

		// get the name of the option.
		$option = self::LOCK_OPTION . $term_id;

		// add the lock: this fails, if the option exists already.
		$suppress = $wpdb->suppress_errors();
		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->options,
			array(
				'option_name'  => $option,
				'option_value' => (string) time(),
				'autoload'     => 'off',
			)
		);
		$wpdb->suppress_errors( $suppress );
		if ( 1 === $inserted ) {
			return true;
		}

		// bail if the existing lock is valid.
		$locked_at = $this->get_lock_time( $term_id );
		if ( ! $this->is_lock_expired( $locked_at, $term_id ) ) {
			return false;
		}

		// take over the expired lock, if no other request has taken it over in the meantime.
		$is_locked = 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET `option_value` = %s WHERE `option_name` = %s AND `option_value` = %s', array( $wpdb->options, (string) time(), $option, (string) $locked_at ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// the synchronization, which has set this lock, has not been finished.
		if ( $is_locked ) {
			$this->report_failure( '', $term_id, 'aborted' );
		}
		return $is_locked;
	}

	/**
	 * Remove the lock of the start of a synchronization of the given external source.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return void
	 */
	private function unlock( int $term_id ): void {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::LOCK_OPTION . $term_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Return whether the start of a synchronization of the given external source is locked by another request.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	private function is_locked( int $term_id ): bool {
		$locked_at = $this->get_lock_time( $term_id );
		return $locked_at > 0 && ! $this->is_lock_expired( $locked_at, $term_id );
	}

	/**
	 * Return the time of the lock of the given external source (0, if it is not locked).
	 *
	 * The option is read from the database, not from the cache, as it is changed by other requests.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return int
	 */
	private function get_lock_time( int $term_id ): int {
		global $wpdb;
		return absint( $wpdb->get_var( $wpdb->prepare( 'SELECT `option_value` FROM %i WHERE `option_name` = %s', array( $wpdb->options, self::LOCK_OPTION . $term_id ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Return whether the lock with the given time has expired (e.g. as its request has been stopped by a timeout).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param int $locked_at The time of the lock.
	 * @param int $term_id   The ID of the external source.
	 *
	 * @return bool
	 */
	private function is_lock_expired( int $locked_at, int $term_id ): bool {
		/**
		 * Filter the time in seconds, after which the lock of the start of a synchronization expires (e.g. after a
		 * timeout of its request). Synchronizations without import run (e.g. via HTTP) hold it until their end.
		 *
		 * @since 6.2.0 Available since 6.2.0.
		 * @param int $timeout The time in seconds.
		 * @param int $term_id The ID of the external source.
		 */
		$timeout = absint( apply_filters( 'efml_sync_lock_timeout', HOUR_IN_SECONDS, $term_id ) );

		// return whether it has expired.
		return $locked_at < time() - $timeout;
	}

	/**
	 * Start a part of a synchronization, which is continued in the background via import run.
	 *
	 * The hooks of the synchronization and of its extensions are set like on the start of the synchronization.
	 *
	 * @param string $url The URL of the external source.
	 * @param int    $term_id The ID of the external source.
	 *
	 * @return void
	 */
	public function start_part( string $url, int $term_id ): void {
		// add the hooks, which are only used during the synchronization.
		$this->add_sync_hooks( $term_id );

		/** This action is documented in app/ExternalFiles/Synchronization.php */
		do_action( 'efml_before_sync', $url, $this->get_term_data( $term_id ), $term_id );
	}

	/**
	 * End a part of a synchronization, which has been continued in the background via import run.
	 *
	 * If the synchronization has been completed during this part, its hooks are already removed.
	 *
	 * @param string $url The URL of the external source.
	 * @param int    $term_id The ID of the external source.
	 *
	 * @return void
	 */
	public function end_part( string $url, int $term_id ): void {
		// bail if the synchronization is not running anymore (as it has been completed).
		if ( ! $this->is_running() ) {
			return;
		}

		// remove the hooks of the synchronization.
		$this->remove_sync_hooks();

		/** This action is documented in app/ExternalFiles/Synchronization.php */
		do_action( 'efml_after_sync', $url, $this->get_term_data( $term_id ), $term_id );
	}

	/**
	 * Complete the synchronization: delete files, which are not existing anymore, and run the final tasks.
	 *
	 * @param string                    $url The URL of the external source.
	 * @param int                       $term_id The ID of the external source.
	 * @param bool                      $is_complete Whether the files of the external source could be read completely.
	 * @param array<string,mixed>|false $term_data The term data (loaded if not given).
	 * @param float                     $started The time with microseconds, when this synchronization started (0 for the saved start of the last synchronization of the external source).
	 * @param string                    $problem Why the files could not be read completely: "not_readable", "empty" or "cancelled" (only used if $is_complete is false).
	 *
	 * @return void
	 */
	public function complete( string $url, int $term_id, bool $is_complete, array|false $term_data = false, float $started = 0.0, string $problem = 'not_readable' ): void {
		// get the term data.
		if ( false === $term_data ) {
			$term_data = $this->get_term_data( $term_id );
		}

		// remove the hooks of the synchronization, if it has been continued in the background.
		$this->remove_sync_hooks();

		// assign the following log entries to the service of this external source.
		$previous_source = Log::get_instance()->set_source( $term_id );

		// log this event.
		Log::get_instance()->create_summary( __( 'Synchronization ended.', 'external-files-in-media-library' ), $url, 'info' );

		// do not delete any files if the external source could not be read completely or did not return any file,
		// as we could not know then, which files are really not existing anymore.
		if ( ! $is_complete && 1 === absint( get_option( 'eml_sync_delete_unused_files_after_sync' ) ) ) {
			Log::get_instance()->create( __( 'Synchronization cleanup has been skipped as no files could be read from the external source.', 'external-files-in-media-library' ), $url, 'error' );
		}

		// delete unused files, if enabled and the external source could be read.
		if ( $is_complete && 1 === absint( get_option( 'eml_sync_delete_unused_files_after_sync' ) ) ) {
			$this->delete_unused_files( $url, $term_id, $started > 0 ? $started : $this->get_started( $term_id ) );
		}

		// forget the changes chosen by the user.
		delete_term_meta( $term_id, Sync_Preview::SELECTION_META );

		/**
		 * Allow to add additional tasks after sync has been running.
		 *
		 * If the synchronization is continued in the background, this hook runs after each part of it.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param string $url The used URL.
		 * @param array<string,string> $term_data The term data.
		 * @param int $term_id The used term ID.
		 */
		do_action( 'efml_after_sync', $url, $term_data, $term_id );

		// get the problem of this synchronization. A directory without files is only one, if it had files before.
		if ( $is_complete ) {
			$problem = empty( $this->get_skipped_directories( $term_id ) ) ? '' : 'incomplete';
		} elseif ( 'empty' === $problem && empty( $this->get_synced_files_by_term( $term_id ) ) ) {
			$problem = '';
		}

		/**
		 * Run tasks after the synchronization has been completed, also if it was continued in the background.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 * @param string $url The used URL.
		 * @param array<string,string> $term_data The term data.
		 * @param int $term_id The used term ID.
		 * @param bool $is_successful Whether the files of the external source could be read completely (since 7.0.0).
		 */
		do_action( 'efml_sync_completed', $url, $term_data, $term_id, '' === $problem );

		// tell about the problem, unless the user has cancelled the synchronization.
		if ( ! in_array( $problem, array( '', 'cancelled' ), true ) ) {
			$this->report_failure( $url, $term_id, $problem );
		}

		// restore the external source of the log entries.
		Log::get_instance()->set_source( $previous_source );
	}

	/**
	 * Run the tasks for a failed synchronization.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param string $url     The URL of the external source.
	 * @param int    $term_id The ID of the external source.
	 * @param string $reason  The reason.
	 *
	 * @return void
	 */
	public function report_failure( string $url, int $term_id, string $reason ): void {
		// save the reason, so the dialog could tell it, also if the synchronization ended in another request.
		update_term_meta( $term_id, self::FAILURE_META, $reason );

		/**
		 * Run tasks after a synchronization failed.
		 *
		 * @since 7.0.0 Available since 7.0.0.
		 * @param string $url The used URL.
		 * @param int $term_id The ID of the external source.
		 * @param string $reason The reason: "not_readable", "empty" (no files anymore), "incomplete" (subdirectories have been skipped), "aborted" (e.g. by a timeout) or "unavailable" (the service could not be used).
		 */
		do_action( 'efml_sync_failed', $url, $term_id, $reason );
	}

	/**
	 * Return the text, why the synchronization of an external source failed.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param string $reason The reason (see the hook "efml_sync_failed").
	 * @param string $name   The name of the external source.
	 *
	 * @return string
	 */
	public function get_failure_text( string $reason, string $name ): string {
		$text = match ( $reason ) {
			/* translators: %1$s will be replaced by the name of an external source. */
			'empty'       => __( '%1$s: no files were found anymore. The files in your media library have been kept.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by the name of an external source. */
			'incomplete'  => __( '%1$s: some subdirectories could not be read. All other files have been synchronized.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by the name of an external source. */
			'aborted'     => __( '%1$s: the former synchronization has been aborted before its end, e.g. by a timeout of your hosting.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by the name of an external source. */
			'unavailable' => __( '%1$s: the service of this external source could not be used, e.g. as its extension is not active.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by the name of an external source. */
			default       => __( '%1$s: the files could not be read or not completely.', 'external-files-in-media-library' ),
		};
		return sprintf( $text, $name );
	}

	/**
	 * Return the dialog about a failed synchronization.
	 *
	 * @param int    $term_id The ID of the external source.
	 * @param string $reason  The reason (see the hook "efml_sync_failed").
	 *
	 * @return array<string,mixed>
	 */
	private function get_failure_dialog( int $term_id, string $reason ): array {
		// get the name of the external source.
		$term = get_term( $term_id, Taxonomy::get_instance()->get_name() );
		$name = $term instanceof WP_Term ? $term->name : '';

		// create the dialog.
		$dialog = $this->get_result_dialog(
			'incomplete' === $reason ? __( 'Synchronization is incomplete', 'external-files-in-media-library' ) : __( 'Synchronization failed', 'external-files-in-media-library' ),
			array(
				'<p><strong>' . esc_html( $this->get_failure_text( $reason, $name ) ) . '</strong></p>',
			)
		);

		// link the log for all, who are allowed to see it.
		if ( current_user_can( 'manage_options' ) ) {
			$dialog['detail']['texts'][]    = '<p>' . __( 'You will find the details in the log.', 'external-files-in-media-library' ) . '</p>';
			$dialog['detail']['buttons'][1] = array(
				'action'  => 'location.href="' . \ExternalFilesInMediaLibrary\Plugin\Settings::get_instance()->get_url( 'eml_logs' ) . '";',
				'variant' => 'secondary',
				'text'    => __( 'Open log', 'external-files-in-media-library' ),
			);
		}

		// return the resulting dialog.
		return $dialog;
	}

	/**
	 * Return the data of the given external source.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return array<string,mixed>
	 */
	private function get_term_data( int $term_id ): array {
		return Taxonomy::get_instance()->get_entry( $term_id );
	}

	/**
	 * Delete the files of the given external source, which have not been synchronized.
	 *
	 * @param string $url The URL of the external source.
	 * @param int    $term_id The ID of the external source.
	 * @param float  $started The time with microseconds, when this synchronization started (0 if unknown).
	 *
	 * @return void
	 */
	private function delete_unused_files( string $url, int $term_id, float $started ): void {
		// get the files, which have not been synchronized during this synchronization: their marker is older than its
		// start or they have none. Without a start (a synchronization started before version 6.2.0, which reset the
		// markers), only files without marker are used.
		$marker_filter = array(
			'key'     => 'eml_synced',
			'compare' => 'NOT EXISTS',
		);
		if ( $started > 0 ) {
			$marker_filter = array(
				'relation' => 'OR',
				$marker_filter,
				array(
					'key'     => 'eml_synced',
					'value'   => sprintf( '%.6F', $started ),
					'compare' => '<',
					'type'    => 'DECIMAL(20,6)',
				),
			);
		}

		// get the files: if the user has chosen the changes, only the ones from the preview are deleted.
		$attachment_ids = $this->get_files_for_cleanup( $term_id, $marker_filter );
		$selection      = Sync_Preview::get_instance()->get_running_selection( $term_id );
		if ( ! is_null( $selection ) ) {
			$attachment_ids = array_values( array_intersect( $attachment_ids, array_map( 'absint', $selection['remove'] ) ) );
		}

		// allow the deletion of the synchronized files, which is prevented in the media library (if enabled).
		$prevent_deletion_priority = has_filter( 'pre_delete_attachment', array( $this, 'prevent_deletion' ) );
		remove_filter( 'pre_delete_attachment', array( $this, 'prevent_deletion' ) );

		// get the subdirectories, which could not be read: their files are not deleted.
		$skipped_directories = $this->get_skipped_directories( $term_id );

		// delete this files.
		try {
			foreach ( $attachment_ids as $attachment_id ) {
				// get the external file object of this attachment.
				$external_file_obj = Files::get_instance()->get_file( $attachment_id );

				// bail if object could not be loaded.
				if ( ! $external_file_obj->is_valid() ) {
					continue;
				}

				// bail if the file is in a subdirectory, which could not be read.
				if ( ! empty( $skipped_directories ) && $this->is_in_skipped_directory( $external_file_obj->get_url( true ), $skipped_directories ) ) {
					continue;
				}

				// delete this file.
				$external_file_obj->delete();
			}
		} finally {
			// add the prevent-deletion again, if it was used before.
			if ( false !== $prevent_deletion_priority ) {
				add_filter( 'pre_delete_attachment', array( $this, 'prevent_deletion' ), absint( $prevent_deletion_priority ), 2 );
			}
		}

		// log this event.
		Log::get_instance()->create( __( 'Synchronization cleanup ended.', 'external-files-in-media-library' ), $url, 'info', 1 );
	}

	/**
	 * Return the IDs of the files of the given external source, which are deleted, if they do not exist there anymore
	 * (not the files, which have been exported to it).
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int                     $term_id The ID of the external source.
	 * @param array<int|string,mixed> $filter  Additional condition for the meta query.
	 *
	 * @return array<int,int>
	 */
	public function get_files_for_cleanup( int $term_id, array $filter = array() ): array {
		// use the term ID, as the name of the term is not always the used URL (e.g. for YouTube channels).
		$query = array(
			'post_type'      => 'attachment',
			'post_status'    => array( 'inherit', 'trash' ),
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filter for additional data.
				'relation' => 'AND',
				array(
					'key'     => EFML_POST_META_URL,
					'compare' => 'EXISTS',
				),
				array(
					'key'     => 'eml_exported_file',
					'compare' => 'NOT EXISTS',
				),
			),
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filter for term.
				array(
					'taxonomy' => Taxonomy::get_instance()->get_name(),
					'field'    => 'term_id',
					'terms'    => $term_id,
				),
			),
			'posts_per_page' => - 1,
			'fields'         => 'ids',
		);
		if ( ! empty( $filter ) ) {
			$query['meta_query'][] = $filter;
		}
		$result = new WP_Query( $query );

		// return the IDs.
		$attachment_ids = array();
		foreach ( $result->get_posts() as $post_id ) {
			$attachment_ids[] = absint( $post_id );
		}
		return $attachment_ids;
	}

	/**
	 * Add the hooks, which are only used during the synchronization.
	 *
	 * @param int $term_id The ID of the synchronized external source.
	 *
	 * @return void
	 */
	private function add_sync_hooks( int $term_id ): void {
		// remember the external source for the hooks.
		$this->hooks_term_id = $term_id;

		foreach ( $this->get_sync_hooks() as $hook ) {
			add_filter( $hook[0], $hook[1], $hook[2], $hook[3] );
		}
	}

	/**
	 * Remove the hooks, which are only used during the synchronization.
	 *
	 * @return void
	 */
	private function remove_sync_hooks(): void {
		foreach ( $this->get_sync_hooks() as $hook ) {
			remove_filter( $hook[0], $hook[1], $hook[2] );
		}

		// forget the external source for the hooks.
		$this->hooks_term_id = 0;
	}

	/**
	 * Save the given subdirectory as skipped for the actual synchronized external source.
	 *
	 * Files in skipped subdirectories are not deleted after the synchronization, as they could not be listed.
	 *
	 * @param string $url The URL of the skipped subdirectory.
	 *
	 * @return void
	 */
	public function add_skipped_directory( string $url ): void {
		// bail if no synchronization is running.
		if ( 0 === $this->hooks_term_id ) {
			return;
		}

		// get the actual list.
		$list = $this->get_skipped_directories( $this->hooks_term_id );

		// bail if the URL is already in the list (e.g. as the list has been loaded again in another request).
		if ( in_array( $url, $list, true ) ) {
			return;
		}

		// add the URL and save the list.
		$list[] = $url;
		update_term_meta( $this->hooks_term_id, self::SKIPPED_DIRECTORIES_META, $list );
	}

	/**
	 * Return the URLs of the subdirectories, which have been skipped during the synchronization of the given external source.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return array<int,string>
	 */
	public function get_skipped_directories( int $term_id ): array {
		// get the list.
		$list = get_term_meta( $term_id, self::SKIPPED_DIRECTORIES_META, true );

		// return it as list of strings.
		return is_array( $list ) ? array_values( array_map( 'strval', $list ) ) : array();
	}

	/**
	 * Return whether the given URL is in one of the given skipped directories.
	 *
	 * @param string            $url The URL of the file.
	 * @param array<int,string> $skipped_directories The URLs of the skipped directories.
	 *
	 * @return bool
	 */
	public function is_in_skipped_directory( string $url, array $skipped_directories ): bool {
		// local files are saved with "file://", their directories are listed without it.
		$url = (string) preg_replace( '#^file://#', '', $url );

		foreach ( $skipped_directories as $directory ) {
			if ( str_starts_with( $url, trailingslashit( (string) preg_replace( '#^file://#', '', $directory ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Return the protocol object for the URL of the given external source.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return Protocol_Base|false
	 */
	public function get_protocol_of_source( int $term_id ): Protocol_Base|false {
		// get the service of the external source.
		$service_obj = Services::get_instance()->get_service_by_name( (string) get_term_meta( $term_id, 'type', true ) );

		// bail if the service could not be found.
		if ( ! $service_obj ) {
			return false;
		}

		// get the term data.
		$term_data = Taxonomy::get_instance()->get_entry( $term_id );

		// bail if term data could not be loaded.
		if ( empty( $term_data ) ) {
			return false;
		}

		// return the protocol object for the URL of this external source.
		return Protocols::get_instance()->get_protocol_object_for_url( $service_obj->get_url( (string) $term_data['directory'] ), $term_data['fields'] );
	}

	/**
	 * Return whether the files of subdirectories could be used during the synchronization of the given external source.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	public function supports_subdirectories( int $term_id ): bool {
		// get the protocol object.
		$protocol_obj = $this->get_protocol_of_source( $term_id );

		// get whether the protocol supports subdirectories.
		$supports = $protocol_obj && $protocol_obj->supports_subdirectories();

		/**
		 * Filter whether the files of subdirectories could be used during the synchronization of the given external source.
		 *
		 * @since 6.1.0 Available since 6.1.0.
		 * @param bool $supports True if subdirectories are supported.
		 * @param int $term_id The ID of the external source.
		 */
		return (bool) apply_filters( 'efml_sync_supports_subdirectories', $supports, $term_id );
	}

	/**
	 * Return whether the files of subdirectories are used by default during the synchronization of the given external source.
	 *
	 * This is the default of its service, which is used, if nothing else is set for the external source.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	public function get_subdirectories_default( int $term_id ): bool {
		// get the protocol object.
		$protocol_obj = $this->get_protocol_of_source( $term_id );

		// get the default of the protocol.
		$default = $protocol_obj && $protocol_obj->get_subdirectories_default();

		/**
		 * Filter whether the files of subdirectories are used by default during the synchronization of the given
		 * external source (the default of its service).
		 *
		 * @since 6.1.0 Available since 6.1.0.
		 * @param bool $default True if subdirectories are used by default.
		 * @param int $term_id The ID of the external source.
		 */
		return (bool) apply_filters( 'efml_sync_subdirectories_default', $default, $term_id );
	}

	/**
	 * Call sync for specific external source via AJAX request.
	 *
	 * @return void
	 */
	public function sync_via_ajax(): void {
		// check nonce.
		check_ajax_referer( 'efml-sync-nonce', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( 'efml_cap_tools_sync' ) ) {
			return;
		}

		// get log object.
		$log = Log::get_instance();

		// get method.
		$service_name = Request::get( INPUT_POST, 'method', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// bail if no method is given.
		if ( is_null( $service_name ) ) {
			$log->create( __( 'No service given for synchronization.', 'external-files-in-media-library' ), '', 'error' );
			wp_send_json_error();
		}

		// get the method object by its name.
		$directory_listing_obj = Services::get_instance()->get_service_by_name( $service_name );

		// bail if no service could be found.
		if ( ! $directory_listing_obj ) {
			$log->create( __( 'Requested service is unknown:', 'external-files-in-media-library' ) . ' <code>' . $service_name . '</code>', '', 'error' );
			wp_send_json_error();
		}

		// get the requested directory term.
		$term_id = absint( Request::get( INPUT_POST, 'term', FILTER_SANITIZE_NUMBER_INT ) );

		// bail if no term_id is given.
		if ( $term_id <= 0 ) {
			$log->create( __( 'No external source given for synchronization.', 'external-files-in-media-library' ), '', 'error' );
			wp_send_json_error();
		}

		// bail if the actual user is not allowed to use this external source.
		if ( ! Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term_id ) ) {
			wp_send_json_error();
		}

		// bail if the external source is not usable, as the credentials of its service are defined via constants for another server.
		if ( Services::get_instance()->is_source_blocked_by_constants( $term_id ) ) {
			Services::get_instance()->log_blocked_source( $term_id );
			wp_send_json_error( array( 'dialog' => $this->get_failure_dialog( $term_id, 'unavailable' ) ) );
		}

		// get the term data.
		$term_data = Taxonomy::get_instance()->get_entry( $term_id );

		// bail if "term_data" could not be loaded.
		if ( empty( $term_data ) ) {
			$log->create( __( 'Requested external source does not have any configuration.', 'external-files-in-media-library' ), '', 'error' );
			wp_send_json_error();
		}

		// get the URL.
		$url = $directory_listing_obj->get_url( $term_data['directory'] );

		// continue the synchronization, which the dialog has started.
		$in_parts = 1 === absint( Request::get( INPUT_POST, 'in_parts', FILTER_SANITIZE_NUMBER_INT ) ) && 1 === absint( get_option( 'eml_sync_without_background' ) );
		if ( 1 === absint( Request::get( INPUT_POST, 'continue', FILTER_SANITIZE_NUMBER_INT ) ) ) {
			update_option( 'eml_sync_running', time() );
			Import_Runs::get_instance()->continue_sync( $term_id );
			delete_option( 'eml_sync_running' );
			$this->send_sync_result( $term_id );
		}

		// bail if the synchronization of this external source is already running: the dialog tells it.
		$problem = $this->get_running_problem( $term_id );
		if ( '' !== $problem ) {
			wp_send_json_error(
				array(
					'dialog' => $this->get_result_dialog(
						__( 'Synchronization is already running', 'external-files-in-media-library' ),
						array(
							'<p><strong>' . esc_html( $problem ) . '</strong></p>',
							'<p>' . __( 'The files appear one by one in your media library. You can leave this page.', 'external-files-in-media-library' ) . '</p>',
						)
					),
				)
			);
		}

		// get the changes, which the user has chosen in the preview.
		$selection = null;
		if ( isset( $_POST['changes'] ) ) {
			$selection = Sync_Preview::get_instance()->get_selection( $term_id, array_map( 'sanitize_key', (array) wp_unslash( $_POST['changes'] ) ) );

			// bail if the preview does not exist anymore: otherwise all changes would be made.
			if ( is_null( $selection ) ) {
				wp_send_json_error( array( 'dialog' => Sync_Preview::get_instance()->get_message_dialog( __( 'The preview is not valid anymore. Please start the synchronization again.', 'external-files-in-media-library' ) ) ) );
			}
		}

		// forget the problem of the last synchronization.
		delete_term_meta( $term_id, self::FAILURE_META );

		// mark sync as running.
		update_option( 'eml_sync_running', time() );

		// reset counter.
		update_option( 'eml_sync_url_count', 0 );
		update_option( 'eml_sync_url_max', 0 );

		// set initial title.
		update_option( 'eml_sync_title', __( 'Sync of files starting ...', 'external-files-in-media-library' ) );

		// run the synchronization.
		Import_Runs::get_instance()->set_sync_in_parts( $in_parts );
		try {
			$this->sync( $url, $term_data, $term_id, $selection );
		} finally {
			Import_Runs::get_instance()->set_sync_in_parts( false );
		}

		// mark sync as not running.
		delete_option( 'eml_sync_running' );

		// send the result.
		$this->send_sync_result( $term_id );
	}

	/**
	 * Send the result of a synchronization, which has been started or continued in the dialog.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return void
	 */
	private function send_sync_result( int $term_id ): void {
		// let the dialog continue the synchronization.
		if ( Import_Runs::get_instance()->is_sync_continued_by_dialog( $term_id ) ) {
			wp_send_json_success( array( 'continue' => true ) );
		}

		// tell about a synchronization, which continues in the background.
		if ( ! empty( Import_Runs::get_instance()->get_active_sync_run( $term_id ) ) ) {
			wp_send_json_success(
				array(
					'dialog' => $this->get_result_dialog(
						__( 'Synchronization continues in the background', 'external-files-in-media-library' ),
						array(
							'<p><strong>' . __( 'This external source contains many files. Their synchronization continues in the background.', 'external-files-in-media-library' ) . '</strong></p>',
							'<p>' . __( 'The files appear one by one in your media library. You can leave this page.', 'external-files-in-media-library' ) . '</p>',
						)
					),
				)
			);
		}

		// tell about a failed synchronization.
		$failure = (string) get_term_meta( $term_id, self::FAILURE_META, true );
		if ( '' !== $failure ) {
			wp_send_json_error( array( 'dialog' => $this->get_failure_dialog( $term_id, $failure ) ) );
		}

		// send success.
		wp_send_json_success();
	}

	/**
	 * Return the dialog with the result of a synchronization, which has been started in the backend.
	 *
	 * @since 6.2.0 Available since 6.2.0 (before part of sync_info()).
	 *
	 * @param string            $title The title.
	 * @param array<int,string> $texts The texts.
	 *
	 * @return array<string,mixed>
	 */
	private function get_result_dialog( string $title, array $texts ): array {
		return array(
			'detail' => array(
				'className' => 'efml',
				'title'     => $title,
				'texts'     => $texts,
				'buttons'   => array(
					array(
						'action'  => 'location.reload();',
						'variant' => 'primary',
						'text'    => __( 'OK', 'external-files-in-media-library' ),
					),
					array(
						'action'  => 'location.href="' . Helper::get_media_library_url() . '";',
						'variant' => 'secondary',
						'text'    => __( 'Go to media library', 'external-files-in-media-library' ),
					),
				),
			),
		);
	}

	/**
	 * Return info about running sync via AJAX.
	 *
	 * @return void
	 */
	public function sync_info(): void {
		// check nonce.
		check_ajax_referer( 'efml-sync-info-nonce', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( 'efml_cap_tools_sync' ) ) {
			return;
		}

		// get the running marker.
		$running = absint( get_option( 'eml_sync_running', 0 ) );

		// create the dialog.
		$dialog = $this->get_result_dialog(
			__( 'Synchronization has been executed', 'external-files-in-media-library' ),
			array(
				'<p><strong>' . __( 'The files in this external source are now synchronized in your media library.', 'external-files-in-media-library' ) . '</strong></p>',
				'<p>' . __( 'When new files have been synchronized, you can now use them on your website.', 'external-files-in-media-library' ) . '</p>',
			)
		);

		// return sync info.
		wp_send_json(
			array(
				absint( get_option( 'eml_sync_url_count', 0 ) ),
				absint( get_option( 'eml_sync_url_max', 0 ) ),
				$running,
				wp_kses_post( get_option( 'eml_sync_title', '' ) ),
				$dialog,
			)
		);
	}

	/**
	 * Call deletion of synced files for specific external source via AJAX request.
	 *
	 * @return void
	 */
	public function delete_synced_via_ajax(): void {
		// check nonce.
		check_ajax_referer( 'efml-deleted-synced-nonce', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( 'efml_cap_tools_sync' ) ) {
			return;
		}

		// get log object.
		$log = Log::get_instance();

		// get method.
		$service_name = Request::get( INPUT_POST, 'method', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// bail if no method is given.
		if ( is_null( $service_name ) ) {
			$log->create( __( 'No service given for synchronization.', 'external-files-in-media-library' ), '', 'error' );
			wp_send_json_error();
		}

		// get the method object by its name.
		$directory_listing_obj = Services::get_instance()->get_service_by_name( $service_name );

		// bail if no service could be found.
		if ( ! $directory_listing_obj ) {
			$log->create( __( 'Requested service is unknown:', 'external-files-in-media-library' ) . ' <code>' . $service_name . '</code>', '', 'error' );
			wp_send_json_error();
		}

		// get the requested directory term.
		$term_id = absint( Request::get( INPUT_POST, 'term', FILTER_SANITIZE_NUMBER_INT ) );

		// bail if no term_id is given.
		if ( $term_id <= 0 ) {
			$log->create( __( 'No external source given for synchronization.', 'external-files-in-media-library' ), '', 'error' );
			wp_send_json_error();
		}

		// bail if the actual user is not allowed to use this external source.
		if ( ! Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term_id ) ) {
			wp_send_json_error();
		}

		// mark sync as running.
		update_option( 'eml_delete_synced_files_running', time() );

		// reset counter.
		update_option( 'eml_delete_synced_files_count', 0 );
		update_option( 'eml_delete_synced_files_max', 0 );

		// set initial title.
		update_option( 'eml_delete_synced_files_title', __( 'Deletion of synchronized files starting ...', 'external-files-in-media-library' ) );

		// run the synchronization.
		$this->delete_synced_files( $term_id );

		// mark sync as not running.
		delete_option( 'eml_delete_synced_files_running' );

		// send success.
		wp_send_json_success();
	}

	/**
	 * Return info about running sync via AJAX.
	 *
	 * @return void
	 */
	public function delete_synced_info(): void {
		// check nonce.
		check_ajax_referer( 'efml-deleted-synced-info-nonce', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( 'efml_cap_tools_sync' ) ) {
			return;
		}

		// get the running marker.
		$running = absint( get_option( 'eml_delete_synced_files_running', 0 ) );

		// create the dialog.
		$dialog = array(
			'detail' => array(
				'className' => 'efml',
				'title'     => __( 'Deletion of synchronized files has been executed', 'external-files-in-media-library' ),
				'texts'     => array(
					'<p><strong>' . __( 'The synchronized files of this external source has been deleted from media library.', 'external-files-in-media-library' ) . '</strong></p>',
					'<p>' . __( 'They are still available in the external source and can be reused at any time.', 'external-files-in-media-library' ) . '</p>',
				),
				'buttons'   => array(
					array(
						'action'  => 'location.reload();',
						'variant' => 'primary',
						'text'    => __( 'OK', 'external-files-in-media-library' ),
					),
					array(
						'action'  => 'location.href="' . Helper::get_media_library_url() . '";',
						'variant' => 'secondary',
						'text'    => __( 'Go to media library', 'external-files-in-media-library' ),
					),
				),
			),
		);

		// return sync info.
		wp_send_json(
			array(
				absint( get_option( 'eml_delete_synced_files_count', 0 ) ),
				absint( get_option( 'eml_delete_synced_files_max', 0 ) ),
				$running,
				wp_kses_post( get_option( 'eml_delete_synced_files_title', '' ) ),
				$dialog,
			)
		);
	}

	/**
	 * Return the hooks, which are only used during the synchronization.
	 *
	 * Each entry contains the hook name, the callback, the priority and the count of accepted arguments.
	 *
	 * @return array<int,array{0: string, 1: callable, 2: int, 3: int}>
	 */
	private function get_sync_hooks(): array {
		return array(
			// disable duplicate check during synchronisation.
			array( 'efml_duplicate_check', array( $this, 'disable_duplicate_check' ), 10, 2 ),

			// and get the post_id of the existing file to update it.
			array( 'efml_file_import_attachment', array( $this, 'get_attachment_id' ), 10, 2 ),

			// and mark each file as updated.
			array( 'efml_after_file_save', array( $this, 'mark_as_synced' ), 10, 1 ),

			// add counter handling.
			array( 'efml_file_directory_import_files', array( $this, 'set_url_max_count' ), 10, 2 ),
			array( 'efml_file_directory_import_file_check', array( $this, 'update_url_count' ), 10, 0 ),
			array( 'efml_ftp_directory_import_files', array( $this, 'set_url_max_count' ), 10, 2 ),
			array( 'efml_ftp_directory_import_file_check', array( $this, 'update_url_count' ), 10, 0 ),
			array( 'efml_http_directory_import_files', array( $this, 'set_url_max_count' ), 10, 2 ),
			array( 'efml_http_directory_import_file_check', array( $this, 'update_url_count' ), 10, 0 ),
			array( 'efml_sftp_directory_import_files', array( $this, 'set_url_max_count' ), 10, 2 ),
			array( 'efml_sftp_directory_import_file_check', array( $this, 'update_url_count' ), 10, 0 ),
			array( 'efml_dropbox_directory_import_files', array( $this, 'set_url_max_count' ), 10, 2 ),
			array( 'efml_dropbox_directory_import_file_check', array( $this, 'update_url_count' ), 10, 0 ),
			array( 'efmlgd_google_drive_directory_import_files', array( $this, 'set_url_max_count' ), 10, 2 ),
			array( 'efmlgd_google_drive_directory_import_file_check', array( $this, 'update_url_count' ), 10, 0 ),
			array( 'efmlawss3_directory_import_files', array( $this, 'set_url_max_count' ), 10, 2 ),
			array( 'efmlawss3_directory_import_file_check', array( $this, 'update_url_count' ), 10, 0 ),
			array( 'efmlwd_directory_import_files', array( $this, 'set_url_max_count' ), 10, 2 ),
			array( 'efmlwd_directory_import_file_check', array( $this, 'update_url_count' ), 10, 0 ),
			array( 'efml_before_file_list', array( $this, 'change_process_title' ), 10, 1 ),

			// update the sync title on each file.
			array( 'efml_file_import_before_save', array( $this, 'update_sync_title' ), 10, 1 ),

			// remember subdirectories, which could not be read, so their files are not deleted.
			array( 'efml_subdirectory_skipped', array( $this, 'add_skipped_directory' ), 10, 1 ),

			// keep files, which are listed on the external source, but could not be loaded.
			array( 'efml_listed_file_not_loaded', array( $this, 'keep_file_not_loaded' ), 10, 1 ),
		);
	}

	/**
	 * Disable duplicate check during synchronisation.
	 *
	 * @param bool   $return_value The return value.
	 * @param string $url The used URL.
	 *
	 * @return bool
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function disable_duplicate_check( bool $return_value, string $url ): bool {
		Log::get_instance()->create( __( 'Check for duplicates is disabled during synchronisation.', 'external-files-in-media-library' ), $url, 'info', 2 );
		return true;
	}

	/**
	 * Get and add the attachment ID to the update statement during import.
	 *
	 * @param array<string,mixed> $post_array Given post array for the update.
	 * @param string              $url The given URL.
	 *
	 * @return array<string,mixed>
	 */
	public function get_attachment_id( array $post_array, string $url ): array {
		// get the file object of the given URL.
		$external_file_object = Files::get_instance()->get_file_by_url( $url );

		// bail if no external file object could be found.
		if ( ! $external_file_object ) {
			return $post_array;
		}

		// add the ID.
		$post_array['ID'] = $external_file_object->get_id();

		// keep the data of the attachment, which the import does not set: the update of the attachment would empty
		// them otherwise (e.g. its caption and description or the post it is attached to). WordPress expects slashed texts.
		$post = get_post( $external_file_object->get_id() );
		if ( $post instanceof WP_Post ) {
			$post_array += array(
				'post_excerpt'  => wp_slash( $post->post_excerpt ),
				'post_content'  => wp_slash( $post->post_content ),
				'post_parent'   => $post->post_parent,
				'post_date'     => $post->post_date,
				'post_date_gmt' => $post->post_date_gmt,
				'menu_order'    => $post->menu_order,
			);
		}

		// return resulting array.
		return $post_array;
	}

	/**
	 * Mark as updated.
	 *
	 * @param File $external_file_obj The external file object.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function mark_as_synced( File $external_file_obj ): void {
		// save the time as marker: files with a marker older than the start of the synchronization are deleted at its
		// end (with microseconds, so a synchronization started in the same second as the last one works).
		update_post_meta( $external_file_obj->get_id(), 'eml_synced', sprintf( '%.6F', microtime( true ) ) );
		update_post_meta( $external_file_obj->get_id(), 'eml_synced_time', time() );

		// save its size and time on the external source, to detect changes later.
		if ( '' !== $this->file_state ) {
			update_post_meta( $external_file_obj->get_id(), Sync_Preview::STATE_META, $this->file_state );
		} else {
			delete_post_meta( $external_file_obj->get_id(), Sync_Preview::STATE_META );
		}

		// forget a change, which has not been adopted before.
		delete_post_meta( $external_file_obj->get_id(), Sync_Changed_Files::CHANGE_META );
	}

	/**
	 * Return the hash of the loaded file, if a synchronization is running.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param array<string,mixed> $file_data The data of the loaded file.
	 *
	 * @return string Empty, if no synchronization is running or the file is not loaded.
	 */
	public function get_hash( array $file_data ): string {
		$file = $file_data['tmp-file'] ?? '';
		return $this->hooks_term_id > 0 && is_string( $file ) && is_file( $file ) ? (string) md5_file( $file ) : '';
	}

	/**
	 * Replace the local file of an already synchronized file with the loaded one, if it has been changed on the
	 * external source. Its name and URL are not changed.
	 *
	 * A local file, which has only been changed on this website (e.g. by an image optimizer), is kept.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int                 $attachment_id The ID of the file.
	 * @param array<string,mixed> $file_data     The data of the loaded file.
	 * @param string              $hash          The hash of the loaded file.
	 *
	 * @return int|WP_Error The ID of the file or the error, if it could not be replaced.
	 */
	public function update_local_file( int $attachment_id, array $file_data, string $hash ): int|WP_Error {
		// get the original of the local file.
		$file = wp_get_original_image_path( $attachment_id, true );
		if ( ! $file ) {
			$file = get_attached_file( $attachment_id, true );
		}

		// bail if there is nothing to replace.
		if ( '' === $hash || ! $file || ! is_file( $file ) || ! Files::get_instance()->get_file( $attachment_id )->is_locally_saved() ) {
			return $attachment_id;
		}

		// bail if the file has not been changed on the external source.
		if ( ! $this->is_local_file_outdated( $attachment_id, $file_data, $hash ) || md5_file( $file ) === $hash ) {
			return $attachment_id;
		}

		// save the loaded file with the checks of WordPress at the same place.
		$set_directory = static function ( array $directory ) use ( $file ): array {
			$directory['path'] = dirname( $file );
			return $directory;
		};
		$set_name      = static function () use ( $file ): string {
			return wp_basename( $file );
		};
		$upload        = array(
			'name'     => wp_basename( $file ),
			'type'     => (string) $file_data['mime-type'],
			'tmp_name' => (string) $file_data['tmp-file'],
			'error'    => 0,
			'size'     => absint( $file_data['filesize'] ),
		);
		add_filter( 'upload_dir', $set_directory, PHP_INT_MAX );
		add_filter( 'wp_unique_filename', $set_name, PHP_INT_MAX );
		try {
			$result = wp_handle_sideload( $upload, array( 'test_form' => false ) );
		} finally {
			remove_filter( 'upload_dir', $set_directory, PHP_INT_MAX );
			remove_filter( 'wp_unique_filename', $set_name, PHP_INT_MAX );
		}

		// bail on errors: the existing file is kept.
		if ( isset( $result['error'] ) ) {
			return new WP_Error( 'upload_error', (string) $result['error'] );
		}

		// keep the former sizes of an image, as they could be used in contents: they are deleted together with the file.
		$metadata = wp_get_attachment_metadata( $attachment_id, true );
		$sizes    = is_array( $metadata ) && ! empty( $metadata['sizes'] ) ? $metadata['sizes'] : array();
		$file     = $result['file'];
		update_attached_file( $attachment_id, $file );
		$metadata = wp_generate_attachment_metadata( $attachment_id, $file );
		wp_update_attachment_metadata( $attachment_id, $metadata );
		$used_files = array_column( is_array( $metadata['sizes'] ?? null ) ? $metadata['sizes'] : array(), 'file' );
		$backups    = get_post_meta( $attachment_id, '_wp_attachment_backup_sizes', true );
		$backups    = is_array( $backups ) ? $backups : array();
		foreach ( $sizes as $name => $size ) {
			if ( ! empty( $size['file'] ) && ! in_array( $size['file'], array_merge( $used_files, array_column( $backups, 'file' ) ), true ) ) {
				$backups[ $name . '-' . substr( $hash, 0, 12 ) ] = $size;
			}
		}
		if ( ! empty( $backups ) ) {
			update_post_meta( $attachment_id, '_wp_attachment_backup_sizes', $backups );
		}

		// log this event.
		Log::get_instance()->create( __( 'The local file has been replaced by the changed file of the external source.', 'external-files-in-media-library' ), (string) $file_data['url'], 'success', 1 );

		// return the ID.
		return $attachment_id;
	}

	/**
	 * Return whether the file on the external source has been changed since the local file has been created from it.
	 *
	 * @param int                 $attachment_id The ID of the file.
	 * @param array<string,mixed> $file_data     The data of the loaded file.
	 * @param string              $hash          The hash of the loaded file.
	 *
	 * @return bool
	 */
	private function is_local_file_outdated( int $attachment_id, array $file_data, string $hash ): bool {
		// the user wants to load all files again.
		$selection = Sync_Preview::get_instance()->get_running_selection( $this->hooks_term_id );
		if ( ! is_null( $selection ) && in_array( 'unchanged', $selection['changes'], true ) ) {
			return true;
		}

		// compare it with the file of the last synchronization.
		$saved_hash = (string) get_post_meta( $attachment_id, self::HASH_META, true );
		if ( '' !== $saved_hash ) {
			return $saved_hash !== $hash;
		}

		// files, which have been synchronized before version 7.0.0, have no hash: use their time.
		$synced_time = absint( get_post_meta( $attachment_id, 'eml_synced_time', true ) );
		$time        = absint( explode( '|', $this->file_state )[1] ?? 0 );
		if ( 0 === $time ) {
			$time = absint( $file_data['last-modified'] ?? 0 );
		}
		return $synced_time > 0 && $time > $synced_time;
	}

	/**
	 * Set the state of the file, which is synchronized next (see Sync_Preview::get_state()).
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param string $state The state, empty if it is not known.
	 *
	 * @return void
	 */
	public function set_file_state( string $state ): void {
		$this->file_state = $state;
	}

	/**
	 * Save the marker of a synchronized file with the actual time, if it is saved as "1" (e.g. by an extension of a
	 * service, which marks unchanged files, that it skips, as synchronized like versions before 6.2.0 did it).
	 *
	 * Files with a marker older than the start of the synchronization are deleted at its end, so a marker "1" saved
	 * during the synchronization would delete the file.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param mixed $value The value of the marker.
	 *
	 * @return mixed
	 */
	public function sanitize_sync_marker( mixed $value ): mixed {
		// bail if this is not the marker of older versions.
		if ( ! in_array( $value, array( 1, '1', true ), true ) ) {
			return $value;
		}

		// return the actual time.
		return sprintf( '%.6F', microtime( true ) );
	}

	/**
	 * Keep the existing file of the given URL, which is listed on the external source, but could not be loaded during
	 * this synchronization (e.g. as its server answers with an error for a moment).
	 *
	 * It is marked as synchronized, so it is not deleted after the synchronization as if it would not exist anymore.
	 * Files, whose import has been prevented on purpose (e.g. by the limits of the file size or of the file types),
	 * are not kept: they are not part of the synchronization anymore.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param string $url     The URL of the file.
	 * @param int    $term_id The ID of the synchronized external source (0 for the one of the actual synchronization).
	 *
	 * @return void
	 */
	public function keep_file_not_loaded( string $url, int $term_id = 0 ): void {
		// bail if the import of this file has been prevented on purpose.
		if ( Import::get_instance()->is_file_prevented( $url ) ) {
			return;
		}

		// get the existing file of this URL.
		$external_file_obj = Files::get_instance()->get_file_by_url( $url );

		// bail if it does not exist.
		if ( ! $external_file_obj instanceof File || ! $external_file_obj->is_valid() ) {
			return;
		}

		// bail if it does not belong to the synchronized external source.
		$term_id = $term_id > 0 ? $term_id : $this->hooks_term_id;
		if ( $term_id <= 0 || ! has_term( $term_id, Taxonomy::get_instance()->get_name(), $external_file_obj->get_id() ) ) {
			return;
		}

		// mark it as synchronized (without the time of the synchronization, as it has not been updated).
		update_post_meta( $external_file_obj->get_id(), 'eml_synced', sprintf( '%.6F', microtime( true ) ) );

		// log this event.
		Log::get_instance()->create( __( 'The file could not be loaded during the synchronization. It is kept, as it is still listed on the external source.', 'external-files-in-media-library' ), $url, 'info', 1 );
	}

	/**
	 * Show sync info (date-time) for files, which has been synced.
	 *
	 * @param File $external_file_obj The external file object.
	 *
	 * @return void
	 */
	public function show_sync_info( File $external_file_obj ): void {
		// get sync marker.
		$sync_marker = absint( get_post_meta( $external_file_obj->get_id(), 'eml_synced_time', true ) );

		// bail if marker ist not set.
		if ( 0 === $sync_marker ) {
			return;
		}

		// show info about sync time.
		?>
		<li><span class="dashicons dashicons-clock"></span> <?php echo esc_html__( 'Last synchronized:', 'external-files-in-media-library' ); ?><br><code><?php echo esc_html( Helper::get_format_date_time( gmdate( 'Y-m-d H:i', $sync_marker ) ) ); ?></code></li>
		<?php
	}

	/**
	 * Show sync info in info dialog for single file.
	 *
	 * @param array<string,mixed> $dialog The dialog.
	 * @param File                $external_file_obj The file object.
	 *
	 * @return array<string,mixed>
	 */
	public function show_sync_info_in_dialog( array $dialog, File $external_file_obj ): array {
		// get sync marker.
		$sync_marker = absint( get_post_meta( $external_file_obj->get_id(), 'eml_synced_time', true ) );

		// bail if marker ist not set.
		if ( 0 === $sync_marker ) {
			return $dialog;
		}

		// add infos in the dialog.
		$dialog['texts'][] = '<p><strong>' . esc_html__( 'Last synchronized:', 'external-files-in-media-library' ) . '</strong> ' . esc_html( Helper::get_format_date_time( gmdate( 'Y-m-d H:i', $sync_marker ) ) ) . '</p>';

		// return resulting dialog.
		return $dialog;
	}

	/**
	 * Update the URL count during sync.
	 *
	 * @return void
	 */
	public function update_url_count(): void {
		update_option( 'eml_sync_url_count', absint( get_option( 'eml_sync_url_count', 0 ) ) + 1 );
	}

	/**
	 * Set new max value during sync.
	 *
	 * @param string              $url The used URL.
	 * @param array<string,mixed> $matches The list of matches on this URL.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function set_url_max_count( string $url, array $matches ): void {
		update_option( 'eml_sync_url_max', absint( get_option( 'eml_sync_url_max' ) + count( $matches ) ) );
	}

	/**
	 * Update the process title.
	 *
	 * @return void
	 */
	public function change_process_title(): void {
		update_option( 'eml_sync_title', __( 'Sync of files running ...', 'external-files-in-media-library' ) );
	}

	/**
	 * Show info about a synced file in media files table.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return void
	 */
	public function show_sync_info_in_table( int $attachment_id ): void {
		// get synced term by given attachment ID.
		$term = Files::get_instance()->get_term_by_attachment_id( $attachment_id );

		// bail if term could not be loaded.
		if ( ! $term instanceof WP_Term ) {
			return;
		}

		// get sync marker.
		$sync_marker = absint( get_post_meta( $attachment_id, 'eml_synced_time', true ) );

		// create URL.
		$url = add_query_arg(
			array(
				'taxonomy'  => Taxonomy::get_instance()->get_name(),
				'post_type' => 'attachment',
				's'         => $term->name,
			),
			get_admin_url() . 'edit-tags.php'
		);

		// create the title-attribute.
		/* translators: %1$s will be replaced by a date-time, %2$s by a URL. */
		$title = sprintf( __( 'Last synchronized at %1$s from %2$s', 'external-files-in-media-library' ), Helper::get_format_date_time( gmdate( 'Y-m-d H:i', $sync_marker ) ), $term->name );

		// mark the file, if its deletion is prevented: the checkbox for the bulk actions in its row is hidden via CSS
		// (see admin/style.css).
		$classes = 'dashicons dashicons-clock';
		if ( $this->is_protected_from_deletion( $attachment_id ) ) {
			$classes .= ' efml-sync-protected';
		}

		// show info about sync time.
		?>
		<a class="<?php echo esc_attr( $classes ); ?>" href="<?php echo esc_url( $url ); ?>" title="<?php echo esc_attr( $title ); ?>"></a>
		<?php
	}

	/**
	 * Add CSS class to mark synced files on edit screen.
	 *
	 * @param string $classes List of classes as string.
	 *
	 * @return string
	 */
	public function add_sync_marker_on_edit_page( string $classes ): string {
		global $pagenow;

		// bail if we are not in post.php.
		if ( 'post.php' !== $pagenow ) {
			return $classes;
		}

		// get the post ID.
		$post_id = absint( Request::get( INPUT_GET, 'post', FILTER_SANITIZE_NUMBER_INT ) );

		// bail if post ID is not given.
		if ( 0 === $post_id ) {
			return $classes;
		}

		// get sync marker.
		$sync_marker = absint( get_post_meta( $post_id, 'eml_synced_time', true ) );

		// bail if marker ist not set.
		if ( 0 === $sync_marker ) {
			return $classes;
		}

		// add a class to mark this file as synced.
		$classes .= ' eml-file-synced';

		// return the list of classes.
		return $classes;
	}

	/**
	 * Remove the delete action for synced files.
	 *
	 * @param array<string,string> $actions List of actions.
	 * @param WP_Post              $post The post object of the file.
	 *
	 * @return array<string,string>
	 */
	public function remove_delete_action( array $actions, WP_Post $post ): array {
		// bail if setting is disabled.
		if ( 1 !== absint( get_option( 'eml_sync_delete_file_on_archive_deletion' ) ) ) {
			return $actions;
		}

		// get sync marker.
		$sync_marker = absint( get_post_meta( $post->ID, 'eml_synced_time', true ) );

		// bail if marker ist not set.
		if ( 0 === $sync_marker ) {
			return $actions;
		}

		// bail if delete action does not exist.
		if ( ! isset( $actions['delete'] ) ) {
			return $actions;
		}

		// bail if the deletion of this synchronized file is allowed.
		if ( ! $this->is_deletion_prevented( $post ) ) {
			return $actions;
		}

		// remove the delete action.
		unset( $actions['delete'] );

		// return resulting actions.
		return $actions;
	}

	/**
	 * Prevent deletion of synced files.
	 *
	 * @param WP_Post|false|null $delete The marker whether the file should be deleted.
	 * @param WP_Post            $post The post object of the file.
	 *
	 * @return WP_Post|false|null
	 */
	public function prevent_deletion( WP_Post|false|null $delete, WP_Post $post ): WP_Post|false|null {
		// bail if we are running the plugin deinstallation.
		if ( defined( 'EFML_DEINSTALLATION_RUNNING' ) ) {
			return $delete;
		}

		// the deletion of the synchronized files together with their external source removes this filter during the
		// deletion (see delete_synced_files()): no parameter of the request allows it, as any request could contain it.

		// bail if this file is not protected.
		if ( ! $this->is_protected_from_deletion( $post->ID ) ) {
			return $delete;
		}

		// prevent the deletion.
		return false;
	}

	/**
	 * Return whether the deletion of the given file in the media library is prevented, as it is a synchronized file.
	 *
	 * Used for the deletion and for the marker in the media library, so the hidden checkbox matches the protection.
	 *
	 * @param int $attachment_id The ID of the attachment.
	 *
	 * @return bool
	 */
	public function is_protected_from_deletion( int $attachment_id ): bool {
		// bail if setting is disabled.
		if ( 1 !== absint( get_option( 'eml_sync_delete_file_on_archive_deletion' ) ) ) {
			return false;
		}

		// bail if the sync marker is not set.
		if ( 0 === absint( get_post_meta( $attachment_id, 'eml_synced_time', true ) ) ) {
			return false;
		}

		// get the post.
		$post = get_post( $attachment_id );

		// bail if it could not be loaded.
		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		// return whether the deletion of this synchronized file is prevented.
		return $this->is_deletion_prevented( $post );
	}

	/**
	 * Return whether the deletion of a synchronized file is prevented via the filter "efml_sync_prevent_deletion".
	 *
	 * @param WP_Post $post The attachment.
	 *
	 * @return bool
	 */
	private function is_deletion_prevented( WP_Post $post ): bool {
		$prevent = true;

		/**
		 * Filter whether the deletion of a synchronized file in the media library is prevented.
		 *
		 * It is only prevented if the option "Delete synchronized files" is enabled.
		 *
		 * @since 6.1.0 Available since 6.1.0.
		 * @param bool $prevent True to prevent the deletion.
		 * @param WP_Post $post The attachment.
		 *
		 * @noinspection PhpConditionAlreadyCheckedInspection
		 */
		return (bool) apply_filters( 'efml_sync_prevent_deletion', $prevent, $post );
	}

	/**
	 * Delete all synced files from media library if the assigned archive term is deleted.
	 *
	 * @param int    $term_id The term ID to delete.
	 * @param string $taxonomy The taxonomy.
	 *
	 * @return void
	 */
	public function delete_synced_files_on_term_deletion( int $term_id, string $taxonomy ): void {
		// bail if this is not our archive taxonomy.
		if ( Taxonomy::get_instance()->get_name() !== $taxonomy ) {
			return;
		}

		// bail if setting is disabled.
		if ( 1 !== absint( get_option( 'eml_sync_delete_file_on_archive_deletion' ) ) ) {
			return;
		}

		// get the term.
		$term = get_term( $term_id, $taxonomy );

		// bail if term could not be loaded.
		if ( ! $term instanceof WP_Term ) {
			return;
		}

		/**
		 * Allow to add additional tasks before sync is running.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param int $term_id The used term ID.
		 */
		do_action( 'efml_before_deleting_synced_files', $term_id );

		try {
			// get the type name.
			$type = get_term_meta( $term_id, 'type', true );

			// get the listing object by this name.
			$listing_obj = Directory_Listings::get_instance()->get_directory_listing_object_by_name( $type );

			// bail if listing object could not be found.
			if ( ! $listing_obj ) {
				return;
			}

			// delete them.
			$this->delete_synced_files( $term_id );
		} finally {
			/**
			 * Run tasks after the synchronized files of an external source have been deleted with it.
			 *
			 * @since 6.1.0 Available since 6.1.0.
			 * @param int $term_id The used term ID.
			 */
			do_action( 'efml_after_deleting_synced_files', $term_id );
		}
	}

	/**
	 * Delete the synced files of a given term.
	 *
	 * @param int $term_id The term ID.
	 *
	 * @return void
	 */
	public function delete_synced_files( int $term_id ): void {
		// remove the prevent-deletion for this moment.
		$prevent_deletion_priority = has_filter( 'pre_delete_attachment', array( $this, 'prevent_deletion' ) );
		remove_filter( 'pre_delete_attachment', array( $this, 'prevent_deletion' ) );

		// remove all synced files from this URL.
		foreach ( $this->get_synced_files_by_term( $term_id ) as $post_id ) {
			// get the file name.
			$post      = get_post( $post_id );
			$file_name = $post instanceof \WP_Post ? $post->post_name : '';

			// do not update the progress, if "post_name" could not be loaded.
			if ( '' !== $file_name ) {
				// update the title in AJAX progress modal.
				/* translators: %1$s will be replaced by a file name. */
				update_option( 'eml_delete_synced_files_title', sprintf( __( 'Deletion of synchronized file %1$s ...', 'external-files-in-media-library' ), $file_name ) );
			}

			// delete the file.
			wp_delete_attachment( $post_id, true );
		}

		// add the prevent-deletion again, if it was used before.
		if ( false !== $prevent_deletion_priority ) {
			add_filter( 'pre_delete_attachment', array( $this, 'prevent_deletion' ), absint( $prevent_deletion_priority ), 2 );
		}
	}

	/**
	 * Delete schedule if term is deleted.
	 *
	 * @param int    $term_id  The term ID to delete.
	 * @param string $taxonomy The taxonomy.
	 *
	 * @return void
	 */
	public function delete_schedule( int $term_id, string $taxonomy ): void {
		// bail if this is not our archive taxonomy.
		if ( Taxonomy::get_instance()->get_name() !== $taxonomy ) {
			return;
		}

		// get the sync schedule object for this term_id.
		$sync_schedule_obj = $this->get_schedule_by_term_id( $term_id );

		// bail if none has been found.
		if ( ! $sync_schedule_obj ) {
			return;
		}

		// delete it.
		$sync_schedule_obj->delete();
	}

	/**
	 * Return the schedule object by its term ID.
	 *
	 * @param int $term_id The term ID.
	 *
	 * @return Schedules\Synchronization|false
	 */
	public function get_schedule_by_term_id( int $term_id ): Schedules\Synchronization|false {
		// loop through all timestamps of the cron system.
		foreach ( _get_cron_array() as $hooks ) {
			// bail if no sync event exists on this timestamp.
			if ( ! isset( $hooks['eml_sync'] ) ) {
				continue;
			}

			// loop through each event of our sync hook on this timestamp.
			foreach ( $hooks['eml_sync'] as $event ) {
				// bail if no term_id is set.
				if ( ! isset( $event['args']['term_id'] ) ) {
					continue;
				}

				// bail if term_id does not match.
				if ( absint( $event['args']['term_id'] ) !== $term_id ) {
					continue;
				}

				// get schedule object.
				$schedule_obj = new Schedules\Synchronization();

				// set the args.
				$schedule_obj->set_args( $event['args'] );

				// set interval.
				$schedule_obj->set_interval( Helper::get_interval_by_time( absint( $event['interval'] ?? 0 ) ) );

				// return this object.
				return $schedule_obj;
			}
		}

		// return false if no schedule object has been found.
		return false;
	}

	/**
	 * Run after new external directory has been added.
	 *
	 * @param int $term_id The ID of the newly created term.
	 *
	 * @return void
	 */
	public function added_new_directory( int $term_id ): void {
		// bail if this is not enabled.
		if ( 1 !== absint( get_option( 'eml_sync_set_automatic' ) ) ) {
			return;
		}

		// add the schedule.
		$this->add_schedule( $term_id );
	}

	/**
	 * Add a schedule after a new archive term has been created, if this is enabled, or via request.
	 *
	 * @param int $term_id The ID of the term.
	 *
	 * @return void
	 */
	private function add_schedule( int $term_id ): void {
		// get the interval to set.
		$interval = get_term_meta( $term_id, 'interval', true );
		if ( empty( $interval ) || ! is_string( $interval ) ) {
			update_term_meta( $term_id, 'interval', 'efml_hourly' );
			$interval = 'efml_hourly';
		}

		// get the schedule object.
		$schedule_obj = new Schedules\Synchronization();

		// set the arguments.
		$schedule_obj->set_args(
			array(
				'term_id' => $term_id,
				'method'  => (string) get_term_meta( $term_id, 'type', true ),
				'user_id' => absint( get_term_meta( $term_id, 'user_id', true ) ),
			)
		);

		// set the interval.
		$schedule_obj->set_interval( $interval );

		// install it.
		if ( $schedule_obj->install() ) {
			// save the state so it survives a deactivation of the plugin.
			update_term_meta( $term_id, 'sync', 1 );
		}
	}

	/**
	 * Add the schedule object for synchronization.
	 *
	 * @param array<int,string> $schedule_obj List of schedule objects.
	 *
	 * @return array<int,string>
	 */
	public function add_schedule_obj( array $schedule_obj ): array {
		$schedule_obj[] = '\ExternalFilesInMediaLibrary\Plugin\Schedules\Synchronization';
		return $schedule_obj;
	}

	/**
	 * Sanitize the interval setting.
	 *
	 * @param string|null $value The given value.
	 *
	 * @return string
	 */
	public function sanitize_interval_setting( null|string $value ): string {
		// get option.
		$option = str_replace( 'sanitize_option_', '', (string) current_filter() );

		// bail if value is empty.
		if ( empty( $value ) ) {
			add_settings_error( $option, $option, __( 'An interval has to be set.', 'external-files-in-media-library' ) );
			return '';
		}

		// bail if value is 'eml_disable_check'.
		if ( 'eml_disable_check' === $value ) {
			return $value;
		}

		// check if the given interval exists.
		$intervals = wp_get_schedules();
		if ( empty( $intervals[ $value ] ) ) {
			/* translators: %1$s will be replaced by the name of the used interval */
			add_settings_error( $option, $option, sprintf( __( 'The given interval %1$s does not exist.', 'external-files-in-media-library' ), esc_html( $value ) ) );

			// return the actual saved value to not save the not existing interval.
			return (string) get_option( $option, '' );
		}

		// return the value.
		return $value;
	}

	/**
	 * Change sync state via AJAX.
	 *
	 * @return void
	 */
	public function sync_state_change_via_ajax(): void {
		// check nonce.
		check_ajax_referer( 'efml-sync-state-nonce', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( 'efml_cap_tools_sync' ) ) {
			return;
		}

		// get term ID.
		$term_id = absint( Request::get( INPUT_POST, 'term_id', FILTER_SANITIZE_NUMBER_INT ) );

		// bail if term ID is not given or the actual user is not allowed to use this external source.
		if ( 0 === $term_id || ! Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term_id ) ) {
			wp_send_json_error();
		}

		// get the new state.
		$state = absint( Request::get( INPUT_POST, 'state', FILTER_SANITIZE_NUMBER_INT ) );

		// set new state.
		$this->set_state( absint( $term_id ), $state );

		// send ok.
		wp_send_json_success();
	}

	/**
	 * Delete synced files via request.
	 *
	 * @return void
	 */
	public function delete_synced_file_via_request(): void {
		// check referer.
		check_admin_referer( 'efml-deleted-synced-files', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( 'efml_cap_tools_sync' ) ) {
			return;
		}

		// get the term ID from request.
		$term_id = absint( Request::get( INPUT_GET, 'term', FILTER_SANITIZE_NUMBER_INT ) );

		// get referer.
		$referer = wp_get_referer();

		// if referer is false, set empty string.
		if ( ! $referer ) {
			$referer = '';
		}

		// bail if no term is given or the actual user is not allowed to use this external source.
		if ( 0 === $term_id || ! Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term_id ) ) {
			wp_safe_redirect( $referer );
			exit;
		}

		// delete them.
		$this->delete_synced_files( $term_id );

		// return the user.
		wp_safe_redirect( $referer );
		exit;
	}

	/**
	 * Return list of all files, which are assigned to a given term.
	 *
	 * @param int $term_id The term to filter.
	 *
	 * @return array<int,int>
	 */
	private function get_synced_files_by_term( int $term_id ): array {
		// get all files, which are assigned to this term_id.
		$query  = array(
			'post_type'      => 'attachment',
			'post_status'    => array( 'inherit', 'trash' ),
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filter for additional data.
				'relation' => 'AND',
				array(
					'key'     => EFML_POST_META_URL,
					'compare' => 'EXISTS',
				),
				array(
					'key'     => 'eml_synced_time',
					'compare' => 'EXISTS',
				),
			),
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filter for term.
				array(
					'taxonomy' => Taxonomy::get_instance()->get_name(),
					'field'    => 'term_id',
					'terms'    => $term_id,
				),
			),
			'posts_per_page' => -1,
			'fields'         => 'ids',
		);
		$result = new WP_Query( $query );

		// bail on no results.
		if ( 0 === $result->found_posts ) {
			return array();
		}

		// fill the list.
		$list = array();
		foreach ( $result->get_posts() as $post_id ) {
			$post_id = absint( $post_id );

			// add to the list.
			$list[] = $post_id;
		}

		// return the resulting list of files.
		return $list;
	}

	/**
	 * Update the synchronization title.
	 *
	 * @param string $url The actual processed URL.
	 *
	 * @return void
	 */
	public function update_sync_title( string $url ): void {
		/* translators: %1$s will be replaced by a URL. */
		update_option( 'eml_sync_title', sprintf( __( 'Synchronize URL %1$s ..', 'external-files-in-media-library' ), $url ) );
	}

	/**
	 * Remove the delete action from settings if files are synced.
	 *
	 * @param array<string,string> $actions List of action.
	 * @param WP_Term              $term The requested "WP_Term" object.
	 *
	 * @return array<string,string>
	 */
	public function remove_listing_delete_action( array $actions, WP_Term $term ): array {
		// bail if delete option is not set.
		if ( ! isset( $actions['delete'] ) ) {
			return $actions;
		}

		// bail if no files are synced.
		if ( 0 === count( $this->get_synced_files_by_term( $term->term_id ) ) ) {
			return $actions;
		}

		// delete the action.
		unset( $actions['delete'] );

		// return the list of actions.
		return $actions;
	}

	/**
	 * Show description for synchronisation.
	 *
	 * @return void
	 */
	public function sync_description(): void {
		/* translators: %1$s will be replaced by a URL. */
		echo '<p><strong>' . esc_html__( 'Get your files from this external source and have them updated automatically.', 'external-files-in-media-library' ) . '</strong> ' . esc_html__( 'Synchronization detects new files in the external sources at the configured interval and imports them as external files according to the settings.', 'external-files-in-media-library' ) . ' ' . wp_kses_post( sprintf( __( 'Choose the source of these files from <a href="%1$s">in your external sources</a>.', 'external-files-in-media-library' ), Directory_Listing::get_instance()->get_listing_url() ) ) . ' ' . wp_kses_post( sprintf( __( 'Set permissions to use these options <a href="%1$s">here</a>.', 'external-files-in-media-library' ), \ExternalFilesInMediaLibrary\Plugin\Settings::get_instance()->get_url( 'eml_permissions' ) ) ) . '</p>';
	}

	/**
	 * Set the sync state for a given term and configure the schedule accordingly.
	 *
	 * @param int $term_id The term ID.
	 * @param int $state The state.
	 *
	 * @return void
	 */
	public function set_state( int $term_id, int $state ): void {
		if ( 1 === $state ) {
			// save the state so it survives a deactivation of the plugin.
			update_term_meta( $term_id, 'sync', 1 );

			// add the schedule.
			$this->add_schedule( $term_id );
		} else {
			// save the state.
			update_term_meta( $term_id, 'sync', 0 );

			// get the schedule object.
			$schedule_obj = $this->get_schedule_by_term_id( $term_id );
			if ( $schedule_obj instanceof Schedules\Synchronization ) {
				$schedule_obj->delete();
			}
		}
	}

	/**
	 * Return whether a synchronization is running at this moment.
	 *
	 * This is the case if the synchronization of an external source has been started, but is not finished yet.
	 *
	 * @return bool
	 */
	public function is_running(): bool {
		return did_action( 'efml_before_sync' ) > did_action( 'efml_after_sync' );
	}

	/**
	 * Return the object title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Synchronisation of files', 'external-files-in-media-library' );
	}

	/**
	 * Return whether is extension require a capability to use it.
	 *
	 * @return bool
	 */
	public function has_capability(): bool {
		return true;
	}

	/**
	 * Return the default roles with capability for this object.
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
		return __( 'Choose the roles that should be allowed to configure the synchronize files from external sources. This does not influence the automatic synchronisation of files from external sources.', 'external-files-in-media-library' );
	}

	/**
	 * Return whether this tool is in use.
	 *
	 * @return bool
	 */
	public function is_in_use(): bool {
		// bail with false if synchronization is disabled.
		if ( 1 !== absint( get_option( 'eml_sync' ) ) ) {
			return false;
		}

		// get list of external sources.
		$external_sources = $this->get_sync_terms();

		// return result depending on terms for sync.
		return ! empty( $external_sources );
	}

	/**
	 * Return list of terms, which are enabled for sync.
	 *
	 * @return array<int,int>
	 */
	public function get_sync_terms(): array {
		// get the terms with enable sync.
		$query = array(
			'taxonomy'   => Taxonomy::get_instance()->get_name(),
			'hide_empty' => false,
			'count'      => false,
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filter for additional data.
				array(
					'key'   => 'sync',
					'value' => 1,
				),
			),
			'fields'     => 'ids',
		);
		$terms = new WP_Term_Query( $query );

		// bail on no results.
		if ( empty( $terms->terms ) ) {
			return array();
		}

		// create the list.
		$list = array();

		// add each "WP_Term" to the list.
		foreach ( $terms->terms as $term_id ) {
			$list[] = absint( $term_id );
		}

		// return resulting list.
		return $list;
	}

	/**
	 * Run tasks to disable this tool.
	 *
	 * @return void
	 */
	public function disable(): void {
		update_option( 'eml_sync', 0 );
		parent::disable();
	}

	/**
	 * Add a custom endpoint for site health.
	 *
	 * @param array<int,array<string,mixed>> $endpoints List of endpoints.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function add_site_health_endpoint( array $endpoints ): array {
		// add the endpoint.
		$endpoints[] = array(
			'label'     => __( 'Synchronisation', 'external-files-in-media-library' ),
			'namespace' => 'efml/v1',
			'route'     => '/sync/',
			'callback'  => array( $this, 'check_cron' ),
			'args'      => array(),
		);

		// return the resulting list of endpoints.
		return $endpoints;
	}

	/**
	 * Return result after checking cronjob-states.
	 *
	 * @return array<string,mixed>
	 * @noinspection PhpUnused
	 */
	public function check_cron(): array {
		// define default results.
		$result = array(
			'label'       => __( 'Synchronisation Cron Check', 'external-files-in-media-library' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'External Files in Media Library', 'external-files-in-media-library' ),
				'color' => 'gray',
			),
			'description' => __( 'We use a cronjob to synchronisation the external files with your media library.<br><strong>All ok with the cronjob!</strong>', 'external-files-in-media-library' ),
			'actions'     => '',
			'test'        => 'efml_test_sync_cron',
		);

		// collect the missing cronjobs.
		$missing_cronjobs = array();

		// collect missing runs of cronjobs.
		$no_run_cronjobs = array();

		// get all external sources with enabled sync and check their cronjobs.
		foreach ( $this->get_sync_terms() as $term_id ) {
			// get the schedule object for this term.
			$schedule_obj = $this->get_schedule_by_term_id( $term_id );

			// bail if object could not be loaded.
			if ( ! $schedule_obj instanceof Schedules_Base ) {
				// add this cronjob to the list of missing cronjobs.
				$missing_cronjobs[] = $term_id;

				// do nothing more.
				continue;
			}

			// get its event.
			$event = $schedule_obj->get_event();

			// bail if event could be loaded.
			if ( is_object( $event ) ) {
				// check its time.
				if ( $event->timestamp < time() ) { // @phpstan-ignore property.notFound
					$no_run_cronjobs[] = $term_id;
				}

				// do nothing more.
				continue;
			}

			// add this cronjob to the list of missing cronjobs.
			$missing_cronjobs[] = $term_id;
		}

		// if any event does not exist => show error.
		if ( ! empty( $missing_cronjobs ) ) {
			$url                   = add_query_arg(
				array(
					'action' => 'efml_create_sync_cron',
					'nonce'  => wp_create_nonce( 'efml-create-sync-schedule' ),
				),
				get_admin_url() . 'admin.php'
			);
			$result['status']      = 'recommended';
			$result['description'] = __( 'Cronjob to synchronise your external files with the media library does not exist!', 'external-files-in-media-library' );
			$result['actions']     = '<p><a href="' . $url . '" class="button button-primary">' . __( 'Recreate the cronjob', 'external-files-in-media-library' ) . '</a></p>';

			// return this result.
			return $result;
		}

		// if any scheduled event was not run, show hint.
		if ( ! empty( $no_run_cronjobs ) ) { // @phpstan-ignore property.notFound
			$result['status']      = 'recommended';
			$result['description'] = __( 'Cronjob to synchronise your external files with the media library should have been run, but was not executed!<br><strong>Please check the cron-system of your WordPress-installation.</strong>', 'external-files-in-media-library' );

			// return this result.
			return $result;
		}

		// return result.
		return $result;
	}

	/**
	 * Add the availability cron by request.
	 *
	 * @return void
	 */
	public function add_cron_by_request(): void {
		// check nonce.
		check_admin_referer( 'efml-create-sync-schedule', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( 'efml_cap_tools_sync' ) ) {
			return;
		}

		// get all external sources with enabled sync and check their cronjobs.
		foreach ( $this->get_sync_terms() as $term_id ) {
			$this->add_schedule( $term_id );
		}

		// forward user.
		wp_safe_redirect( (string) wp_get_referer() );
	}

	/**
	 * Return the "not supported" hint for table-view.
	 *
	 * @param object|false $listing_obj The used service object.
	 *
	 * @return string
	 */
	private function get_not_supported_hint( object|false $listing_obj ): string {
		// bail if object is not given.
		if ( ! $listing_obj ) {
			return '';
		}

		// bail if object is not an "Extension_Base" object.
		if ( ! method_exists( $listing_obj, 'get_label' ) ) {
			return __( 'Not supported', 'external-files-in-media-library' );
		}

		// create the dialog for sync now.
		$dialog = $this->get_not_supported_dialog( $listing_obj->get_label() );
		return '<span class="easy-dialog-for-wordpress" data-dialog="' . esc_attr( Helper::get_json( $dialog ) ) . '" title="' . esc_attr__( 'Not supported', 'external-files-in-media-library' ) . '"><span class="dashicons dashicons-editor-help"></span></span>';
	}

	/**
	 * Return the dialog, which explains that a service does not support the synchronization.
	 *
	 * @param string $label The label of the service.
	 *
	 * @return array<string,mixed>
	 */
	private function get_not_supported_dialog( string $label ): array {
		return array(
			'className' => 'efml',
			'title'     => __( 'Synchronisation not supported', 'external-files-in-media-library' ),
			'texts'     => array(
				/* translators: %1$s will be replaced by a title. */
				'<p>' . sprintf( __( 'Synchronisation for %1$s is not supported.', 'external-files-in-media-library' ), $label ) . '</p>',
				/* translators: %1$s will be replaced by a URL. */
				'<p>' . sprintf( __( 'If you have any questions, please feel free to ask them <a href="%1$s" target="_blank">in our support forum%2$s</a>.', 'external-files-in-media-library' ), Helper::get_plugin_support_url(), Helper::get_a11n_window_hint() ) . '</p>',
			),
			'buttons'   => array(
				array(
					'action'  => 'closeDialog();',
					'variant' => 'primary',
					'text'    => __( 'OK', 'external-files-in-media-library' ),
				),
			),
		);
	}

	/**
	 * Return the "not enabled" hint for table-view.
	 *
	 * @param object|false $listing_obj The used service object.
	 *
	 * @return string
	 */
	private function get_not_enabled_hint( object|false $listing_obj ): string {
		// bail if object is not an "Extension_Base" object.
		if ( ! $listing_obj instanceof Service_Base ) {
			return '';
		}

		// create the dialog for sync now.
		$dialog = $this->get_not_enabled_dialog( $listing_obj );
		return '<span class="easy-dialog-for-wordpress" data-dialog="' . esc_attr( Helper::get_json( $dialog ) ) . '" title="' . esc_attr__( 'Not enabled', 'external-files-in-media-library' ) . '"><span class="dashicons dashicons-editor-help"></span></span>';
	}

	/**
	 * Return the dialog, which explains that a service is not available for the synchronization.
	 *
	 * @param Service_Base $listing_obj The service.
	 *
	 * @return array<string,mixed>
	 */
	private function get_not_enabled_dialog( Service_Base $listing_obj ): array {
		return array(
			'className' => 'efml',
			/* translators: %1$s will be replaced by a title. */
			'title'     => sprintf( __( '%1$s is not enabled', 'external-files-in-media-library' ), $listing_obj->get_label() ),
			'texts'     => array(
				/* translators: %1$s will be replaced by a title. */
				'<p>' . sprintf( __( 'Synchronisation for %1$s cannot be run as the service is not available.', 'external-files-in-media-library' ), $listing_obj->get_label() ) . '</p>',
			),
			'buttons'   => array(
				array(
					'action'  => 'closeDialog();',
					'variant' => 'primary',
					'text'    => __( 'OK', 'external-files-in-media-library' ),
				),
			),
		);
	}

	/**
	 * Recreate schedules
	 *
	 * @return void
	 */
	public function recreate_schedules(): void {
		// bail if no re-creation is pending (the marker is read in every request, so it is autoloaded).
		if ( 1 !== absint( Helper::get_autoloaded_option( 'efml_recreate_sync_schedules', 0 ) ) ) {
			return;
		}

		// reset the marker first, so a failure does not repeat on every request.
		update_option( 'efml_recreate_sync_schedules', 0, true );

		// add the schedules.
		$this->add_schedules();
	}

	/**
	 * Add the schedules for all external sources with enabled synchronization.
	 *
	 * @return void
	 */
	public function add_schedules(): void {
		foreach ( $this->get_sync_terms() as $term_id ) {
			$this->add_schedule( $term_id );
		}
	}
}
