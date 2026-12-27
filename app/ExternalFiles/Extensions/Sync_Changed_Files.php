<?php
/**
 * This file controls the option how changed files are handled during the synchronization.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles\Extensions;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Taxonomy;
use easySettingsForWordPress\Fields\Select;
use easySettingsForWordPress\Page;
use easySettingsForWordPress\Setting;
use easySettingsForWordPress\Tab;
use ExternalFilesInMediaLibrary\ExternalFiles\Extension_Base;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\ExternalFiles\SynchronizationDialog;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use WP_Query;

/**
 * Handler controls the option how changed files are handled during the synchronization.
 *
 * Without this extension, files changed on the external source are always updated in the media library. The extension
 * allows to change this globally and for each external source. The choice of the user in the preview of a manual
 * synchronization always wins.
 */
class Sync_Changed_Files extends Extension_Base {
	/**
	 * Name of the term meta and of the option with the setting.
	 */
	public const SETTING = 'efml_sync_changed_files';

	/**
	 * Name of the post meta with the state of the changed file on the external source, which has not been adopted.
	 */
	public const CHANGE_META = 'efml_sync_change';

	/**
	 * The external file overwrites the existing file.
	 */
	public const OVERWRITE = 'overwrite';

	/**
	 * The existing file is kept.
	 */
	public const KEEP = 'keep';

	/**
	 * The existing file is kept and the change is logged.
	 */
	public const LOG = 'log';

	/**
	 * The existing file is kept, until a user confirms the change in the preview.
	 */
	public const CONFIRM = 'confirm';

	/**
	 * The internal extension name.
	 *
	 * @var string
	 */
	protected string $name = 'sync_changed_files';

	/**
	 * The extension types.
	 *
	 * @var array<int,string>
	 */
	protected array $extension_types = array( 'sync_dialog' );

	/**
	 * Instance of actual object.
	 *
	 * @var Sync_Changed_Files|null
	 */
	private static ?Sync_Changed_Files $instance = null;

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
	 * @return Sync_Changed_Files
	 */
	public static function get_instance(): Sync_Changed_Files {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @return void
	 */
	public function init(): void {
		// add settings.
		add_action( 'init', array( $this, 'add_settings' ), 20 );

		// bail if this extension for sync is not enabled.
		if ( ! $this->is_enabled() ) {
			return;
		}

		// use our own hooks.
		add_filter( 'efml_sync_configure_form', array( $this, 'extend_sync_form_in_dialog' ), 10, 2 );
		add_action( 'efml_sync_save_config', array( $this, 'save_sync_config' ), 10, 2 );
	}

	/**
	 * Return whether this extension is enabled.
	 *
	 * @return bool
	 */
	private function is_enabled(): bool {
		return in_array( $this->get_name(), SynchronizationDialog::get_instance()->get_enabled_extensions(), true );
	}

	/**
	 * Return the object title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Handling of changed files', 'external-files-in-media-library' );
	}

	/**
	 * Return the possible values with their labels.
	 *
	 * @return array<string,string>
	 */
	private function get_options(): array {
		return array(
			self::OVERWRITE => __( 'Overwrite existing file', 'external-files-in-media-library' ),
			self::KEEP      => __( 'Keep existing file', 'external-files-in-media-library' ),
			self::LOG       => __( 'Keep and log the change', 'external-files-in-media-library' ),
			self::CONFIRM   => __( 'Keep until confirmed', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Add our custom settings for this plugin.
	 *
	 * @return void
	 */
	public function add_settings(): void {
		// get the settings object.
		$settings_obj = Settings::get_instance()->get_settings_obj();

		// get the settings page.
		$settings_page = $settings_obj->get_page( Settings::get_instance()->get_menu_slug() );
		if ( ! $settings_page instanceof Page ) {
			return;
		}

		// get the synchronization tab.
		$sync_tab = $settings_page->get_tab( 'synchronization' );
		if ( ! $sync_tab instanceof Tab ) {
			return;
		}

		// add a section.
		$section = $sync_tab->add_section( 'sync_changed_files', 20 );
		$section->set_title( $this->get_title() );
		$section->set_hidden( ! $this->is_enabled() );

		// add setting.
		$setting = $settings_obj->add_setting( self::SETTING );
		$setting->set_section( $section );
		$setting->set_type( 'string' );
		$setting->set_default( self::OVERWRITE );
		$field = new Select( $settings_obj );
		$field->set_title( __( 'If a file has been changed on its external source', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Used for each synchronization without preview, e.g. automatic ones. In the preview you choose it yourself. You can change this for each external source in its configuration of the synchronization.', 'external-files-in-media-library' ) . ' ' . $this->get_hint() );
		$field->set_options( $this->get_options() );
		$sync_setting = $settings_obj->get_setting( 'eml_sync' );
		if ( $sync_setting instanceof Setting ) {
			$field->add_depend( $sync_setting, 1 );
		}
		$setting->set_field( $field );
	}

	/**
	 * Return the hint about files, which are not saved locally.
	 *
	 * @return string
	 */
	private function get_hint(): string {
		return __( 'Only locally saved files can really be kept: for all others, your website uses the file on the external source, only its data in the media library remain unchanged.', 'external-files-in-media-library' );
	}

	/**
	 * Return the setting of the given external source (empty for the global setting).
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return string
	 */
	public function get_term_setting( int $term_id ): string {
		$value = (string) get_term_meta( $term_id, self::SETTING, true );
		return isset( $this->get_options()[ $value ] ) ? $value : '';
	}

	/**
	 * Return the global setting.
	 *
	 * @return string
	 */
	private function get_global_setting(): string {
		$value = (string) get_option( self::SETTING, self::OVERWRITE );
		return isset( $this->get_options()[ $value ] ) ? $value : self::OVERWRITE;
	}

	/**
	 * Return how changed files of the given external source are handled: the setting of the external source is used
	 * first, then the global setting. Without this extension they are always overwritten.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return string
	 */
	public function get_behavior( int $term_id ): string {
		// bail if the extension is not enabled or no external source is given.
		if ( $term_id <= 0 || ! $this->is_enabled() ) {
			return self::OVERWRITE;
		}

		// return the setting.
		$setting = $this->get_term_setting( $term_id );
		return '' !== $setting ? $setting : $this->get_global_setting();
	}

	/**
	 * Return whether changed files of the given external source are overwritten.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	public function is_overwriting( int $term_id ): bool {
		return self::OVERWRITE === $this->get_behavior( $term_id );
	}

	/**
	 * Return whether the changes of the given external source must be confirmed by a user.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	public function is_confirmation_required( int $term_id ): bool {
		return self::CONFIRM === $this->get_behavior( $term_id );
	}

	/**
	 * Remember a changed file, which is not updated. Each change is logged only once.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int    $attachment_id The ID of the existing file.
	 * @param string $url           The URL of the file.
	 * @param string $state         The state of the file on the external source (empty, if it is not known).
	 * @param int    $term_id       The ID of the external source.
	 *
	 * @return void
	 */
	public function add_change( int $attachment_id, string $url, string $state, int $term_id ): void {
		// bail if changes should not be reported or it is not known, whether the file has really been changed.
		if ( '' === $state || ! in_array( $this->get_behavior( $term_id ), array( self::LOG, self::CONFIRM ), true ) ) {
			return;
		}

		// bail if this change is already known.
		if ( (string) get_post_meta( $attachment_id, self::CHANGE_META, true ) === $state ) {
			return;
		}

		// save and log it.
		update_post_meta( $attachment_id, self::CHANGE_META, $state );
		Log::get_instance()->create( $this->is_confirmation_required( $term_id ) ? __( 'This file has been changed on its external source. The existing file is kept, until you confirm the change in the preview of a manual synchronization.', 'external-files-in-media-library' ) : __( 'This file has been changed on its external source. The existing file has been kept.', 'external-files-in-media-library' ), $url, 'info' );
	}

	/**
	 * Return the number of changed files of the given external source, which have to be confirmed.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return int
	 */
	public function count_unconfirmed( int $term_id ): int {
		// bail if nothing has to be confirmed.
		if ( ! $this->is_confirmation_required( $term_id ) ) {
			return 0;
		}

		// count them.
		$query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::CHANGE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => Taxonomy::get_instance()->get_name(),
						'terms'    => $term_id,
					),
				),
			)
		);
		return absint( $query->found_posts );
	}

	/**
	 * Return whether this extension could be used for the given external source: its files must be listed before they
	 * are loaded.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	private function is_supported( int $term_id ): bool {
		$protocol_obj = Synchronization::get_instance()->get_protocol_of_source( $term_id );
		return $protocol_obj && $protocol_obj->supports_file_list();
	}

	/**
	 * Extend the config dialog for each external source.
	 *
	 * @param string $form The HTML code for the form.
	 * @param int    $term_id The used term ID.
	 *
	 * @return string
	 */
	public function extend_sync_form_in_dialog( string $form, int $term_id ): string {
		// bail if the external source does not support it.
		if ( ! $this->is_supported( $term_id ) ) {
			return $form;
		}

		// create the list of options.
		$setting = $this->get_term_setting( $term_id );
		$options = $this->get_options();
		/* translators: %1$s will be replaced by the label of the global setting. */
		$options      = array( '' => sprintf( __( 'Default (%1$s)', 'external-files-in-media-library' ), $options[ $this->get_global_setting() ] ) ) + $options;
		$options_html = '';
		foreach ( $options as $value => $label ) {
			$options_html .= '<option value="' . esc_attr( $value ) . '"' . selected( $setting, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}

		// return the form with the additional field.
		return $form . '<div><label for="sync_changed_files">' . esc_html__( 'If a file has been changed on its external source:', 'external-files-in-media-library' ) . '</label><select name="sync_changed_files" id="sync_changed_files">' . $options_html . '</select> ' . esc_html( $this->get_hint() ) . '</div>';
	}

	/**
	 * Save our custom configuration on a term.
	 *
	 * @param array<string,mixed> $fields List of fields from request.
	 * @param int                 $term_id The used term ID.
	 *
	 * @return void
	 */
	public function save_sync_config( array $fields, int $term_id ): void {
		// bail if the field is not given.
		if ( ! isset( $fields['sync_changed_files'] ) ) {
			return;
		}

		// remove the setting to use the global one.
		$value = (string) $fields['sync_changed_files'];
		if ( ! isset( $this->get_options()[ $value ] ) ) {
			delete_term_meta( $term_id, self::SETTING );
			return;
		}

		// save it on the term.
		update_term_meta( $term_id, self::SETTING, $value );
	}
}
