<?php
/**
 * File to handle the complete connection test of services.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Admin\Admin;
use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing;
use ExternalFilesInMediaLibrary\Services\Service_Base;
use ExternalFilesInMediaLibrary\Services\Service_Plugin_Base;
use ExternalFilesInMediaLibrary\Services\Services;
use WP_Term;

/**
 * Object to handle the complete connection test of services, which support it (e.g. to export files).
 *
 * @since 6.0.0 Available since 6.0.0 (before only in the extension for AWS S3).
 */
class Connection_Test {
	/**
	 * The name of the AJAX action and the nonce.
	 *
	 * @var string
	 */
	private const ACTION = 'efml_connection_test';

	/**
	 * Instance of actual object.
	 *
	 * @var ?Connection_Test
	 */
	private static ?Connection_Test $instance = null;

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
	 * @return Connection_Test
	 */
	public static function get_instance(): Connection_Test {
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
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'run_via_ajax' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'add_script' ) );
		add_filter( 'efml_directory_listing_item_actions', array( $this, 'add_source_action' ), 50, 2 );
	}

	/**
	 * Return whether the actual user could test the connection of the given external source.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	public function is_available_for_source( int $term_id ): bool {
		// bail if the user is not allowed to use it.
		if ( ! current_user_can( EFML_CAP_NAME ) || ! Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term_id ) || ! Directory_Listing::get_instance()->is_service_of_source_allowed_for_current_user( $term_id ) ) {
			return false;
		}

		// return whether the service supports it and could be used for this external source.
		return ! Services::get_instance()->is_source_blocked_by_constants( $term_id ) && $this->get_service_by_name( (string) get_term_meta( $term_id, 'type', true ) ) instanceof Service_Base;
	}

	/**
	 * Return the link, which tests the connection of the given external source without opening it.
	 *
	 * The dialog starts the test as soon as it is shown.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int    $term_id   The ID of the external source.
	 * @param string $css_class Additional classes for the link.
	 *
	 * @return string
	 */
	public function get_link( int $term_id, string $css_class = '' ): string {
		// create the dialog.
		$dialog = array(
			'className' => 'efml',
			'title'     => __( 'Connection test is running', 'external-files-in-media-library' ),
			'callback'  => 'efml_connection_test_load',
			'texts'     => array(
				'<p id="efml-connection-test" class="efml-connection-test-running" data-type="' . esc_attr( (string) get_term_meta( $term_id, 'type', true ) ) . '" data-term="' . absint( $term_id ) . '"><span class="spinner is-active"></span> <span role="status">' . esc_html__( 'Please wait a moment.', 'external-files-in-media-library' ) . '</span></p>',
			),
			'buttons'   => array(),
		);

		// return the link.
		return '<a href="#" class="' . esc_attr( trim( 'easy-dialog-for-wordpress ' . $css_class ) ) . '" data-dialog="' . esc_attr( Helper::get_json( $dialog ) ) . '">' . esc_html__( 'Check connection', 'external-files-in-media-library' ) . '</a>';
	}

	/**
	 * Return the URL of the list of external sources, which starts the connection test of the given one.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return string
	 */
	public function get_url( int $term_id ): string {
		return add_query_arg(
			array(
				self::ACTION    => $term_id,
				'efml_ct_nonce' => wp_create_nonce( self::ACTION . $term_id ),
			),
			Directory_Listing::get_instance()->get_listing_url()
		);
	}

	/**
	 * Return the external source, whose connection test has been requested via URL.
	 *
	 * @return array<string,int|string> Empty array, if none is requested.
	 */
	private function get_requested_source(): array {
		// bail if nothing is requested or the link has not been created for this user.
		$term_id = isset( $_GET[ self::ACTION ] ) ? absint( $_GET[ self::ACTION ] ) : 0;
		$nonce   = isset( $_GET['efml_ct_nonce'] ) ? sanitize_key( $_GET['efml_ct_nonce'] ) : '';
		if ( 0 === $term_id || ! wp_verify_nonce( $nonce, self::ACTION . $term_id ) || ! $this->is_available_for_source( $term_id ) ) {
			return array();
		}

		// return its data.
		return array(
			'type' => (string) get_term_meta( $term_id, 'type', true ),
			'term' => $term_id,
		);
	}

	/**
	 * Add the action to test the connection of an external source in the list.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param array<string,string> $actions The actions.
	 * @param WP_Term              $term    The external source.
	 *
	 * @return array<string,string>
	 */
	public function add_source_action( array $actions, WP_Term $term ): array {
		if ( $this->is_available_for_source( $term->term_id ) ) {
			$actions['connection_test'] = $this->get_link( $term->term_id );
		}
		return $actions;
	}

	/**
	 * Add the script for the connection test in the backend.
	 *
	 * @param string $hook The used hook.
	 *
	 * @return void
	 */
	public function add_script( string $hook ): void {
		// bail if page is used where we do not use it.
		$is_sources_page = in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) && Admin::get_instance()->is_external_sources_page();
		if ( ! $is_sources_page && ! in_array( $hook, array( 'media_page_efml_local_directories', 'upload.php', 'settings_page_eml_settings', 'options-general.php' ), true ) ) {
			return;
		}

		// add the script.
		wp_enqueue_script(
			'efml-connection-test',
			Helper::get_plugin_url() . 'admin/connection-test.js',
			array( 'jquery' ),
			Helper::get_file_version( Helper::get_plugin_dir() . 'admin/connection-test.js' ),
			true
		);

		// add the styles for the results.
		wp_enqueue_style(
			'efml-connection-test',
			Helper::get_plugin_url() . 'admin/connection-test.css',
			array( 'dashicons' ),
			Helper::get_file_version( Helper::get_plugin_dir() . 'admin/connection-test.css' )
		);

		// add the variables for the script.
		wp_localize_script(
			'efml-connection-test',
			'efmlConnectionTestVars',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( self::ACTION ),
				'title'    => __( 'Connection test is running', 'external-files-in-media-library' ),
				'text'     => __( 'Please wait a moment.', 'external-files-in-media-library' ),
				'copied'   => __( 'Copied', 'external-files-in-media-library' ),
				'source'   => $this->get_requested_source(),
			)
		);
	}

	/**
	 * Return the service with the given name, if it supports the connection test.
	 *
	 * @param string $name The name of the service.
	 *
	 * @return Service_Base|false
	 */
	public function get_service_by_name( string $name ): Service_Base|false {
		// check each service.
		foreach ( Services::get_instance()->get_services_as_objects() as $service_obj ) {
			// bail if this is not the searched one.
			if ( ! $service_obj instanceof Service_Base || $service_obj->get_name() !== $name ) {
				continue;
			}

			// bail if this is only the hint for a service plugin: if the plugin is active, its service follows in the list.
			if ( $service_obj instanceof Service_Plugin_Base ) {
				continue;
			}

			// get the actual instance of the service.
			$callback = array( get_class( $service_obj ), 'get_instance' );
			if ( is_callable( $callback ) ) {
				$service_obj = call_user_func( $callback );
			}

			// bail if the service does not support the connection test.
			if ( ! $service_obj instanceof Service_Base || ! $service_obj->supports_connection_test() ) {
				return false;
			}

			// return the service.
			return $service_obj;
		}

		// return false as the service could not be found.
		return false;
	}

	/**
	 * Run the connection test via AJAX request and return a dialog with the results.
	 *
	 * @return void
	 */
	public function run_via_ajax(): void {
		// check nonce.
		check_ajax_referer( self::ACTION, 'nonce' );

		// create initial response dialog.
		$dialog = array(
			'detail' => array(
				'className' => 'efml',
				'title'     => __( 'Connection test', 'external-files-in-media-library' ),
				'texts'     => array(),
				'buttons'   => array(
					array(
						'action'  => 'closeDialog();',
						'variant' => 'primary',
						'text'    => __( 'OK', 'external-files-in-media-library' ),
					),
				),
			),
		);

		// get the service.
		$type    = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '';
		$service = $this->get_service_by_name( $type );

		// bail if service is unknown or the user is not allowed to use it.
		if ( ! $service instanceof Service_Base || ! current_user_can( EFML_CAP_NAME ) || ! current_user_can( 'efml_cap_' . $service->get_name() ) ) {
			$dialog['detail']['texts'][] = '<p>' . __( 'The connection test could not be run.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( $dialog );
		}

		// get the fields from the request.
		$fields = isset( $_POST['fields'] ) ? map_deep( wp_unslash( $_POST['fields'] ), 'sanitize_text_field' ) : array();

		// get the actual directory from the request.
		$directory = isset( $_POST['directory'] ) ? sanitize_text_field( wp_unslash( $_POST['directory'] ) ) : '';

		// get the fields from the used external source.
		$term_id = isset( $_POST['term_id'] ) ? absint( $_POST['term_id'] ) : 0;
		if ( $term_id > 0 ) {
			// bail if the actual user is not allowed to use this external source.
			if ( ! Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term_id ) ) {
				$dialog['detail']['texts'][] = '<p><strong>' . __( 'Access not allowed!', 'external-files-in-media-library' ) . '</strong></p>';
				wp_send_json( $dialog );
			}

			// bail if its credentials belong to another server.
			if ( Services::get_instance()->is_source_blocked_by_constants( $term_id ) ) {
				$dialog['detail']['texts'][] = '<p><strong>' . esc_html( Services::get_instance()->get_blocked_source_hint( $term_id ) ) . '</strong></p>';
				wp_send_json( $dialog );
			}

			// get the fields of the external source.
			$term_data = Taxonomy::get_instance()->get_entry( $term_id );
			if ( ! empty( $term_data['fields'] ) ) {
				$fields = $term_data['fields'];
			}

			// use the directory of the external source.
			if ( ! empty( $term_data['directory'] ) && is_string( $term_data['directory'] ) ) {
				$directory = $term_data['directory'];
			}
		}

		// set the fields (if none are given, the fields from the settings or the profile are used).
		$service->set_fields( is_array( $fields ) ? $fields : array() );

		// set the directory, in which the test file should be saved.
		$service->set_connection_test_directory( $directory );

		// run the test.
		$steps = $service->run_connection_test();

		// show the report.
		$report = $this->get_report( $steps );

		// set the title and the texts.
		$dialog['detail']['className'] = 'efml efml-connection-test';
		$dialog['detail']['title']     = $report['title'];
		$dialog['detail']['texts'][]   = $report['html'];
		$dialog['detail']['texts'][]   = $this->get_details( $steps, $service->get_label() );
		$dialog['detail']['texts'][]   = '<p>' . $this->get_log_hint( 'success' === $report['state'] ) . '</p>';

		// return the dialog.
		wp_send_json( $dialog );
	}

	/**
	 * Return the report of a connection test: first what is possible with this connection, then the single steps.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param array<int,array<string,mixed>> $steps The steps.
	 *
	 * @return array{state: string, title: string, html: string} The state is "success", "warning" or "failed".
	 */
	public function get_report( array $steps ): array {
		$steps  = $this->get_named_steps( $steps );
		$import = $this->get_import_result( $steps );
		$export = $this->get_export_result( $steps, $import );

		// the import is necessary for everything, the export only for some users.
		$state = 'success';
		if ( 'failed' === $import['state'] ) {
			$state = 'failed';
		} elseif ( in_array( $export['state'], array( 'failed', 'warning' ), true ) ) {
			$state = 'warning';
		}

		// get the title.
		$title = match ( $state ) {
			'success' => __( 'Connection test successful', 'external-files-in-media-library' ),
			'warning' => __( 'Connection test found restrictions', 'external-files-in-media-library' ),
			default   => __( 'Connection test failed', 'external-files-in-media-library' ),
		};

		// return the report.
		return array(
			'state' => $state,
			'title' => $title,
			'html'  => '<ul class="efml-connection-test-steps efml-connection-test-result">'
				. $this->get_entry( $import['state'], __( 'Import files', 'external-files-in-media-library' ), $import['message'], $import['hint'], $import['reason'] ?? '' )
				. $this->get_entry( $export['state'], __( 'Export files', 'external-files-in-media-library' ), $export['message'], $export['hint'], $export['reason'] ?? '' )
				. '</ul><h3>' . esc_html__( 'Checked steps', 'external-files-in-media-library' ) . '</h3>' . $this->get_steps_list( array_values( $steps ) )['html'],
		);
	}

	/**
	 * Return the steps with their names as key.
	 *
	 * Services with an own test return the default steps without their names.
	 *
	 * @param array<int,array<string,mixed>> $steps The steps.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function get_named_steps( array $steps ): array {
		$names = array( 'list', 'upload', 'public', 'delete' );
		$list  = array();
		foreach ( array_values( $steps ) as $index => $step ) {
			$list[ (string) ( $step['name'] ?? $names[ $index ] ?? $index ) ] = $step;
		}
		return $list;
	}

	/**
	 * Return whether files could be imported.
	 *
	 * @param array<string,array<string,mixed>> $steps The steps.
	 *
	 * @return array{state: string, message: string, hint: string, reason?: string}
	 */
	private function get_import_result( array $steps ): array {
		foreach ( array( 'connect', 'login', 'list', 'download' ) as $name ) {
			if ( $this->is_failed( $steps, $name ) ) {
				return $this->get_result( 'failed', $steps[ $name ] );
			}
		}

		// the download could not be checked, e.g. as the directory is empty.
		if ( empty( $steps['download']['success'] ) ) {
			return array(
				'state'   => 'success',
				'message' => __( 'The directory could be read. The download of a file has not been checked.', 'external-files-in-media-library' ),
				'hint'    => '',
			);
		}

		return array(
			'state'   => 'success',
			'message' => __( 'The directory could be read and its files could be downloaded.', 'external-files-in-media-library' ),
			'hint'    => '',
		);
	}

	/**
	 * Return whether files could be exported.
	 *
	 * @param array<string,array<string,mixed>>                                    $steps  The steps.
	 * @param array{state: string, message: string, hint: string, reason?: string} $import The result for the import.
	 *
	 * @return array{state: string, message: string, hint: string, reason?: string}
	 */
	private function get_export_result( array $steps, array $import ): array {
		// this connection does not support the export: that is no problem.
		if ( ! empty( $steps['upload']['unsupported'] ) ) {
			return $this->get_result( 'skipped', $steps['upload'] );
		}

		// the upload failed. Missing space is the most likely reason, if there is none.
		if ( $this->is_failed( $steps, 'upload' ) ) {
			$result = $this->get_result( 'failed', $steps['upload'] );
			if ( ! empty( $steps['space']['warning'] ) ) {
				$result['message'] .= ' ' . __( 'There is not much storage space left:', 'external-files-in-media-library' ) . ' ' . $steps['space']['message'];
				$result['hint']     = (string) ( $steps['space']['hint'] ?? '' );
			}
			return $result;
		}

		// the upload has not been reached.
		if ( empty( $steps['upload']['success'] ) ) {
			return array(
				'state'   => 'failed',
				'message' => __( 'Not possible as long as the problem above exists.', 'external-files-in-media-library' ),
				'hint'    => '',
			);
		}

		// files, which could not be loaded again, could not be delivered via the proxy.
		if ( 'failed' === $import['state'] ) {
			return $this->get_result( 'warning', $steps['download'] ?? array() );
		}

		// the upload works with restrictions.
		if ( $this->is_failed( $steps, 'public' ) ) {
			return $this->get_result( 'warning', $steps['public'] );
		}
		if ( $this->is_failed( $steps, 'delete' ) ) {
			return $this->get_result( 'warning', $steps['delete'] );
		}
		if ( ! empty( $steps['space']['warning'] ) ) {
			return array(
				'state'   => 'warning',
				'message' => __( 'There is not much storage space left:', 'external-files-in-media-library' ) . ' ' . $steps['space']['message'],
				'hint'    => (string) ( $steps['space']['hint'] ?? '' ),
			);
		}

		// everything works.
		return array(
			'state'   => 'success',
			'message' => __( 'Files could be saved and deleted.', 'external-files-in-media-library' ) . ( empty( $steps['space'] ) ? ' ' . __( 'The free storage space could not be checked with this service.', 'external-files-in-media-library' ) : '' ),
			'hint'    => '',
		);
	}

	/**
	 * Return whether the given step has been run and failed.
	 *
	 * @param array<string,array<string,mixed>> $steps The steps.
	 * @param string                            $name  The name of the step.
	 *
	 * @return bool
	 */
	private function is_failed( array $steps, string $name ): bool {
		return isset( $steps[ $name ] ) && ! $steps[ $name ]['skipped'] && ! $steps[ $name ]['success'];
	}

	/**
	 * Return a result with the texts of the given step.
	 *
	 * @param string              $state The state.
	 * @param array<string,mixed> $step  The step.
	 *
	 * @return array{state: string, message: string, hint: string, reason?: string}
	 */
	private function get_result( string $state, array $step ): array {
		return array(
			'state'   => $state,
			'message' => (string) ( $step['message'] ?? '' ),
			'hint'    => (string) ( $step['hint'] ?? '' ),
			'reason'  => esc_html( ( $step['details'] ?? '' ) . ' ' . ( $step['message'] ?? '' ) ),
		);
	}

	/**
	 * Return an entry of a list with its state as icon.
	 *
	 * @param string $state   The state: "success", "warning", "failed" or "skipped".
	 * @param string $title   The title.
	 * @param string $message The explanation.
	 * @param string $hint    What the user could do.
	 * @param string $reason  The error message to add its explanation from the knowledge base.
	 *
	 * @return string
	 */
	private function get_entry( string $state, string $title, string $message, string $hint = '', string $reason = '' ): string {
		// get the icon and the text for screen readers.
		list( $icon, $label ) = match ( $state ) {
			'success' => array( 'dashicons-yes-alt', __( 'Successful', 'external-files-in-media-library' ) ),
			'warning' => array( 'dashicons-warning', __( 'Restricted', 'external-files-in-media-library' ) ),
			'skipped' => array( 'dashicons-minus', __( 'Skipped', 'external-files-in-media-library' ) ),
			default   => array( 'dashicons-dismiss', __( 'Failed', 'external-files-in-media-library' ) ),
		};

		// get the explanation of the error.
		$entry = '' !== $reason ? Knowledge_Base::get_instance()->get_entry_by_message( $reason ) : false;

		// return the entry: the icon as bullet, the title and the explanation beside it.
		return '<li class="efml-connection-test-' . esc_attr( $state ) . '">'
			. '<span class="dashicons ' . esc_attr( $icon ) . '" title="' . esc_attr( $label ) . '" aria-hidden="true"></span>'
			. '<div><strong>' . esc_html( $title ) . '</strong><span class="screen-reader-text">' . esc_html( $label ) . '</span>'
			. ( '' !== $message ? '<p>' . esc_html( $message ) . '</p>' : '' )
			. ( '' !== $hint ? '<p><strong class="efml-connection-test-hint">' . esc_html__( 'What you can do:', 'external-files-in-media-library' ) . '</strong> ' . esc_html( $hint ) . '</p>' : '' )
			. ( 'failed' === $state && $entry ? Knowledge_Base::get_instance()->get_details( $entry, __( 'Help:', 'external-files-in-media-library' ) . ' ' ) : '' )
			. '</div></li>';
	}

	/**
	 * Return the technical details as text, which could be copied for the support. It contains no credentials.
	 *
	 * @param array<int,array<string,mixed>> $steps   The steps.
	 * @param string                         $service The name of the service.
	 *
	 * @return string
	 */
	private function get_details( array $steps, string $service ): string {
		// the text is in English for the support, except the messages.
		$lines = array(
			Helper::get_plugin_name() . ' ' . EFML_PLUGIN_VERSION . ', WordPress ' . get_bloginfo( 'version' ) . ', PHP ' . PHP_VERSION,
			$service . ', ' . gmdate( 'Y-m-d H:i' ) . ' UTC',
			'',
		);
		foreach ( $steps as $step ) {
			$state   = $step['skipped'] ? '-' : ( $step['success'] ? 'OK' : 'FAILED' );
			$lines[] = '[' . $state . '] ' . $step['title'] . ( '' !== $step['message'] ? ': ' . $step['message'] : '' );
			if ( ! empty( $step['details'] ) ) {
				$lines[] = '    ' . $step['details'];
			}
		}

		// remove credentials, which are part of URLs.
		$text = (string) preg_replace( '#://[^/@\s]+@#', '://***@', implode( "\n", $lines ) );

		// return the text with the button to copy it.
		return '<details class="efml-connection-test-details"><summary>' . esc_html__( 'Technical details', 'external-files-in-media-library' ) . '</summary><pre>' . esc_html( $text ) . '</pre><button type="button" class="button button-secondary efml-connection-test-copy">' . esc_html__( 'Copy for the support', 'external-files-in-media-library' ) . '</button></details>';
	}

	/**
	 * Return the steps of a connection test as HTML list and whether all steps have been successful.
	 *
	 * @param array<int,array<string,mixed>> $steps The steps with "title", "success", "skipped" and "message".
	 *
	 * @return array{html: string, success: bool}
	 */
	public function get_steps_list( array $steps ): array {
		$all_successful = true;
		$list           = '';
		foreach ( $steps as $step ) {
			// get the state.
			$state = 'failed';
			if ( $step['skipped'] ) {
				$state = 'skipped';
			} elseif ( $step['success'] ) {
				$state = empty( $step['warning'] ) ? 'success' : 'warning';
			} else {
				$all_successful = false;
			}

			// add the entry.
			$list .= $this->get_entry( $state, $step['title'], $step['message'] );
		}

		// return the list and the result.
		return array(
			'html'    => '<ul class="efml-connection-test-steps">' . $list . '</ul>',
			'success' => $all_successful,
		);
	}

	/**
	 * Return the hint for the log in the result of a connection test.
	 *
	 * Without the debug mode only the errors are logged.
	 *
	 * @param bool $success Whether the connection test has been successful.
	 *
	 * @return string
	 */
	private function get_log_hint( bool $success ): string {
		// get the URLs.
		$log_url   = Settings::get_instance()->get_url( 'eml_logs' );
		$debug_url = Log::get_instance()->get_debug_settings_url();

		// all steps are logged in debug mode.
		if ( Log::get_instance()->is_debug() ) {
			/* translators: %1$s will be replaced by a URL. */
			return sprintf( __( 'All steps are logged with their details in the <a href="%1$s">log</a>. Use them if you contact the support or the provider of your storage.', 'external-files-in-media-library' ), esc_url( $log_url ) );
		}

		// without the debug mode only errors are logged.
		if ( ! $success ) {
			/* translators: %1$s and %2$s will be replaced by URLs. */
			return sprintf( __( 'The errors are listed in the <a href="%1$s">log</a>. To log all steps with their details, e.g. for the support or the provider of your storage, enable the <a href="%2$s">debug mode</a> and run the test again.', 'external-files-in-media-library' ), esc_url( add_query_arg( array( 'errors' => 1 ), $log_url ) ), esc_url( $debug_url ) );
		}

		/* translators: %1$s will be replaced by a URL. */
		return sprintf( __( 'To log all steps with their details, e.g. for the support or the provider of your storage, enable the <a href="%1$s">debug mode</a> and run the test again.', 'external-files-in-media-library' ), esc_url( $debug_url ) );
	}
}
