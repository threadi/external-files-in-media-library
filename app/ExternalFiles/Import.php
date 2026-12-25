<?php
/**
 * File to handle the import of any external file.
 *
 * This is also a directory listing object.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Directory_Listing_Base;
use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Results\Url_Result;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Request;

/**
 * Object to handle the import of any external file.
 */
class Import extends Directory_Listing_Base {
	/**
	 * The object name.
	 *
	 * @var string
	 */
	protected string $name = 'import';

	/**
	 * The public label.
	 *
	 * @var string
	 */
	protected string $label = 'Use a URL';

	/**
	 * The process start time for import.
	 *
	 * @var float
	 */
	private float $start_time = 0.0;

	/**
	 * List of URLs, whose import has been prevented on purpose in this request (e.g. by the limits of the file size).
	 *
	 * @var array<string,bool>
	 */
	private array $prevented_urls = array();

	/**
	 * The import identifier.
	 *
	 * @var string
	 */
	private string $identifier = '';

	/**
	 * The term ID used for this import.
	 *
	 * @var int
	 */
	private int $term_id = 0;

	/**
	 * Whether the calling code has checked the permission for the actual import itself.
	 *
	 * @var bool
	 */
	private bool $permission_checked_by_caller = false;

	/**
	 * Marker whether the files of an import are actually loaded.
	 *
	 * @var bool
	 */
	private bool $loading_files = false;

	/**
	 * The URL, which is actually imported via add_url() (e.g. a directory).
	 *
	 * @var string
	 */
	private string $current_url = '';

	/**
	 * Instance of actual object.
	 *
	 * @var ?Import
	 */
	private static ?Import $instance = null;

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
	 * @return Import
	 */
	public static function get_instance(): Import {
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
		add_action( 'admin_init', array( $this, 'admin_init' ) );
		add_filter( 'efml_directory_listing_objects', array( $this, 'add_directory_listing' ) );
		add_action( 'efml_file_directory_import_file_before_to_list', array( $this, 'check_runtime' ), 10, 2 );
		add_action( 'efml_ftp_directory_import_file_before_to_list', array( $this, 'check_runtime' ), 10, 2 );
		add_action( 'efml_http_directory_import_file_before_to_list', array( $this, 'check_runtime' ), 10, 2 );
		add_action( 'efml_sftp_directory_import_file_before_to_list', array( $this, 'check_runtime' ), 10, 2 );
		add_filter( 'efml_file_import_title', array( $this, 'optimize_file_title' ), 10, 3 );
		add_filter( 'efml_file_import_title', array( $this, 'set_file_title' ), 10, 3 );
		add_action( 'efml_after_file_save', array( $this, 'set_external_source' ) );
		add_action( 'efml_before_import', array( $this, 'add_task_to_set_user_agent' ) );
		add_filter( 'efml_file_import_file_url', array( $this, 'set_url_decoded' ) );
	}

	/**
	 * Initialize additional tasks for wp-admin.
	 *
	 * @return void
	 */
	public function admin_init(): void {
		$this->label = __( 'Use a URL', 'external-files-in-media-library' );
	}

	/**
	 * Add this object to the list of listing objects on the first position.
	 *
	 * @param array<Directory_Listing_Base> $directory_listing_objects List of directory listing objects.
	 *
	 * @return array<Directory_Listing_Base>
	 */
	public function add_directory_listing( array $directory_listing_objects ): array {
		array_unshift( $directory_listing_objects, $this );
		return $directory_listing_objects;
	}

	/**
	 * Return a custom view URL.
	 *
	 * @return string
	 */
	public function get_view_url(): string {
		return get_admin_url() . 'media-new.php';
	}

	/**
	 * Add a URL in media library.
	 *
	 * This is the main function for any integration of external URLs in the media library.
	 *
	 * If URL is a directory we try to import all files from this directory.
	 * If URL is a single file, this single file will be imported.
	 *
	 * The import will be use a protocol handler matching the protocol of the used URL.
	 *
	 * @param string $url The URL to add.
	 *
	 * @return bool true if anything from the URL has been added successfully.
	 */
	public function add_url( string $url ): bool {
		// get the fields.
		$fields = $this->get_fields();

		/**
		 * Filter the URL to import.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param string $url The URL.
		 * @param array $fields The fields.
		 */
		$url = apply_filters( 'efml_import_url', $url, $fields );

		$false = false;
		/**
		 * Prevent import of this single URL.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 *
		 * @param bool $false Return true if normal import should not be started.
		 * @param string $url The given URL.
		 * @param array $fields List of fields necessary for the connection.
		 *
		 * @noinspection PhpConditionAlreadyCheckedInspection
		 */
		if ( apply_filters( 'efml_prevent_import', $false, $url, $fields ) ) {
			return false;
		}

		/**
		 * Run any task before we start to import a given URL.
		 *
		 * @since        5.0.0 Available since 5.0.0.
		 *
		 * @param string $url      The given URL.
		 * @param array $fields List of fields.
		 */
		do_action( 'efml_before_import', $url, $fields );

		// get the log object.
		$log = Log::get_instance();

		/**
		 * Save the start time.
		 */
		$this->set_import_start_time();

		// remember the URL for the check of the runtime.
		$this->current_url = $url;

		/**
		 * Get the handler for this URL depending on its protocol.
		 */
		$protocol_handler_obj = Protocols::get_instance()->get_protocol_object_for_url( $url, $fields );

		/**
		 * Do nothing if URL is using a not supported tcp protocol (event will be logged via @Protocols in detail).
		 */
		if ( ! $protocol_handler_obj ) {
			return false;
		}

		/**
		 * Add the given credentials, even if none are set.
		 */
		$protocol_handler_obj->set_fields( $fields );

		/**
		 * Do nothing if the URL belongs to a service, whose credentials are defined via constants for another server.
		 */
		$blocking_service_obj = $protocol_handler_obj->get_service_blocking_by_constants();
		if ( $blocking_service_obj ) {
			/* translators: %1$s will be replaced by the service title (e.g. FTP). */
			$log->create( sprintf( __( 'The URL could not be used, as the access data for %1$s are defined as constants for another server, e.g. in your wp-config.php.', 'external-files-in-media-library' ), $blocking_service_obj->get_label() ), $url, 'error', 0, $this->get_identifier() );
			return false;
		}

		/**
		 * Do nothing if the actual user is not allowed to import files with this protocol (e.g. its service).
		 */
		if ( ! $protocol_handler_obj->is_import_allowed_for_user() ) {
			/* translators: %1$s will be replaced by the title of the protocol (e.g. DropBox). */
			$log->create( sprintf( __( 'The URL could not be used, as you are not allowed to import files from %1$s.', 'external-files-in-media-library' ), $protocol_handler_obj->get_title() ), $url, 'error', 0, $this->get_identifier() );
			return false;
		}

		// embed necessary files.
		require_once ABSPATH . 'wp-admin/includes/image.php'; // @phpstan-ignore requireOnce.fileNotFound
		require_once ABSPATH . 'wp-admin/includes/file.php'; // @phpstan-ignore requireOnce.fileNotFound
		require_once ABSPATH . 'wp-admin/includes/media.php'; // @phpstan-ignore requireOnce.fileNotFound

		/**
		 * Import directories with file list support via import run: the files are listed first and imported
		 * one by one, in the background for large directories.
		 */
		$import_runs = Import_Runs::get_instance();
		$result      = $import_runs->is_run_possible( $protocol_handler_obj ) ? $import_runs->start( $url, $protocol_handler_obj, $fields ) : null;
		if ( ! is_null( $result ) ) {
			/** This action is documented in app/ExternalFiles/Import.php */
			do_action( 'efml_after_import', $url, $fields );

			// return the result of the run.
			return $result;
		}

		/**
		 * Do nothing, if no run could be started for a synchronization with changes chosen by the user or without
		 * overwriting changed files: all changes would be made otherwise. The handling of changed files is not
		 * supported for external sources, which could not list their files.
		 */
		$sync_term_id = Synchronization::get_instance()->get_running_term_id();
		if ( empty( $import_runs->get_current_run() ) && $sync_term_id > 0 && ( ! is_null( Sync_Preview::get_instance()->get_running_selection( $sync_term_id ) ) || ( Sync_Preview::get_instance()->is_filtered( $sync_term_id ) && $protocol_handler_obj->supports_file_list() && $protocol_handler_obj->is_directory() ) ) ) {
			$log->create( __( 'The files of the external source could not be listed, so the chosen changes have not been made.', 'external-files-in-media-library' ), $url, 'error', 0, $this->get_identifier() );
			return false;
		}

		/**
		 * Get information about files under the given URL.
		 */
		$this->loading_files = true;
		try {
			$files = $protocol_handler_obj->get_url_infos();
		} finally {
			$this->loading_files = false;
		}

		/**
		 * Do nothing if check of URL resulted in empty file list.
		 */
		if ( empty( $files ) ) {
			// get the results.
			$results = Results::get_instance()->get_results();

			// get error logs for this URL.
			$log_entries = Log::get_instance()->get_logs( $url, 'error', $this->get_identifier() );

			// if they are empty, add our own hint.
			if ( empty( $results ) && empty( $log_entries ) ) {
				// create the error entry.
				$error_obj = new Url_Result();
				$error_obj->set_result_text( __( 'No files to import were found.', 'external-files-in-media-library' ) );
				$error_obj->set_url( $url );

				// add the error object to the list of errors.
				Results::get_instance()->add( $error_obj );
			}

			// do nothing more.
			return false;
		}

		/**
		 * Get user the attachment would be assigned to.
		 */
		$user_id = Helper::get_current_user_id();

		/**
		 * Get the load more marker, if set, and remove it from file list.
		 */
		$load_more = false;
		if ( isset( $files['load_more'] ) ) {
			$load_more = $files['load_more'];
			unset( $files['load_more'] );
		}

		// show deprecated hint for the old hook.
		$user_id = apply_filters_deprecated( 'eml_file_import_user', array( $user_id, $url ), '5.0.0', 'efml_file_import_user' );

		/**
		 * Filter the user_id for a single file during import.
		 *
		 * @since 1.1.0 Available since 1.1.0
		 *
		 * @param int $user_id The title generated by the importer.
		 * @param string $url The requested external URL.
		 */
		$user_id = apply_filters( 'efml_file_import_user', $user_id, $url );

		// show deprecated hint for the old hook.
		do_action_deprecated( 'eml_before_file_list', array( $url, $files ), '5.0.0', 'efml_before_file_list' );

		/**
		 * Run action just before we go through the list of resulting files.
		 */
		do_action( 'efml_before_file_list', $url, $files );

		// show progress.
		/* translators: %1$s is replaced by a URL. */
		$progress = Helper::is_cli() ? \WP_CLI\Utils\make_progress_bar( _n( 'Save the file from URL', 'Save files from URL', count( $files ), 'external-files-in-media-library' ), count( $files ) ) : '';

		/**
		 * Loop through the results and save each in the media library.
		 */
		// count the saved files.
		$saved_files = 0;

		foreach ( $files as $file_data ) {
			/**
			 * Prevent the import of this file.
			 *
			 * @since 5.0.0 Available since 5.0.0.
			 * @param bool $false Set to true to prevent the import.
			 * @param array $file_data The file data.
			 * @param string $url The used URL.
			 */
			if ( apply_filters( 'efml_prevent_file_import', $false, $file_data, $url ) ) {
				// remember that this file has been prevented on purpose.
				$this->prevented_urls[ (string) ( $file_data['url'] ?? $url ) ] = true;

				// create the error entry.
				$error_obj = new Url_Result();
				/* translators: %1$s will be replaced by a URL. */
				$error_obj->set_result_text( (string) wp_json_encode( $file_data ) );
				$error_obj->set_url( $url );
				$error_obj->set_error( false );

				// add the error object to the list of errors.
				Results::get_instance()->add( $error_obj );

				// delete the temporary file of this file, as it will not be used.
				$this->delete_temp_file( $file_data );

				// show progress.
				$progress ? $progress->tick() : '';

				// do nothing more.
				continue;
			}

			// prevent the import of this file, if it does not match the requirements (e.g. its file size).
			$error = $this->get_file_import_error( $file_data, $url );
			if ( ! empty( $error ) ) {
				// show the error.
				$this->add_file_import_error( $error, (string) ( $file_data['url'] ?? $url ) );

				// delete the temporary file of this file, as it will not be used.
				$this->delete_temp_file( $file_data );

				// show progress.
				$progress ? $progress->tick() : '';

				// do nothing more.
				continue;
			}

			// show deprecated hint for the old hook.
			do_action_deprecated( 'eml_before_file_save', array( $file_data ), '5.0.0', 'efml_before_file_save' );

			/**
			 * Run additional tasks before new external file will be added.
			 *
			 * @since 2.0.0 Available since 2.0.0.
			 * @param array $file_data The array with the file data.
			 */
			do_action( 'efml_before_file_save', $file_data );

			// get the title and url as string.
			$title    = Helper::get_as_string( $file_data['title'] );
			$file_url = Helper::get_as_string( $file_data['url'] );

			// show deprecated hint for the old hook.
			$title = apply_filters_deprecated( 'eml_file_import_title', array( $title, $file_url, $file_data ), '5.0.0', 'efml_file_import_title' );

			/**
			 * Filter the title for a single file during import.
			 *
			 * @since 1.1.0 Available since 1.1.0
			 *
			 * @param string $title     The title generated by the importer.
			 * @param string $file_url       The requested external URL.
			 * @param array<string,mixed>  $file_data List of file settings detected by the importer.
			 */
			$title = apply_filters( 'efml_file_import_title', $title, $file_url, $file_data );

			/**
			 * Filter the URL for a single file during import.
			 *
			 * @since 5.0.0 Available since 5.0.0
			 *
			 * @param string $file_url     The file URL.
			 * @param array<string,mixed>  $file_data List of file settings detected by the importer.
			 */
			$file_url = apply_filters( 'efml_file_import_file_url', $file_url, $file_data );

			/**
			 * Prepare attachment-post-settings.
			 */
			$post_array = array(
				'post_author' => $user_id,
				'post_name'   => $title,
			);

			// show deprecated hint for the old hook.
			$post_array = apply_filters_deprecated( 'eml_file_import_attachment', array( $post_array, $file_url, $file_data ), '5.0.0', 'efml_file_import_attachment' );

			/**
			 * Filter the attachment settings
			 *
			 * @since 2.0.0 Available since 2.0.0
			 *
			 * @param array<string,mixed> $post_array     The attachment settings.
			 * @param string $file_url       The requested external URL.
			 * @param array<string,mixed>  $file_data List of file settings detected by the importer.
			 */
			$post_array = apply_filters( 'efml_file_import_attachment', $post_array, $file_url, $file_data );

			// show deprecated hint for the old hook.
			do_action_deprecated( 'eml_file_import_before_save', array( $file_url ), '5.0.0', 'eml_file_import_before_save' );

			/**
			 * Run action just before the file is saved in the database.
			 *
			 * @since 2.0.0 Available since 2.0.0.
			 *
			 * @param string $file_url   The URL to import.
			 */
			do_action( 'efml_file_import_before_save', $file_url );

			/**
			 * Save this file local if it is required.
			 */
			if ( false !== $file_data['local'] ) {
				// log this event.
				$log->create( __( 'The URL will be saved locally.', 'external-files-in-media-library' ), $file_url, 'info', 2, $this->get_identifier() );

				// get the hash of the file for the next synchronization.
				$sync_hash = Synchronization::get_instance()->get_hash( $file_data );

				// import file as attachment via WP-own functions, if ID is not already set.
				if ( empty( $post_array['ID'] ) ) {
					$array         = array(
						'name'     => $title,
						'type'     => $file_data['mime-type'],
						'tmp_name' => $file_data['tmp-file'],
						'error'    => '0',
						'size'     => $file_data['filesize'],
					);
					$attachment_id = media_handle_sideload( $array, 0, null, $post_array );
				} else {
					$attachment_id = Synchronization::get_instance()->update_local_file( absint( $post_array['ID'] ), $file_data, $sync_hash );
				}

				// save the hash.
				if ( '' !== $sync_hash && ! is_wp_error( $attachment_id ) ) {
					update_post_meta( $attachment_id, Synchronization::HASH_META, $sync_hash );
				}

				// delete the tmp file (if media_handle_sideload() does not have it already done).
				if ( is_string( $file_data['tmp-file'] ) && file_exists( $file_data['tmp-file'] ) ) {
					// get WP Filesystem-handler.
					$wp_filesystem = Helper::get_wp_filesystem();
					$wp_filesystem->delete( $file_data['tmp-file'] );

					// log this event.
					$log->create( __( 'The temporary file for the import has been deleted.', 'external-files-in-media-library' ), $file_url, 'info', 2, $this->get_identifier() );
				}
			} else {
				// log this event.
				$log->create( __( 'The URL will remain external, we simply save the link to the file in the media library.', 'external-files-in-media-library' ), $url, 'info', 2, $this->get_identifier() );

				/**
				 * For all other files: simply create the attachment.
				 */
				$attachment_id = wp_insert_attachment( $post_array, $file_url );
			}

			// bail on any error.
			if ( is_wp_error( $attachment_id ) ) {
				/* translators: %1$s will be replaced by a WP-error-message */
				$log->create( sprintf( __( 'The URL could not be saved due to the following error: %1$s<br><br>Using following file data: %2$s', 'external-files-in-media-library' ), '<code>' . wp_json_encode( $attachment_id->get_error_message() ) . '</code>', '<code>' . wp_json_encode( $file_data ) . '</code>' ), $file_url, 'error', 0, $this->get_identifier() );

				// create the error entry.
				$error_obj = new Url_Result();
				/* translators: %1$s will be replaced by a URL. */
				$error_obj->set_result_text( sprintf( __( 'Error occurred during saving this file. Check the <a href="%1$s" target="_blank">log</a> for detailed information.', 'external-files-in-media-library' ), Helper::get_log_url( $file_url ) ) );
				$error_obj->set_url( $file_url );
				$error_obj->set_error( true );

				// add the error object to the list of errors.
				Results::get_instance()->add( $error_obj );

				// delete the temporary file of this file, as it will not be used.
				$this->delete_temp_file( $file_data );

				// show progress.
				$progress ? $progress->tick() : '';

				// bail to next file.
				continue;
			}

			// count this file as saved.
			++$saved_files;

			// update title for progress.
			/* translators: %1$s will be replaced by the URL. */
			update_option( 'eml_import_title_' . $user_id, sprintf( __( 'Import URL %1$s', 'external-files-in-media-library' ), esc_html( Helper::shorten_url( $file_url ) ) ) );

			// get external file object to update its settings.
			$external_file_obj = Files::get_instance()->get_file( $attachment_id );

			$no_external_object = false;
			/**
			 * Filter whether we import no external files.
			 *
			 * Return true if we only import files in the media library without external URL settings.
			 *
			 * @since 5.0.0 Available since 5.0.0.
			 *
			 * @param bool $no_external_object The marker, must be true to import the file of external URL as local file.
			 * @param string $url The used URL.
			 * @param array<string,mixed> $file_data The file data.
			 * @param File $external_file_obj The resulting external file (without any configuration yet).
			 *
			 * @noinspection PhpConditionAlreadyCheckedInspection
			 */
			if ( apply_filters( 'efml_import_no_external_file', $no_external_object, $url, $file_data, $external_file_obj ) ) {
				// show deprecated hint for the old hook.
				do_action_deprecated( 'eml_after_file_save', array( $external_file_obj, $file_data, $file_url ), '5.0.0', 'efml_after_file_save' );

				/**
				 * Run additional tasks after new external file has been added.
				 *
				 * @since 2.0.0 Available since 2.0.0.
				 * @param File $external_file_obj The object of the external file.
				 * @param array<string,mixed> $file_data The array with the file data.
				 * @param string $file_url The source URL.
				 */
				do_action( 'efml_after_file_save', $external_file_obj, $file_data, $file_url );

				// log event.
				$log->create( __( 'File from URL has been saved as local file. It will not be handled as external file.', 'external-files-in-media-library' ), $file_url, 'success', 0, $this->get_identifier() );

				// show progress.
				$progress ? $progress->tick() : '';

				// bail to next file.
				continue;
			}

			// mark this attachment as one of our own plugin through setting the URL.
			$external_file_obj->set_url( $file_url );

			// set title.
			$external_file_obj->set_title( $title );

			// set mime-type.
			$external_file_obj->set_mime_type( Helper::get_as_string( $file_data['mime-type'] ) );

			// set availability-status (true is for 'is available', false if it is not).
			$external_file_obj->set_availability( true );

			// set filesize.
			$external_file_obj->set_filesize( absint( $file_data['filesize'] ) );

			// mark if this file is an external file locally saved.
			$external_file_obj->set_is_local_saved( (bool) $file_data['local'] );

			// save the credentials on the object, if set.
			$external_file_obj->set_fields( $this->get_fields() );

			// save file-type-specific meta-data (with the temporary file of the import, if it exists).
			$external_file_obj->set_temp_file( ! empty( $file_data['tmp-file'] ) && is_string( $file_data['tmp-file'] ) ? $file_data['tmp-file'] : '' );
			$external_file_obj->set_metadata();
			$external_file_obj->set_temp_file( '' );

			// add the file to local cache, if necessary.
			$external_file_obj->add_to_proxy();

			// set date of import (this is not the attachment datetime).
			$external_file_obj->set_date();

			// set the used service.
			$external_file_obj->set_service_name( $protocol_handler_obj->get_name() );

			// log that URL has been added as file in media library.
			$log->create( __( 'URL successfully added in media library.', 'external-files-in-media-library' ), $file_url, 'success', 0, $this->get_identifier() );
			$log->create( __( 'Used following settings to save this URL in media library:', 'external-files-in-media-library' ) . ' <code>' . wp_json_encode( $file_data ) . '</code>', $file_url, 'info', 2, $this->get_identifier() );

			// show deprecated hint for the old hook.
			do_action_deprecated( 'eml_after_file_save', array( $external_file_obj, $file_data, $file_url ), '5.0.0', 'efml_after_file_save' );

			/**
			 * Run additional tasks after new external file has been added.
			 *
			 * @since 2.0.0 Available since 2.0.0.
			 * @param File $external_file_obj The object of the external file.
			 * @param array $file_data The array with the file data.
			 * @param string $file_url The source URL.
			 */
			do_action( 'efml_after_file_save', $external_file_obj, $file_data, $file_url );

			// delete the temporary file of an external file (e.g. after the download from an FTP server), as it is
			// not used anymore.
			$this->delete_temp_file( $file_data );

			// show progress.
			$progress ? $progress->tick() : '';
		}

		// finish the progress.
		$progress ? $progress->finish() : '';

		// mark to load more, if set.
		if ( $load_more ) {
			update_option( 'eml_import_url_loading_more_' . $user_id, 1 );
		}

		/**
		 * Run tasks after the import.
		 *
		 * @since        5.0.0 Available since 5.0.0.
		 *
		 * @param string $url      The given URL.
		 * @param array $fields List of fields.
		 */
		do_action( 'efml_after_import', $url, $fields );

		// return whether any file has been saved: the synchronization deletes no files otherwise.
		return $saved_files > 0;
	}

	/**
	 * Return whether the files of an import are actually loaded.
	 *
	 * Protocols use this to check a file before they load its content.
	 *
	 * @return bool
	 */
	public function is_loading_files(): bool {
		return $this->loading_files;
	}

	/**
	 * Return the error why a single file can not be imported or an empty string, if it could be imported.
	 *
	 * @param array<string,mixed> $file_data The file data (at least "url", "filesize" and "mime-type").
	 * @param string              $url The URL used for the import.
	 *
	 * @return string
	 */
	public function get_file_import_error( array $file_data, string $url ): string {
		/**
		 * Filter the error, which prevents the import of a single file.
		 *
		 * Return a text to prevent the import of this file. The text is shown as error to the user.
		 * The filter is used before the content of the file is loaded (if the protocol supports it)
		 * and before the file is saved in the media library.
		 *
		 * @since 5.6.0 Available since 5.6.0.
		 * @param string $error The error text (empty to allow the import).
		 * @param array<string,mixed> $file_data The file data.
		 * @param string $url The URL used for the import.
		 */
		return (string) apply_filters( 'efml_file_import_error', '', $file_data, $url );
	}

	/**
	 * Show an error for a single file, which has not been imported.
	 *
	 * @param string $error The error text.
	 * @param string $url The URL of the file.
	 *
	 * @return void
	 */
	public function add_file_import_error( string $error, string $url ): void {
		// create the error entry.
		$error_obj = new Url_Result();
		$error_obj->set_result_text( $error );
		$error_obj->set_url( $url );
		$error_obj->set_error( true );

		// add the error object to the list of errors.
		Results::get_instance()->add( $error_obj );

		// log this event.
		Log::get_instance()->create( $error, $url, 'error', 0, $this->get_identifier() );
	}

	/**
	 * Return whether a single file must not be loaded during an import.
	 *
	 * Protocols use this before they load the content of a file, so files which will not be imported
	 * (e.g. as they are too large) are not loaded at all. The reason is shown as error.
	 *
	 * @param array<string,mixed> $file_data The file data (at least "url", "filesize" and "mime-type").
	 *
	 * @return bool
	 */
	public function is_file_loading_prevented( array $file_data ): bool {
		// bail if no import is running (e.g. during the change of the hosting of an existing file).
		if ( ! $this->is_loading_files() ) {
			return false;
		}

		// get the URL of this file.
		$url = (string) ( $file_data['url'] ?? '' );

		// get the error.
		$error = $this->get_file_import_error( $file_data, $url );

		// bail if the file could be imported.
		if ( empty( $error ) ) {
			return false;
		}

		// show the error.
		$this->add_file_import_error( $error, $url );

		// remember that this file has been prevented on purpose.
		$this->prevented_urls[ $url ] = true;

		// prevent the loading.
		return true;
	}

	/**
	 * Delete the temporary file of the given file data, which will not be imported.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param array<string,mixed> $file_data The file data.
	 *
	 * @return void
	 */
	private function delete_temp_file( array $file_data ): void {
		// bail if no temporary file is given or it does not exist anymore.
		if ( empty( $file_data['tmp-file'] ) || ! is_string( $file_data['tmp-file'] ) || ! file_exists( $file_data['tmp-file'] ) ) {
			return;
		}

		// delete it.
		Helper::get_wp_filesystem()->delete( $file_data['tmp-file'] );
	}

	/**
	 * Return whether the import of the given URL has been prevented on purpose in this request (e.g. by the limits
	 * of the file size or of the file types), and not by an error.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param string $url The URL.
	 *
	 * @return bool
	 */
	public function is_file_prevented( string $url ): bool {
		return isset( $this->prevented_urls[ $url ] );
	}

	/**
	 * Return the import start time.
	 *
	 * @return float
	 */
	private function get_import_start_time(): float {
		return $this->start_time;
	}

	/**
	 * Set the start time.
	 *
	 * @return void
	 */
	private function set_import_start_time(): void {
		$this->start_time = microtime( true );
	}

	/**
	 * Check runtime of the actual PHP-process.
	 *
	 * If it is nearly the configured max_execution_time kill itself.
	 *
	 * Besides "max_execution_time" other timeouts exist in PHP that we cannot access.
	 * Therefore, this is only an approximation of the possible environment.
	 *
	 * As soon as the assumed maximum value is reached, all other URLs in the run are placed
	 * in the queue, and the import is aborted by killing the PHP process.
	 *
	 * @param string           $url The actual processed file URL.
	 * @param array<int,mixed> $file_list List of files to process.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function check_runtime( string $url, array $file_list ): void {
		// bail if setting is disabled.
		if ( 1 !== absint( get_option( 'eml_max_execution_check' ) ) ) {
			return;
		}

		// get max_execution_time setting in seconds.
		$max_execution_time = absint( ini_get( 'max_execution_time' ) );

		// bail if "max_execution_time" is 0 or -1 (e.g., via WP CLI).
		if ( $max_execution_time <= 0 ) {
			return;
		}

		// check at 80 percent of the max execution time, but never below 5 seconds.
		$max_execution_time = max( 5, (int) floor( $max_execution_time * 0.8 ) );

		// get the actual runtime.
		$runtime = microtime( true ) - $this->get_import_start_time();

		// cancel process if runtime is nearly reached.
		if ( $runtime >= $max_execution_time ) {
			// add the actual URL (e.g. the directory) to the queue: on its processing, the files imported until now
			// are skipped as they are already in the media library.
			if ( ! empty( $this->current_url ) && ! Extensions\Queue::get_instance()->add( $this->current_url, $this->get_fields() ) ) {
				// log the event.
				Log::get_instance()->create( __( 'Import process was terminated because it took too long and would have reached the maximum execution time in hosting. The files, which have not been imported, could not be saved in the queue. Please start the import again.', 'external-files-in-media-library' ), $this->current_url, 'error', 0, $this->get_identifier() );

				// kill process.
				exit;
			}

			// log the event.
			Log::get_instance()->create( __( 'Import process was terminated because it took too long and would have reached the maximum execution time in hosting. The files to be imported have been saved in the queue and will now be imported automatically in the background.', 'external-files-in-media-library' ), $this->current_url, 'info', 2, $this->get_identifier() );

			// kill process.
			exit;
		}
	}

	/**
	 * URL-decode the file-title if it is used in the admin (via AJAX).
	 * Also sanitize the filename for full compatibility with requirements (incl. file extension).
	 *
	 * @param string              $title The title to optimize.
	 * @param string              $url The used URL.
	 * @param array<string,mixed> $file_data The file data.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function optimize_file_title( string $title, string $url, array $file_data ): string {
		$title = sanitize_file_name( urldecode( $title ) );

		// bail if title does contain an "." as it seems to be had a file extension.
		if ( false !== str_contains( $title, '.' ) ) {
			return $title;
		}

		// get all possible mime-types.
		$mime_types = Helper::get_possible_mime_types();

		// bail with half title if mime type is unknown.
		if ( empty( $mime_types[ $file_data['mime-type'] ] ) ) {
			return $title;
		}

		// return title with added file extension.
		return $title . '.' . $mime_types[ $file_data['mime-type'] ]['ext'];
	}

	/**
	 * Set the file title.
	 *
	 * @param string              $title The title.
	 * @param string              $url   The used URL.
	 * @param array<string,mixed> $file_data The file data.
	 *
	 * @return string
	 */
	public function set_file_title( string $title, string $url, array $file_data ): string {
		// bail if title is set.
		if ( ! empty( $title ) ) {
			return $title;
		}

		// get URL data.
		$url_info = wp_parse_url( $url );

		// bail if "url_info" is empty.
		if ( empty( $url_info ) ) {
			return $title;
		}

		// get all possible mime-types our plugin supports.
		$mime_types = Helper::get_possible_mime_types();

		// get basename of path, if available.
		$title = '';
		if ( ! empty( $url_info['path'] ) ) {
			$title = basename( $url_info['path'] );
		}

		// add file extension if we support the mime-type and if the title does not have any atm.
		if ( ! empty( $mime_types[ $file_data['mime-type'] ] ) && empty( pathinfo( $title, PATHINFO_EXTENSION ) ) ) {
			$title .= '.' . $mime_types[ $file_data['mime-type'] ]['ext'];
		}

		// return resulting list of file data.
		return $title;
	}

	/**
	 * Mark whether the calling code has checked the permission for the following imports itself.
	 *
	 * Used by code, which imports URLs on behalf of its own checks (e.g. the hook "efml_add_url" or the product
	 * import of WooCommerce), so the protocols do not check the capability of their service again. Reset it after
	 * the import.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param bool $checked True if the permission has been checked by the caller.
	 *
	 * @return void
	 */
	public function set_permission_checked_by_caller( bool $checked ): void {
		$this->permission_checked_by_caller = $checked;
	}

	/**
	 * Return whether the calling code has checked the permission for the actual import itself.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @return bool
	 */
	public function is_permission_checked_by_caller(): bool {
		return $this->permission_checked_by_caller;
	}

	/**
	 * Return a unique import identifier.
	 *
	 * Create one if it does not already exist.
	 *
	 * @return string
	 */
	public function get_identifier(): string {
		// create a new identifier if none exist atm.
		if ( empty( $this->identifier ) ) {
			$this->identifier = uniqid( '', true );
		}

		// return the identifier.
		return $this->identifier;
	}

	/**
	 * Return the ID of the external source, which the actual request (e.g. the import via AJAX) wants to use for the
	 * import, or 0 if none is requested or the actual user could not use it.
	 *
	 * The external source is only used, if the actual user is allowed to use it and its service is not blocked by
	 * constants for another server, like the import dialog checks it.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @return int
	 */
	public function get_requested_term_id(): int {
		// get the term ID from the request.
		$term_id = absint( Request::get( INPUT_POST, 'term', FILTER_SANITIZE_NUMBER_INT ) );

		// bail if none is requested.
		if ( 0 === $term_id ) {
			return 0;
		}

		// bail if the actual user could not use it.
		if ( ! \ExternalFilesInMediaLibrary\Plugin\Admin\Source_Sharing::get_instance()->is_source_usable_for_current_user( $term_id ) || \ExternalFilesInMediaLibrary\Services\Services::get_instance()->is_source_blocked_by_constants( $term_id ) ) {
			return 0;
		}

		// return the ID.
		return $term_id;
	}

	/**
	 * Set the external source, if given.
	 *
	 * @param File $external_file_obj The external file object.
	 *
	 * @return void
	 */
	public function set_external_source( File $external_file_obj ): void {
		// get the term_id.
		$term_id = $this->get_requested_term_id();

		// check the object config if no term ID is set until now.
		if ( 0 === $term_id ) {
			$term_id = $this->get_term_id();
		}

		// bail if no term ID is set.
		if ( 0 === $term_id ) {
			return;
		}

		// assign the file to this archive.
		wp_set_object_terms( $external_file_obj->get_id(), $term_id, Taxonomy::get_instance()->get_name() );
	}

	/**
	 * Add a task to set the user agent for any request.
	 *
	 * @return void
	 */
	public function add_task_to_set_user_agent(): void {
		// bail if disabled.
		if ( 1 !== absint( get_option( 'eml_add_user_agent' ) ) ) {
			return;
		}

		// add the hook.
		add_filter( 'http_headers_useragent', array( $this, 'add_user_agent' ) );
	}

	/**
	 * Extend the user agent for requests with our plugin name.
	 *
	 * @param string $user_agent The user agent string.
	 *
	 * @return string
	 */
	public function add_user_agent( string $user_agent ): string {
		$string_to_add = '; Plugin ' . Helper::get_plugin_name();

		/**
		 * Filter the User Agent string wie add to each User Agent header (if enabled in settings).
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 *
		 * @param string $string_to_add The string to add.
		 */
		return $user_agent . apply_filters( 'efml_user_agent', $string_to_add );
	}

	/**
	 * Return the term ID used for this import.
	 *
	 * @return int
	 */
	public function get_term_id(): int {
		return $this->term_id;
	}

	/**
	 * Set the term ID used for this import.
	 *
	 * @param int $term_id The term ID to use.
	 *
	 * @return void
	 */
	public function set_term_id( int $term_id ): void {
		$this->term_id = $term_id;

		// remember it, as services could need the connection of its owner.
		\ExternalFilesInMediaLibrary\Plugin\Admin\Source_Sharing::get_instance()->set_used_term_id( $term_id );
	}

	/**
	 * Decode the file URL just before it is saved in media library.
	 *
	 * @param string $url The given URL.
	 *
	 * @return string
	 */
	public function set_url_decoded( string $url ): string {
		return urldecode( $url );
	}

	/**
	 * Return the permission name to use this listing.
	 *
	 * @return string
	 */
	public function get_permission_name(): string {
		return 'efml_cap_' . $this->get_name();
	}

	/**
	 * Return the default roles, which should be allowed to use this service after install.
	 *
	 * @return array<int,string>
	 */
	public function get_default_roles(): array {
		return array( 'administrator', 'editor' );
	}
}
