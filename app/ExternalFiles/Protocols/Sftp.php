<?php
/**
 * File, which handles the SSH/SFTP support.
 *
 * Hint:
 * Files loaded with this protocol MUST be saved local to use them via http.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles\Protocols;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use Error;
use ExternalFilesInMediaLibrary\ExternalFiles\Import;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base;
use ExternalFilesInMediaLibrary\ExternalFiles\Results;
use ExternalFilesInMediaLibrary\ExternalFiles\Results\Url_Result;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use WP_Error;
use WP_Filesystem_Base;
use WP_Filesystem_SSH2;

/**
 * Object to handle the SSH/SFTP-protocol.
 */
class Sftp extends Protocol_Base {
	/**
	 * Internal protocol name.
	 *
	 * @var string
	 */
	protected string $name = 'sftp';

	/**
	 * The errors of the last failed connection.
	 *
	 * @var WP_Error|null
	 */
	private ?WP_Error $connection_errors = null;

	/**
	 * List of supported tcp protocols.
	 *
	 * @var array<string,int>
	 */
	protected array $tcp_protocols = array(
		'sftp' => 22,
	);

	/**
	 * List of SSH connections, shared by all objects in this request (e.g. for the files of an import run).
	 *
	 * @var array<WP_Filesystem_SSH2>
	 */
	private static array $ssh_connections = array();

	/**
	 * Initialize the object to handle SFTP/SSH-connections.
	 *
	 * @param string $url The URL to use.
	 */
	public function __construct( string $url ) {
		// load necessary classes.
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php'; // @phpstan-ignore requireOnce.fileNotFound
		}
		if ( ! class_exists( 'WP_Filesystem_Base' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php'; // @phpstan-ignore requireOnce.fileNotFound
		}
		if ( ! class_exists( 'WP_Filesystem_SSH2' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-ssh2.php'; // @phpstan-ignore requireOnce.fileNotFound
		}

		// call parent constructor.
		parent::__construct( $url );
	}

	/**
	 * Return the title of this protocol object.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'SFTP/SSH', 'external-files-in-media-library' );
	}

	/**
	 * Return whether this protocol could list the files of a directory page by page.
	 *
	 * @return bool
	 */
	public function supports_file_list(): bool {
		return true;
	}

	/**
	 * Return whether the URL of this object is a directory.
	 *
	 * @return bool
	 */
	public function is_directory(): bool {
		// bail if no credentials are set.
		if ( ! $this->has_fields_with_credentials() ) {
			return false;
		}

		// get the path.
		$path = wp_parse_url( $this->get_url(), PHP_URL_PATH );

		// bail if no path is given.
		if ( ! is_string( $path ) ) {
			return false;
		}

		// get the connection.
		$ssh_connection = $this->get_connection( $this->get_url() );

		// return whether the path is a directory.
		return $ssh_connection && $ssh_connection->is_dir( $path );
	}

	/**
	 * Return whether this protocol could use the files of subdirectories during a synchronization.
	 *
	 * @return bool
	 */
	public function supports_subdirectories(): bool {
		return true;
	}

	/**
	 * Return the files of the given directory on the given connection, also of its subdirectories, if they should be used.
	 *
	 * Links to directories are never followed.
	 *
	 * @param WP_Filesystem_Base $ssh_connection The connection.
	 * @param string             $path           The path of the directory.
	 *
	 * @return array<string,array<string,mixed>>|false
	 */
	private function get_files_of_directory( WP_Filesystem_Base $ssh_connection, string $path ): array|false {
		return $this->get_directory_entries(
			$path,
			static function ( string $directory ) use ( $ssh_connection ) {
				return $ssh_connection->dirlist( $directory );
			},
			static function ( string $directory ) use ( $ssh_connection ): bool {
				// bail if this is not a connection via SSH2.
				if ( ! $ssh_connection instanceof WP_Filesystem_SSH2 || ! function_exists( 'ssh2_sftp_lstat' ) ) {
					return false;
				}

				// bail if the SFTP connection does not exist.
				$sftp_link = $ssh_connection->sftp_link;
				if ( ! is_resource( $sftp_link ) ) {
					return false;
				}

				// get the data of the entry itself (not of its target).
				$stat = @ssh2_sftp_lstat( $sftp_link, $directory ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

				// return whether this is a link.
				return is_array( $stat ) && 0120000 === ( absint( $stat['mode'] ) & 0170000 );
			}
		);
	}

	/**
	 * Return one page of the files in the directory of the URL of this object.
	 *
	 * Like the import of a directory, only the files directly in the directory are used, during a synchronization
	 * also the files of the subdirectories, if this is enabled.
	 *
	 * @param string $cursor The cursor for the requested page.
	 *
	 * @return array{files: array<int,array{url: string, media-url?: string, filesize?: int, last-modified?: int}>, cursor: string}|false
	 */
	public function get_file_list( string $cursor ): array|false {
		// get the complete list of the directory, loaded once per request.
		$files = $this->get_cached_file_list(
			function () {
				// get the path.
				$path = wp_parse_url( $this->get_url(), PHP_URL_PATH );

				// bail if no path is given.
				if ( ! is_string( $path ) ) {
					return false;
				}

				// get the connection.
				$ssh_connection = $this->get_connection( $this->get_url() );

				// bail if connection could not be established.
				if ( ! $ssh_connection ) {
					return false;
				}

				// get the list of the directory.
				$file_list = $this->get_files_of_directory( $ssh_connection, $path );

				// bail if list could not be loaded.
				if ( ! is_array( $file_list ) ) {
					Log::get_instance()->create( __( 'SFTP-directory returns no files.', 'external-files-in-media-library' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );
					return false;
				}

				// collect the files.
				$files = array();
				foreach ( $file_list as $filename => $settings ) {
					// add the file.
					$files[] = array(
						'url'           => trailingslashit( $this->get_url() ) . $filename,
						'filesize'      => absint( $settings['size'] ),
						'last-modified' => absint( $settings['lastmodunix'] ),
					);
				}

				// return the list.
				return $files;
			},
			'' === $cursor
		);

		// bail on errors.
		if ( false === $files ) {
			return false;
		}

		// return the requested page.
		return $this->get_file_list_page( $files, $cursor );
	}

	/**
	 * Return infos to each given URL.
	 *
	 * @return array<int|string,array<string,mixed>> List of file-infos.
	 */
	public function get_url_infos(): array {
		// initialize list of files.
		$files = array();

		// bail if no credentials are set.
		if ( ! $this->has_fields_with_credentials() ) {
			Log::get_instance()->create( __( 'Missing credentials for import from SFTP-URL.', 'external-files-in-media-library' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );

			return array();
		}

		// get the path from given URL.
		$parse_url = wp_parse_url( $this->get_url() );

		// bail if validation is not resulting in an array.
		if ( ! is_array( $parse_url ) ) {
			Log::get_instance()->create( __( 'SFTP-URL looks not like a URL.', 'external-files-in-media-library' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );

			return array();
		}

		// bail if path does not exist in an array.
		if ( ! isset( $parse_url['path'] ) ) {
			return array();
		}

		// get the path.
		$path = $parse_url['path'];

		// connect via SSH.
		$ssh_connection = $this->get_connection( $this->get_url() );

		// bail if connection failed.
		if ( ! $ssh_connection ) {
			return array();
		}

		// if SFTP-path is a directory, import all files from there.
		if ( $ssh_connection->is_dir( $path ) ) {
			// show deprecated hint for the old hook.
			do_action_deprecated( 'eml_sftp_directory_import_start', array( $this->get_url() ), '5.0.0', 'efml_sftp_directory_import_start' );

			/**
			 * Run action on beginning of presumed directory import.
			 *
			 * @since 2.0.0 Available since 2.0.0.
			 *
			 * @param string $url   The URL to import.
			 */
			do_action( 'efml_sftp_directory_import_start', $this->get_url() );

			// get the files from SFTP directory as list (also from its subdirectories, if they should be used).
			$file_list = $this->get_files_of_directory( $ssh_connection, $path );
			if ( empty( $file_list ) ) {
				Log::get_instance()->create( __( 'SFTP-directory returns no files.', 'external-files-in-media-library' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );

				return array();
			}

			// show deprecated hint for the old hook.
			do_action_deprecated( 'eml_sftp_directory_import_files', array( $this->get_url(), $file_list ), '5.0.0', 'efml_sftp_directory_import_files' );

			/**
			 * Run action if we have files to check.
			 *
			 * @since 2.0.0 Available since 2.0.0.
			 *
			 * @param string $url   The URL to import.
			 * @param array $file_list List of files.
			 */
			do_action( 'efml_sftp_directory_import_files', $this->get_url(), $file_list );

			// show progress.
			/* translators: %1$s is replaced by a URL. */
			$progress = Helper::is_cli() ? \WP_CLI\Utils\make_progress_bar( sprintf( __( 'Check files from presumed directory URL %1$s', 'external-files-in-media-library' ), esc_url( $this->get_url() ) ), count( $file_list ) ) : '';

			// loop through the matches.
			foreach ( $file_list as $filename => $settings ) {
				// bail if this entry is a directory.
				if ( 'd' === $settings['type'] ) {
					continue;
				}

				// get the file path on SFTP.
				$file_path = trailingslashit( $path ) . $filename;

				// get URL.
				$file_url = trailingslashit( $this->get_url() ) . $filename;

				// check for duplicate.
				if ( $this->check_for_duplicate( $file_url ) ) {
					Log::get_instance()->create( __( 'Specified URL already exists in your media library.', 'external-files-in-media-library' ), esc_url( $file_path ), 'error', 0, Import::get_instance()->get_identifier() );

					// show progress.
					$progress ? $progress->tick() : '';

					// bail on duplicate.
					continue;
				}

				// show deprecated hint for the old hook.
				do_action_deprecated( 'eml_sftp_directory_import_file_check', array( $file_url ), '5.0.0', 'efml_sftp_directory_import_file_check' );

				/**
				 * Run action just before the file check via SFTP-protocol.
				 *
				 * @since 5.0.0 Available since 5.0.0.
				 *
				 * @param string $file_url   The URL to import.
				 */
				do_action( 'efml_sftp_directory_import_file_check', $file_url );

				// get the file data.
				$results = $this->get_url_info( $file_url );

				// show progress.
				$progress ? $progress->tick() : '';

				// bail if results are empty.
				if ( empty( $results ) ) {
					/** This action is documented in app/ExternalFiles/Protocols/Http.php */
					do_action( 'efml_listed_file_not_loaded', $file_url );
					continue;
				}

				// add the URL to the results.
				$results['url'] = $file_url;

				// show deprecated hint for the old hook.
				do_action_deprecated( 'eml_sftp_directory_import_file_before_to_list', array( $file_url, $file_list ), '5.0.0', 'efml_sftp_directory_import_file_before_to_list' );

				/**
				 * Run action just before the file is added to the list.
				 *
				 * @since 2.0.0 Available since 2.0.0.
				 *
				 * @param string $file_url   The URL to import.
				 * @param array $file_list List of files.
				 */
				do_action( 'efml_sftp_directory_import_file_before_to_list', $file_url, $file_list );

				// add the file to the list.
				$files[] = $results;
			}

			// finish progress.
			$progress ? $progress->finish() : '';
		} else {
			// add the file to the list.
			$results = $this->get_url_info( $this->get_url() );

			// bail if results are empty.
			if ( empty( $results ) ) {
				return array();
			}

			// add the file to the list.
			$files[] = $results;
		}

		$instance = $this;

		// show deprecated hint for the old hook.
		$files = apply_filters_deprecated( 'eml_external_files_infos', array( $files, $instance ), '5.0.0', 'efml_external_files_infos' );

		/**
		 * Filter list of files during this import.
		 *
		 * @since 3.0.0 Available since 3.0.0
		 * @param array<int,array<string,mixed>> $files List of files.
		 * @param Protocol_Base $instance The import object.
		 */
		return apply_filters( 'efml_external_files_infos', $files, $instance );
	}

	/**
	 * Return infos about single given URL.
	 *
	 * @param string $url The SSH/SFTP path.
	 *
	 * @return array<string,mixed>
	 */
	public function get_url_info( string $url ): array {
		// get the path of the file on the server, as the SFTP connection expects paths, not URLs.
		$file_path = (string) wp_parse_url( $url, PHP_URL_PATH );

		// bail if no path is given.
		if ( empty( $file_path ) ) {
			return array();
		}

		// initialize the file infos array.
		$results = array(
			'title'         => basename( $file_path ),
			'filesize'      => '0',
			'mime-type'     => '',
			'tmp-file'      => '',
			'local'         => true,
			'url'           => $url,
			'last-modified' => '',
		);

		// get the FTP connection handler.
		$ssh_connection = $this->get_connection( $url );

		// bail if connection failed.
		if ( ! $ssh_connection ) {
			Log::get_instance()->create( __( 'SFTP-Connection failed.', 'external-files-in-media-library' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );

			// return empty array as we got not the file.
			return array();
		}

		// bail if file does not exist.
		if ( ! $ssh_connection->is_readable( $file_path ) ) {
			Log::get_instance()->create( __( 'SFTP-URL is not readable.', 'external-files-in-media-library' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );

			// return empty array as we got not the file.
			return array();
		}

		// get the mime types.
		$mime_type            = wp_check_filetype( $results['title'] );
		$results['mime-type'] = $mime_type['type'];

		// get the size.
		$results['filesize'] = $ssh_connection->size( $file_path );

		// get the last modified date.
		$results['last-modified'] = $ssh_connection->mtime( $file_path );

		// bail if this file must not be loaded during an import (e.g. as it is too large).
		if ( Import::get_instance()->is_file_loading_prevented( $results ) ) {
			return array();
		}

		// get WP Filesystem-handler.
		$wp_filesystem = Helper::get_wp_filesystem();

		// set the file as tmp-file for import with appropriate file extension.
		$tmp_file_name       = wp_tempnam();
		$results['tmp-file'] = str_replace( '.tmp', '', $tmp_file_name . '.' . $mime_type['ext'] );

		// remove the file of "wp_tempnam()", if it is not used.
		if ( $results['tmp-file'] !== $tmp_file_name ) {
			$wp_filesystem->delete( $tmp_file_name );
		}

		// download the file directly into the tmp file, so it is not loaded completely into memory.
		$downloaded = Helper::download_from_remote_filesystem( $ssh_connection, $file_path, $results['tmp-file'] );

		// bail if the file could not be downloaded or is empty.
		if ( false === $downloaded || ( true === $downloaded && 0 === wp_filesize( $results['tmp-file'] ) ) ) {
			// remove the incomplete tmp file.
			if ( $wp_filesystem->exists( $results['tmp-file'] ) ) {
				$wp_filesystem->delete( $results['tmp-file'] );
			}

			Log::get_instance()->create( __( 'SFTP-URL could not be not read.', 'external-files-in-media-library' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );

			// return empty array as we got not the file.
			return array();
		}

		// load the file via its content, if the connection could not download it directly.
		try {
			if ( is_null( $downloaded ) ) {
				// get the contents of the file.
				$file_content = $ssh_connection->get_contents( $file_path );

				// bail if file content could not be read.
				if ( ! $file_content ) {
					Log::get_instance()->create( __( 'SFTP-URL could not be not read.', 'external-files-in-media-library' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );

					// return empty array as we got not the file.
					return array();
				}

				// and save the file there.
				$wp_filesystem->put_contents( $results['tmp-file'], $file_content );
			}
		} catch ( Error $e ) {
			// create the error entry.
			$error_obj = new Url_Result();
			/* translators: %1$s will be replaced by a URL. */
			$error_obj->set_result_text( sprintf( __( 'Error occurred during requesting this file. Check the <a href="%1$s" target="_blank">log%2$s</a> for detailed information.', 'external-files-in-media-library' ), Helper::get_log_url( $url ), Helper::get_a11n_window_hint() ) );
			$error_obj->set_url( $url );
			$error_obj->set_error( true );

			// add the error object to the list of errors.
			Results::get_instance()->add( $error_obj );

			// add log entry.
			Log::get_instance()->create( __( 'The following error occurred:', 'external-files-in-media-library' ) . ' <code>' . $e->getMessage() . '</code>', $url, 'error' );

			// do nothing more.
			return array();
		}

		$response_headers = array();

		// show deprecated hint for the old hook.
		$results = apply_filters_deprecated( 'eml_external_file_infos', array( $results, $url, $response_headers ), '5.0.0', 'efml_external_file_infos' );

		/**
		 * Filter the data of a single file during import.
		 *
		 * @since 1.1.0 Available since 1.1.0
		 *
		 * @param array  $results List of detected file settings.
		 * @param string $url     The requested external URL.
		 * @param array $response_headers The response header.
		 */
		return apply_filters( 'efml_external_file_infos', $results, $url, $response_headers );
	}

	/**
	 * Return the errors of the last failed connection with this object ("connect" or "auth" as code).
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return WP_Error|null Null, if no connection has failed.
	 */
	public function get_connection_errors(): ?WP_Error {
		return $this->connection_errors;
	}

	/**
	 * Get the SFTP connection for given connection arguments.
	 *
	 * @param string $url The URL to use for the connection.
	 *
	 * @return false|WP_Filesystem_Base
	 */
	public function get_connection( string $url ): false|WP_Filesystem_Base {
		// get the path from given URL.
		$parse_url = wp_parse_url( $url );

		// bail if scheme or host could not be read.
		if ( ! isset( $parse_url['scheme'], $parse_url['host'] ) ) {
			return false;
		}

		// get the fields for this URL.
		$fields = $this->get_fields_for_url( $url );

		// bail if fields are missing.
		if ( empty( $fields['login']['value'] ) || empty( $fields['password']['value'] ) || ! is_string( $fields['login']['value'] ) || ! is_string( $fields['password']['value'] ) ) {
			return false;
		}

		// define ssh/sftp connection parameter.
		$connection_arguments = array(
			'port'     => absint( $this->get_port_by_url( $parse_url ) ),
			'hostname' => $parse_url['host'],
			'username' => $fields['login']['value'],
			'password' => $fields['password']['value'],
		);

		// bail if hostname is not set.
		if ( empty( $connection_arguments['hostname'] ) ) {
			return false;
		}

		// get JSON content of the arguments.
		$connection_arguments_json = wp_json_encode( $connection_arguments );

		// bail if JSON could not be generated.
		if ( ! $connection_arguments_json ) {
			return false;
		}

		// check if connection is already in the cache.
		if ( ! empty( self::$ssh_connections[ md5( $connection_arguments_json ) ] ) ) {
			return self::$ssh_connections[ md5( $connection_arguments_json ) ];
		}

		// get the connection.
		$connection = new WP_Filesystem_SSH2( $connection_arguments );

		// bail if connection was not successfully.
		if ( ! $connection->connect() ) {
			$this->connection_errors = $connection->errors;

			/* translators: %1$s will be replaced by the file-URL */
			Log::get_instance()->create( sprintf( __( 'SSH/SFTP-Connection failed. Check the server-name %1$s and the given credentials. Error: %2$s', 'external-files-in-media-library' ), $connection_arguments['hostname'], '<code>' . wp_json_encode( $connection->errors ) . '</code>' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );
			return false;
		}

		// add connection to the list.
		self::$ssh_connections[ md5( $connection_arguments_json ) ] = $connection;

		// return the connection object.
		return $connection;
	}

	/**
	 * Return the name of the service, whose capability is needed to import files with this protocol.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @return string
	 */
	protected function get_service_name_for_permission(): string {
		return 'ftp';
	}

	/**
	 * Return whether the file using this protocol is available.
	 *
	 * This depends on the hosting, e.g., if necessary libraries are available.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return function_exists( 'ssh2_connect' );
	}

	/**
	 * Files from SFTP should be saved local every time.
	 *
	 * @return bool
	 */
	public function should_be_saved_local(): bool {
		return true;
	}

	/**
	 * SFTP-URLs could not check its availability.
	 *
	 * @return bool
	 */
	public function can_check_availability(): bool {
		return false;
	}

	/**
	 * SFTP-files could not change its hosting.
	 *
	 * @return bool
	 */
	public function can_change_hosting(): bool {
		return false;
	}

	/**
	 * Return the link to the given URL.
	 *
	 * @return string
	 */
	public function get_link(): string {
		return basename( $this->get_url() );
	}
}
