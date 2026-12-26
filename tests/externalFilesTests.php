<?php
/**
 * File to handle the main object for each test class.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests;

use WP_Error;
use WP_HTTP_Requests_Response;
use WP_Query;
use WP_UnitTestCase;

/**
 * Object to handle the preparations for each test class.
 */
abstract class externalFilesTests extends WP_UnitTestCase {
	/**
	 * The options of the website before the test (see set_up() and restore_options()).
	 *
	 * @var array<string,array{0:string,1:string}>
	 */
	private array $options_before_test = array();

	/**
	 * List of test files we use in our tests.
	 *
	 * @var array
	 */
	private static array $test_files = array(
		'jpg' => array(
			'http' => 'https://example.com/example.jpg',
			'imgur' => 'https://i.imgur.com/example.jpg',
			'file' => '',
		),
		'pdf' => array(
			'http' => 'https://example.com/example.pdf',
			'file' => 'tests/Data/example.pdf'
		),
		'zip' => array(
			'http' => 'https://example.com/example.zip',
			'file' => 'tests/Data/example.zip'
		)
	);

	/**
	 * List of faulty test files we use in our tests.
	 *
	 * @var array
	 */
	private static array $test_faulty_files = array(
		'pdf' => array(
			'http' => 'example.com/faulty_example.pdf',
			'file' => 'tests/Data/faulty_example_en.pdf'
		),
		'zip' => array(
			'http' => 'example.com/faulty_example.zip',
			'file' => 'tests/Data/faulty_example.zip'
		)
	);

	/**
	 * Prepare the test environment for each test class.
	 *
	 * @return void
	 */
	public static function set_up_before_class(): void {
		// install the plugin one time before the parent saves the options of the site: since WordPress 7.2 the test
		// library restores the options to this state after each test class, so options added later would be deleted.
		if ( ! did_action( 'efml_test_installation_loaded' ) ) {
			// enable the debug mode without its automatic disabling.
			update_option( 'efml_debug', 1 );
			update_option( 'efml_debug_auto_off', 0 );

			// initialize the plugin.
			\ExternalFilesInMediaLibrary\Plugin\Install::get_instance()->activation();

			// mark as installed.
			do_action( 'efml_test_installation_loaded' );
		}

		parent::set_up_before_class();

		// prepare to load just one time.
		if ( ! did_action('efml_test_preparation_loaded') ) {
			// enable error reporting.
			error_reporting( E_ALL );

			// start with an empty log, as its table is kept between test runs.
			\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->truncate_log();

			// run initialization.
			do_action( 'init' );
			do_action( 'rest_api_init' );

			// prevent external requests from external sources.
			add_filter( 'pre_http_request', array( self::class, 'filter_http_requests' ), 10, 3 );

			// allow requests to the local test servers (see bin/test-servers.sh).
			TestServers::allow_requests();

			add_filter( 'wp_mail', array( self::class, 'filter_wp_mail' ) );

			// mark as loaded.
			do_action('efml_test_preparation_loaded');
		}

		// start each test class with empty tables of the plugin.
		self::clean_plugin_tables();
	}

	/**
	 * Remove the entries in the tables of the plugin (queue, import runs, log).
	 *
	 * The test framework does not clean them between the test classes. And with MySQL some tests save their entries
	 * permanently, as statements like "ALTER TABLE" or "RENAME TABLE" (used by the tests of updates of the structure)
	 * end the transaction of the test implicitly.
	 *
	 * @return void
	 */
	private static function clean_plugin_tables(): void {
		global $wpdb;

		foreach ( array( 'eml_queue', 'efml_import_runs', 'eml_logs', 'efml_content_urls', 'efml_content_usage' ) as $table ) {
			$table = $wpdb->prefix . $table;
			if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}

		self::commit_transaction();
	}

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		// delete the local files of exported uploads right after their export: most tests check a later request, but
		// upload the file in the same one (see ExportOfOtherPlugins for the behavior in the request of the upload).
		add_filter( 'efml_export_delete_local_files_later', '__return_false' );

		// remember the options to restore them after the test, if the test has saved them permanently (see restore_options()).
		$this->options_before_test = self::get_options();

		// keep "TRUNCATE TABLE" in the transaction of the test (like the test framework does it for "CREATE TABLE").
		add_filter( 'query', array( self::class, 'make_truncate_transactional' ) );
	}

	/**
	 * Return all options of the actual website with their values and autoload settings, read from the database.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	private static function get_options(): array {
		global $wpdb;

		$options = array();
		foreach ( (array) $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$wpdb->options}", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$options[ (string) $row['option_name'] ] = array( (string) $row['option_value'], (string) $row['autoload'] );
		}
		return $options;
	}

	/**
	 * Restore the options of the website to their state before the test.
	 *
	 * Normally the rollback of the transaction resets them. But with MySQL statements like "ALTER TABLE" (e.g. in the
	 * tests of updates of the structure or in the update itself) end the transaction of the test implicitly, so its
	 * options until then would remain for all following tests (e.g. a main export source of a deleted external source).
	 * Posts, terms and users are deleted after each test class by the test framework, options are not.
	 *
	 * @return void
	 */
	private function restore_options(): void {
		global $wpdb;

		if ( empty( $this->options_before_test ) ) {
			return;
		}

		$options = self::get_options();
		if ( $options === $this->options_before_test ) {
			return;
		}

		foreach ( array_keys( array_diff_key( $options, $this->options_before_test ) ) as $name ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		foreach ( $this->options_before_test as $name => $option ) {
			if ( ! isset( $options[ $name ] ) || $options[ $name ] !== $option ) {
				$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->options,
					array(
						'option_name'  => $name,
						'option_value' => $option[0],
						'autoload'     => $option[1],
					)
				);
			}
		}

		self::commit_transaction();
		wp_cache_flush();
	}

	/**
	 * Change "TRUNCATE TABLE" to "DELETE FROM" during the tests.
	 *
	 * With MySQL "TRUNCATE TABLE" ends the transaction of the test implicitly: everything the test has done until then
	 * would be saved permanently and remain for the following tests (e.g. external sources or the queue), also if the
	 * test itself resets it later. "DELETE FROM" is part of the transaction and is rolled back after the test.
	 *
	 * @param string $query The SQL query.
	 *
	 * @return string
	 */
	public static function make_truncate_transactional( string $query ): string {
		if ( 1 === preg_match( '/^\s*TRUNCATE\s+(?:TABLE\s+)?(`?[\w$]+`?)\s*;?\s*$/i', $query, $matches ) ) {
			return 'DELETE FROM ' . $matches[1];
		}
		return $query;
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		// use "TRUNCATE TABLE" again (see set_up()).
		remove_filter( 'query', array( self::class, 'make_truncate_transactional' ) );

		// delete the directories on the test servers, which the test has created.
		TestServers::cleanup();

		// forget the file type objects of this test, as they are cached per attachment ID, which could be used again
		// by the next test after the rollback of the database (e.g. with SQLite).
		$property = new \ReflectionProperty( \ExternalFilesInMediaLibrary\ExternalFiles\File_Types::class, 'files' );
		$property->setValue( \ExternalFilesInMediaLibrary\ExternalFiles\File_Types::get_instance(), array() );

		// use the actual request again, if the test has set values of a request.
		\ExternalFilesInMediaLibrary\Plugin\Request::reset_test_values();

		parent::tear_down();

		// after the rollback: restore the options, if the test has saved them permanently.
		$this->restore_options();
	}

	/**
	 * Filter any HTTP request during the tests to load the local test files and prevent any external communications.
	 *
	 * @param false|array|WP_Error $false The return value.
	 * @param array $parsed_args The used parameters.
	 * @param string $url The requested URL.
	 *
	 * @return false|array|WP_Error
	 */
	public static function filter_http_requests( false|array|WP_Error $false, array $parsed_args, string $url ): false|array|WP_Error {
		// let requests to the local test servers through (see bin/test-servers.sh).
		if ( TestServers::is_test_server_url( $url ) ) {
			return $false;
		}

		// let requests through, which a test has already answered.
		if ( false !== $false ) {
			return $false;
		}

		// get file infos.
		$file_info = pathinfo( $url );

		// fail for URLs, which are not one of our test files (e.g. of websites without file extension).
		if ( empty( $file_info['extension'] ) || ( ! isset( self::$test_files[ $file_info['extension'] ] ) && ! isset( self::$test_faulty_files[ $file_info['extension'] ] ) ) ) {
			self::fail( __( 'Trying an external URL connection, which should not happen during PHP Unit Tests. Used URL:', 'external-files-in-media-library' ) . ' ' . $url );
		}

		// create a local response for the HEAD request on our test URL.
		if( 'HEAD' === $parsed_args['method'] && $url === self::get_test_file( $file_info['extension'], 'http' ) ) {
			// get the file size of our test file.
			$file_size = \ExternalFilesInMediaLibrary\Plugin\Helper::get_wp_filesystem()->size( self::get_test_file( $file_info['extension'], 'file' ) );

			// get file type infos.
			$file_type = wp_check_filetype( basename( $url ) );

			// create the response object.
			$requests_response = new \WpOrg\Requests\Response;
			$requests_response->status_code = 200;
			$requests_response->url = $url;
			$requests_response->headers = new \WpOrg\Requests\Response\Headers(
				array(
					'Content-Type' => $file_type['type'],
					'Content-Length' => $file_size,
					'Content-Disposition' => 'attachment; filename="' . $file_info['basename'] . '"',
				)
			);
			$requests_response->success = true;

			// create the header response.
			return array(
				'response' => array( 'code' => 200 ),
				'http_response' => new WP_HTTP_Requests_Response( $requests_response, $parsed_args['filename'] )
			);
		}

		// create a local response for the HEAD request on a faulty URL.
		if( 'HEAD' === $parsed_args['method'] && $url === self::get_faulty_test_file( $file_info['extension'], 'http' ) ) {
			// create the response object.
			$requests_response = new \WpOrg\Requests\Response;
			$requests_response->status_code = 404;
			$requests_response->url = $url;

			// create the header response.
			return array(
				'response' => array( 'code' => 404 ),
				'http_response' => new WP_HTTP_Requests_Response( $requests_response, $parsed_args['filename'] )
			);
		}

		// create a local response for the GET request.
		if( 'GET' === $parsed_args['method'] && ! empty( $parsed_args['filename'] ) && ! empty( $file_info['extension'] ) && $url === self::get_test_file( $file_info['extension'], 'http' ) ) {
			// get the "WP_Filesystem" handler.
			$wp_filesystem = \ExternalFilesInMediaLibrary\Plugin\Helper::get_wp_filesystem();

			// get the local test file.
			$content = $wp_filesystem->get_contents( self::get_test_file( $file_info['extension'], 'file' ) );

			// save in on given 'filename'
			$wp_filesystem->put_contents( $parsed_args['filename'], $content );

			// get the file size of our test file.
			$file_size = $wp_filesystem->size( $parsed_args['filename'] );

			// get file type infos.
			$file_type = wp_check_filetype( basename( $url ) );

			// create the response object.
			$requests_response = new \WpOrg\Requests\Response;
			$requests_response->status_code = 200;

			// create the header response.
			return array(
				'response' => array( 'code' => 200 ),
				'headers' => array(
					'content-type' => $file_type['type'],
					'Content-Length' => $file_size,
					'Content-Disposition' => 'attachment; filename="' . $file_info['basename'] . '"',
				),
				'http_response' => new WP_HTTP_Requests_Response( $requests_response, $parsed_args['filename'] ),
				'filename' => $parsed_args['filename']
			);
		}

		// show error as we do not want any external URL connection during PHP Unit Tests.
		self::fail( __( 'Trying an external URL connection, which should not happen during PHP Unit Tests. Used URL:', 'external-files-in-media-library' ) . ' ' . $url );
	}

	/**
	 * Filter any email communication from WordPress.
	 *
	 * @param array $args The used arguments.
	 *
	 * @return array
	 */
	public static function filter_wp_mail( array $args ): array {
		$args['to'] = 'info@example.com';
		return $args;
	}

	/**
	 * Return the requested test file.
	 *
	 * @param string $type     The type to test for.
	 * @param string $protocol The used protocol.
	 *
	 * @return string
	 */
	protected static function get_test_file( string $type, string $protocol ): string {
		$file = self::$test_files[ $type ][ $protocol ];

		// add the path before the file if protocol 'file' is requested.
		if( 'file' === $protocol ) {
			$file = 'file://' . \ExternalFilesInMediaLibrary\Plugin\Helper::get_plugin_path() . $file;
		}

		// return the resulting type.
		return $file;
	}

	/**
	 * Return the requested faulty test file.
	 *
	 * @param string $type The type to test for.
	 * @param string $protocol The used protocol.
	 *
	 * @return string
	 */
	protected static function get_faulty_test_file( string $type, string $protocol ): string {
		return self::$test_faulty_files[ $type ][ $protocol ];
	}

	/**
	 * Check for an array of specific object types.
	 *
	 * @param string $type The used type.
	 * @param array $array The array to check.
	 * @param string $message The message to check for.
	 *
	 * @return void
	 */
	public function assertArrayHasObjectOfType( string $type, array $array, string $message = '' ): void {
		$found = false;
		foreach( $array as $obj ) {
			if( get_class( $obj ) === $type ) {
				$found = true;
				break;
			}
		}
		$this->assertTrue( $found, $message );
	}

	/**
	 * Return amount of files in media library.
	 *
	 * @return int
	 */
	protected function get_media_file_count(): int {
		$query = array(
			'posts_per_page' => -1,
			'post_type'      => 'attachment',
			'post_status'    => 'any',
			'fields'         => 'ids',
		);
		return ( new WP_Query( $query ) )->found_posts;
	}

	/**
	 * Login in this session as admin.
	 *
	 * @return void
	 */
	protected function do_login(): void {
		// login as admin.
		$user_id = 1;
		$user_login = 'admin';
		wp_set_current_user( $user_id, $user_login );
		wp_set_auth_cookie( $user_id );
		do_action('wp_login', $user_login );
	}

	/**
	 * Logout from this session.
	 *
	 * @return void
	 */
	protected function do_logout(): void {
		// logout.
		wp_set_current_user( 0 );
		wp_set_auth_cookie( 0 );
		do_action('wp_login' );
	}

	/**
	 * Call the given AJAX handler with the given request data, like WordPress does it for "wp_ajax_" actions.
	 *
	 * Returns the output, the message, with which the handler ended via wp_die() (null if it did not end), and the
	 * response of wp_send_json() as array (null if there is none). check_ajax_referer() ends with "-1" for a missing
	 * or wrong nonce, wp_send_json() with an empty message.
	 *
	 * The handlers read their values via Request::get(), which uses the values given here (filter_input() does not see
	 * values on the command line).
	 *
	 * @param callable            $handler The AJAX handler.
	 * @param array<string,mixed> $request The data of the POST request ($_POST and $_REQUEST).
	 * @param array<string,mixed> $get     The data of the GET request ($_GET).
	 *
	 * @return array{output: string, die: string|null, json: array<mixed>|null}
	 */
	protected function call_ajax( callable $handler, array $request = array(), array $get = array() ): array {
		$_POST    = $request;
		$_GET     = $get;
		$_REQUEST = array_merge( $get, $request );
		\ExternalFilesInMediaLibrary\Plugin\Request::set_test_values( INPUT_POST, $request );
		\ExternalFilesInMediaLibrary\Plugin\Request::set_test_values( INPUT_GET, $get );

		// end each wp_die() with an exception, like WP_Ajax_UnitTestCase does it.
		$die_handler = static function ( $message ): void {
			if ( is_scalar( $message ) && '' !== (string) $message ) {
				throw new \WPAjaxDieStopException( (string) $message );
			}
			throw new \WPAjaxDieContinueException( '' );
		};
		$get_die_handler = static function () use ( $die_handler ): callable {
			return $die_handler;
		};
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $get_die_handler, 1 );
		add_filter( 'wp_die_handler', $get_die_handler, 1 );

		$die = null;
		ob_start();
		try {
			$handler();
		} catch ( \WPAjaxDieStopException $e ) {
			$die = $e->getMessage();
		} catch ( \WPAjaxDieContinueException $e ) {
			$die = '';
		} finally {
			$output = (string) ob_get_clean();
			remove_filter( 'wp_doing_ajax', '__return_true' );
			remove_filter( 'wp_die_ajax_handler', $get_die_handler, 1 );
			remove_filter( 'wp_die_handler', $get_die_handler, 1 );
			$_POST    = array();
			$_GET     = array();
			$_REQUEST = array();
			\ExternalFilesInMediaLibrary\Plugin\Request::reset_test_values();
		}

		// get the response of wp_send_json().
		$json = null;
		if ( '' !== $output ) {
			$decoded = json_decode( $output, true );
			$json    = is_array( $decoded ) ? $decoded : null;
		}

		return array(
			'output' => $output,
			'die'    => $die,
			'json'   => $json,
		);
	}

	/**
	 * Call the given handler of a request in the backend (e.g. "admin_action_" or "admin_post_"), like WordPress does
	 * it, and return where it redirects to.
	 *
	 * The redirect ends the handler (instead of its exit), wp_die() too (e.g. after a failed check of the nonce).
	 *
	 * @param callable            $handler The handler.
	 * @param array<string,mixed> $get     The data of the GET request ($_GET).
	 * @param array<string,mixed> $post    The data of the POST request ($_POST).
	 *
	 * @return array{redirect: string|null, die: string|null, output: string}
	 */
	protected function call_request( callable $handler, array $get = array(), array $post = array() ): array {
		$_GET     = $get;
		$_POST    = $post;
		$_REQUEST = array_merge( $get, $post );
		\ExternalFilesInMediaLibrary\Plugin\Request::set_test_values( INPUT_GET, $get );
		\ExternalFilesInMediaLibrary\Plugin\Request::set_test_values( INPUT_POST, $post );

		// end the handler at its redirect and at wp_die().
		$redirect = static function ( string $location ): string {
			throw new RequestRedirectException( $location );
		};
		$die_handler = static function ( $message ): void {
			throw new \WPDieException( is_scalar( $message ) ? (string) $message : '' );
		};
		$get_die_handler = static function () use ( $die_handler ): callable {
			return $die_handler;
		};
		add_filter( 'wp_redirect', $redirect, PHP_INT_MAX );
		add_filter( 'wp_die_handler', $get_die_handler, 1 );

		$location = null;
		$die      = null;
		ob_start();
		try {
			$handler();
		} catch ( RequestRedirectException $e ) {
			$location = $e->getMessage();
		} catch ( \WPDieException $e ) {
			$die = $e->getMessage();
		} finally {
			$output = (string) ob_get_clean();
			remove_filter( 'wp_redirect', $redirect, PHP_INT_MAX );
			remove_filter( 'wp_die_handler', $get_die_handler, 1 );
			$_GET     = array();
			$_POST    = array();
			$_REQUEST = array();
			\ExternalFilesInMediaLibrary\Plugin\Request::reset_test_values();
		}

		return array(
			'redirect' => $location,
			'die'      => $die,
			'output'   => $output,
		);
	}

	/**
	 * Replace the HTTP mock of this test class with the given callback for the actual test.
	 *
	 * The callback gets the same parameters as the "pre_http_request" filter. Use restore_http_mock() in tear_down().
	 *
	 * @param callable $callback The callback, which returns the response.
	 *
	 * @return void
	 */
	protected function replace_http_mock( callable $callback ): void {
		remove_filter( 'pre_http_request', array( self::class, 'filter_http_requests' ) );
		add_filter( 'pre_http_request', $callback, 10, 3 );
	}

	/**
	 * Restore the HTTP mock of this test class.
	 *
	 * @param callable $callback The callback, which was used by replace_http_mock().
	 *
	 * @return void
	 */
	protected function restore_http_mock( callable $callback ): void {
		remove_filter( 'pre_http_request', $callback );
		if ( ! has_filter( 'pre_http_request', array( self::class, 'filter_http_requests' ) ) ) {
			add_filter( 'pre_http_request', array( self::class, 'filter_http_requests' ), 10, 3 );
		}
	}

	/**
	 * Return a response array, like WordPress returns it for an HTTP request.
	 *
	 * @param string $url The requested URL.
	 * @param int    $status_code The HTTP status code.
	 * @param array  $headers The response headers.
	 * @param string $body The response body.
	 *
	 * @return array
	 */
	protected static function get_http_response( string $url, int $status_code, array $headers = array(), string $body = '' ): array {
		// create the response object.
		$requests_response              = new \WpOrg\Requests\Response();
		$requests_response->status_code = $status_code;
		$requests_response->url         = $url;
		$requests_response->body        = $body;
		$requests_response->headers     = new \WpOrg\Requests\Response\Headers( $headers );
		$requests_response->success     = $status_code < 400;

		// return the WordPress response.
		$http_response = new WP_HTTP_Requests_Response( $requests_response, null );
		$response      = $http_response->to_array();
		$response['http_response'] = $http_response;
		return $response;
	}

	/**
	 * Set the plugin path as base.
	 *
	 * @return string
	 */
	public function set_plugin_path_as_base(): string {
		return \ExternalFilesInMediaLibrary\Plugin\Helper::get_plugin_path();
	}
}

/**
 * Exception, which ends a handler at its redirect in tests (see externalFilesTests::call_request()).
 */
class RequestRedirectException extends \Exception {}
