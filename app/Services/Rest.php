<?php
/**
 * File to handle the WordPress REST API support as directory listing.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Services;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Init;
use easySettingsForWordPress\Fields\Number;
use easySettingsForWordPress\Fields\Text;
use easySettingsForWordPress\Page;
use easySettingsForWordPress\Section;
use easySettingsForWordPress\Tab;
use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Source_Metadata;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocols;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocols\Http;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use Error;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use JsonException;
use WP_Error;
use WP_Image_Editor;
use ExternalFilesInMediaLibrary\Plugin\Request;

/**
 * Object to handle support for REST-based directory listing.
 */
class Rest extends Service_Base implements Service {
	/**
	 * The object name.
	 *
	 * @var string
	 */
	protected string $name = 'rest';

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
	protected string $label = 'WordPress REST API';

	/**
	 * Slug of settings tab.
	 *
	 * @var string
	 */
	protected string $settings_sub_tab = 'eml_rest';

	/**
	 * Marker for sync support (false to enable it).
	 *
	 * @var bool
	 */
	protected bool $sync_disabled = true;

	/**
	 * Instance of actual object.
	 *
	 * @var ?Rest
	 */
	private static ?Rest $instance = null;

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
	 * @return Rest
	 */
	public static function get_instance(): Rest {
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
		add_action( 'init', array( $this, 'init_rest' ), 30 );

		// bail if user has no capability for this service.
		// scheduled synchronizations via cron and WP CLI run without user, but need the hooks for importing.
		if ( ! $this->is_import_allowed() ) {
			return;
		}

		// set title.
		$this->title = __( 'Get file(s) from WordPress REST API', 'external-files-in-media-library' );

		// use our own hooks.
		add_filter( 'efml_mime_type_for_multiple_files', array( $this, 'allow_json_response' ), 10, 3 );
		add_filter( 'efml_filter_url_response', array( $this, 'get_rest_api_files' ), 10, 3 );
		add_filter( 'efml_service_rest_hide_file', array( $this, 'prevent_not_allowed_files' ), 10, 2 );
		add_filter( 'efml_external_file_infos', array( $this, 'get_file' ), 10, 2 );
		add_filter( 'efml_directory_listing_before_tree_building', array( $this, 'prepare_tree_building' ), 10, 3 );
		add_action( 'efml_after_file_save', array( $this, 'change_service_name' ) );
	}

	/**
	 * Add settings for REST API support.
	 *
	 * @return void
	 */
	public function init_rest(): void {
		// bail if user has no capability for this service.
		if ( ! Helper::is_cli() && ! current_user_can( 'efml_cap_' . $this->get_name() ) ) {
			return;
		}

		// get the settings object.
		$settings_obj = Settings::get_instance()->get_settings_obj();

		// get the settings page.
		$settings_page = $settings_obj->get_page( \ExternalFilesInMediaLibrary\Plugin\Settings::get_instance()->get_menu_slug() );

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

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_rest_limit' );
		$setting->set_section( $section );
		$setting->set_type( 'integer' );
		$setting->set_default( 5 );
		$field = new Number( $settings_obj );
		$field->set_title( __( 'Limit per request', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Defines the amount of files requested per request. The higher the number, the higher the probability of timeouts during retrieval. The number is limited to a maximum of 100 by WordPress itself.', 'external-files-in-media-library' ) );
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_rest_max_requests' );
		$setting->set_section( $section );
		$setting->set_type( 'integer' );
		$setting->set_default( 100 );
		$field = new Number( $settings_obj );
		$field->set_title( __( 'Max requests', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Sets the amount of requests. The higher the number, the longer it will take to retrieve large media databases via REST API.', 'external-files-in-media-library' ) );
		$setting->set_field( $field );

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_rest_search' );
		$setting->set_section( $section );
		$setting->set_type( 'string' );
		$setting->set_default( '' );
		$field = new Text( $settings_obj );
		$field->set_title( __( 'Search', 'external-files-in-media-library' ) );
		$field->set_description( __( 'When set, the REST API searches for this string. This allows you to filter for specific file names, for example.', 'external-files-in-media-library' ) );
		$setting->set_field( $field );

		// add setting to show also trashed files.
		$setting = $settings_obj->add_setting( 'eml_rest_import_limit' );
		$setting->set_section( $section );
		$setting->set_type( 'integer' );
		$setting->set_default( 10 );
		$field = new Number( $settings_obj );
		$field->set_title( __( 'Max. files to load during import per iteration', 'external-files-in-media-library' ) );
		$field->set_description( __( 'This value specifies how many files should be loaded during a directory import. The higher the value, the greater the likelihood of timeouts during import.', 'external-files-in-media-library' ) );
		$field->set_setting( $setting );
		$field->set_readonly( $this->is_disabled() );
		$setting->set_field( $field );
	}

	/**
	 * Return the directory listing structure.
	 *
	 * Hints:
	 * As we have no directory in media library we create pseudo-directories during loading
	 * for each page (list of files) we request from the external REST API.
	 *
	 * If list is completed, the pages will be removed and directory listing will only get the
	 * plain list of files.
	 *
	 * @param string $directory The requested directory.
	 *
	 * @return array<int|string,mixed>
	 * @throws \JsonException Could throw exception.
	 */
	public function get_directory_listing( string $directory ): array {
		// get the fields.
		$fields = $this->get_fields();

		// get the requested URL from fields.
		if ( empty( $directory ) ) {
			$directory = $fields['server']['value'];
		}

		// bail if the requested URL is the own URL (independent of the used protocol and upper or lower case).
		if ( $this->is_own_url( $directory ) ) {
			// create error object.
			$error = new WP_Error();
			$error->add( 'efml_service_' . $this->get_name(), __( 'Your own website cannot be used to load external files in this way.', 'external-files-in-media-library' ) );

			// add the error to the list for response.
			$this->add_error( $error );

			// return empty array to not load anything more.
			return array();
		}

		// prepend the directory with https:// if that is not given.
		if ( ! str_starts_with( $directory, 'http://' ) && ! str_starts_with( $directory, 'https://' ) ) {
			$directory = 'https://' . $directory;
		}

		// get the protocol handler for this URL.
		$protocol_handler_obj = Protocols::get_instance()->get_protocol_object_for_url( $directory );

		// bail if the detected protocol handler is not HTTP.
		if ( ! $protocol_handler_obj instanceof Protocols\Http ) {
			// create error object.
			$error = new WP_Error();
			$error->add( 'efml_service_' . $this->get_name(), __( 'No protocol given for this URL.', 'external-files-in-media-library' ) );

			// add the error to the list for response.
			$this->add_error( $error );

			// log this event.
			Log::get_instance()->create( __( 'Given path is not an HTTP-URL.', 'external-files-in-media-library' ), $directory, 'error' );

			// return empty array to not load anything more.
			return array();
		}

		// disable the check for unsafe URLs and use our user agent for the requests: the filters are removed in any
		// case, also on errors.
		add_filter( 'efml_http_header_args', array( $this, 'disable_check_for_unsafe_urls' ) );
		add_filter( 'http_headers_useragent', array( $this, 'add_user_agent' ) );
		try {
			return $this->get_directory_listing_via_api( $directory );
		} finally {
			$this->remove_request_filters();
		}
	}

	/**
	 * Return the listing of the given URL of a WordPress REST API.
	 *
	 * Runs with the filters for the requests (see get_directory_listing()).
	 *
	 * @since 6.2.0 Available since 6.2.0 (before part of get_directory_listing()).
	 *
	 * @param string $directory The URL.
	 *
	 * @return array<string,mixed>
	 */
	private function get_directory_listing_via_api( string $directory ): array {
		// get upload directory.
		$upload_dir_data = wp_get_upload_dir();
		$upload_dir      = trailingslashit( $upload_dir_data['basedir'] ) . 'edlfw/';
		$upload_url      = trailingslashit( $upload_dir_data['baseurl'] ) . 'edlfw/';

		// prepare the response array.
		$listing = array(
			'title' => $directory,
			'files' => array(),
			'dirs'  => array(),
		);

		/**
		 * Get the max pages from the external REST API URL.
		 * Set these pages as directories.
		 * Let the directories load with separate requests to prevent timeouts.
		 * Prepare the resulting tree before directory listings own @Rest.php generates the tree.
		 */
		if ( ! str_contains( $directory, 'per_page=' ) ) {
			// parse the URL to get the query params.
			$parsed_url = wp_parse_url( $directory );

			// bail if URL could not be parsed.
			if ( ! is_array( $parsed_url ) ) {
				// return an empty array as we read nothing.
				return array();
			}

			// prepare the query.
			$query = '';

			// get the query params.
			if ( isset( $parsed_url['query'] ) ) {
				$query = $parsed_url['query'];
				unset( $parsed_url['query'] );
			}

			// rebuild the URL without the params.
			$directory = Helper::rebuild_url( $parsed_url );

			// get the URL to use.
			$url_to_use = $this->get_url_to_use( $directory );

			// bail if no URL could be found to load.
			if ( ! $url_to_use ) {
				// create error object.
				$error = new WP_Error();
				$error->add( 'efml_service_' . $this->get_name(), __( 'No WordPress REST API appears to be available at the specified URL.', 'external-files-in-media-library' ) );

				// add the error to the list for response.
				$this->add_error( $error );

				// log this event.
				Log::get_instance()->create( __( 'No WordPress REST API appears to be available at the specified URL.', 'external-files-in-media-library' ), $directory, 'error' );

				// return empty array to not load anything more.
				return array();
			}

			// create the query parameter.
			$queries = array(
				'page'     => 1,
				'per_page' => $this->get_page_limit(),
			);

			// add the original parameter to the query.
			$query_parts = array();
			if ( ! empty( $query ) ) {
				parse_str( $query, $query_parts );
				if ( isset( $query_parts['page'] ) ) {
					unset( $query_parts['page'] );
				}
				if ( isset( $query_parts['per_page'] ) ) {
					unset( $query_parts['per_page'] );
				}
				$queries = array_merge( $queries, $query_parts );
			}

			// extend the given URL.
			$url = add_query_arg( $queries, $url_to_use );

			// request the header of the external WordPress REST-API to get the max pages for given limit.
			$response = wp_safe_remote_head( $url );

			// log this request.
			Log::get_instance()->create( __( 'WordPress REST API request:', 'external-files-in-media-library' ) . '<br><br>' . __( 'URL:', 'external-files-in-media-library' ) . ' <code>' . $directory . '</code><br><br>' . __( 'Response:', 'external-files-in-media-library' ) . ' <code>' . Helper::get_json( $response ) . '</code>', $directory, 'info', 2 );

			// bail general if error occurred.
			if ( is_wp_error( $response ) ) {
				// create error object.
				$error = new WP_Error();
				$error->add( 'efml_service_' . $this->get_name(), __( 'External URL is not reachable. Error occurred:', 'external-files-in-media-library' ) . ' <code>' . esc_html( Helper::get_json( $response->get_error_messages() ) ) . '</code>' );

				// add the error to the list for response.
				$this->add_error( $error );

				// log this event.
				Log::get_instance()->create( __( 'External URL is not reachable. Error occurred:', 'external-files-in-media-library' ) . ' <code>' . Helper::get_json( $response->get_error_messages() ) . '</code>', $directory, 'error' );

				// return empty array to not load anything more.
				return array();
			}

			// get the max pages from settings.
			$max_pages = absint( get_option( 'eml_rest_max_requests' ) );

			// get the max pages from the header from response.
			$max_pages_external = absint( wp_remote_retrieve_header( $response, 'x-wp-totalpages' ) );

			// use the lower value.
			if ( $max_pages_external <= $max_pages ) {
				$max_pages = $max_pages_external;
			}

			// if no max pages could be loaded, set it to 1 as we won't get endless loops.
			if ( 0 === $max_pages ) {
				$max_pages = 1;
			}

			// create the main query.
			$query = array(
				'per_page' => $this->get_page_limit(),
			);

			// add search if set.
			$search = get_option( 'eml_rest_search' );
			if ( ! empty( $search ) ) {
				$query['search'] = $search;
			}
			$query = array_merge( $query, $query_parts );

			// add the pagination URLs to the list as directories.
			for ( $p = 1; $p <= $max_pages; $p++ ) {
				// add the actual page to the query.
				$query['page'] = $p;

				// extend the given URL.
				$url = add_query_arg(
					$query,
					$url_to_use
				);

				// add this URL to the list.
				$listing['dirs'][ $url ] = array(
					'title' => $p,
					'files' => array(),
					'dirs'  => array(),
				);

				// if this is the first entry, set is as directory URL to load.
				if ( 1 === $p ) {
					$directory = $url;
				}
			}
		}

		// request the external WordPress REST-API with the given directory URL.
		$response = wp_safe_remote_get( $directory );

		// log this request.
		Log::get_instance()->create( __( 'WordPress REST API request:', 'external-files-in-media-library' ) . '<br><br>' . __( 'URL:', 'external-files-in-media-library' ) . ' <code>' . $directory . '</code><br><br>' . __( 'Response:', 'external-files-in-media-library' ) . ' <code>' . Helper::get_json( $response ) . '</code>', $directory, 'info', 2 );

		// bail general if error occurred.
		if ( is_wp_error( $response ) ) {
			// create error object.
			$error = new WP_Error();
			$error->add( 'efml_service_' . $this->get_name(), __( 'External URL is not reachable. Error occurred:', 'external-files-in-media-library' ) . ' <code>' . esc_html( Helper::get_json( $response->get_error_messages() ) ) . '</code>' );

			// add the error to the list for response.
			$this->add_error( $error );

			// log this event.
			Log::get_instance()->create( __( 'External URL is not reachable. Error occurred:', 'external-files-in-media-library' ) . ' <code>' . Helper::get_json( $response->get_error_messages() ) . '</code>', $directory, 'error' );

			// return empty array to not load anything more.
			return array();
		}

		// get the HTTP-status.
		$http_status = wp_remote_retrieve_response_code( $response );

		// bail general if HTTP status is not 200 and not 400.
		if ( ! in_array( $http_status, array( 200, 400 ), true ) ) {
			// create error object.
			$error = new WP_Error();
			$error->add( 'efml_service_' . $this->get_name(), __( 'External URL response with unexpected HTTP-status:', 'external-files-in-media-library' ) . ' <code>' . $http_status . '</code>' );

			// add the error to the list for response.
			$this->add_error( $error );

			// log this event.
			Log::get_instance()->create( __( 'External URL response with unexpected HTTP-status:', 'external-files-in-media-library' ) . ' <code>' . $http_status . '</code>', $directory, 'error' );

			// return empty array to not load anything more.
			return array();
		}

		// bail if response is 400 (means that no more files are there => return the list).
		if ( 400 === $http_status ) {
			// return the list.
			return $listing;
		}

		// get the response headers.
		$response_headers_obj = $response['http_response']->get_headers();
		$response_headers     = $response_headers_obj->getAll();

		// bail if content-type is not application/json.
		if ( ! isset( $response_headers['content-type'] ) || false === str_starts_with( (string) $response_headers['content-type'], 'application/json' ) ) {
			// create error object.
			$error = new WP_Error();
			$error->add( 'efml_service_' . $this->get_name(), __( 'No WordPress REST API appears to be accessible at the specified URL.', 'external-files-in-media-library' ) );

			// add the error to the list for response.
			$this->add_error( $error );

			// log this event.
			Log::get_instance()->create( __( 'No WordPress REST API appears to be accessible at the specified URL.', 'external-files-in-media-library' ), $directory, 'error' );

			// return empty array to not load anything more.
			return array();
		}

		// get the content.
		$body = wp_remote_retrieve_body( $response );

		// get WP_Filesystem.
		$wp_filesystem = Helper::get_wp_filesystem();

		// decode the JSON.
		try {
			$files = json_decode( $body, true, 512, JSON_THROW_ON_ERROR );

			// bail if list is not an array.
			if ( ! is_array( $files ) ) {
				// return empty array to not load anything more.
				return array();
			}

			// add each file from response to the list of all files.
			foreach ( $files as $file ) {
				// bail if "source_url" is not set.
				if ( ! isset( $file['source_url'] ) ) {
					continue;
				}

				// get the mime type.
				$mime_type = $file['mime_type'];

				$false = false;
				/**
				 * Filter whether given local file should be hidden.
				 *
				 * @since 5.0.0 Available since 5.0.0.
				 *
				 * @param bool $false True if it should be hidden.
				 * @param string $mime_type The used mime type.
				 * @param string $directory The requested directory.
				 *
				 * @noinspection PhpConditionAlreadyCheckedInspection
				 */
				if ( apply_filters( 'efml_service_rest_hide_file', $false, $mime_type, $directory ) ) {
					continue;
				}

				// define the thumb.
				$thumbnail = '';

				if ( str_contains( $mime_type, 'image/' ) && Init::get_instance()->is_preview_enabled() ) {
					// get protocol handler for this external file.
					$protocol_handler = Protocols::get_instance()->get_protocol_object_for_url( $file['source_url'] );
					if ( $protocol_handler instanceof Protocols\Http ) {
						// get the tmp file for this file.
						$filename = $protocol_handler->get_temp_file( $protocol_handler->get_url(), Helper::get_wp_filesystem() );

						// bail if filename could not be read.
						if ( ! is_string( $filename ) ) {
							continue;
						}

						// get image editor object of the file to get a thumb of it.
						$editor = wp_get_image_editor( $filename );

						// get the thumb via image editor object.
						if ( $editor instanceof WP_Image_Editor ) {
							// set size for the preview.
							$editor->resize( 32, 32 );

							// save the thumb.
							$results = $editor->save( $upload_dir . '/' . basename( $file['source_url'] ) );

							// add the thumb to output if it does not result in an error.
							if ( ! is_wp_error( $results ) ) {
								$thumbnail = '<img src="' . esc_url( $upload_url . $results['file'] ) . '" alt="">';
							}
						}

						// delete tmp file.
						$wp_filesystem->delete( $filename );
					}
				}

				// collect the entry.
				$entry                  = array(
					'title' => basename( $file['source_url'] ),
				);
				$entry['file']          = $file['source_url'];
				$entry['filesize']      = isset( $file['media_details']['filesize'] ) ? absint( $file['media_details']['filesize'] ) : 0;
				$entry['mime-type']     = $mime_type;
				$entry['icon']          = '<span class="dashicons dashicons-media-default" data-type="' . esc_attr( $file['type'] ) . '"></span>';
				$entry['last-modified'] = Helper::get_format_date_time( gmdate( 'Y-m-d H:i:s', absint( strtotime( $file['date'] ) ) ) );
				$entry['preview']       = $thumbnail;

				// add the entry to the list.
				$listing['files'][] = $entry;
			}
		} catch ( JsonException | Error $e ) {
			// create error object.
			$error = new WP_Error();
			$error->add( 'efml_service_' . $this->get_name(), __( 'Error occurred during reading the REST API response:', 'external-files-in-media-library' ) . ' <code>' . $e->getMessage() . '</code>' );

			// add the error to the list for response.
			$this->add_error( $error );

			// log this event.
			Log::get_instance()->create( __( 'Error occurred during reading the REST API response:', 'external-files-in-media-library' ) . ' <code>' . $e->getMessage() . '</code>', $directory, 'error' );

			// return empty array to not load anything more.
			return array();
		}

		// return the resulting list.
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
					'action' => 'location.href="' . esc_url( \ExternalFilesInMediaLibrary\Plugin\Settings::get_instance()->get_url( $this->get_settings_tab_slug(), $this->get_settings_subtab_slug() ) ) . '";',
					'label'  => __( 'Settings', 'external-files-in-media-library' ),
				),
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
	 * Return the HTTP object to use for loading a single file of the external REST API.
	 *
	 * The credentials of the external source are only sent to the host of the external source.
	 * Files located on other hosts (e.g., on a CDN) are loaded without them.
	 *
	 * @param string         $file_url The URL of the file.
	 * @param string         $directory The URL of the external source.
	 * @param Protocols\Http $http_obj The HTTP object with the credentials of the external source.
	 *
	 * @return Protocols\Http
	 */
	public function get_http_object_for_file( string $file_url, string $directory, Protocols\Http $http_obj ): Protocols\Http {
		// get the hosts.
		$file_host      = strtolower( (string) wp_parse_url( $file_url, PHP_URL_HOST ) );
		$directory_host = strtolower( (string) wp_parse_url( $directory, PHP_URL_HOST ) );

		// return the given object if the hosts are the same.
		if ( ! empty( $file_host ) && $file_host === $directory_host ) {
			return $http_obj;
		}

		// return a new object without credentials for the file on another host.
		return new Protocols\Http( $file_url );
	}

	/**
	 * Remove the filters we use for the requests to the external REST API.
	 *
	 * @return void
	 */
	private function remove_request_filters(): void {
		remove_filter( 'efml_http_header_args', array( $this, 'disable_check_for_unsafe_urls' ) );
		remove_filter( 'http_headers_useragent', array( $this, 'add_user_agent' ) );
	}

	/**
	 * Return whether the given URL is an URL of this website.
	 *
	 * The check is independent of the used protocol and of upper or lower case.
	 *
	 * @param string $url The URL to check.
	 *
	 * @return bool
	 */
	public function is_own_url( string $url ): bool {
		// get the URL of this website without protocol.
		$home = trailingslashit( (string) preg_replace( '#^[a-z]+://#', '', strtolower( (string) get_option( 'home' ) ) ) );

		// get the given URL without protocol.
		$url = trailingslashit( (string) preg_replace( '#^[a-z]+://#', '', strtolower( trim( $url ) ) ) );

		// return whether the given URL is part of this website.
		return str_starts_with( $url, $home );
	}

	/**
	 * Disable the check for unsafe URLs, if requests to private networks are allowed.
	 *
	 * Otherwise, WordPress checks each URL (also each redirect) directly before its request: addresses in private or
	 * reserved networks are rejected, addresses of this website are allowed.
	 *
	 * @since 6.2.0 Only if requests to private networks are allowed (see Helper::is_private_network_allowed()).
	 *
	 * @param array<string,mixed> $parsed_args List of args for URL request.
	 *
	 * @return array<string,mixed>
	 */
	public function disable_check_for_unsafe_urls( array $parsed_args ): array {
		// bail if requests to private networks are not allowed.
		if ( ! Helper::is_private_network_allowed() ) {
			return $parsed_args;
		}

		// disable the check.
		$parsed_args['reject_unsafe_urls'] = false;
		return $parsed_args;
	}

	/**
	 * Return list of translations for the directory listing.
	 *
	 * @param array<string,mixed> $translations List of translations.
	 *
	 * @return array<string,mixed>
	 */
	public function get_translations( array $translations ): array {
		// get the method.
		$method = Request::get( INPUT_GET, 'method', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// bail if no method is called.
		if ( is_null( $method ) ) {
			return $translations;
		}

		// bail if called method is not ours.
		if ( $this->get_name() !== $method ) {
			return $translations;
		}

		// add our custom translation.
		$translations['form_file']         = array(
			'title'       => __( 'Enter the WordPress-URL', 'external-files-in-media-library' ),
			'description' => __( 'Enter the URL of the WordPress project from which you want to integrate media files into your project via REST API.', 'external-files-in-media-library' ),
			'url'         => array(
				'label' => __( 'WordPress-URL', 'external-files-in-media-library' ),
			),
			'button'      => array(
				'label' => __( 'Use this URL', 'external-files-in-media-library' ),
			),
		);
		$translations['loading_directory'] = __( 'Single page request is loading', 'external-files-in-media-library' );
		/* translators: %1$s will be replaced by a number. */
		$translations['loading_directories'] = __( '%1$d page requests are to be loaded', 'external-files-in-media-library' );

		// return the resulting translations.
		return $translations;
	}

	/**
	 * Return whether a given URL is a WordPress REST API-URL.
	 *
	 * @param string $url The given URL.
	 *
	 * @return bool
	 */
	private function is_rest_api_url( string $url ): bool {
		foreach ( $this->get_rest_api_paths() as $path ) {
			// bail is URL does not contain this path.
			if ( ! str_contains( $url, $path ) ) {
				continue;
			}

			// return true on match.
			return true;
		}

		// return false on not match.
		return false;
	}

	/**
	 * Allow JSON response for REST API-URLs.
	 *
	 * @param bool   $response The result.
	 * @param string $mime_type The used mime type.
	 * @param string $url The used URL.
	 *
	 * @return bool
	 */
	public function allow_json_response( bool $response, string $mime_type, string $url ): bool {
		// bail if this is not a REST API-URL.
		if ( ! $this->is_rest_api_url( $url ) ) {
			return $response;
		}

		// bail if mime type is not JSON.
		if ( 'application/json' !== $mime_type ) {
			return false;
		}

		// return true to allow JSON.
		return true;
	}

	/**
	 * Return the list of files from given REST API-URL for import.
	 *
	 * @param array<int,array<string,mixed>> $results The result as array for file import.
	 * @param string                         $url     The used URL.
	 * @param Protocols\Http                 $http_obj The HTTP object.
	 *
	 * @return array<int|string,array<string,mixed>|bool>
	 */
	public function get_rest_api_files( array $results, string $url, Protocols\Http $http_obj ): array {
		// bail if this is not an import or synchronization for this service.
		if ( ! $this->is_actual_service() ) {
			return $results;
		}

		// return the data of the files under this URL.
		return $this->get_rest_api_data( $url, $http_obj );
	}

	/**
	 * Return the list of files from given REST API-URL.
	 *
	 * @param string         $directory The given URL.
	 * @param Protocols\Http $http_obj The HTTP object.
	 *
	 * @return array<int|string,array<string,mixed>|bool>
	 */
	private function get_rest_api_data( string $directory, Protocols\Http $http_obj ): array {
		// collect the files.
		$file_list = array();

		// get the URL to use.
		$url_to_use = $this->get_url_to_use( $directory );

		// bail if no URL could be found to load.
		if ( ! $url_to_use ) {
			// create error object.
			$error = new WP_Error();
			$error->add( 'efml_service_' . $this->get_name(), __( 'No WordPress REST API appears to be accessible at the specified URL.', 'external-files-in-media-library' ) );

			// add the error to the list for response.
			$this->add_error( $error );
			return array();
		}

		// loop through the directory until no more files come back.
		for ( $p = 1; $p < 100; $p++ ) {
			// extend the given URL.
			$url = add_query_arg(
				array(
					'page'     => $p,
					'per_page' => 100,
				),
				$url_to_use
			);

			// request the external WordPress REST-API.
			$response = wp_safe_remote_get( $url );

			// bail general if error occurred.
			if ( is_wp_error( $response ) ) {
				return array();
			}

			// get the HTTP-status.
			$http_status = wp_remote_retrieve_response_code( $response );

			// bail general if HTTP status is not 200 and not 400.
			if ( ! in_array( $http_status, array( 200, 400 ), true ) ) {
				return array();
			}

			// bail if response is 400 (means there a no more files => return the list).
			if ( 400 === $http_status ) {
				return $file_list;
			}

			// get the response headers.
			$response_headers_obj = $response['http_response']->get_headers();
			$response_headers     = $response_headers_obj->getAll();

			// bail if content-type is not application/json.
			if ( ! isset( $response_headers['content-type'] ) || false === str_starts_with( (string) $response_headers['content-type'], 'application/json' ) ) {
				// create error object.
				$error = new WP_Error();
				$error->add( 'efml_service_' . $this->get_name(), __( 'No WordPress REST API appears to be accessible at the specified URL.', 'external-files-in-media-library' ) );

				// add the error to the list for response.
				$this->add_error( $error );

				return array();
			}

			// get the content.
			$body = wp_remote_retrieve_body( $response );

			// decode the JSON.
			try {
				$files = json_decode( $body, true, 512, JSON_THROW_ON_ERROR );

				// bail if list is not an array.
				if ( ! is_array( $files ) ) {
					continue;
				}

				// get the user ID.
				$user_id = get_current_user_id();

				// save count of URLs.
				update_option( 'eml_import_url_max_' . $user_id, count( $files ) );

				// add each file from response to the list of all files.
				foreach ( $files as $file ) {
					// bail if "source_url" is not set.
					if ( ! isset( $file['source_url'] ) ) {
						continue;
					}

					// update title for progress.
					/* translators: %1$s will be replaced by the URL. */
					update_option( 'eml_import_title_' . $user_id, sprintf( __( 'Get data for URL %1$s from REST API', 'external-files-in-media-library' ), '<em>' . esc_html( Helper::shorten_url( $file['source_url'] ) ) . '</em>' ) );

					// update counter for URLs.
					update_option( 'eml_import_url_count_' . $user_id, absint( get_option( 'eml_import_url_count_' . $user_id, 0 ) ) + 1 );

					// check whether to save this file local or let it extern.
					$local = $http_obj->url_should_be_saved_local( $file['source_url'], $file['mime_type'] );

					// collect the file data.
					$entry = array(
						'title'         => basename( $file['source_url'] ),
						'filesize'      => isset( $file['media_details']['filesize'] ) ? absint( $file['media_details']['filesize'] ) : 0,
						'mime-type'     => $file['mime_type'],
						'local'         => $local,
						'url'           => $file['source_url'],
						'tmp-file'      => $local ? $this->get_http_object_for_file( $file['source_url'], $directory, $http_obj )->get_temp_file( $file['source_url'], Helper::get_wp_filesystem() ) : '',
						'last-modified' => absint( strtotime( $file['date'] ) ),
					);

					// use the alternative text, the caption and the description of the file.
					$entry[ Source_Metadata::FILE_DATA_KEY ] = $this->get_source_metadata( $file );

					$response_headers = array();

					// show deprecated hint for the old hook.
					$entry = apply_filters_deprecated( 'eml_external_file_infos', array( $entry, $url, $response_headers ), '5.0.0', 'efml_external_file_infos' );

					/**
					 * Filter the data of a single file during import.
					 *
					 * @since        1.1.0 Available since 1.1.0
					 *
					 * @param array<string,mixed>  $results List of detected file settings.
					 * @param string $url     The requested external URL.
					 * @param array<string,mixed> $response_headers The response header.
					 */
					$entry = apply_filters( 'efml_external_file_infos', $entry, $url, $response_headers );

					// bail if entry is empty.
					if ( empty( $entry ) ) {
						continue;
					}

					// add entry to the list.
					$file_list[] = $entry;
				}
			} catch ( JsonException $e ) {
				// create error object.
				$error = new WP_Error();
				$error->add( 'efml_service_' . $this->get_name(), __( 'JSON error occurred during reading the REST API response:', 'external-files-in-media-library' ) . ' <code>' . $e->getMessage() . '</code>' );

				// add the error to the list for response.
				$this->add_error( $error );

				return array();
			}
		}

		// return the resulting list of files.
		return $file_list;
	}

	/**
	 * Prevent visibility of not allowed mime types.
	 *
	 * @param bool   $result The result - should be true to prevent the usage.
	 * @param string $mime_type The used mime type.
	 *
	 * @return bool
	 */
	public function prevent_not_allowed_files( bool $result, string $mime_type ): bool {
		// bail if setting is disabled.
		if ( 1 !== absint( get_option( 'eml_directory_listing_hide_not_supported_file_types' ) ) ) {
			return $result;
		}

		// return whether this file type is allowed (false) or not (true).
		return ! in_array( $mime_type, Helper::get_allowed_mime_types(), true );
	}

	/**
	 * Return the list of possible WordPress REST API paths.
	 *
	 * @return array<int,string>
	 */
	private function get_rest_api_paths(): array {
		$list = array(
			'/wp-json',
			'/?rest_route=',
		);

		/**
		 * Filter the possible WordPress REST API paths.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param array<int,string> $list List of possible WordPress REST API paths.
		 */
		return apply_filters( 'efml_directory_listing_rest_paths', $list );
	}

	/**
	 * Return the URL to use as WordPress REST API URL with the path.
	 *
	 * @param string $directory The given URL.
	 *
	 * @return string|bool
	 */
	private function get_url_to_use( string $directory ): string|bool {
		// we check first, which WordPress REST API URL is available.
		$url_to_use = false;
		foreach ( $this->get_rest_api_paths() as $path ) {
			// bail if url is already set.
			if ( $url_to_use ) {
				continue;
			}

			// build the URL to check.
			$url_to_check = rtrim( $directory, '/' ) . $path;

			// request the external WordPress REST-API.
			$response = wp_safe_remote_head( $url_to_check . $this->get_default_endpoint() );

			// bail general if error occurred.
			if ( is_wp_error( $response ) ) {
				continue;
			}

			// get the HTTP-status.
			$http_status = wp_remote_retrieve_response_code( $response );

			// bail general if HTTP status is not 200.
			if ( 200 !== $http_status ) {
				continue;
			}

			// get the response headers.
			$response_headers_obj = $response['http_response']->get_headers();
			$response_headers     = $response_headers_obj->getAll();

			// bail if content-type is not application/json.
			if ( ! isset( $response_headers['content-type'] ) || false === str_starts_with( (string) $response_headers['content-type'], 'application/json' ) ) {
				continue;
			}

			// mark this as URL to use.
			$url_to_use = $url_to_check;
		}

		// bail if no URL could be found.
		if ( ! $url_to_use ) {
			return false;
		}

		// create the resulting URL.
		return $url_to_use . $this->get_default_endpoint();
	}

	/**
	 * Return the default REST API endpoint this service will be used.
	 *
	 * @return string
	 */
	private function get_default_endpoint(): string {
		$default_endpoint = '/wp/v2/media';

		/**
		 * Filter the default REST API endpoint for service REST API.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param string $default_endpoint The default endpoint.
		 */
		return apply_filters( 'efml_service_rest_default_endpoint', $default_endpoint );
	}

	/**
	 * Return info about the requested file from REST API.
	 *
	 * We need to request the external REST API for the file data.
	 *
	 * @param array<string,string> $results The result.
	 * @param string               $file_path The path to the file (should contain and not end with '.zip').
	 *
	 * @return array<string,string>
	 */
	public function get_file( array $results, string $file_path ): array {
		// bail if this is not an import or synchronization for this service.
		if ( ! $this->is_actual_service() ) {
			return $results;
		}

		// get domain from given URL.
		$file_url_parts = wp_parse_url( $file_path );

		// bail if scheme and host are not given.
		if ( empty( $file_url_parts['scheme'] ) || empty( $file_url_parts['host'] ) ) {
			return $results;
		}

		// get the URL to use (with the port, if one is given).
		$url_to_use = $this->get_url_to_use( $file_url_parts['scheme'] . '://' . $file_url_parts['host'] . ( ! empty( $file_url_parts['port'] ) ? ':' . $file_url_parts['port'] : '' ) );

		// bail if no URL could be found to load.
		if ( ! $url_to_use ) {
			return $results;
		}

		// get the file name to search for: the URL of the file, as the given path could be the URL of the REST API request.
		$file_name = basename( (string) wp_parse_url( ! empty( $results['url'] ) ? $results['url'] : $file_path, PHP_URL_PATH ) );

		// create URL to request the data for this single file.
		$url_to_use = add_query_arg(
			array(
				'search' => $file_name,
			),
			$url_to_use
		);

		// request the external WordPress REST-API.
		$response = wp_safe_remote_get( $url_to_use );

		// bail general if error occurred.
		if ( is_wp_error( $response ) ) {
			return $results;
		}

		// get the HTTP-status.
		$http_status = wp_remote_retrieve_response_code( $response );

		// bail general if HTTP status is not 200 and not 400.
		if ( ! in_array( $http_status, array( 200, 400 ), true ) ) {
			return array();
		}

		// get the response headers.
		$response_headers_obj = $response['http_response']->get_headers();
		$response_headers     = $response_headers_obj->getAll();

		// bail if content-type is not application/json.
		if ( ! isset( $response_headers['content-type'] ) || false === str_starts_with( (string) $response_headers['content-type'], 'application/json' ) ) {
			// create error object.
			$error = new WP_Error();
			$error->add( 'efml_service_' . $this->get_name(), __( 'No WordPress REST API appears to be accessible at the specified URL.', 'external-files-in-media-library' ) );

			// add the error to the list for response.
			$this->add_error( $error );
			return array();
		}

		// get the content.
		$body = wp_remote_retrieve_body( $response );

		// decode the JSON.
		try {
			$files = json_decode( $body, true, 512, JSON_THROW_ON_ERROR );

			// bail if list is not an array.
			if ( ! is_array( $files ) ) {
				return $results;
			}

			// add each file from response to the list of all files.
			foreach ( $files as $file ) {
				// use the alternative text, the caption and the description of the requested file.
				if ( is_array( $file ) && ! empty( $results['url'] ) && isset( $file['source_url'] ) && $file['source_url'] === $results['url'] ) {
					$results[ Source_Metadata::FILE_DATA_KEY ] = $this->get_source_metadata( $file );
				}

				/**
				 * Filter the REST API file results.
				 *
				 * @since 5.0.0 Available since 5.0.0
				 *
				 * @param array<string,mixed> $post_array     The attachment settings.
				 * @param string $file_url       The requested external URL.
				 * @param array<string,mixed>  $file_data List of file settings detected by the importer.
				 */
				$results = apply_filters( 'efml_service_rest_file_data', $results, $file_path, $file );
			}

			// return the results.
			return $results;
		} catch ( JsonException $e ) {
			// add a log entry.
			Log::get_instance()->create( __( 'JSON error occurred during reading the REST API response:', 'external-files-in-media-library' ) . ' <code>' . $e->getMessage() . '</code>', '', 'error' );

			return array();
		}
	}

	/**
	 * Return the alternative text, the caption and the description of the given file of the REST API.
	 *
	 * The REST API returns caption and description rendered for the output: the caption in a paragraph and the
	 * description after the image of the file, which are removed.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param array<string,mixed> $file The file of the REST API.
	 *
	 * @return array<string,string>
	 */
	private function get_source_metadata( array $file ): array {
		// get the rendered values.
		$caption     = is_array( $file['caption'] ?? null ) && is_string( $file['caption']['rendered'] ?? null ) ? $file['caption']['rendered'] : '';
		$description = is_array( $file['description'] ?? null ) && is_string( $file['description']['rendered'] ?? null ) ? $file['description']['rendered'] : '';

		// remove the image, which WordPress adds before the description of attachments.
		$description = (string) preg_replace( '#<p class=["\']attachment["\']>.*?</p>#s', '', $description );

		// return the values.
		return array(
			'alt'         => is_string( $file['alt_text'] ?? null ) ? $file['alt_text'] : '',
			'caption'     => $this->remove_single_paragraph( $caption ),
			'description' => $this->remove_single_paragraph( $description ),
		);
	}

	/**
	 * Return the given HTML without the paragraph around it, if it is a single paragraph (like WordPress renders texts
	 * without paragraphs).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param string $html The HTML.
	 *
	 * @return string
	 */
	private function remove_single_paragraph( string $html ): string {
		$html = trim( $html );
		if ( 1 === preg_match( '#^<p>(.*)</p>$#s', $html, $matches ) && ! str_contains( $matches[1], '<p>' ) ) {
			return trim( $matches[1] );
		}
		return $html;
	}

	/**
	 * Initialize WP CLI for this service.
	 *
	 * @return void
	 */
	public function cli(): void {}

	/**
	 * Rebuild the resulting list to remove the pagination folders for clean view of the files.
	 *
	 * @param array<string,mixed> $listing The resulting list.
	 * @param string              $url The called URL.
	 * @param string              $service The used service.
	 *
	 * @return array<string,mixed>
	 */
	public function prepare_tree_building( array $listing, string $url, string $service ): array {
		// bail if this is not our service.
		if ( $this->get_name() !== $service ) {
			return $listing;
		}

		// create the clean list.
		$new_listing = array(
			$url => array(
				'title' => $url,
				'files' => array(),
				'dirs'  => array(),
			),
		);

		// add the files from each pagination URL.
		foreach ( $listing as $page_url => $files ) {
			// bail for main page URL.
			if ( $url === $page_url ) {
				continue;
			}

			// bail if no files are set.
			if ( empty( $files['files'] ) ) {
				continue;
			}

			// add them to the list.
			$new_listing[ $url ]['files'] = array_merge( $new_listing[ $url ]['files'], $files['files'] );
		}

		// return the resulting new listing.
		return $new_listing;
	}

	/**
	 * Return the page limit for each request.
	 *
	 * @return int
	 */
	private function get_page_limit(): int {
		return absint( get_option( 'eml_rest_limit' ) );
	}

	/**
	 * Add our own plugin name to the user agent for each request to a REST API endpoint.
	 *
	 * @param string $user_agent The user agent to use for each request.
	 *
	 * @return string
	 */
	public function add_user_agent( string $user_agent ): string {
		return $user_agent . '; Plugin ' . Helper::get_plugin_name();
	}

	/**
	 * Return list of fields we need for this listing.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function get_fields(): array {
		// set fields, if they are empty atm.
		if ( empty( $this->fields ) ) {
			$this->fields = array(
				'server'   => array(
					'name'        => 'server',
					'type'        => 'url',
					'label'       => __( 'WordPress-URL', 'external-files-in-media-library' ),
					'description' => __( 'Enter the URL of the WordPress project from which you want to integrate media files into your project via REST API.', 'external-files-in-media-library' ),
					'placeholder' => __( 'https://example.com', 'external-files-in-media-library' ),
				),
				'login'    => array(
					'name'         => 'login',
					'type'         => 'text',
					'label'        => __( 'Auth Basic Login (optional)', 'external-files-in-media-library' ),
					'placeholder'  => __( 'Your login', 'external-files-in-media-library' ),
					'not_required' => true,
					'credential'   => true,
				),
				'password' => array(
					'name'         => 'password',
					'type'         => 'password',
					'label'        => __( 'Auth Basic Password (optional)', 'external-files-in-media-library' ),
					'placeholder'  => __( 'Your password', 'external-files-in-media-library' ),
					'not_required' => true,
					'credential'   => true,
				),
			);
		}

		// return the list of fields.
		return parent::get_fields();
	}

	/**
	 * Allow all connections.
	 *
	 * @param string $directory The requested directory.
	 *
	 * @return bool
	 */
	public function do_login( string $directory ): bool {
		return true;
	}

	/**
	 * Return the directory to load from fields.
	 *
	 * @return string
	 */
	public function get_directory(): string {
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
	 * Return the form title.
	 *
	 * @return string
	 */
	public function get_form_title(): string {
		return __( 'Enter the URL', 'external-files-in-media-library' );
	}

	/**
	 * Return the form description.
	 *
	 * @return string
	 */
	public function get_form_description(): string {
		return __( 'Enter the address of the WordPress website whose REST API data on media files you want to display in the URL field.', 'external-files-in-media-library' );
	}

	/**
	 * Change the used service name if multisite import has been used.
	 *
	 * @param File $external_file_obj The external file object.
	 *
	 * @return void
	 */
	public function change_service_name( File $external_file_obj ): void {
		// bail if this is not an import or synchronization for this service.
		if ( ! $this->is_actual_service() ) {
			return;
		}

		// set the service name.
		$external_file_obj->set_service_name( $this->get_name() );
	}

	/**
	 * Return further search terms of this service, separated by commas.
	 *
	 * @return string
	 */
	protected function get_keywords(): string {
		return _x( 'WordPress, REST API, website', 'search terms for the REST API service, separated by commas', 'external-files-in-media-library' );
	}
}
