<?php
/**
 * File to handle the FTP support as directory listing.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Services;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Crypt;
use easyDirectoryListingForWordPress\Init;
use easySettingsForWordPress\Fields\Password;
use easySettingsForWordPress\Fields\Text;
use easySettingsForWordPress\Fields\TextInfo;
use easySettingsForWordPress\Page;
use easySettingsForWordPress\Section;
use easySettingsForWordPress\Tab;
use Exception;
use ExternalFilesInMediaLibrary\ExternalFiles\Export_Base;
use ExternalFilesInMediaLibrary\ExternalFiles\ImportDialog;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocols;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use ExternalFilesInMediaLibrary\Services\Ftp\Export;
use WP_Error;
use WP_Filesystem_Base;
use WP_Filesystem_FTPext;
use WP_Image_Editor;
use WP_User;

/**
 * Object to handle support for FTP-based directory listing.
 */
class Ftp extends Service_Base implements Service {
	/**
	 * The object name.
	 *
	 * @var string
	 */
	protected string $name = 'ftp';

	/**
	 * The errors of the server during the connection test.
	 *
	 * @var WP_Error|null
	 */
	private ?WP_Error $connection_test_errors = null;

	/**
	 * Name of the field, which contains the URL of the server this service connects to.
	 *
	 * @var string
	 */
	protected string $constants_host_field = 'server';

	/**
	 * The public label.
	 *
	 * @var string
	 */
	protected string $label = 'FTP';

	/**
	 * Slug of settings tab.
	 *
	 * @var string
	 */
	protected string $settings_sub_tab = 'eml_ftp';

	/**
	 * Instance of actual object.
	 *
	 * @var ?Ftp
	 */
	private static ?Ftp $instance = null;

	/**
	 * Constructor, not used as this a Singleton object.
	 */
	private function __construct() {    }

	/**
	 * Prevent cloning of this object.
	 *
	 * @return void
	 */
	private function __clone() {    }

	/**
	 * Return instance of this object as singleton.
	 *
	 * @return Ftp
	 */
	public static function get_instance(): Ftp {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Run during activation of the plugin.
	 *
	 * @return void
	 */
	public function activation(): void {}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		// use parent initialization.
		parent::init();

		// add settings.
		add_action( 'init', array( $this, 'init_ftp' ), 30 );

		// bail if user has no capability for this service.
		if ( ! current_user_can( 'efml_cap_' . $this->get_name() ) ) {
			return;
		}

		// set title.
		$this->title = __( 'Choose file(s) from an FTP server', 'external-files-in-media-library' );

		// use our own hooks.
		add_filter( 'efml_service_ftp_hide_file', array( $this, 'prevent_not_allowed_files' ), 10, 4 );

		// misc.
		add_action( 'show_user_profile', array( $this, 'add_user_settings' ) );
	}

	/**
	 * Add settings for FTP support.
	 *
	 * @return void
	 */
	public function init_ftp(): void {
		// bail if user has no capability for this service.
		if ( ! Helper::is_cli() && ! current_user_can( 'efml_cap_' . $this->get_name() ) ) {
			return;
		}

		// get the settings object.
		$settings_obj = Settings::get_instance()->get_settings_obj();

		// get the settings page.
		$settings_page = $settings_obj->get_page( Settings::get_instance()->get_menu_slug() );

		// bail if page does not exist.
		if ( ! $settings_page instanceof Page ) {
			return;
		}

		// get tab for services.
		$services_tab = $settings_page->get_tab( $this->get_settings_tab_slug() );

		// bail if tab does not exist.
		if ( ! $services_tab instanceof Tab ) {
			return;
		}

		// add a new tab for settings.
		$tab = $services_tab->get_tab( $this->get_settings_subtab_slug() );

		// bail if tab does not exist.
		if ( ! $tab instanceof Tab ) {
			return;
		}

		// add a section for file statistics.
		$section = $tab->get_section( 'section_' . $this->get_name() . '_main' );

		// bail if tab does not exist.
		if ( ! $section instanceof Section ) {
			return;
		}

		// add setting for the button to connect.
		if ( defined( 'EFML_ACTIVATION_RUNNING' ) || $this->is_mode( 'global' ) ) {
			// show hint if the server is defined via constant, otherwise the setting.
			if ( ! $this->add_constant_hint_setting( $section, 'server', __( 'Server', 'external-files-in-media-library' ) ) ) {
				// add setting.
				$setting = $settings_obj->add_setting( 'efml_ftp_server' );
				$setting->set_section( $section );
				$setting->set_type( 'string' );
				$setting->set_default( '' );
				$field = new Text( $settings_obj );
				$field->set_title( __( 'Server', 'external-files-in-media-library' ) );
				$field->set_setting( $setting );
				$field->set_placeholder( __( 'ftps://example.com', 'external-files-in-media-library' ) );
				$field->set_readonly( $this->is_disabled() );
				$setting->set_field( $field );
			}

			// show hint if the login is defined via constant, otherwise the setting.
			if ( ! $this->add_constant_hint_setting( $section, 'login', __( 'Login', 'external-files-in-media-library' ) ) ) {
				// add setting.
				$setting = $settings_obj->add_setting( 'efml_ftp_login' );
				$setting->set_section( $section );
				$setting->set_type( 'string' );
				$setting->set_default( '' );
				$setting->set_read_callback( Crypt::get_instance()->get_read_callback( 'option:efml_ftp_login' ) );
				$setting->set_save_callback( Crypt::get_instance()->get_save_callback( 'option:efml_ftp_login' ) );
				$field = new Text( $settings_obj );
				$field->set_title( __( 'Login', 'external-files-in-media-library' ) );
				$field->set_setting( $setting );
				$field->set_placeholder( __( 'Your login', 'external-files-in-media-library' ) );
				$field->set_readonly( $this->is_disabled() );
				$setting->set_field( $field );
			}

			// show hint if the password is defined via constant, otherwise the setting.
			if ( ! $this->add_constant_hint_setting( $section, 'password', __( 'Password', 'external-files-in-media-library' ) ) ) {
				// add setting.
				$setting = $settings_obj->add_setting( 'efml_ftp_password' );
				$setting->set_section( $section );
				$setting->set_type( 'string' );
				$setting->set_default( '' );
				$setting->set_read_callback( Crypt::get_instance()->get_read_callback( 'option:efml_ftp_password' ) );
				$setting->set_save_callback( Crypt::get_instance()->get_save_callback( 'option:efml_ftp_password' ) );
				$field = new Password( $settings_obj );
				$field->set_title( __( 'Password', 'external-files-in-media-library' ) );
				$field->set_setting( $setting );
				$field->set_placeholder( __( 'Your password', 'external-files-in-media-library' ) );
				$field->set_readonly( $this->is_disabled() );
				$setting->set_field( $field );
			}
		}

		if ( $this->is_mode( 'user' ) ) {
			$setting = $settings_obj->add_setting( 'eml_ftp_credential_location_hint' );
			$setting->set_section( $section );
			$setting->prevent_export( true );
			$field = new TextInfo( $settings_obj );
			$field->set_title( __( 'Hint', 'external-files-in-media-library' ) );
			/* translators: %1$s will be replaced by a URL. */
			$field->set_description( sprintf( __( 'Each user will find its settings in their own <a href="%1$s">user profile</a>.', 'external-files-in-media-library' ), $this->get_config_url() ) );
			$setting->set_field( $field );
		}
	}

	/**
	 * Return the directory listing structure.
	 *
	 * @param string $directory The requested directory.
	 *
	 * @return array<int|string,mixed>
	 */
	public function get_directory_listing( string $directory ): array {
		// prepend the directory with ftp:// if that is not given.
		if ( 0 !== stripos( $directory, 'ftp://' ) && 0 !== stripos( $directory, 'ftps://' ) ) {
			$directory = 'ftp://' . $directory;
		}

		// get the protocol handler for this URL.
		$protocol_handler_obj = Protocols::get_instance()->get_protocol_object_for_url( $directory );

		// bail if the detected protocol handler is not FTP.
		if ( ! $protocol_handler_obj instanceof Protocols\Ftp ) {
			// create an error object.
			$error = new WP_Error();
			$error->add( 'efml_service_ftp', __( 'Given path is not an FTP-URL.', 'external-files-in-media-library' ) );
			$this->add_error( $error );

			// log this event.
			Log::get_instance()->create( __( 'Given path is not an FTP-URL.', 'external-files-in-media-library' ), $directory, 'error' );

			// do nothing more.
			return array();
		}

		// set the login.
		$protocol_handler_obj->set_fields( $this->get_fields() );

		// get the FTP-connection.
		$ftp_connection = $protocol_handler_obj->get_connection( $directory );

		// bail if connection is not an FTP-object.
		if ( ! $ftp_connection instanceof WP_Filesystem_FTPext ) {
			// create an error object.
			$error = new WP_Error();
			$error->add( 'efml_service_ftp', __( 'Got wrong object to load FTP-data.', 'external-files-in-media-library' ) );
			$this->add_error( $error );

			// log this event.
			Log::get_instance()->create( __( 'Got wrong object to load FTP-data.', 'external-files-in-media-library' ), $directory, 'error' );

			// do nothing more.
			return array();
		}

		// get the starting directory.
		$parse_url = wp_parse_url( $directory );

		// bail if scheme or host is not found in directory URL.
		if ( ! isset( $parse_url['scheme'], $parse_url['host'] ) ) {
			// create an error object.
			$error = new WP_Error();
			$error->add( 'efml_service_ftp', __( 'Could not get scheme and host from given URL.', 'external-files-in-media-library' ) );
			$this->add_error( $error );

			// log this event.
			Log::get_instance()->create( __( 'Could not get scheme and host from given URL.', 'external-files-in-media-library' ), $directory, 'error' );

			// do nothing more.
			return array();
		}

		// set parent dir.
		$parent_dir = '/';

		// bail if path could not be read.
		if ( isset( $parse_url['path'] ) ) {
			// get "parent_dir" path.
			$parent_dir = trailingslashit( $parse_url['path'] );
		}

		// WordPress does not return the answer of the server, but PHP reports it as warning: collect them.
		$ftp_warnings     = array();
		$previous_handler = null;
		$previous_handler = set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			static function ( int $errno, string $errstr, string $errfile = '', int $errline = 0 ) use ( &$ftp_warnings, &$previous_handler ): bool {
				// collect warnings of the FTP functions.
				if ( str_starts_with( $errstr, 'ftp_' ) ) {
					$ftp_warnings[] = $errstr;
				}

				// let the previous handler or PHP handle it as usual.
				if ( is_callable( $previous_handler ) ) {
					return (bool) call_user_func( $previous_handler, $errno, $errstr, $errfile, $errline );
				}
				return false;
			}
		);

		// get list of directory.
		try {
			$directory_list = $ftp_connection->dirlist( $parent_dir, true, true );
		} finally {
			restore_error_handler();
		}

		// bail if directory could not be read (an empty directory results in an empty array).
		if ( false === $directory_list ) {
			// get the warning for the change into the directory, if it failed.
			$chdir_warnings = array_values(
				array_filter(
					$ftp_warnings,
					static function ( string $warning ): bool {
						return str_starts_with( $warning, 'ftp_chdir()' );
					}
				)
			);

			// get the warning for the missing TLS session of the data connection, if it failed because of it.
			// This must be checked first: since PHP 8.4 the answer of the aborted transfer is only read with the next
			// command, so the following change of the directory fails with "Transfer aborted" as a result of it.
			$tls_warnings = array_values(
				array_filter(
					$ftp_warnings,
					static function ( string $warning ): bool {
						return str_contains( $warning, 'failed to retrieve the existing SSL session' );
					}
				)
			);

			// get the reason: the first warning is the cause, the following are results of it.
			$reason = ! empty( $chdir_warnings ) ? $chdir_warnings[0] : ( $ftp_warnings[0] ?? '' );
			if ( ! empty( $tls_warnings ) ) {
				$reason = $tls_warnings[0];
			}

			// get the message depending on the failed step.
			if ( ! empty( $tls_warnings ) ) {
				// PHP needs the TLS session of the control connection for the data connection, but the server did not provide it.
				/* translators: %1$s will be replaced by the directory. */
				$message = sprintf( __( 'The list of files in the directory %1$s could not be loaded. The FTP server does not allow the reuse of the TLS session of the FTPS connection for the data connection, which PHP requires for a secure transfer. Ask the operator of the FTP server to enable TLS session resumption.', 'external-files-in-media-library' ), '<em>' . esc_html( $parent_dir ) . '</em>' );
			} elseif ( ! empty( $chdir_warnings ) ) {
				/* translators: %1$s will be replaced by the directory. */
				$message = sprintf( __( 'The directory %1$s could not be opened on the FTP server. Check whether the directory exists and the user has access to it.', 'external-files-in-media-library' ), '<em>' . esc_html( $parent_dir ) . '</em>' );
			} else {
				/* translators: %1$s will be replaced by the directory. */
				$message = sprintf( __( 'The list of files in the directory %1$s could not be loaded. The FTP server or a firewall may block the data connection in passive mode, which is used to load the list of files.', 'external-files-in-media-library' ), '<em>' . esc_html( $parent_dir ) . '</em>' );
			}

			// add the reason.
			if ( ! empty( $reason ) ) {
				/* translators: %1$s will be replaced by the answer of the FTP server. */
				$message .= ' ' . sprintf( __( 'Answer: %1$s', 'external-files-in-media-library' ), '<code>' . esc_html( $reason ) . '</code>' );
			}

			// create an error object.
			$error = new WP_Error();
			$error->add( 'efml_service_ftp', $message );
			$this->add_error( $error );

			// log this event.
			Log::get_instance()->create( $message, $directory, 'error' );

			// do nothing more.
			return array();
		}

		// collect the content of this directory.
		$listing = array(
			'title' => $directory,
			'files' => array(),
			'dirs'  => array(),
		);

		// bail if list is empty.
		if ( empty( $directory_list ) ) {
			return $listing;
		}

		// get upload directory.
		$upload_dir_data = wp_get_upload_dir();
		$upload_dir      = trailingslashit( $upload_dir_data['basedir'] ) . 'edlfw/';
		$upload_url      = trailingslashit( $upload_dir_data['baseurl'] ) . 'edlfw/';

		// get WP_Filesystem.
		$wp_filesystem = Helper::get_wp_filesystem();

		// loop through the list, add each file to the list and loop through each subdirectory.
		foreach ( $directory_list as $item_name => $item_settings ) {
			// get path for item.
			$path      = trailingslashit( $listing['title'] ) . $item_name;
			$path_only = $parent_dir . $item_name;

			$false  = false;
			$is_dir = $ftp_connection->is_dir( $path_only );
			/**
			 * Filter whether given FTP file should be hidden.
			 *
			 * @since 5.0.0 Available since 5.0.0.
			 *
			 * @param bool $false True if it should be hidden.
			 * @param string $path Absolute path to the given file.
			 * @param string $directory The requested directory.
			 * @param bool $is_dir True if this entry is a directory.
			 *
			 * @noinspection PhpConditionAlreadyCheckedInspection
			 */
			if ( apply_filters( 'efml_service_ftp_hide_file', $false, $path, $directory, $is_dir ) ) {
				continue;
			}

			// collect the entry.
			$entry = array(
				'title' => $item_name,
			);

			// if item is a directory, add it to the list.
			if ( $is_dir ) {
				$listing['dirs'][ trailingslashit( trailingslashit( $directory ) . $item_name ) ] = $entry;
			} else {
				// get content-type of this file.
				$mime_type = wp_check_filetype( $path );

				// bail if file is not allowed.
				if ( empty( $mime_type['type'] ) ) {
					continue;
				}

				// define the thumb.
				$thumbnail = '';

				// get thumbnail, if set and enabled.
				if ( str_contains( $mime_type['type'], 'image/' ) && Init::get_instance()->is_preview_enabled() ) {
					// get protocol handler for this external file.
					$protocol_handler = Protocols::get_instance()->get_protocol_object_for_url( trailingslashit( $directory ) . $item_name );
					if ( $protocol_handler instanceof Protocols\Ftp ) {
						// get the tmp file for this file.
						$filename = $protocol_handler->get_temp_file( $protocol_handler->get_url(), $ftp_connection );

						// check mime if file could be saved.
						if ( is_string( $filename ) ) {
							// get the real image mime.
							$image_mime = wp_get_image_mime( $filename );

							// bail if filename could not be read and if real mime type is not an image.
							if ( is_string( $image_mime ) && str_contains( $image_mime, 'image/' ) ) {
								// get image editor object of the file to get a thumb of it.
								$editor = wp_get_image_editor( $filename );

								// get the thumb via image editor object.
								if ( $editor instanceof WP_Image_Editor ) {
									// set size for the preview.
									$editor->resize( 32, 32 );

									// save the thumb.
									$results = $editor->save( $upload_dir . '/' . basename( $item_name ) );

									// add the thumb to output if it does not result in an error.
									if ( ! is_wp_error( $results ) ) {
										$thumbnail = '<img src="' . esc_url( $upload_url . $results['file'] ) . '" alt="" class="filepreview">';
									}
								}
							}

							// delete the tmp file.
							$wp_filesystem->delete( $filename );
						}
					}
				}

				// add settings for entry.
				$entry['file']          = $path;
				$entry['filesize']      = absint( $item_settings['size'] );
				$entry['mime-type']     = $mime_type['type'];
				$entry['icon']          = '<span class="dashicons dashicons-media-default" data-type="' . esc_attr( $mime_type['type'] ) . '"></span>';
				$entry['last-modified'] = Helper::get_format_date_time( gmdate( 'Y-m-d H:i:s', absint( $item_settings['time'] ) ) );
				$entry['preview']       = $thumbnail;

				// add the entry to the list.
				$listing['files'][] = $entry;
			}
		}

		// return resulting list.
		return $listing;
	}

	/**
	 * Return the actions.
	 *
	 * @return array<int,array<string,string>>
	 */
	public function get_actions(): array {
		// get list of allowed mime types.
		$mimetypes = implode( ',', Helper::get_allowed_mime_types() );

		return array(
			array(
				'action' => 'efml_get_import_dialog( { "service": "' . $this->get_name() . '", "urls": file.file, "fields": config.fields, "term": term } );',
				'label'  => __( 'Import', 'external-files-in-media-library' ),
				'show'   => 'let mimetypes = "' . $mimetypes . '";mimetypes.includes( file["mime-type"] )',
				'hint'   => '<span class="dashicons dashicons-editor-help" title="' . esc_attr__( 'File-type is not supported', 'external-files-in-media-library' ) . '"></span>',
			),
		);
	}

	/**
	 * Return global actions.
	 *
	 * @return array<int,array<string,string>>
	 */
	protected function get_global_actions(): array {
		return array_merge(
			parent::get_global_actions(),
			array(
				array(
					'action' => 'efml_get_import_dialog( { "service": "' . $this->get_name() . '", "urls": actualDirectoryPath, "fields": config.fields, "term": config.term } );',
					'label'  => __( 'Import active directory', 'external-files-in-media-library' ),
				),
				array(
					'action' => 'efml_save_as_directory( "' . $this->get_name() . '", actualDirectoryPath, config.fields, config.term );',
					'label'  => __( 'Save active directory as your external source', 'external-files-in-media-library' ),
				),
			)
		);
	}

	/**
	 * Check if login with given credentials is valid.
	 *
	 * @param string $directory The directory to check.
	 *
	 * @return bool
	 */
	public function do_login( string $directory ): bool {
		// check if all fields are set.
		$counter       = 0;
		$fields        = 0;
		$fields_values = $this->get_fields();
		foreach ( $fields_values as $field ) {
			++$fields;
			if ( ! empty( $field['value'] ) ) {
				++$counter;
			}
		}

		// bail if credentials are missing.
		if ( $fields !== $counter ) {
			// create error object.
			$error = new WP_Error();
			$error->add( 'efml_service_ftp', __( 'No credentials set for this FTP connection!', 'external-files-in-media-library' ) );

			// add it to the list.
			$this->add_error( $error );

			// return false to login check.
			return false;
		}

		// override the directory.
		$server = (string) $fields_values['server']['value'];

		// prepend the directory with ftp:// if that is not given.
		if ( 0 !== stripos( $server, 'ftp://' ) && 0 !== stripos( $server, 'ftps://' ) ) {
			$server = 'ftp://' . $server;
		}

		// get the protocol handler for this URL.
		$protocol_handler_obj = Protocols::get_instance()->get_protocol_object_for_url( $server );

		// bail if handler is not FTP.
		if ( ! $protocol_handler_obj instanceof Protocols\Ftp ) {
			// create error object.
			$error = new WP_Error();
			$error->add( 'efml_service_ftp', __( 'Specified URL is not an FTP-path! Should be one of sftp:// or ftps://.', 'external-files-in-media-library' ) );

			// add it to the list.
			$this->add_error( $error );

			// return false to login check.
			return false;
		}

		// set the login.
		$protocol_handler_obj->set_fields( $this->get_fields() );

		// get the FTP-connection.
		$ftp_connection = $protocol_handler_obj->get_connection( $directory );

		// bail if connection failed.
		if ( ! $ftp_connection ) {
			// create error object.
			$error = new WP_Error();
			/* translators: %1$s will be replaced by a URL. */
			$error->add( 'efml_service_ftp', sprintf( __( 'Connection to FTP failed! <a href="%1$s">Check the log</a> for details.', 'external-files-in-media-library' ), esc_url( Settings::get_instance()->get_url( 'eml_logs' ) ) ) );

			// add it to the list.
			$this->add_error( $error );

			// return false to login check.
			return false;
		}

		// bail if connection is not an FTP-object.
		if ( ! $ftp_connection instanceof WP_Filesystem_FTPext ) {
			// create error object.
			$error = new WP_Error();
			$error->add( 'efml_service_ftp', __( 'Connection to FTP failed! Reason:', 'external-files-in-media-library' ) . ' <code>' . esc_html( (string) wp_json_encode( $ftp_connection->errors ) ) . '</code>' );

			// add it to the list.
			$this->add_error( $error );

			// return false to login check.
			return false;
		}

		// return true if connection was successfully.
		return true;
	}

	/**
	 * Prevent visibility of not allowed mime types.
	 *
	 * @param bool   $result The result - should be true to prevent the usage.
	 * @param string $path   The file path.
	 * @param string $url The used URL.
	 * @param bool   $is_dir Is this is a directory.
	 *
	 * @return bool
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function prevent_not_allowed_files( bool $result, string $path, string $url, bool $is_dir ): bool {
		// bail if setting is disabled.
		if ( 1 !== absint( get_option( 'eml_directory_listing_hide_not_supported_file_types' ) ) ) {
			return $result;
		}

		// bail if this is a directory.
		if ( $is_dir ) {
			return $result;
		}

		// get content-type of this file.
		$mime_type = wp_check_filetype( $path );

		// return whether this file type is allowed (false) or not (true).
		return ! in_array( $mime_type['type'], Helper::get_allowed_mime_types(), true );
	}

	/**
	 * Initialize WP CLI for this service.
	 *
	 * @return void
	 */
	public function cli(): void {}

	/**
	 * Return list of fields we need for this listing.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function get_fields(): array {
		// set fields, if they are empty atm.
		if ( empty( $this->fields ) ) {
			// get the prepared values for the fields.
			$values = $this->get_field_values();

			// set the fields.
			$this->fields = array(
				'server'   => array(
					'name'        => 'server',
					'type'        => 'url',
					'label'       => __( 'Server', 'external-files-in-media-library' ),
					'placeholder' => __( 'ftps://example.com', 'external-files-in-media-library' ),
					'value'       => $values['server'],
					'readonly'    => ! empty( $values['server'] ),
					'credential'  => true,
				),
				'login'    => array(
					'name'        => 'login',
					'type'        => 'text',
					'label'       => __( 'Login', 'external-files-in-media-library' ),
					'placeholder' => __( 'Your login', 'external-files-in-media-library' ),
					'value'       => $values['login'],
					'readonly'    => ! empty( $values['login'] ),
					'credential'  => true,
				),
				'password' => array(
					'name'        => 'password',
					'type'        => 'password',
					'label'       => __( 'Password', 'external-files-in-media-library' ),
					'placeholder' => __( 'Your password', 'external-files-in-media-library' ),
					'value'       => $values['password'],
					'readonly'    => ! empty( $values['password'] ),
					'credential'  => true,
				),
			);
		}

		// return the list of fields.
		return parent::get_fields();
	}

	/**
	 * Return the directory to load from fields.
	 *
	 * @return string
	 */
	public function get_directory(): string {
		// bail if directory is set on the object.
		if ( ! empty( $this->directory ) ) {
			return $this->directory;
		}

		// get the fields incl. values from constants.
		$fields = $this->get_fields();

		// bail if no directory is set.
		if ( empty( $fields['server']['value'] ) || ! is_string( $fields['server']['value'] ) ) {
			return '';
		}

		// return the directory.
		return $fields['server']['value'];
	}

	/**
	 * Show option to connect to FTP on the user profile.
	 *
	 * @param WP_User $user The "WP_User" object for the actual user.
	 *
	 * @return void
	 */
	public function add_user_settings( WP_User $user ): void {
		// bail if settings are not user-specific.
		if ( ! $this->is_mode( 'user' ) ) {
			return;
		}

		// bail if customization for this user is not allowed.
		if ( ! ImportDialog::get_instance()->is_customization_allowed() ) {
			return;
		}

		?><h3 id="efml-<?php echo esc_attr( $this->get_name() ); ?>"><?php echo esc_html__( 'FTP', 'external-files-in-media-library' ); ?></h3>
		<div class="efml-user-settings">
			<?php

			// show settings table.
			$this->get_user_settings_table( absint( $user->ID ) );

			?>
		</div>
		<?php
	}

	/**
	 * Return list of user settings.
	 *
	 * @return array<string,mixed>
	 */
	public function get_user_settings(): array {
		$list = array(
			'ftp_server'   => array(
				'label'       => __( 'Server', 'external-files-in-media-library' ),
				'field'       => 'text',
				'placeholder' => __( 'ftps://example.com', 'external-files-in-media-library' ),
			),
			'ftp_login'    => array(
				'label'       => __( 'Login', 'external-files-in-media-library' ),
				'field'       => 'text',
				'placeholder' => __( 'Your login', 'external-files-in-media-library' ),
			),
			'ftp_password' => array(
				'label'       => __( 'Password', 'external-files-in-media-library' ),
				'field'       => 'password',
				'placeholder' => __( 'Your password', 'external-files-in-media-library' ),
			),
		);

		/**
		 * Filter the list of possible user settings for the FTP.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param array<string,mixed> $list The list of settings.
		 */
		return apply_filters( 'efml_service_ftp_user_settings', $list );
	}

	/**
	 * Return the values depending on the actual mode.
	 *
	 * @return array<string,mixed>
	 */
	private function get_field_values(): array {
		// prepare the return array.
		$values = array(
			'server'   => '',
			'login'    => '',
			'password' => '',
		);

		// get it global, if this is enabled.
		if ( $this->is_mode( 'global' ) ) {
			$values['server']   = get_option( 'efml_ftp_server', '' );
			$values['login']    = Crypt::get_instance()->decrypt( (string) get_option( 'efml_ftp_login', '' ), 'option:efml_ftp_login' );
			$values['password'] = Crypt::get_instance()->decrypt( (string) get_option( 'efml_ftp_password', '' ), 'option:efml_ftp_password' );
		}

		// save it user-specific, if this is enabled.
		if ( $this->is_mode( 'user' ) ) {
			// get the user set on the object.
			$user = $this->get_user();

			// bail if user is not available.
			if ( ! $user instanceof WP_User ) {
				return array();
			}

			// get the values.
			$values['server']   = Crypt::get_instance()->decrypt( (string) get_user_meta( $user->ID, 'efml_ftp_server', true ), $this->get_user_setting_crypt_context( 'ftp_server' ) );
			$values['login']    = Crypt::get_instance()->decrypt( (string) get_user_meta( $user->ID, 'efml_ftp_login', true ), $this->get_user_setting_crypt_context( 'ftp_login' ) );
			$values['password'] = Crypt::get_instance()->decrypt( (string) get_user_meta( $user->ID, 'efml_ftp_password', true ), $this->get_user_setting_crypt_context( 'ftp_password' ) );
		}

		// return the resulting list of values.
		return $values;
	}

	/**
	 * Return the form title.
	 *
	 * @return string
	 */
	public function get_form_title(): string {
		// get the values.
		$values = $this->get_field_values();

		// show other title if credentials are already set.
		if ( ! empty( $values['server'] ) && ! $this->is_mode( 'manually' ) ) {
			return __( 'Connect to your FTP directory', 'external-files-in-media-library' );
		}

		return __( 'Enter your FTP connection details', 'external-files-in-media-library' );
	}

	/**
	 * Return the help for the setup of this service.
	 *
	 * @return array{intro?: string, steps?: array<int,string>, hints?: array<int,string>, code?: array{label: string, content: string, hint?: string}, links?: array<int,array{label: string, url: string}>}
	 */
	public function get_setup_guide(): array {
		return array(
			'intro' => __( 'You get the access data for FTP, FTPS or SFTP from your hosting provider. Usually you find them in the customer area or control panel of your hosting (e.g. Plesk, cPanel or ISPConfig) under FTP accounts or SSH access.', 'external-files-in-media-library' ),
			'steps' => array(
				__( 'If possible, create an own FTP account for this website and restrict it to the directory with your files.', 'external-files-in-media-library' ),
				__( 'Enter the server with protocol, e.g. <code>ftps://ftp.example.com</code> for an encrypted connection, <code>sftp://example.com</code> for SFTP or <code>ftp://ftp.example.com</code>. You can add a directory and a port, e.g. <code>ftps://ftp.example.com:2121/files/</code>.', 'external-files-in-media-library' ),
				__( 'Enter login and password of the FTP account. For SFTP, these are usually the access data of the SSH user.', 'external-files-in-media-library' ),
			),
			'hints' => array(
				__( 'If you do not know the access data or the name of the server, ask your hosting provider.', 'external-files-in-media-library' ),
				__( 'Prefer FTPS or SFTP: plain FTP transfers the password unencrypted.', 'external-files-in-media-library' ),
				__( 'Some servers only allow connections from certain IP addresses. Then the IP address of the server of your website must be allowed.', 'external-files-in-media-library' ),
			),
		);
	}

	/**
	 * Return the form description.
	 *
	 * @return string
	 */
	public function get_form_description(): string {
		// get the values.
		$values = $this->get_field_values();

		// bail if token is set.
		if ( ! empty( $values['server'] ) && ! $this->is_mode( 'manually' ) ) {
			// if access token is set in plugin settings.
			if ( $this->is_mode( 'global' ) ) {
				if ( ! current_user_can( 'manage_options' ) ) {
					return __( 'The FTP credentials have already been set by an administrator in the plugin settings. Just connect for show the files.', 'external-files-in-media-library' );
				}

				/* translators: %1$s will be replaced by a URL. */
				return sprintf( __( 'The FTP credentials are already set <a href="%1$s">here</a>. Just connect for show the files.', 'external-files-in-media-library' ), $this->get_config_url() );
			}

			// if access token is set per user.
			if ( $this->is_mode( 'user' ) ) {
				/* translators: %1$s will be replaced by a URL. */
				return sprintf( __( 'The FTP credentials are already set <a href="%1$s">in your profile</a>. Just connect for show the files.', 'external-files-in-media-library' ), $this->get_config_url() );
			}
		}

		// return the hint.
		return __( 'Enter your FTP credentials in the following fields.', 'external-files-in-media-library' );
	}

	/**
	 * Return the export object for this service.
	 *
	 * @return Export_Base|false
	 */
	public function get_export_object(): Export_Base|false {
		return Export::get_instance();
	}

	/**
	 * Return whether this service supports the complete connection test.
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @return bool
	 */
	public function supports_connection_test(): bool {
		return true;
	}

	/**
	 * Return the URL of the directory for the connection test.
	 *
	 * @return string
	 */
	private function get_connection_test_url(): string {
		// use the actual directory, if it is an FTP-URL.
		$url = $this->get_connection_test_directory();

		// otherwise use the server from the fields.
		if ( 0 !== stripos( $url, 'ftp://' ) && 0 !== stripos( $url, 'ftps://' ) && 0 !== stripos( $url, 'sftp://' ) ) {
			$fields = $this->get_fields();
			$url    = ! empty( $fields['server']['value'] ) && is_string( $fields['server']['value'] ) ? $fields['server']['value'] : '';

			// prepend the URL with ftp:// if that is not given.
			if ( '' !== $url && 0 !== stripos( $url, 'ftp://' ) && 0 !== stripos( $url, 'ftps://' ) && 0 !== stripos( $url, 'sftp://' ) ) {
				$url = 'ftp://' . $url;
			}
		}

		// return the URL with trailing slash.
		return trailingslashit( $url );
	}

	/**
	 * Return the FTP or SFTP connection for the connection test.
	 *
	 * @param string $url The URL.
	 *
	 * @return WP_Filesystem_Base
	 * @throws Exception If the connection failed.
	 */
	private function get_connection_test_connection( string $url ): WP_Filesystem_Base {
		// forget the errors of the last connection.
		$this->connection_test_errors = null;

		// get the protocol handler for this URL.
		$protocol_handler_obj = Protocols::get_instance()->get_protocol_object_for_url( $url );

		// bail if handler is not FTP or SFTP.
		if ( ! $protocol_handler_obj instanceof Protocols\Ftp && ! $protocol_handler_obj instanceof Protocols\Sftp ) {
			throw new Exception( esc_html__( 'The address of the server is not valid.', 'external-files-in-media-library' ) );
		}

		// set the login.
		$protocol_handler_obj->set_fields( $this->get_fields() );

		// get the connection.
		$connection = $protocol_handler_obj->get_connection( $url );

		// bail if connection failed.
		if ( ! $connection instanceof WP_Filesystem_Base ) {
			$this->connection_test_errors = $protocol_handler_obj->get_connection_errors();
			throw new Exception( esc_html__( 'The connection to the FTP server failed. Check the server and the credentials.', 'external-files-in-media-library' ) );
		}

		// return the connection.
		return $connection;
	}

	/**
	 * Return whether files could be exported with the actual connection: SFTP only supports the import.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return bool
	 */
	protected function supports_connection_test_upload(): bool {
		return 0 !== stripos( $this->get_connection_test_url(), 'sftp://' );
	}

	/**
	 * Check whether the FTP server is reachable.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return string|null
	 * @throws Exception If the step failed.
	 */
	protected function test_connection_connect(): ?string {
		// get the URL.
		$url  = $this->get_connection_test_url();
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );

		// bail if no server is set.
		if ( '' === $host ) {
			throw new Exception( esc_html__( 'The address of the server is missing.', 'external-files-in-media-library' ) );
		}

		// connect. Wrong credentials are reported by the next step.
		try {
			$this->get_connection_test_connection( $url );
		} catch ( Exception $e ) {
			if ( $this->connection_test_errors instanceof WP_Error && ! in_array( 'auth', $this->connection_test_errors->get_error_codes(), true ) ) {
				$details = new Exception( implode( ' ', $this->connection_test_errors->get_error_messages() ) );
				/* translators: %1$s will be replaced by the name of a server. */
				throw new Exception( esc_html( sprintf( __( 'The server %1$s could not be reached.', 'external-files-in-media-library' ), $host ) ), 0, $details ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
			if ( ! $this->connection_test_errors instanceof WP_Error ) {
				return null;
			}
		}

		// return the message.
		/* translators: %1$s will be replaced by the name of a server. */
		return sprintf( __( 'The server %1$s is reachable.', 'external-files-in-media-library' ), $host );
	}

	/**
	 * Check whether the FTP server accepts the credentials.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return string|null
	 * @throws Exception If the step failed.
	 */
	protected function test_connection_login(): ?string {
		// bail if the server has declined the credentials. Do not try it again, as servers could block us then.
		if ( $this->connection_test_errors instanceof WP_Error ) {
			$details = new Exception( implode( ' ', $this->connection_test_errors->get_error_messages() ) );
			throw new Exception( esc_html__( 'The server does not accept the login or the password.', 'external-files-in-media-library' ), 0, $details ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		// bail if there is no connection without any error of the server: the credentials are not complete then.
		try {
			$this->get_connection_test_connection( $this->get_connection_test_url() );
		} catch ( Exception $e ) {
			throw new Exception( esc_html__( 'The login or the password is missing.', 'external-files-in-media-library' ), 0, $e ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		// return the message.
		return __( 'The access data are valid.', 'external-files-in-media-library' );
	}

	/**
	 * Return the path of the given URL.
	 *
	 * @param string $url The URL.
	 *
	 * @return string
	 */
	private function get_connection_test_path( string $url ): string {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return '' !== $path ? $path : '/';
	}

	/**
	 * Connect to the FTP server and list the directory for the connection test.
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @return string
	 * @throws Exception If the step failed.
	 */
	protected function test_connection_list(): string {
		// get the URL.
		$url = $this->get_connection_test_url();

		// get the connection.
		$ftp_connection = $this->get_connection_test_connection( $url );

		// bail if the directory could not be read.
		if ( false === @$ftp_connection->dirlist( $this->get_connection_test_path( $url ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			/* translators: %1$s will be replaced by a path. */
			throw new Exception( esc_html( sprintf( __( 'The directory %1$s could not be read on the FTP server.', 'external-files-in-media-library' ), $this->get_connection_test_path( $url ) ) ) );
		}

		// return the message.
		return __( 'The directory could be read.', 'external-files-in-media-library' );
	}

	/**
	 * Upload the test file to the FTP server.
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @param string $local_file The absolute path to the local test file.
	 * @param string $file_name  The name of the test file.
	 *
	 * @return string
	 * @throws Exception If the step failed.
	 */
	protected function test_connection_upload( string $local_file, string $file_name ): string {
		// get the URL and the connection.
		$url            = $this->get_connection_test_url();
		$ftp_connection = $this->get_connection_test_connection( $url );

		// upload the file.
		if ( ! @$ftp_connection->put_contents( $this->get_connection_test_path( $url ) . $file_name, (string) Helper::get_wp_filesystem()->get_contents( $local_file ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			throw new Exception( esc_html__( 'The test file could not be saved on the FTP server.', 'external-files-in-media-library' ) );
		}

		// return the URL of the file.
		return $url . $file_name;
	}

	/**
	 * Download the test file from the FTP server.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param string $url       The URL of the uploaded file.
	 * @param string $file_name The name of the test file.
	 *
	 * @return string|null
	 * @throws Exception If the step failed.
	 */
	protected function test_connection_download( string $url, string $file_name ): ?string {
		return $this->get_connection_test_content( $file_name );
	}

	/**
	 * Download a small existing file from the FTP server.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return string|null
	 * @throws Exception If the step failed.
	 */
	protected function test_connection_read(): ?string {
		// get the files of the directory with their size.
		$url   = $this->get_connection_test_url();
		$files = array();
		foreach ( (array) @$this->get_connection_test_connection( $url )->dirlist( $this->get_connection_test_path( $url ) ) as $name => $data ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_array( $data ) && 'f' === $data['type'] ) {
				$files[ (string) $name ] = absint( $data['size'] );
			}
		}

		// download the smallest one.
		$file_name = $this->get_connection_test_existing_file( $files );
		if ( ! is_null( $file_name ) ) {
			$this->get_connection_test_content( $file_name );
		}
		return $file_name;
	}

	/**
	 * Return the content of a file in the directory of the connection test.
	 *
	 * @param string $file_name The name of the file.
	 *
	 * @return string
	 * @throws Exception If the file could not be downloaded.
	 */
	private function get_connection_test_content( string $file_name ): string {
		$url     = $this->get_connection_test_url();
		$content = @$this->get_connection_test_connection( $url )->get_contents( $this->get_connection_test_path( $url ) . $file_name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_string( $content ) || '' === $content ) {
			/* translators: %1$s will be replaced by a file name. */
			throw new Exception( esc_html( sprintf( __( 'The file %1$s could not be downloaded.', 'external-files-in-media-library' ), $file_name ) ) );
		}
		return $content;
	}

	/**
	 * Delete the test file from the FTP server.
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @param string $url       The URL of the uploaded file.
	 * @param string $file_name The name of the test file.
	 *
	 * @return void
	 * @throws Exception If the step failed.
	 */
	protected function test_connection_delete( string $url, string $file_name ): void {
		if ( ! Export::get_instance()->delete_exported_file( $url, array( 'fields' => $this->get_fields() ), 0 ) ) {
			throw new Exception( esc_html__( 'The test file could not be deleted.', 'external-files-in-media-library' ) );
		}
	}

	/**
	 * Return further search terms of this service, separated by commas.
	 *
	 * @return string
	 */
	protected function get_keywords(): string {
		return _x( 'FTP, FTPS, SFTP, SSH, server, hosting', 'search terms for the FTP service, separated by commas', 'external-files-in-media-library' );
	}
}
