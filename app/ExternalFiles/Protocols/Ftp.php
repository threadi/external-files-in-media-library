<?php
/**
 * File, which handles the FTP-/FTPS-support.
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
use WP_Filesystem_FTPext;

/**
 * Object to handle the FTP-/FTPS protocol.
 */
class Ftp extends Protocol_Base {
	/**
	 * Internal protocol name.
	 *
	 * @var string
	 */
	protected string $name = 'ftp';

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
		'ftp'  => 21,
		'ftps' => 21,
	);

	/**
	 * List of FTP-connections, shared by all objects in this request (e.g. for the files of an import run).
	 *
	 * @var array<WP_Filesystem_FTPext>
	 */
	private static array $ftp_connections = array();

	/**
	 * Initialize the object to handle FTP-connections.
	 *
	 * @param string $url The URL to use.
	 */
	public function __construct( string $url ) {
		// typically this is not defined, so we set it up if.
		// PHP stops FTP connections with an error, if the timeout is not greater than 0: use 30 seconds like WordPress then.
		if ( ! defined( 'FS_CONNECT_TIMEOUT' ) ) {
			$timeout = absint( get_option( 'eml_timeout' ) );
			define( 'FS_CONNECT_TIMEOUT', $timeout > 0 ? $timeout : 30 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WP core constant required by WP_Filesystem_FTPext.
		}

		// load necessary classes.
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php'; // @phpstan-ignore requireOnce.fileNotFound
		}
		if ( ! class_exists( 'WP_Filesystem_Base' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php'; // @phpstan-ignore requireOnce.fileNotFound
		}
		if ( ! class_exists( 'WP_Filesystem_FTPext' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-ftpext.php'; // @phpstan-ignore requireOnce.fileNotFound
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
		return __( 'FTP', 'external-files-in-media-library' );
	}

	/**
	 * Check the given URL regarding its string.
	 *
	 * Return true if URL is ok.
	 * Return false if URL is not ok.
	 *
	 * @param string $url The URL to check.
	 *
	 * @return bool
	 */
	public function check_url( string $url ): bool {
		// check for duplicate.
		if ( $this->check_for_duplicate( $url ) ) {
			// log event.
			Log::get_instance()->create( __( 'Specified URL already exists in your media library.', 'external-files-in-media-library' ), esc_url( $this->get_url() ), 'error', 0, Import::get_instance()->get_identifier() );

			// return false as URL is a duplicate.
			return false;
		}

		// all ok with the url.
		$return = apply_filters_deprecated( 'eml_check_url', array( true, $this->get_url() ), '5.0.0', 'efml_check_url' );

		/**
		 * Filter the resulting for checking an external URL.
		 *
		 * @since 1.1.0 Available since 1.1.0
		 *
		 * @param bool $return The result of this check.
		 * @param string $url The requested external URL.
		 */
		return apply_filters( 'efml_check_url', $return, $this->get_url() );
	}

	/**
	 * Check the availability of a given URL.
	 *
	 * @param string $url The given URL.
	 *
	 * @return bool true if file is available, false if not.
	 */
	public function check_availability( string $url ): bool {
		return true;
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
		if ( empty( $this->get_fields() ) ) {
			return false;
		}

		// get the path.
		$path = wp_parse_url( $this->get_url(), PHP_URL_PATH );

		// bail if no path is given.
		if ( ! is_string( $path ) ) {
			return false;
		}

		// get the connection.
		$ftp_connection = $this->get_connection( $this->get_url() );

		// return whether the path is a directory.
		return $ftp_connection && $ftp_connection->is_dir( $path );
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
	 * Links to directories are never followed, as FTP servers return them as links and not as directories.
	 *
	 * @param WP_Filesystem_Base $ftp_connection The connection.
	 * @param string             $path           The path of the directory.
	 *
	 * @return array<string,array<string,mixed>>|false
	 */
	private function get_files_of_directory( WP_Filesystem_Base $ftp_connection, string $path ): array|false {
		return $this->get_directory_entries(
			$path,
			static function ( string $directory, bool $is_subdirectory = false ) use ( $ftp_connection ) {
				// get the list.
				$list = $ftp_connection->dirlist( $directory );

				// an empty subdirectory is returned as error: it is empty, if it could be opened.
				if ( false === $list && $is_subdirectory && $ftp_connection->is_dir( $directory ) ) {
					return array();
				}

				// return the list.
				return $list;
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
				$ftp_connection = $this->get_connection( $this->get_url() );

				// bail if connection could not be established.
				if ( ! $ftp_connection ) {
					return false;
				}

				// get the list of the directory.
				$file_list = $this->get_files_of_directory( $ftp_connection, $path );

				// bail if list could not be loaded.
				if ( ! is_array( $file_list ) ) {
					Log::get_instance()->create( __( 'FTP-directory returns no files.', 'external-files-in-media-library' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );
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

		// bail if no fields are set.
		if ( empty( $this->get_fields() ) ) {
			Log::get_instance()->create( __( 'Missing credentials for import from FTP-path.', 'external-files-in-media-library' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );
			return array();
		}

		// get the path from given URL.
		$parse_url = wp_parse_url( $this->get_url() );

		// bail if validation is not resulting in an array.
		if ( ! is_array( $parse_url ) ) {
			Log::get_instance()->create( __( 'FTP-path looks not like a URL.', 'external-files-in-media-library' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );
			return array();
		}

		// bail if scheme, path and host could not be read.
		if ( ! isset( $parse_url['scheme'], $parse_url['host'], $parse_url['path'] ) ) {
			return array();
		}

		// get the scheme.
		$scheme = $parse_url['scheme'];

		// get the host, with the port if one is given.
		$host = $parse_url['host'] . ( isset( $parse_url['port'] ) ? ':' . absint( $parse_url['port'] ) : '' );

		// get the path.
		$path = $parse_url['path'];

		// connect via FTP.
		$ftp_connection = $this->get_connection( $this->get_url() );

		// bail if connection failed.
		if ( ! $ftp_connection ) {
			return array();
		}

		// if FTP-path is a directory, import all files from there.
		if ( $ftp_connection->is_dir( $path ) ) {
			$url = $this->get_url();

			// show deprecated hint for the old hook.
			do_action_deprecated( 'eml_ftp_directory_import_start', array( $url ), '5.0.0', 'efml_ftp_directory_import_start' );

			/**
			 * Run action on beginning of presumed directory import via FTP-protocol.
			 *
			 * @since 2.0.0 Available since 2.0.0.
			 *
			 * @param string $url   The URL to import.
			 */
			do_action( 'efml_ftp_directory_import_start', $url );

			// get the files from FTP directory as list (also from its subdirectories, if they should be used).
			$file_list = $this->get_files_of_directory( $ftp_connection, $path );
			if ( empty( $file_list ) ) {
				/* translators: %1$s will be replaced by the file-URL */
				Log::get_instance()->create( __( 'FTP-directory returns no files.', 'external-files-in-media-library' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );

				// exit the process.
				return array();
			}

			// show deprecated hint for the old hook.
			do_action_deprecated( 'eml_ftp_directory_import_files', array( $url, $file_list ), '5.0.0', 'efml_ftp_directory_import_files' );

			/**
			 * Run action if we have files to check via FTP-protocol.
			 *
			 * @since 2.0.0 Available since 2.0.0.
			 *
			 * @param string $url   The URL to import.
			 * @param array<string,mixed> $file_list List of files.
			 */
			do_action( 'efml_ftp_directory_import_files', $url, $file_list );

			// show progress.
			/* translators: %1$s is replaced by a URL. */
			$progress = Helper::is_cli() ? \WP_CLI\Utils\make_progress_bar( sprintf( __( 'Check files from presumed directory URL %1$s', 'external-files-in-media-library' ), esc_url( $this->get_url() ) ), count( $file_list ) ) : '';

			// loop through the matches.
			foreach ( $file_list as $filename => $settings ) {
				// get the file path on the FTP.
				$file_path = $scheme . '://' . $host . trailingslashit( $path ) . $filename;

				// get URL.
				$file_url = trailingslashit( $this->get_url() ) . $filename;

				// check for duplicate.
				if ( $this->check_for_duplicate( $file_url ) ) {
					Log::get_instance()->create( __( 'Given file already exists in your media library.', 'external-files-in-media-library' ), esc_url( $file_path ), 'error', 0, Import::get_instance()->get_identifier() );

					// show progress.
					$progress ? $progress->tick() : '';

					// bail on a duplicate file.
					continue;
				}

				// show deprecated hint for the old hook.
				do_action_deprecated( 'eml_ftp_directory_import_file_check', array( $file_url ), '5.0.0', 'efml_ftp_directory_import_file_check' );

				/**
				 * Run action just before the file check via FTP-protocol.
				 *
				 * @since 2.0.0 Available since 2.0.0.
				 *
				 * @param string $file_url   The URL to import.
				 */
				do_action( 'efml_ftp_directory_import_file_check', $file_url );

				// get the file data.
				$results = $this->get_url_info( $file_path );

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
				do_action_deprecated( 'eml_ftp_directory_import_file_before_to_list', array( $file_url, $file_list ), '5.0.0', 'efml_ftp_directory_import_file_before_to_list' );

				/**
				 * Run action just before the file is added to the list via FTP-protocol.
				 *
				 * @since 2.0.0 Available since 2.0.0.
				 *
				 * @param string $file_url   The URL to import.
				 * @param array $file_list List of files to process.
				 */
				do_action( 'efml_ftp_directory_import_file_before_to_list', $file_url, $file_list );

				// add the file to the list.
				$files[] = $results;
			}

			// finish progress.
			$progress ? $progress->finish() : '';
		} else {
			// check for duplicate.
			if ( $this->check_for_duplicate( $this->get_url() ) ) {
				Log::get_instance()->create( __( 'Specified URL already exists in your media library.', 'external-files-in-media-library' ), esc_url( $this->get_url() ), 'error', 0, Import::get_instance()->get_identifier() );
				return array();
			}

			// add the file to the list.
			$results = $this->get_url_info( $this->get_url() );

			// bail if results are empty.
			if ( empty( $results ) ) {
				return array();
			}

			// add the URL to the results.
			$results['url'] = $this->get_url();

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
	 * @param string $url The FTP path.
	 *
	 * @return array<string,mixed>
	 */
	public function get_url_info( string $url ): array {
		// use file path as name for this in this protocol handler.
		$file_path = $url;

		// initialize the file infos array.
		$results = array(
			'title'         => basename( $file_path ),
			'filesize'      => 0,
			'mime-type'     => '',
			'tmp-file'      => '',
			'local'         => false, // TODO einstellbar machen!
			'url'           => $file_path,
			'last-modified' => '',
		);

		// parse this URL.
		$parse_url = wp_parse_url( $file_path );

		// bail if no path could be loaded.
		if ( ! isset( $parse_url['path'] ) ) {
			return array();
		}

		// get the FTP connection handler.
		$ftp_connection = $this->get_connection( $url );

		// bail if connection is not available.
		if ( ! $ftp_connection ) {
			Log::get_instance()->create( __( 'Could not get FTP-connection.', 'external-files-in-media-library' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );

			// return empty array as we got not the file.
			return array();
		}

		// bail if the path is not a file on the server (is_readable() of WordPress returns true for each path via FTP).
		if ( ! $ftp_connection->is_file( $parse_url['path'] ) ) {
			Log::get_instance()->create( __( 'FTP-URL is not readable.', 'external-files-in-media-library' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );

			// return empty array as we got not the file.
			return array();
		}

		// get the mime types.
		$mime_type            = wp_check_filetype( $results['title'] );
		$results['mime-type'] = $mime_type['type'];

		// get the size.
		$results['filesize'] = absint( $ftp_connection->size( $parse_url['path'] ) );

		// get the last modified date.
		$results['last-modified'] = absint( $ftp_connection->mtime( $parse_url['path'] ) );

		// bail if this file must not be loaded during an import (e.g. as it is too large).
		if ( Import::get_instance()->is_file_loading_prevented( $results ) ) {
			return array();
		}

		// get the temp file.
		$tmp_file = $this->get_temp_file( $file_path, $ftp_connection );

		// bail if the file could not be loaded (or is empty), as the import would result in an entry without a file.
		if ( ! is_string( $tmp_file ) ) {
			Log::get_instance()->create( __( 'The file could not be loaded from the FTP server.', 'external-files-in-media-library' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );

			// return empty array as we got not the file.
			return array();
		}
		$results['tmp-file'] = $tmp_file;

		$response_headers = array();

		// show deprecated hint for the old hook.
		$results = apply_filters_deprecated( 'eml_external_file_infos', array( $results, $file_path, $response_headers ), '5.0.0', 'efml_external_file_infos' );

		/**
		 * Filter the data of a single file during import.
		 *
		 * @since 1.1.0 Available since 1.1.0
		 *
		 * @param array  $results List of detected file settings.
		 * @param string $url     The requested external URL.
		 * @param array $response_headers The response header.
		 */
		return apply_filters( 'efml_external_file_infos', $results, $file_path, $response_headers );
	}

	/**
	 * Files from the FTP should be saved local every time.
	 *
	 * @return bool
	 */
	public function should_be_saved_local(): bool {
		return true;
	}

	/**
	 * FTP-paths could not check its availability.
	 *
	 * @return bool
	 */
	public function can_check_availability(): bool {
		return false;
	}

	/**
	 * FTP-files could not change its hosting.
	 *
	 * @return bool
	 */
	public function can_change_hosting(): bool {
		return false;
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
	 * Get the FTP connection for given connection arguments.
	 *
	 * @param string $url The URL to use for the connection.
	 *
	 * @return false|WP_Filesystem_Base
	 */
	public function get_connection( string $url ): false|WP_Filesystem_Base {
		// get the path from given URL.
		$parse_url = wp_parse_url( $url );

		// bail if validation is not resulting in an array.
		if ( ! is_array( $parse_url ) ) {
			Log::get_instance()->create( __( 'FTP-path looks not like a URL.', 'external-files-in-media-library' ), $url, 'error', 0, Import::get_instance()->get_identifier() );
			return false;
		}

		// bail if scheme and host could not be loaded.
		if ( ! isset( $parse_url['scheme'], $parse_url['host'] ) ) {
			Log::get_instance()->create( __( 'Could not get scheme and host from given URL.', 'external-files-in-media-library' ), $url, 'error', 0, Import::get_instance()->get_identifier() );
			return false;
		}

		// get the fields for this URL.
		$fields = $this->get_fields_for_url( $url );

		// bail if fields are missing.
		if ( empty( $fields['login']['value'] ) || empty( $fields['password']['value'] ) || ! is_string( $fields['login']['value'] ) || ! is_string( $fields['password']['value'] ) ) {
			return false;
		}

		// define ftp connection parameter (WordPress uses SSL only with the connection type "ftps").
		$connection_arguments = array(
			'port'     => absint( $this->get_port_by_url( $parse_url ) ),
			'hostname' => $parse_url['host'],
			'username' => $fields['login']['value'],
			'password' => $fields['password']['value'],
		);
		if ( 'ftps' === $parse_url['scheme'] ) {
			$connection_arguments['connection_type'] = 'ftps';
		}

		// bail if hostname is not set.
		if ( empty( $connection_arguments['hostname'] ) ) {
			return false;
		}

		// get connection arguments as JSON.
		$connection_arguments_json = wp_json_encode( $connection_arguments );
		if ( ! $connection_arguments_json ) {
			$connection_arguments_json = '';
		}

		// use the connection from the cache, if it is still usable (the server could have closed it).
		if ( ! empty( self::$ftp_connections[ md5( $connection_arguments_json ) ] ) ) {
			if ( false !== @self::$ftp_connections[ md5( $connection_arguments_json ) ]->cwd() ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return self::$ftp_connections[ md5( $connection_arguments_json ) ];
			}
			unset( self::$ftp_connections[ md5( $connection_arguments_json ) ] );
		}

		// get the connection.
		$connection = new WP_Filesystem_FTPext( $connection_arguments );

		// bail if connection was not successfully.
		if ( ! $connection->connect() ) {
			$this->connection_errors = $connection->errors;

			/* translators: %1$s will be replaced by the servername. */
			Log::get_instance()->create( sprintf( __( 'FTP-Connection failed. Check the servername %1$s and the given credentials. Error: %2$s', 'external-files-in-media-library' ), '<em>' . $connection_arguments['hostname'] . '</em>', '<code>' . wp_json_encode( $connection->errors ) . '</code>' ), $this->get_url(), 'error', 0, Import::get_instance()->get_identifier() );
			return false;
		}

		// use the address of the server for data connections in passive mode, not the address the server returns.
		// servers behind NAT or a firewall often return an internal address, which is not reachable.
		// the data connection fails then and the listing of a directory is empty (like curl since 7.74.0).
		$use_pasv_address = false;
		/**
		 * Filter whether the address the FTP server returns for passive mode should be used for data connections.
		 *
		 * @since 5.5.2 Available since 5.5.2.
		 * @param bool $use_pasv_address True to use the address returned by the server.
		 * @param string $url The used URL.
		 *
		 * @noinspection PhpConditionAlreadyCheckedInspection
		 */
		if ( ! apply_filters( 'efml_ftp_use_pasv_address', $use_pasv_address, $url ) && $connection->link instanceof \FTP\Connection ) {
			ftp_set_option( $connection->link, FTP_USEPASVADDRESS, false );

			// switch passive mode off and on again, as PHP keeps the address from enabling it in connect().
			ftp_pasv( $connection->link, false );
			ftp_pasv( $connection->link, true );
		}

		// add connection to the list.
		self::$ftp_connections[ md5( $connection_arguments_json ) ] = $connection;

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
		return function_exists( 'ftp_connect' ) || function_exists( 'ftp_ssl_connect' );
	}

	/**
	 * Return the link to the given URL.
	 *
	 * @return string
	 */
	public function get_link(): string {
		return basename( $this->get_url() );
	}

	/**
	 * Get temp file from given FTP-file.
	 *
	 * @param string             $url The given URL.
	 * @param WP_Filesystem_Base $filesystem The file system handler.
	 *
	 * @return bool|string
	 */
	public function get_temp_file( string $url, WP_Filesystem_Base $filesystem ): bool|string {
		// bail if URL is empty.
		if ( empty( $url ) ) {
			return false;
		}

		// show deprecated hint for the old hook.
		$true = apply_filters_deprecated( 'eml_save_temp_file', array( true, $url ), '5.0.0', 'efml_save_temp_file' );

		/**
		 * Filter whether the given URL should be saved as local temp file.
		 *
		 * @since 4.0.0 Available since 4.0.0.
		 * @param bool $true Should be false to prevent the temp generation.
		 * @param string $url The given URL.
		 */
		if ( ! apply_filters( 'efml_save_temp_file', $true, $url ) ) {
			return false;
		}

		// remove protocol and domain from URL.
		$url_info = wp_parse_url( $url );

		// bail if path could not be loaded.
		if ( ! isset( $url_info['path'] ) ) {
			return false;
		}

		// get the file path.
		$file_path = $url_info['path'];

		// get file infos.
		$file_info = pathinfo( $file_path );

		// bail if extension could not be loaded.
		if ( ! isset( $file_info['extension'] ) ) {
			return false;
		}

		// get local WP Filesystem-handler for temp file.
		$wp_filesystem = Helper::get_wp_filesystem();

		// get the ftp connection.
		$ftp_filesystem = $this->get_connection( $url );
		if ( ! $ftp_filesystem ) {
			// bail if the given filesystem is the local filesystem, as we would read local files then.
			if ( 'direct' === $filesystem->method || $filesystem === $wp_filesystem ) {
				return false;
			}

			// use the given remote connection.
			$ftp_filesystem = $filesystem;
		}

		// get the tmp file name.
		$tmp_file_name = wp_tempnam();

		// set the file as tmp-file for import.
		$tmp_file = str_replace( '.tmp', '', $tmp_file_name . '.' . $file_info['extension'] );

		// download the file directly into the tmp file, if a native FTP connection is available.
		// this does not load the complete file into memory (like get_contents() does it).
		if ( $ftp_filesystem instanceof WP_Filesystem_FTPext && $ftp_filesystem->link instanceof \FTP\Connection ) {
			// delete the tmp file.
			$wp_filesystem->delete( $tmp_file_name );

			// bail if the file could not be downloaded or is empty.
			if ( ! @ftp_get( $ftp_filesystem->link, $tmp_file, $file_path, FTP_BINARY ) || 0 === wp_filesize( $tmp_file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				// remove the incomplete tmp file.
				if ( $wp_filesystem->exists( $tmp_file ) ) {
					$wp_filesystem->delete( $tmp_file );
				}

				// do nothing more.
				return false;
			}

			// return the path to the tmp file.
			return $tmp_file;
		}

		// download the file directly into the tmp file via other remote connections (e.g. FTP sockets), if possible.
		$wp_filesystem->delete( $tmp_file_name );
		$downloaded = Helper::download_from_remote_filesystem( $ftp_filesystem, $file_path, $tmp_file );
		if ( ! is_null( $downloaded ) ) {
			// bail if the file could not be downloaded or is empty.
			if ( ! $downloaded || 0 === wp_filesize( $tmp_file ) ) {
				// remove the incomplete tmp file.
				if ( $wp_filesystem->exists( $tmp_file ) ) {
					$wp_filesystem->delete( $tmp_file );
				}

				// do nothing more.
				return false;
			}

			// return the path to the tmp file.
			return $tmp_file;
		}

		// get content of the file.
		$content = $ftp_filesystem->get_contents( $file_path );

		// delete the tmp file.
		$wp_filesystem->delete( $tmp_file_name );

		// bail if no content could be loaded.
		if ( ! $content ) {
			return false;
		}

		// and save the file there.
		try {
			$wp_filesystem->put_contents( $tmp_file, $content );
		} catch ( Error $e ) {
			// create the error entry.
			$error_obj = new Url_Result();
			/* translators: %1$s will be replaced by a URL. */
			$error_obj->set_result_text( sprintf( __( 'Error occurred during requesting this file. Check the <a href="%1$s" target="_blank">log%2$s</a> for detailed information.', 'external-files-in-media-library' ), Helper::get_log_url( $this->get_url() ), Helper::get_a11n_window_hint() ) );
			$error_obj->set_url( $this->get_url() );
			$error_obj->set_error( true );

			// add the error object to the list of errors.
			Results::get_instance()->add( $error_obj );

			// add log entry.
			Log::get_instance()->create( __( 'The following error occurred:', 'external-files-in-media-library' ) . ' <code>' . $e->getMessage() . '</code>', $this->get_url(), 'error' );

			// do nothing more.
			return false;
		}

		// return the path to the tmp file.
		return $tmp_file;
	}
}
