<?php
/**
 * This file controls the option to check the availability of external files.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles\Extensions;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easySettingsForWordPress\Fields\Select;
use easySettingsForWordPress\Page;
use easySettingsForWordPress\Tab;
use ExternalFilesInMediaLibrary\ExternalFiles\Extension_Base;
use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Intervals;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Request;
use ExternalFilesInMediaLibrary\Plugin\Schedules\Check_Files;
use ExternalFilesInMediaLibrary\Plugin\Settings;

/**
 * Handler controls how to check the availability of external files.
 */
class Availability extends Extension_Base {
	/**
	 * The extension types.
	 *
	 * @var array<int,string>
	 */
	protected array $extension_types = array( 'import' );

	/**
	 * The internal extension name.
	 *
	 * @var string
	 */
	protected string $name = 'availability';

	/**
	 * Instance of actual object.
	 *
	 * @var Availability|null
	 */
	private static ?Availability $instance = null;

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
	 * @return Availability
	 */
	public static function get_instance(): Availability {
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
		// use hooks.
		add_action( 'init', array( $this, 'add_settings' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'add_styles_and_js_admin' ) );
		add_action( 'wp_ajax_eml_check_availability', array( $this, 'check_file_availability_via_ajax' ), 10, 0 );

		// use our own hooks.
		add_action( 'efml_show_file_info', array( $this, 'show_availability' ) );
		add_filter( 'efml_site_health_endpoints', array( $this, 'add_site_health_endpoint' ) );

		// use actions.
		add_action( 'admin_action_efml_create_availability_cron', array( $this, 'add_cron_by_request' ) );
	}

	/**
	 * Return the object title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Check for availability', 'external-files-in-media-library' );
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
		$settings_page = $settings_obj->get_page( 'eml_settings' );

		// bail if page could not be loaded.
		if ( ! $settings_page instanceof Page ) {
			return;
		}

		// get the general tab.
		$general_tab_main = $settings_page->get_tab( 'eml_general' );

		// bail if tab could not be loaded.
		if ( ! $general_tab_main instanceof Tab ) {
			return;
		}

		// add the section, which is also used for other options.
		$availability_section = $general_tab_main->add_section( 'settings_section_availability', 50 );
		$availability_section->set_title( __( 'Options for handling files', 'external-files-in-media-library' ) );

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_check_interval' );
		$setting->set_section( $availability_section );
		$setting->set_type( 'string' );
		$setting->set_default( 'efml_24hourly' );
		$setting->set_help( __( 'Defines the time interval in which files with URLs are automatically checked for their availability.', 'external-files-in-media-library' ) );
		$field = new Select( $settings_obj );
		$field->set_title( __( 'Interval for availability check', 'external-files-in-media-library' ) );
		$field->set_description( $setting->get_help() );
		$field->set_options( Intervals::get_instance()->get_intervals_for_settings() );
		$field->set_sanitize_callback( array( $this, 'sanitize_interval_setting' ) );
		$setting->set_save_callback( array( $this, 'update_interval_setting' ) );
		$setting->set_field( $field );
	}

	/**
	 * Add CSS- and JS-files for the backend.
	 *
	 * @param string $hook The used hook.
	 *
	 * @return void
	 */
	public function add_styles_and_js_admin( string $hook ): void {
		// bail if page is used where we do not use it.
		if ( 'post.php' !== $hook ) {
			return;
		}

		// backend-JS.
		wp_enqueue_script(
			'eml-availability-admin',
			Helper::get_plugin_url() . 'admin/availability.js',
			array( 'jquery' ),
			Helper::get_file_version( Helper::get_plugin_dir() . 'admin/availability.js' ),
			true
		);

		// add php-vars to our js-script.
		wp_localize_script(
			'eml-availability-admin',
			'efmlJsAvailabilityVars',
			array(
				'ajax_url'                     => admin_url( 'admin-ajax.php' ),
				'availability_nonce'           => wp_create_nonce( 'eml-availability-check-nonce' ),
				'title_availability_refreshed' => __( 'Availability refreshed', 'external-files-in-media-library' ),
				'text_not_available'           => __( 'The file is NOT available.', 'external-files-in-media-library' ),
				'text_is_available'            => '<strong>' . __( 'The file is available.', 'external-files-in-media-library' ) . '</strong> ' . __( 'It is no problem to continue using the URL in your media library.', 'external-files-in-media-library' ),
				'lbl_ok'                       => __( 'OK', 'external-files-in-media-library' ),
			)
		);
	}

	/**
	 * Show availability state on attachment edit page.
	 *
	 * @param File $external_file_obj The external files object.
	 *
	 * @return void
	 */
	public function show_availability( File $external_file_obj ): void {
		// get protocol handler for this URL.
		$protocol_handler = $external_file_obj->get_protocol_handler_obj();

		// bail if no protocol handler could be loaded.
		if ( ! $protocol_handler instanceof Protocol_Base ) {
			return;
		}

		?>
		<li>
			<?php
			if ( $external_file_obj->is_available() ) {
				?>
				<span id="eml_url_file_state"><span class="dashicons dashicons-yes-alt"></span> <?php echo esc_html__( 'File-URL is available.', 'external-files-in-media-library' ); ?></span>
				<?php
			} else {
				?>
				<span id="eml_url_file_state"><span class="dashicons dashicons-no-alt"></span>
					<?php
					/* translators: %1$s will be replaced by the URL for the logs */
					echo wp_kses_post( sprintf( __( 'File-URL is NOT available! Check <a href="%1$s">the log</a> for details.', 'external-files-in-media-library' ), esc_url( Helper::get_log_url( $external_file_obj->get_url( true ) ) ) ) );
					?>
					</span>
				<?php
			}
			if ( $protocol_handler->can_check_availability() ) {
				?>
				<a class="button dashicons dashicons-image-rotate" href="#" id="eml_recheck_availability" title="<?php echo esc_attr__( 'Recheck availability', 'external-files-in-media-library' ); ?>"></a>
				<?php
			}
			?>
		</li>
		<?php
	}

	/**
	 * Check file availability via AJAX request.
	 *
	 * @return       void
	 */
	public function check_file_availability_via_ajax(): void {
		// check nonce.
		check_ajax_referer( 'eml-availability-check-nonce', 'nonce' );

		// check capability.
		if ( ! current_user_can( EFML_CAP_NAME ) ) {
			wp_send_json( array() );
		}

		// create error-result.
		$result = array(
			'state'   => 'error',
			'message' => __( 'No ID given.', 'external-files-in-media-library' ),
		);

		// get ID.
		$attachment_id = absint( Request::get( INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT ) );

		// bail if no file is given or the user is not allowed to edit this file.
		if ( 0 === $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) {
			// send response as JSON.
			wp_send_json( $result );
		}

		// get the single external file-object.
		$external_file_obj = Files::get_instance()->get_file( $attachment_id );

		// bail if file is not valid.
		if ( ! $external_file_obj->is_valid() ) {
			// send response as JSON.
			wp_send_json( $result );
		}

		// get protocol handler for this url.
		$protocol_handler = $external_file_obj->get_protocol_handler_obj();

		// bail if protocol handler could not be loaded.
		if ( ! $protocol_handler instanceof Protocol_Base ) {
			// send response as JSON.
			wp_send_json( $result );
		}

		// check and save its availability.
		$external_file_obj->set_availability( $protocol_handler->check_availability( $external_file_obj->get_url( true ) ) );

		// return result depending on availability-value.
		if ( $external_file_obj->is_available() ) {
			$result = array(
				'state'   => 'success',
				'message' => __( 'File-URL is available.', 'external-files-in-media-library' ),
			);

			// send response as JSON.
			wp_send_json( $result );
		}

		// return error if file is not available.
		$result = array(
			'state'   => 'error',
			/* translators: %1$s will be replaced by the URL for the logs */
			'message' => sprintf( __( 'File-URL is NOT available! Check <a href="%1$s">the log</a> for details.', 'external-files-in-media-library' ), esc_url( Helper::get_log_url( $external_file_obj->get_url( true ) ) ) ),
		);

		// send response as JSON.
		wp_send_json( $result );
	}

	/**
	 * Check the availability of all external files, if their protocol handler supports it.
	 *
	 * @return void
	 */
	public function check_files(): void {
		// get all files.
		$files = Files::get_instance()->get_files();

		// bail if no files are found.
		if ( empty( $files ) ) {
			return;
		}

		// loop through the files and check each.
		foreach ( $files as $external_file_obj ) {
			// get the protocol handler for this URL.
			$protocol_handler = $external_file_obj->get_protocol_handler_obj();

			// bail if handler is false.
			if ( ! $protocol_handler ) {
				continue;
			}

			// bail if this protocol handler could not check for availability.
			if ( ! $protocol_handler->can_check_availability() ) {
				continue;
			}

			// get its availability.
			$availability = $protocol_handler->check_availability( $external_file_obj->get_url( true ) );

			// get the former one, if the file has been checked before.
			$is_checked    = metadata_exists( 'post', $external_file_obj->get_id(), EFML_POST_META_AVAILABILITY );
			$was_available = $external_file_obj->is_available();

			// log the result.
			Log::get_instance()->create( __( 'Result of availability check:', 'external-files-in-media-library' ) . ' <code>' . wp_json_encode( $availability ) . '</code>', $external_file_obj->get_url( true ), 'info', 2 );

			// save it.
			$external_file_obj->set_availability( $availability );

			// bail if nothing has been changed.
			if ( ! $is_checked || $availability === $was_available ) {
				continue;
			}

			if ( ! $availability ) {
				/**
				 * Run tasks, if the regular check found a file, which is not available anymore.
				 *
				 * @since 7.0.0 Available since 7.0.0.
				 * @param File $external_file_obj The file.
				 */
				do_action( 'efml_file_unavailable', $external_file_obj );
				continue;
			}

			/**
			 * Run tasks, if the regular check found a file, which is available again.
			 *
			 * @since 7.0.0 Available since 7.0.0.
			 * @param File $external_file_obj The file.
			 */
			do_action( 'efml_file_available_again', $external_file_obj );
		}
	}

	/**
	 * Validate the interval setting.
	 *
	 * @param string $value The value to sanitize.
	 *
	 * @return string
	 */
	public function sanitize_interval_setting( string $value ): string {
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
	 * Update the schedule if interval has been changed.
	 *
	 * @param string|null $value The given value for the interval.
	 *
	 * @return string
	 */
	public function update_interval_setting( string|null $value ): string {
		// check if value is null.
		if ( is_null( $value ) ) {
			$value = '';
		}

		// get check files-schedule-object.
		$check_files_schedule = new Check_Files();

		// if new value is 'eml_disable_check' remove the schedule.
		if ( 'eml_disable_check' === $value ) {
			// log event.
			Log::get_instance()->create( __( 'Availability check has been disabled.', 'external-files-in-media-library' ), '', 'info', 2 );

			// remove the schedule.
			$check_files_schedule->delete();
		} elseif ( $value !== $check_files_schedule->get_interval() ) {
			// log event.
			/* translators: %1$s and %2$s will be replaced by intervall names. */
			Log::get_instance()->create( sprintf( __( 'Availability check schedule interval has changed from %1$s to %2$s.', 'external-files-in-media-library' ), '<em>' . $check_files_schedule->get_interval() . '</em>', '<em>' . $value . '</em>' ), '', 'info', 2 );

			// set the new interval.
			$check_files_schedule->set_interval( $value );

			// reset the schedule.
			$check_files_schedule->reset();
		}

		// return the new value to save it via WP.
		return $value;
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
			'label'     => Helper::get_plugin_name() . ' ' . __( 'Availability', 'external-files-in-media-library' ),
			'namespace' => 'efml/v1',
			'route'     => '/availability/',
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
			'label'       => __( 'Availability Cron Check', 'external-files-in-media-library' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'External Files in Media Library', 'external-files-in-media-library' ),
				'color' => 'gray',
			),
			'description' => __( 'We check the availability of your external files with a cronjob.<br><strong>All ok with the cronjob!</strong>', 'external-files-in-media-library' ),
			'actions'     => '',
			'test'        => 'efml_test_availability_cron',
		);

		// get scheduled event.
		$schedule_obj    = new Check_Files();
		$scheduled_event = $schedule_obj->get_event();

		// event does not exist => show error.
		if ( false === $scheduled_event ) {
			$url                   = add_query_arg(
				array(
					'action' => 'efml_create_availability_cron',
					'nonce'  => wp_create_nonce( 'efml-create-availability-schedule' ),
				),
				get_admin_url() . 'admin.php'
			);
			$result['status']      = 'recommended';
			$result['description'] = __( 'Cronjob to check the availability of your external files does not exist!', 'external-files-in-media-library' );
			$result['actions']     = '<p><a href="' . $url . '" class="button button-primary">' . __( 'Recreate the cronjob', 'external-files-in-media-library' ) . '</a></p>';

			// return this result.
			return $result;
		}

		// if scheduled event exist, check if next run is in the past.
		if ( $scheduled_event->timestamp < time() ) { // @phpstan-ignore property.notFound
			$result['status'] = 'recommended';
			/* translators: %1$s will be replaced by the date of the planned next schedule run. */
			$result['description'] = sprintf( __( 'Cronjob to check the availability of your external files should have been run at %1$s, but was not executed!<br><strong>Please check the cron-system of your WordPress-installation.</strong>', 'external-files-in-media-library' ), Helper::get_format_date_time( gmdate( 'Y-m-d H:i:s', $scheduled_event->timestamp ) ) );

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
		check_admin_referer( 'efml-create-availability-schedule', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( EFML_CAP_NAME ) ) {
			return;
		}

		// recreate the schedule.
		$schedule_obj = new Check_Files();
		$schedule_obj->reset();

		// forward user.
		wp_safe_redirect( (string) wp_get_referer() );
	}
}
