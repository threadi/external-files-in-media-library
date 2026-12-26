<?php
/**
 * This file contains an object to show a preview of a synchronization, which is started manually.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Directory_Listings;
use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Sync_Changed_Files;
use ExternalFilesInMediaLibrary\Plugin\Connection_Test;
use ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Request;
use ExternalFilesInMediaLibrary\Services\Service_Base;
use ExternalFilesInMediaLibrary\Services\Services;

/**
 * Object to show a preview of a synchronization, which is started manually: how many files would be added, updated and
 * removed. The user chooses, which of these changes the synchronization makes.
 *
 * The preview only lists the files of the external source, it loads and changes no files. The synchronization lists
 * them again and compares them the same way, so it uses their actual state. It removes only files of the preview.
 *
 * The preview could be disabled in the settings, by each user and per role (capability "efml_cap_tools_sync_preview").
 */
class Sync_Preview extends Tools_Base {
	/**
	 * The name of this tool (its capability is "efml_cap_tools_sync_preview").
	 *
	 * @var string
	 */
	protected string $name = 'sync_preview';

	/**
	 * Name of the global setting.
	 */
	public const OPTION = 'eml_sync_preview';

	/**
	 * Name of the setting of a user to hide the preview (without the prefix "efml_").
	 */
	public const USER_SETTING = 'hide_sync_preview';

	/**
	 * Name of the user meta, in which this setting is saved.
	 */
	public const USER_META = 'efml_hide_sync_preview';

	/**
	 * Beginning of the name of the transient with the preview of a user, followed by the ID of the user.
	 */
	public const TRANSIENT = 'efml_sync_preview_';

	/**
	 * Name of the term meta with the changes, which the user has chosen for the running synchronization.
	 */
	public const SELECTION_META = 'efml_sync_selection';

	/**
	 * Name of the post meta with the size and the modification time of the file at its last synchronization.
	 */
	public const STATE_META = 'efml_sync_state';

	/**
	 * The changes, which could be chosen.
	 */
	private const CHANGES = array( 'new', 'update', 'remove', 'unchanged' );

	/**
	 * The maximum number of file names to show for each kind of change.
	 */
	private const NAMES_LIMIT = 100;

	/**
	 * The subdirectories, which could not be read during the actual preview.
	 *
	 * @var array<int,string>
	 */
	private array $skipped_directories = array();

	/**
	 * Instance of actual object.
	 *
	 * @var ?Sync_Preview
	 */
	private static ?Sync_Preview $instance = null;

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
	 * @return Sync_Preview
	 */
	public static function get_instance(): Sync_Preview {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return void
	 */
	public function init(): void {
		// bail if the synchronization is not enabled.
		if ( 1 !== absint( get_option( 'eml_sync' ) ) ) {
			return;
		}

		// the requests of the preview.
		add_action( 'wp_ajax_efml_get_sync_preview', array( $this, 'send_preview' ), 10, 0 );
		add_action( 'wp_ajax_efml_set_sync_preview', array( $this, 'save_user_setting' ), 10, 0 );

		// the setting in the profile of the user.
		add_filter( 'efml_user_settings', array( $this, 'add_user_setting' ), 110 );
	}

	/**
	 * Return the title of this tool, used for its permission in the settings.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Preview of synchronizations', 'external-files-in-media-library' );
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
		return array( 'administrator', 'editor' );
	}

	/**
	 * Return the description for the capability settings.
	 *
	 * @return string
	 */
	public function get_capability_description(): string {
		return __( 'Select roles, which see a preview before they synchronize an external source manually and could choose which changes are made. All other roles, which are allowed to synchronize, only confirm the synchronization.', 'external-files-in-media-library' );
	}

	/**
	 * Return whether the actual user could use the preview: it is enabled and the role of the user is allowed to.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int $term_id The ID of the external source, which should be synchronized (0 for any).
	 *
	 * @return bool
	 */
	public function is_available( int $term_id = 0 ): bool {
		// bail if it is disabled in the settings (except it is needed to confirm changes) or the user could not synchronize.
		if ( ( 1 !== absint( get_option( self::OPTION, 1 ) ) && ! Sync_Changed_Files::get_instance()->is_confirmation_required( $term_id ) ) || ! current_user_can( 'efml_cap_tools_sync' ) ) {
			return false;
		}

		// use the setting, if the roles do not have the capability yet (e.g. after an update).
		$roles = get_option( 'eml_tools_settings_tools_' . $this->get_name() . '_allowed_roles', $this->get_capability_default() );

		// return whether the user has the capability or one of the roles.
		return current_user_can( 'efml_cap_tools_' . $this->get_name() ) || ( is_array( $roles ) && ! empty( array_intersect( wp_get_current_user()->roles, $roles ) ) );
	}

	/**
	 * Return whether the actual user has hidden the preview (not possible, if it is needed to confirm changes).
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int $term_id The ID of the external source, which should be synchronized (0 for any).
	 *
	 * @return bool
	 */
	public function is_hidden_by_user( int $term_id = 0 ): bool {
		return ! Sync_Changed_Files::get_instance()->is_confirmation_required( $term_id ) && 1 === absint( get_user_meta( get_current_user_id(), self::USER_META, true ) );
	}

	/**
	 * Add the setting to hide the preview to the profile of the user.
	 *
	 * @param array<string,array<string,mixed>> $settings List of settings.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function add_user_setting( array $settings ): array {
		// bail if the user could not use the preview.
		if ( ! $this->is_available() ) {
			return $settings;
		}

		// add our setting.
		$settings[ self::USER_SETTING ] = array(
			'label'       => __( 'Hide preview of synchronizations', 'external-files-in-media-library' ),
			'description' => __( 'If enabled, external sources are synchronized manually without showing the changes before.', 'external-files-in-media-library' ),
			'field'       => 'checkbox',
		);

		// return the settings.
		return $settings;
	}

	/**
	 * Save via AJAX whether the actual user wants to see the preview and return the next dialog.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return void
	 */
	public function save_user_setting(): void {
		// get the external source from request.
		$listing_obj = $this->get_requested_service();
		$term_id     = absint( Request::get( INPUT_POST, 'term', FILTER_SANITIZE_NUMBER_INT ) );

		// save the setting.
		if ( 1 === absint( Request::get( INPUT_POST, 'hide', FILTER_SANITIZE_NUMBER_INT ) ) ) {
			update_user_meta( get_current_user_id(), self::USER_META, 1 );
			delete_transient( $this->get_transient_name() );
		} else {
			delete_user_meta( get_current_user_id(), self::USER_META );
		}

		// return the dialog to synchronize, which is used from now on.
		wp_send_json_success( array( 'dialog' => array( 'detail' => Synchronization::get_instance()->get_sync_now_dialog( $listing_obj, $term_id ) ) ) );
	}

	/**
	 * Return the service of the external source in the actual request. Ends the request, if the user is not allowed to
	 * synchronize it with a preview.
	 *
	 * @return Service_Base
	 */
	private function get_requested_service(): Service_Base {
		// check nonce.
		check_ajax_referer( 'efml-sync-nonce', 'nonce' );

		// bail if the user could not use the preview or the external source.
		$term_id = absint( Request::get( INPUT_POST, 'term', FILTER_SANITIZE_NUMBER_INT ) );
		if ( ! $this->is_available( $term_id ) || ! Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term_id ) ) {
			wp_send_json_error( null, 403 );
		}

		// get the service.
		$listing_obj = Directory_Listings::get_instance()->get_directory_listing_object_by_name( (string) get_term_meta( $term_id, 'type', true ) );

		// bail if it could not be synchronized.
		if ( ! $listing_obj instanceof Service_Base || $listing_obj->is_sync_disabled() ) {
			wp_send_json_error( null, 400 );
		}

		// return the service.
		return $listing_obj;
	}

	/**
	 * Return the dialog, which loads the preview as soon as it is shown.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param Service_Base $listing_obj The service of the external source.
	 * @param int          $term_id     The ID of the external source.
	 *
	 * @return array<string,mixed>
	 */
	public function get_loading_dialog( Service_Base $listing_obj, int $term_id ): array {
		return array(
			'className' => 'efml efml-sync-preview',
			'title'     => __( 'Preview of the synchronization', 'external-files-in-media-library' ),
			'callback'  => 'efml_sync_load_preview',
			'texts'     => array(
				'<p id="efml-sync-preview" data-method="' . esc_attr( $listing_obj->get_name() ) . '" data-term="' . absint( $term_id ) . '"><span class="spinner is-active"></span> <span role="status">' . esc_html__( 'The files of the external source are compared with your media library.', 'external-files-in-media-library' ) . '</span></p>',
			),
			'buttons'   => array(
				$this->get_cancel_button(),
			),
		);
	}

	/**
	 * Return the button to close the dialog.
	 *
	 * @return array<string,string>
	 */
	private function get_cancel_button(): array {
		return array(
			'action'  => 'closeDialog();',
			'variant' => 'secondary',
			'text'    => __( 'Cancel', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return the name of the transient with the preview of the actual user.
	 *
	 * @return string
	 */
	private function get_transient_name(): string {
		return self::TRANSIENT . get_current_user_id();
	}

	/**
	 * Send the preview via AJAX: large external sources are listed in several requests.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return void
	 */
	public function send_preview(): void {
		$listing_obj = $this->get_requested_service();
		$term_id     = absint( Request::get( INPUT_POST, 'term', FILTER_SANITIZE_NUMBER_INT ) );

		// use the simple confirmation, if the user has hidden the preview since the page has been loaded.
		if ( $this->is_hidden_by_user( $term_id ) ) {
			wp_send_json_success( array( 'dialog' => array( 'detail' => Synchronization::get_instance()->get_sync_now_dialog( $listing_obj, $term_id ) ) ) );
		}

		// bail if the external source is not usable, as the credentials of its service are defined via constants for another server.
		if ( Services::get_instance()->is_source_blocked_by_constants( $term_id ) ) {
			wp_send_json_success( array( 'dialog' => $this->get_message_dialog( Services::get_instance()->get_blocked_source_hint( $term_id ) ) ) );
		}

		// bail if a synchronization is running, as it changes the files at the moment.
		$problem = Synchronization::get_instance()->get_running_problem( $term_id );
		if ( '' !== $problem ) {
			wp_send_json_success( array( 'dialog' => $this->get_message_dialog( esc_html( $problem ) ) ) );
		}

		// continue the preview of this external source or start a new one.
		$preview = 1 === absint( Request::get( INPUT_POST, 'continue', FILTER_SANITIZE_NUMBER_INT ) ) ? $this->get_saved_preview( $term_id ) : array();
		$preview = $this->create_preview( $term_id, $preview, Import_Runs::get_instance()->get_deadline() );

		// use the simple confirmation, if the files of this external source could not be listed before.
		if ( empty( $preview ) ) {
			$hint = '<p>' . esc_html__( 'A preview is not possible for this external source, as it does not provide a list of its files.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json_success( array( 'dialog' => array( 'detail' => Synchronization::get_instance()->get_confirm_dialog( $listing_obj, $term_id, $hint ) ) ) );
		}

		// save the state.
		set_transient( $this->get_transient_name(), $preview, HOUR_IN_SECONDS );

		// tell about the progress, if there are more files.
		if ( ! $preview['done'] ) {
			wp_send_json_success(
				array(
					/* translators: %1$s will be replaced by a number. */
					'status' => sprintf( _n( '%1$s file has been compared until now.', '%1$s files have been compared until now.', $preview['listed'], 'external-files-in-media-library' ), number_format_i18n( $preview['listed'] ) ),
				)
			);
		}

		// return the dialog with the preview.
		wp_send_json_success( array( 'dialog' => array( 'detail' => $this->get_dialog( $preview, $listing_obj ) ) ) );
	}

	/**
	 * Return a dialog with the given message.
	 *
	 * @param string $message The message (as HTML).
	 *
	 * @return array<string,mixed>
	 */
	public function get_message_dialog( string $message ): array {
		return array(
			'detail' => array(
				'className' => 'efml',
				'title'     => __( 'Preview of the synchronization', 'external-files-in-media-library' ),
				'texts'     => array( '<p><strong>' . wp_kses_post( $message ) . '</strong></p>' ),
				'buttons'   => array(
					array(
						'action'  => 'closeDialog();',
						'variant' => 'primary',
						'text'    => __( 'OK', 'external-files-in-media-library' ),
					),
				),
			),
		);
	}

	/**
	 * Return the saved preview of the actual user for the given external source (empty, if there is none).
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return array<string,mixed>
	 */
	private function get_saved_preview( int $term_id ): array {
		$preview = get_transient( $this->get_transient_name() );
		return is_array( $preview ) && isset( $preview['term_id'] ) && absint( $preview['term_id'] ) === $term_id ? $preview : array();
	}

	/**
	 * Create the preview for the given external source or continue it.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int                 $term_id  The ID of the external source.
	 * @param array<string,mixed> $preview  The preview to continue (empty to start a new one).
	 * @param float               $deadline The time, until which this request could list files.
	 *
	 * @return array<string,mixed> Empty, if the files of this external source could not be listed in advance.
	 */
	public function create_preview( int $term_id, array $preview, float $deadline ): array {
		// get the external source.
		$term_data   = Taxonomy::get_instance()->get_entry( $term_id );
		$service_obj = Directory_Listings::get_instance()->get_directory_listing_object_by_name( (string) get_term_meta( $term_id, 'type', true ) );
		if ( empty( $term_data ) || ! $service_obj ) {
			return array();
		}
		$fields = isset( $term_data['fields'] ) && is_array( $term_data['fields'] ) ? $term_data['fields'] : array();

		$source_url = $service_obj->get_url( (string) $term_data['directory'] );
		/** This filter is documented in app/ExternalFiles/Import.php */
		$url = (string) apply_filters( 'efml_import_url', $source_url, $fields );

		// use the settings of the external source during the preview, like the synchronization does it.
		$import           = Import::get_instance();
		$previous_fields  = $import->get_fields();
		$previous_term_id = $import->get_term_id();
		$previous_source  = Log::get_instance()->set_source( $term_id );
		$import->set_fields( $fields );
		$import->set_term_id( $term_id );
		$this->skipped_directories = $preview['skipped_directories'] ?? array();
		add_action( 'efml_subdirectory_skipped', array( $this, 'add_skipped_directory' ) );

		/**
		 * Run tasks before the files of an external source are listed for the preview of its synchronization.
		 *
		 * Use it to add the hooks, which decide during the synchronization which files are used.
		 *
		 * @since 6.3.0 Available since 6.3.0.
		 * @param string $url The used URL.
		 * @param array<string,mixed> $term_data The term data.
		 * @param int $term_id The ID of the external source.
		 */
		do_action( 'efml_before_sync_preview', $source_url, $term_data, $term_id );

		try {
			// get the protocol.
			$protocol_obj = Protocols::get_instance()->get_protocol_object_for_url( $url, $fields );
			if ( ! $protocol_obj ) {
				return array();
			}
			$protocol_obj->set_fields( $fields );

			// bail if it could not list the files.
			if ( ! $protocol_obj->is_import_allowed_for_user() || ! $protocol_obj->supports_file_list() || ! $protocol_obj->is_directory() ) {
				return array();
			}

			// start a new preview.
			if ( empty( $preview ) ) {
				$preview = array(
					'term_id'  => $term_id,
					'cursor'   => '',
					'done'     => false,
					'complete' => false,
					'listed'   => 0,
					'counts'   => array_fill_keys( array( 'new', 'update', 'remove', 'error', 'unchanged' ), 0 ),
					'names'    => array_fill_keys( array( 'new', 'update', 'remove', 'error' ), array() ),
					'used'     => '',
					'remove'   => array(),
				);
			}

			// list the files page by page.
			do {
				$page = $protocol_obj->get_file_list( (string) $preview['cursor'] );

				// end the preview on errors: nothing is removed then.
				if ( false === $page ) {
					$preview['done'] = true;
					break;
				}

				// compare the files of this page.
				$preview           = $this->add_page( $preview, $page['files'], $url );
				$preview['cursor'] = $page['cursor'];

				// this was the last page.
				if ( '' === $page['cursor'] ) {
					$preview['done']     = true;
					$preview['complete'] = true;
				}
			} while ( ! $preview['done'] && microtime( true ) < $deadline );

			// remember the subdirectories, which could not be read.
			$preview['skipped_directories'] = $this->skipped_directories;

			// get the files to remove.
			if ( $preview['done'] ) {
				$preview = $this->add_files_to_remove( $preview );
			}
		} finally {
			/**
			 * Run tasks after the files of an external source have been listed for the preview of its synchronization.
			 *
			 * @since 6.3.0 Available since 6.3.0.
			 */
			do_action( 'efml_after_sync_preview' );
			remove_action( 'efml_subdirectory_skipped', array( $this, 'add_skipped_directory' ) );

			// restore the former settings.
			$import->set_fields( $previous_fields );
			$import->set_term_id( $previous_term_id );
			Log::get_instance()->set_source( $previous_source );
		}

		// return the preview.
		return $preview;
	}

	/**
	 * Remember a subdirectory, which could not be read during the preview.
	 *
	 * @param string $url The URL of the subdirectory.
	 *
	 * @return void
	 */
	public function add_skipped_directory( string $url ): void {
		if ( ! in_array( $url, $this->skipped_directories, true ) ) {
			$this->skipped_directories[] = $url;
		}
	}

	/**
	 * Add the files of the given page to the preview.
	 *
	 * @param array<string,mixed>            $preview The preview.
	 * @param array<int,array<string,mixed>> $files   The files from the external source.
	 * @param string                         $url     The URL of the external source.
	 *
	 * @return array<string,mixed>
	 */
	private function add_page( array $preview, array $files, string $url ): array {
		$run = array(
			'id'      => 0,
			'type'    => 'sync',
			'url'     => $url,
			'term_id' => $preview['term_id'],
			'user_id' => get_current_user_id(),
		);
		/** This filter is documented in app/ExternalFiles/Import_Runs.php */
		$files = apply_filters( 'efml_import_run_files', $files, $run );

		// add each file.
		$preview['listed'] += count( $files );
		foreach ( $this->compare( $files, absint( $preview['term_id'] ) ) as $index => $result ) {
			// remember the existing files, as they are not removed.
			if ( ! empty( $result['keep'] ) ) {
				$preview['used'] .= implode( ',', $result['keep'] ) . ',';
			}

			// bail if this file is not part of the synchronization.
			if ( '' === $result['change'] ) {
				continue;
			}

			// count it and add its name.
			++$preview['counts'][ $result['change'] ];
			if ( isset( $preview['names'][ $result['change'] ] ) && count( $preview['names'][ $result['change'] ] ) < self::NAMES_LIMIT ) {
				$name = $result['id'] > 0 ? get_the_title( $result['id'] ) : '';
				if ( '' === $name ) {
					$name = $this->get_name_of_url( (string) $files[ $index ]['url'] );
				}
				$preview['names'][ $result['change'] ][] = $name . ( '' !== $result['reason'] ? ': ' . $result['reason'] : '' );
			}
		}

		// return the preview.
		return $preview;
	}

	/**
	 * Return the readable file name of the given URL.
	 *
	 * @param string $url The URL.
	 *
	 * @return string
	 */
	private function get_name_of_url( string $url ): string {
		return urldecode( wp_basename( (string) preg_replace( '/[?#].*$/', '', $url ) ) );
	}

	/**
	 * Add the files, which do not exist on the external source anymore, to the preview.
	 *
	 * @param array<string,mixed> $preview The preview.
	 *
	 * @return array<string,mixed>
	 */
	private function add_files_to_remove( array $preview ): array {
		// bail if unused files are not deleted or the list is not complete (the same conditions as in the synchronization).
		if ( ! $preview['complete'] || 0 === $preview['listed'] || 1 !== absint( get_option( 'eml_sync_delete_unused_files_after_sync' ) ) ) {
			return $preview;
		}

		// get the files, which have not been found.
		$used   = array_fill_keys( array_map( 'absint', explode( ',', (string) $preview['used'] ) ), true );
		$unused = array_diff_key( array_flip( Synchronization::get_instance()->get_files_for_cleanup( absint( $preview['term_id'] ) ) ), $used );

		// add them.
		foreach ( array_chunk( array_keys( $unused ), 500 ) as $chunk ) {
			update_meta_cache( 'post', $chunk );
			foreach ( $chunk as $attachment_id ) {
				// bail if the file is in a subdirectory, which could not be read.
				if ( ! empty( $preview['skipped_directories'] ) && Synchronization::get_instance()->is_in_skipped_directory( (string) get_post_meta( $attachment_id, EFML_POST_META_URL, true ), $preview['skipped_directories'] ) ) {
					continue;
				}

				$preview['remove'][] = $attachment_id;
				++$preview['counts']['remove'];
				if ( count( $preview['names']['remove'] ) < self::NAMES_LIMIT ) {
					$preview['names']['remove'][] = get_the_title( $attachment_id );
				}
			}
		}

		// return the preview.
		return $preview;
	}

	/**
	 * Compare the given files of an external source with the media library.
	 *
	 * The hooks of the synchronization (or its preview) must be active.
	 *
	 * @param array<int,array<string,mixed>> $files   The files from the external source.
	 * @param int                            $term_id The ID of the external source.
	 *
	 * @return array<int,array{change: string, id: int, keep: array<int,int>, reason: string, first: bool}> The result for each file: the change
	 *         ("new", "update", "unchanged", "error" or empty, if it is not synchronized), the ID of the existing file,
	 *         the IDs of all existing files with this URL, if they are kept, the reason of an error and whether an
	 *         existing file is synchronized for the first time with this external source.
	 */
	private function compare( array $files, int $term_id ): array {
		$existing = $this->get_existing_files( $files );

		// load the data of the existing files with a few queries.
		$ids = array_values( array_unique( array_merge( ...array_values( $existing ) ) ) );
		if ( ! empty( $ids ) ) {
			_prime_post_caches( $ids, true, true );
		}

		// compare each file.
		$allowed_mime_types = Helper::get_allowed_mime_types();
		$results            = array();
		foreach ( $files as $index => $file ) {
			// bail if no URL is given.
			if ( empty( $file['url'] ) ) {
				continue;
			}
			$attachment_ids = $existing[ $index ] ?? array();
			$attachment_id  = empty( $attachment_ids ) ? 0 : min( $attachment_ids );
			$result         = array(
				'change' => '',
				'id'     => $attachment_id,
				'keep'   => array(),
				'reason' => '',
				'first'  => false,
			);

			// files, which have been exported to this external source, are not synchronized.
			$file_url = (string) $file['url'];
			if ( Export::get_instance()->is_exported_file_of_sync( $file_url ) || ( ! empty( $file['media-url'] ) && Export::get_instance()->is_exported_file_of_sync( (string) $file['media-url'] ) ) ) {
				$result['keep']    = $attachment_ids;
				$results[ $index ] = $result;
				continue;
			}

			// get the file type (it is not known in advance, if the URL contains only an ID, e.g. for Google Drive).
			$name       = $this->get_name_of_url( $file_url );
			$mime_type  = (string) wp_check_filetype( $name )['type'];
			$is_unknown = '' === $mime_type && '' === pathinfo( $name, PATHINFO_EXTENSION ) && ! empty( $file['media-url'] );
			if ( ! $is_unknown && ! in_array( $mime_type, $allowed_mime_types, true ) ) {
				$result['change']  = 'error';
				$result['keep']    = $attachment_ids;
				$result['reason']  = __( 'This file type is not allowed.', 'external-files-in-media-library' );
				$results[ $index ] = $result;
				continue;
			}
			if ( '' === $mime_type && $attachment_id > 0 ) {
				$mime_type = (string) get_post_mime_type( $attachment_id );
			}

			// check the limits for file types and sizes: existing files outside of them are removed.
			$file_data = array(
				'title'         => $name,
				'url'           => $file_url,
				'mime-type'     => $mime_type,
				'filesize'      => absint( $file['filesize'] ?? 0 ),
				'last-modified' => absint( $file['last-modified'] ?? 0 ),
			);
			$false     = false;
			/** This filter is documented in app/ExternalFiles/Import.php */
			if ( '' !== $mime_type && apply_filters( 'efml_prevent_file_import', $false, $file_data, $file_url ) ) {
				$results[ $index ] = $result;
				continue;
			}
			$error = Import::get_instance()->get_file_import_error( $file_data, $file_url );
			if ( '' !== $error ) {
				$result['change']  = 'error';
				$result['reason']  = wp_strip_all_tags( $error );
				$results[ $index ] = $result;
				continue;
			}

			// the file is new.
			if ( 0 === $attachment_id ) {
				$result['change']  = 'new';
				$results[ $index ] = $result;
				continue;
			}

			// compare it with the existing file.
			$result['keep']    = $attachment_ids;
			$result['first']   = ! $this->is_synchronized( $attachment_id, $term_id );
			$result['change']  = $result['first'] || $this->is_changed( $attachment_id, $file ) ? 'update' : 'unchanged';
			$results[ $index ] = $result;
		}

		// return the results.
		return $results;
	}

	/**
	 * Return the IDs of the existing external files for the given files of an external source. There could be several
	 * ones with the same URL (e.g. as translations), the synchronization uses the first one.
	 *
	 * @param array<int,array<string,mixed>> $files The files from the external source.
	 *
	 * @return array<int,array<int,int>> The IDs with the index of the file.
	 */
	private function get_existing_files( array $files ): array {
		global $wpdb;

		// collect the keys of the possible URLs of each file in the media library.
		$index_obj = Url_Index::get_instance();
		$keys      = array();
		$urls      = array();
		foreach ( $files as $index => $file ) {
			foreach ( array( 'url', 'media-url' ) as $name ) {
				if ( empty( $file[ $name ] ) ) {
					continue;
				}

				// local files are saved with "file://", URLs are saved decoded.
				$url = (string) $file[ $name ];
				foreach ( array_unique( array( $url, urldecode( $url ), 'file://' . $url ) ) as $possible_url ) {
					$keys[ $index_obj->get_key( $possible_url ) ][] = $index;
					$urls[ $index ][]                               = $possible_url;
				}
			}
		}

		// search them via the index of the URLs.
		$existing = array();
		foreach ( array_chunk( array_keys( $keys ), 500 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$rows         = Helper::get_db_results( $wpdb->get_results( $wpdb->prepare( 'SELECT m.`post_id`, m.`meta_key` FROM %i AS m INNER JOIN %i AS p ON p.`ID` = m.`post_id` AND p.`post_type` = %s WHERE m.`meta_key` IN (' . $placeholders . ')', array_merge( array( $wpdb->postmeta, $wpdb->posts, 'attachment' ), $chunk ) ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Only static placeholders, all values passed via prepare().
			foreach ( $rows as $row ) {
				foreach ( $keys[ $row['meta_key'] ] ?? array() as $index ) {
					$existing[ $index ][] = absint( $row['post_id'] );
				}
			}
		}

		// search the others one by one, until all files are in the index.
		if ( ! $index_obj->is_complete() ) {
			foreach ( $urls as $index => $possible_urls ) {
				foreach ( isset( $existing[ $index ] ) ? array() : $possible_urls as $possible_url ) {
					$attachment_id = $index_obj->find( $possible_url );
					if ( $attachment_id > 0 ) {
						$existing[ $index ][] = $attachment_id;
						break;
					}
				}
			}
		}

		// return the list.
		return $existing;
	}

	/**
	 * Return whether the given file belongs to the external source and has already been synchronized.
	 *
	 * @param int $attachment_id The ID of the existing file.
	 * @param int $term_id       The ID of the external source.
	 *
	 * @return bool
	 */
	private function is_synchronized( int $attachment_id, int $term_id ): bool {
		return absint( get_post_meta( $attachment_id, 'eml_synced_time', true ) ) > 0 && has_term( $term_id, Taxonomy::get_instance()->get_name(), $attachment_id );
	}

	/**
	 * Return whether the given file has been changed since its last synchronization.
	 *
	 * @param int                 $attachment_id The ID of the existing file.
	 * @param array<string,mixed> $file          The file from the external source.
	 *
	 * @return bool
	 */
	private function is_changed( int $attachment_id, array $file ): bool {
		// without any data it could not be compared, so it is updated.
		$state = $this->get_state( $file );
		if ( '' === $state ) {
			return true;
		}

		// compare it with the saved state of the last synchronization.
		$saved_state = (string) get_post_meta( $attachment_id, self::STATE_META, true );
		if ( '' !== $saved_state ) {
			return $saved_state !== $state;
		}

		// files, which have been synchronized before version 6.3.0, have no saved state: use their size and time.
		$synced_time = absint( get_post_meta( $attachment_id, 'eml_synced_time', true ) );
		$metadata    = wp_get_attachment_metadata( $attachment_id, true );
		$saved_size  = is_array( $metadata ) ? absint( $metadata['filesize'] ?? 0 ) : 0;
		$size        = absint( $file['filesize'] ?? 0 );
		return ( $saved_size > 0 && $size > 0 && $saved_size !== $size ) || absint( $file['last-modified'] ?? 0 ) > $synced_time;
	}

	/**
	 * Return the state of the given file of an external source: its size and its modification time.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param array<string,mixed> $file The file from the external source.
	 *
	 * @return string Empty, if both are not known.
	 */
	public function get_state( array $file ): string {
		$size = absint( $file['filesize'] ?? 0 );
		$time = absint( $file['last-modified'] ?? 0 );
		return $size > 0 || $time > 0 ? $size . '|' . $time : '';
	}

	/**
	 * Return the dialog with the preview.
	 *
	 * @param array<string,mixed> $preview     The preview.
	 * @param Service_Base        $listing_obj The service of the external source.
	 *
	 * @return array<string,mixed>
	 */
	private function get_dialog( array $preview, Service_Base $listing_obj ): array {
		$counts  = $preview['counts'];
		$term_id = absint( $preview['term_id'] );

		// show an error, if no file could be listed.
		if ( ! $preview['complete'] && 0 === $preview['listed'] ) {
			$dialog = $this->get_message_dialog( __( 'The files of the external source could not be listed. Please check its connection.', 'external-files-in-media-library' ) )['detail'];

			// offer the connection test.
			if ( Connection_Test::get_instance()->is_available_for_source( $term_id ) ) {
				$dialog['buttons'][] = array(
					'action'  => 'efml_connection_test( "' . esc_js( $listing_obj->get_name() ) . '", {}, ' . $term_id . ', "" );',
					'variant' => 'secondary',
					'text'    => __( 'Check connection', 'external-files-in-media-library' ),
				);
			}
			return $dialog;
		}

		// the changes with their texts.
		$changes = array(
			/* translators: %1$s will be replaced by a number. */
			'new'    => sprintf( _n( 'Add %1$s new file', 'Add %1$s new files', $counts['new'], 'external-files-in-media-library' ), number_format_i18n( $counts['new'] ) ),
			/* translators: %1$s will be replaced by a number. */
			'update' => sprintf( _n( 'Update %1$s changed file', 'Update %1$s changed files', $counts['update'], 'external-files-in-media-library' ), number_format_i18n( $counts['update'] ) ),
			/* translators: %1$s will be replaced by a number. */
			'remove' => sprintf( _n( 'Remove %1$s file, which does not belong to the synchronization anymore', 'Remove %1$s files, which do not belong to the synchronization anymore', $counts['remove'], 'external-files-in-media-library' ), number_format_i18n( $counts['remove'] ) ),
		);

		// changed files are only preselected, if they are updated automatically or have to be confirmed.
		$changed_files_obj = Sync_Changed_Files::get_instance();
		$is_overwriting    = $changed_files_obj->is_overwriting( $term_id );
		$is_preselected    = $is_overwriting || $changed_files_obj->is_confirmation_required( $term_id );

		// create the form.
		$has_changes = false;
		$form        = '';
		foreach ( $changes as $change => $text ) {
			if ( 0 === $counts[ $change ] ) {
				continue;
			}
			$has_changes = true;
			$form       .= '<div><label><input type="checkbox" class="efml-sync-change" value="' . esc_attr( $change ) . '"' . checked( 'update' !== $change || $is_preselected, true, false ) . '> ' . esc_html( $text ) . '</label>' . $this->get_names( $preview['names'][ $change ], $counts[ $change ] ) . '</div>';
		}
		if ( $counts['error'] > 0 ) {
			/* translators: %1$s will be replaced by a number. */
			$form .= '<div><p>' . esc_html( sprintf( _n( '%1$s file cannot be processed.', '%1$s files cannot be processed.', $counts['error'], 'external-files-in-media-library' ), number_format_i18n( $counts['error'] ) ) ) . '</p>' . $this->get_names( $preview['names']['error'], $counts['error'] ) . '</div>';
		}
		if ( $counts['unchanged'] > 0 ) {
			/* translators: %1$s will be replaced by a number. */
			$form .= '<div><p>' . esc_html( sprintf( _n( '%1$s file remains unchanged.', '%1$s files remain unchanged.', $counts['unchanged'], 'external-files-in-media-library' ), number_format_i18n( $counts['unchanged'] ) ) ) . '</p>';
			$form .= '<label><input type="checkbox" class="efml-sync-change" value="unchanged"> ' . esc_html__( 'Load unchanged files again', 'external-files-in-media-library' ) . '</label></div>';
		}

		// collect the texts.
		$texts = array( '<p><strong>' . esc_html( $has_changes ? __( 'Choose which changes should be made in your media library:', 'external-files-in-media-library' ) : __( 'There are no changes, your media library is up to date.', 'external-files-in-media-library' ) ) . '</strong></p>' );
		if ( '' !== $form ) {
			$texts[] = '<div class="efml-sync-changes">' . $form . '</div>';
		}

		// tell why nothing is removed.
		if ( ! $preview['complete'] ) {
			$texts[] = '<p>' . esc_html__( 'The files of the external source could not be listed completely. No files are removed therefore.', 'external-files-in-media-library' ) . '</p>';
		} elseif ( ! empty( $preview['skipped_directories'] ) ) {
			$texts[] = '<p>' . esc_html__( 'Some subdirectories could not be read. Their files are kept.', 'external-files-in-media-library' ) . '</p>';
		} elseif ( 0 === $preview['listed'] ) {
			$texts[] = '<p>' . esc_html__( 'The external source contains no files. Existing files are kept, as this could also be a problem of the external source.', 'external-files-in-media-library' ) . '</p>';
		}

		// tell about changed files, which are only updated here.
		if ( ! $is_overwriting && $counts['update'] > 0 ) {
			$texts[] = '<p>' . esc_html__( 'Changed files of this external source are only updated, if you choose this here.', 'external-files-in-media-library' ) . '</p>';
		}

		// tell about the automatic synchronization, which does not know the choice.
		if ( ( $counts['new'] > 0 || $counts['remove'] > 0 || ( $is_overwriting && $counts['update'] > 0 ) ) && 1 === absint( get_term_meta( $term_id, 'sync', true ) ) ) {
			$texts[] = '<p>' . esc_html__( 'This external source is also synchronized automatically: changes you deselect here will be made by the next automatic synchronization.', 'external-files-in-media-library' ) . ( $is_overwriting || 0 === $counts['update'] ? '' : ' ' . esc_html__( 'This does not apply to changed files.', 'external-files-in-media-library' ) ) . '</p>';
		}

		// collect the buttons: the first one is disabled via JavaScript, as long as nothing is chosen.
		$parameters = '"' . esc_js( $listing_obj->get_name() ) . '", ' . $term_id;
		$buttons    = array();
		if ( $has_changes || $counts['unchanged'] > 0 ) {
			$buttons[] = array(
				'action'    => 'efml_sync_changes(' . $parameters . ');',
				'className' => 'efml-sync-start',
				'variant'   => 'primary',
				'text'      => __( 'Synchronize', 'external-files-in-media-library' ),
			);
		}
		$buttons[] = $this->get_cancel_button();
		if ( ! $changed_files_obj->is_confirmation_required( $term_id ) ) {
			$buttons[] = array(
				'action'  => 'efml_sync_set_preview(' . $parameters . ', 1);',
				'variant' => 'tertiary',
				'text'    => __( 'Disable preview', 'external-files-in-media-library' ),
			);
		}

		/**
		 * Filter the dialog with the preview of a synchronization.
		 *
		 * @since 6.3.0 Available since 6.3.0.
		 * @param array<string,mixed> $dialog The dialog.
		 * @param int $term_id The ID of the external source.
		 * @param array<string,int> $counts The number of files for each kind of change.
		 */
		return apply_filters(
			'efml_sync_preview_dialog',
			array(
				'className' => 'efml efml-sync-preview',
				'title'     => __( 'Preview of the synchronization', 'external-files-in-media-library' ),
				'callback'  => 'efml_sync_update_button',
				'texts'     => $texts,
				'buttons'   => $buttons,
			),
			$term_id,
			$counts
		);
	}

	/**
	 * Return the given names of files as expandable list.
	 *
	 * @param array<int,string> $names The names.
	 * @param int               $count The number of all files.
	 *
	 * @return string
	 */
	private function get_names( array $names, int $count ): string {
		$list = '';
		foreach ( $names as $name ) {
			$list .= '<li>' . esc_html( $name ) . '</li>';
		}

		// tell about further files.
		if ( $count > count( $names ) ) {
			/* translators: %1$s will be replaced by a number. */
			$list .= '<li>' . esc_html( sprintf( __( 'and %1$s more', 'external-files-in-media-library' ), number_format_i18n( $count - count( $names ) ) ) ) . '</li>';
		}

		return '<details><summary><span class="efml-show">' . esc_html__( 'Show files', 'external-files-in-media-library' ) . '</span><span class="efml-hide">' . esc_html__( 'Hide files', 'external-files-in-media-library' ) . '</span></summary><ul>' . $list . '</ul></details>';
	}

	/**
	 * Return the selection for a synchronization from the chosen changes of the actual user and forget the preview.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int               $term_id The ID of the external source.
	 * @param array<int,string> $changes The chosen changes.
	 *
	 * @return array{changes: array<int,string>, remove: array<int,int>}|null Null, if there is no preview (anymore) or no valid change.
	 */
	public function get_selection( int $term_id, array $changes ): ?array {
		// get the preview.
		$preview = $this->get_saved_preview( $term_id );
		$changes = array_values( array_intersect( self::CHANGES, $changes ) );

		// bail if it is missing or not complete.
		if ( empty( $preview['done'] ) || empty( $changes ) ) {
			return null;
		}

		// forget it, as it is used only once.
		delete_transient( $this->get_transient_name() );

		// return the selection.
		return array(
			'changes' => $changes,
			'remove'  => in_array( 'remove', $changes, true ) ? $preview['remove'] : array(),
		);
	}

	/**
	 * Return the selection of the running synchronization of the given external source.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return array{changes: array<int,string>, remove: array<int,int>}|null Null, if all changes are made.
	 */
	public function get_running_selection( int $term_id ): ?array {
		$selection = $term_id > 0 ? get_term_meta( $term_id, self::SELECTION_META, true ) : '';
		return is_array( $selection ) && isset( $selection['changes'], $selection['remove'] ) ? $selection : null;
	}

	/**
	 * Return whether not all files are loaded by the running synchronization of the given external source: the user has
	 * chosen the changes or changed files are not overwritten.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	public function is_filtered( int $term_id ): bool {
		return ! is_null( $this->get_running_selection( $term_id ) ) || ! Sync_Changed_Files::get_instance()->is_overwriting( $term_id );
	}

	/**
	 * Return only the files, which should be loaded by a synchronization with chosen changes or if changed files are not
	 * overwritten. The other existing files are marked, so they are not deleted at the end of the synchronization.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param array<int,array<string,mixed>> $files   The files from the external source.
	 * @param int                            $term_id The ID of the external source.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function filter_files( array $files, int $term_id ): array {
		// bail if all changes should be made.
		if ( ! $this->is_filtered( $term_id ) ) {
			return $files;
		}
		$selection = $this->get_running_selection( $term_id );

		// check each file.
		$list = array();
		foreach ( $this->compare( $files, $term_id ) as $index => $result ) {
			// use it: the choice of the user wins, otherwise only already synchronized files are not loaded.
			if ( is_null( $selection ) ? $result['first'] || ! in_array( $result['change'], array( 'update', 'unchanged' ), true ) : in_array( $result['change'], $selection['changes'], true ) ) {
				$list[] = $files[ $index ];
				continue;
			}

			// keep the existing files of this external source.
			foreach ( $result['keep'] as $attachment_id ) {
				if ( has_term( $term_id, Taxonomy::get_instance()->get_name(), $attachment_id ) ) {
					update_post_meta( $attachment_id, 'eml_synced', sprintf( '%.6F', microtime( true ) ) );
				}
			}

			// it has been checked successfully, if it is unchanged.
			if ( 'unchanged' === $result['change'] ) {
				update_post_meta( $result['id'], 'eml_synced_time', time() );
				update_post_meta( $result['id'], self::STATE_META, $this->get_state( $files[ $index ] ) );
				delete_post_meta( $result['id'], Sync_Changed_Files::CHANGE_META );
			}

			// remember changed files, which are not updated.
			if ( 'update' === $result['change'] && ! $result['first'] ) {
				Sync_Changed_Files::get_instance()->add_change( $result['id'], (string) $files[ $index ]['url'], $this->get_state( $files[ $index ] ), $term_id );
			}
		}

		// return the files to load.
		return $list;
	}
}
