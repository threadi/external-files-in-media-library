<?php
/**
 * File to handle the notifications of this plugin via email and Slack.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Crypt;
use easyDirectoryListingForWordPress\Taxonomy;
use easySettingsForWordPress\Fields\Button;
use easySettingsForWordPress\Fields\Checkbox;
use easySettingsForWordPress\Fields\FieldTable;
use easySettingsForWordPress\Fields\Number;
use easySettingsForWordPress\Fields\Password;
use easySettingsForWordPress\Fields\Text;
use easySettingsForWordPress\Fields\Value;
use easySettingsForWordPress\Page;
use ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients;
use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\ExternalFiles\SynchronizationDialog;
use ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing;
use ExternalFilesInMediaLibrary\Services\Service_Base;
use ExternalFilesInMediaLibrary\Services\Services;
use Throwable;
use WP_REST_Response;
use WP_Term;
use WP_User;

/**
 * Object to handle the notifications.
 *
 * The messages of a request are collected and sent together at its end. A problem is reported once: again only after
 * it has been solved in the meantime.
 *
 * @since 7.0.0 Available since 7.0.0.
 */
class Notifications {
	/**
	 * Name of the tab in the settings.
	 *
	 * @var string
	 */
	public const TAB = 'eml_notifications';

	/**
	 * Name of the option with the email address.
	 *
	 * @var string
	 */
	public const OPTION_EMAIL = 'efml_notification_email';

	/**
	 * Name of the option with the webhook URL of Slack.
	 *
	 * @var string
	 */
	public const OPTION_SLACK = 'efml_notification_slack_webhook';

	/**
	 * Name of the option with the limit for the storage space in megabytes.
	 *
	 * @var string
	 */
	public const OPTION_SPACE_LIMIT = 'efml_notification_space_limit';

	/**
	 * Name of the option with the problems, which have already been reported.
	 *
	 * @var string
	 */
	public const OPTION_STATES = 'efml_notification_states';

	/**
	 * Name of the action to send a test message.
	 *
	 * @var string
	 */
	private const TEST_ACTION = 'efml_send_test_notification';

	/**
	 * Name of the extension, which sets an email address for each external source.
	 *
	 * @var string
	 */
	private const EMAIL_EXTENSION = 'email';

	/**
	 * Name of the option with the extensions for the synchronization.
	 *
	 * @var string
	 */
	private const OPTION_SYNC_EXTENSIONS = 'eml_sync_extensions';

	/**
	 * Maximum count of single entries per event in a message.
	 *
	 * @var int
	 */
	private const MAX_ITEMS = 10;

	/**
	 * The template for emails.
	 *
	 * @var string
	 */
	private const EMAIL_TEMPLATE = 'notification-email.php';

	/**
	 * The collected messages of this request.
	 *
	 * @var array<string,array{event: string, resolved: bool, term_id: int, count: int, items: array<int,array{text: string, url: string, label: string}>, keys: array<int,string>}>
	 */
	private array $messages = array();

	/**
	 * Whether the sending at the end of this request is planned.
	 *
	 * @var bool
	 */
	private bool $is_planned = false;

	/**
	 * The changes of the settings for the email after synchronizations during a REST request.
	 *
	 * @var array<string,bool>
	 */
	private array $changed_settings = array();

	/**
	 * Instance of actual object.
	 *
	 * @var ?Notifications
	 */
	private static ?Notifications $instance = null;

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
	 * @return Notifications
	 */
	public static function get_instance(): Notifications {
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
		// add settings.
		add_action( 'init', array( $this, 'add_settings' ), 20 );
		add_action( 'admin_action_' . self::TEST_ACTION, array( $this, 'send_test_by_request' ) );

		// collect the events.
		add_action( 'efml_sync_completed', array( $this, 'sync_completed' ), 10, 4 );
		add_action( 'efml_sync_failed', array( $this, 'sync_failed' ), 10, 3 );
		add_action( 'efml_import_run_failed', array( $this, 'import_run_failed' ) );
		add_action( 'efml_import_run_finished', array( $this, 'import_run_finished' ) );
		add_action( 'efml_queue_import_failed', array( $this, 'queue_import_failed' ) );
		add_action( 'efml_file_unavailable', array( $this, 'file_unavailable' ) );
		add_action( 'efml_file_available_again', array( $this, 'file_available_again' ) );

		// keep the email after synchronizations and its option for the synchronization together.
		$option = $this->get_option_name( 'sync_completed', 'email' );
		add_action( 'add_option_' . $option, array( $this, 'sync_email_added' ), 10, 2 );
		add_action( 'update_option_' . $option, array( $this, 'sync_email_changed' ), 10, 2 );
		add_action( 'update_option_' . self::OPTION_SYNC_EXTENSIONS, array( $this, 'sync_extensions_changed' ), 10, 2 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'adjust_settings_after_rest_request' ) );

		// forget the problems of deleted external sources.
		add_action( 'delete_term', array( $this, 'forget_source' ), 10, 3 );
	}

	/**
	 * Return the events, about which notifications could be sent.
	 *
	 * @return array<string,array{title: string, resolved: string, description: string}>
	 */
	public function get_events(): array {
		$events = array(
			'sync_completed'   => array(
				'title'       => __( 'Synchronization completed', 'external-files-in-media-library' ),
				'resolved'    => '',
				'description' => __( 'After each successful synchronization of an external source.', 'external-files-in-media-library' ),
			),
			'sync_failed'      => array(
				'title'       => __( 'Synchronization failed', 'external-files-in-media-library' ),
				'resolved'    => __( 'Synchronization works again', 'external-files-in-media-library' ),
				'description' => __( 'The files of an external source could not be read, not completely or the synchronization has been aborted.', 'external-files-in-media-library' ),
			),
			'connection_lost'  => array(
				'title'       => __( 'Connection to an external source lost', 'external-files-in-media-library' ),
				'resolved'    => __( 'Connection to an external source restored', 'external-files-in-media-library' ),
				'description' => __( 'Checked once a day for external sources, which are synchronized or used for the export.', 'external-files-in-media-library' ),
			),
			'file_unavailable' => array(
				'title'       => __( 'External files are not available anymore', 'external-files-in-media-library' ),
				'resolved'    => __( 'External files are available again', 'external-files-in-media-library' ),
				'description' => __( 'Found by the regular check of the availability, see the general settings for its interval.', 'external-files-in-media-library' ),
			),
			'low_space'        => array(
				'title'       => __( 'Storage space is running out', 'external-files-in-media-library' ),
				'resolved'    => __( 'Enough storage space is available again', 'external-files-in-media-library' ),
				'description' => __( 'Checked once a day for the same external sources, if their service tells the free storage space.', 'external-files-in-media-library' ),
			),
			'import_failed'    => array(
				'title'       => __( 'Import failed or aborted', 'external-files-in-media-library' ),
				'resolved'    => '',
				'description' => __( 'An import in the background or via the queue could not be completed because of an error.', 'external-files-in-media-library' ),
			),
		);

		/**
		 * Filter the events, about which notifications could be sent. Each one gets a row in the settings.
		 *
		 * Use Notifications::add() to send a message for an own event.
		 *
		 * @since 7.0.0 Available since 7.0.0.
		 * @param array<string,array{title: string, resolved: string, description: string}> $events List of events with the title, the title of the message, that the problem is solved, and the description.
		 */
		return apply_filters( 'efml_notification_events', $events );
	}

	/**
	 * Return the channels, via which notifications could be sent.
	 *
	 * @return array<string,array{title: string, callback: mixed}>
	 */
	public function get_channels(): array {
		$channels = array(
			'email' => array(
				'title'    => __( 'Email', 'external-files-in-media-library' ),
				'callback' => array( $this, 'send_via_email' ),
			),
			'slack' => array(
				'title'    => __( 'Slack', 'external-files-in-media-library' ),
				'callback' => array( $this, 'send_via_slack' ),
			),
		);

		/**
		 * Filter the channels, via which notifications could be sent. Each one gets a column in the settings.
		 *
		 * The callback gets the list of messages and returns true, if they have been sent. Each message contains the
		 * "event", its "title", "resolved" (true, if the problem is solved), the "term_id" of the external source (0,
		 * if it does not have an own email address), the "count" of entries and the first of them as "items" with
		 * "text", "url" and "label".
		 *
		 * @since 7.0.0 Available since 7.0.0.
		 * @param array<string,array{title: string, callback: callable}> $channels List of channels.
		 */
		return apply_filters( 'efml_notification_channels', $channels );
	}

	/**
	 * Unregister the settings of the table during the uninstallation, as easy-settings-for-wordpress only deletes
	 * their values.
	 *
	 * @return void
	 */
	public function unregister_settings(): void {
		foreach ( array_keys( $this->get_events() ) as $event ) {
			foreach ( array_keys( $this->get_channels() ) as $channel ) {
				unregister_setting( self::TAB, $this->get_option_name( $event, $channel ) );
			}
		}
	}

	/**
	 * Return the name of the option, which enables an event for a channel.
	 *
	 * @param string $event   The name of the event.
	 * @param string $channel The name of the channel.
	 *
	 * @return string
	 */
	public function get_option_name( string $event, string $channel ): string {
		return 'efml_notify_' . $event . '_' . $channel;
	}

	/**
	 * Add the settings.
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

		// add the tab.
		$tab = $settings_page->add_tab( self::TAB, 80 );
		$tab->set_title( __( 'Notifications', 'external-files-in-media-library' ) );

		// add the section for the events.
		$section = $tab->add_section( 'efml_notification_events', 10 );
		$section->set_title( __( 'Notifications', 'external-files-in-media-library' ) );

		// add the table: one row per event, one column per channel.
		$channels = $this->get_channels();
		$table    = new FieldTable( $settings_obj );
		$table->set_title( __( 'What do you want to be notified about?', 'external-files-in-media-library' ) );
		$table->set_description( __( 'Each problem is reported once and you get a message, as soon as it is solved. Problems found at the same time are sent together.', 'external-files-in-media-library' ) );
		$table->set_columns( array_merge( array( __( 'Event', 'external-files-in-media-library' ) ), array_values( array_map( static fn( array $channel ): string => (string) $channel['title'], $channels ) ) ) );
		$setting = $settings_obj->add_setting( 'efml_notification_table' );
		$setting->set_section( $section );
		$setting->set_autoload( false );
		$setting->prevent_export( true );
		$setting->set_field( $table );

		// add the rows.
		$row = 0;
		foreach ( $this->get_events() as $event => $settings ) {
			$table->add_row();

			// add the name of the event.
			$name_setting = $settings_obj->add_setting( 'efml_notification_label_' . $event );
			$name_setting->set_autoload( false );
			$name_setting->prevent_export( true );
			$name_setting->do_not_register( true );
			$field = new Value( $settings_obj );
			$field->set_value( '<strong>' . esc_html( $settings['title'] ) . '</strong><br>' . esc_html( $settings['description'] ) );
			$name_setting->set_field( $field );
			$table->add_setting( $name_setting, $row, 0 );

			// add a checkbox for each channel.
			$column = 1;
			foreach ( $channels as $channel => $channel_settings ) {
				$channel_setting = $settings_obj->add_setting( $this->get_option_name( $event, $channel ) );
				$channel_setting->set_type( 'integer' );
				$channel_setting->set_default( 0 );
				$field = new Checkbox( $settings_obj );
				/* translators: %1$s will be replaced by the name of an event, %2$s by the name of a channel, e.g. "Slack". */
				$field->set_title( sprintf( __( '%1$s: %2$s', 'external-files-in-media-library' ), $settings['title'], $channel_settings['title'] ) );
				$channel_setting->set_field( $field );
				$table->add_setting( $channel_setting, $row, $column );
				++$column;
			}
			++$row;
		}

		// add the section for the recipients.
		$section = $tab->add_section( 'efml_notification_recipients', 20 );
		$section->set_title( __( 'Recipients', 'external-files-in-media-library' ) );

		// add setting for the email address.
		$setting = $settings_obj->add_setting( self::OPTION_EMAIL );
		$setting->set_section( $section );
		$setting->set_type( 'string' );
		$setting->set_default( '' );
		$field = new Text( $settings_obj );
		$field->set_title( __( 'Email', 'external-files-in-media-library' ) );
		/* translators: %1$s will be replaced by an email address. */
		$field->set_description( sprintf( __( 'If nothing is entered, the email address of the administration of this website is used (%1$s). With the option "Email notification" for synchronizations you can also set an own address for each external source.', 'external-files-in-media-library' ), esc_html( (string) get_option( 'admin_email' ) ) ) );
		$field->set_placeholder( 'info@example.com' );
		$field->set_sanitize_callback( array( $this, 'sanitize_email' ) );
		$setting->set_field( $field );

		// add setting for the webhook of Slack: who knows it, could post in the channel.
		$setting = $settings_obj->add_setting( self::OPTION_SLACK );
		$setting->set_section( $section );
		$setting->set_type( 'string' );
		$setting->set_default( '' );
		$setting->prevent_export( true );
		$setting->set_read_callback( Crypt::get_instance()->get_read_callback( 'option:' . self::OPTION_SLACK ) );
		$setting->set_save_callback( Crypt::get_instance()->get_save_callback( 'option:' . self::OPTION_SLACK ) );
		$field = new Password( $settings_obj );
		$field->set_title( __( 'Slack webhook URL', 'external-files-in-media-library' ) );
		/* translators: %1$s will be replaced by a URL. */
		$field->set_description( sprintf( __( 'Create an app with an incoming webhook for your channel <a href="%1$s" target="_blank">in Slack (opens new window)</a> and enter its URL here. Without it, nothing is sent to Slack. The URL is saved encrypted.', 'external-files-in-media-library' ), 'https://api.slack.com/messaging/webhooks' ) );
		$field->set_setting( $setting );
		$field->set_placeholder( 'https://hooks.slack.com/services/…' );
		if ( method_exists( $field, 'set_delete_option' ) ) { // @phpstan-ignore function.alreadyNarrowedType
			$field->set_delete_option( true );
			$field->set_delete_option_label( __( 'Delete the saved webhook URL', 'external-files-in-media-library' ) );
		}
		$setting->set_field( $field );

		// add button to send a test message.
		$setting = $settings_obj->add_setting( 'efml_notification_test' );
		$setting->set_section( $section );
		$setting->set_autoload( false );
		$setting->prevent_export( true );
		$field = new Button( $settings_obj );
		$field->set_title( __( 'Test', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Sends a message to the saved email address and to Slack, if its webhook URL is saved.', 'external-files-in-media-library' ) );
		$field->set_button_title( __( 'Send test message', 'external-files-in-media-library' ) );
		$field->set_button_url(
			add_query_arg(
				array(
					'action' => self::TEST_ACTION,
					'nonce'  => wp_create_nonce( self::TEST_ACTION ),
				),
				admin_url( 'admin.php' )
			)
		);
		$setting->set_field( $field );

		// add the section for further options.
		$section = $tab->add_section( 'efml_notification_options', 30 );
		$section->set_title( __( 'Options', 'external-files-in-media-library' ) );

		// add setting for the limit of the storage space.
		$setting = $settings_obj->add_setting( self::OPTION_SPACE_LIMIT );
		$setting->set_section( $section );
		$setting->set_type( 'integer' );
		$setting->set_default( 1024 );
		$field = new Number( $settings_obj );
		$field->set_title( __( 'Limit for the storage space (in MB)', 'external-files-in-media-library' ) );
		$field->set_description( __( 'You are notified, if less storage space is available on an external source.', 'external-files-in-media-library' ) );
		$setting->set_field( $field );
	}

	/**
	 * Validate the given email address.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	public function sanitize_email( mixed $value ): string {
		// get the value as string.
		$value = is_string( $value ) ? trim( $value ) : '';

		// bail if it is empty or valid.
		if ( '' === $value || is_email( $value ) ) {
			return $value;
		}

		// show the hint, if the settings are saved in the backend.
		if ( function_exists( 'add_settings_error' ) ) {
			/* translators: %1$s will be replaced by an email address. */
			add_settings_error( self::OPTION_EMAIL, self::OPTION_EMAIL, sprintf( __( 'The given email %1$s is not valid.', 'external-files-in-media-library' ), esc_html( $value ) ) );
		}

		// do not use it.
		return '';
	}

	/**
	 * React on the first saving of the setting for emails after synchronizations.
	 *
	 * @param string $option The name of the option.
	 * @param mixed  $value  The value.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function sync_email_added( string $option, mixed $value ): void {
		$this->sync_email_changed( 0, $value );
	}

	/**
	 * Enable the option for the synchronization, if emails after synchronizations have been enabled.
	 *
	 * @param mixed $old_value The old value.
	 * @param mixed $value     The new value.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function sync_email_changed( mixed $old_value, mixed $value ): void {
		// bail if they have been disabled: the addresses of single external sources could still be used.
		if ( 1 !== absint( $value ) ) {
			return;
		}
		$this->changed_settings['email'] = true;

		// a REST request saves all settings one by one: adjust them at its end.
		if ( ! $this->is_rest_request() ) {
			$this->adjust_settings();
		}
	}

	/**
	 * Disable emails after synchronizations, if their option for the synchronization has been disabled.
	 *
	 * @param mixed $old_value The old value.
	 * @param mixed $value     The new value.
	 *
	 * @return void
	 */
	public function sync_extensions_changed( mixed $old_value, mixed $value ): void {
		// bail if the option has not been disabled.
		if ( ! in_array( self::EMAIL_EXTENSION, (array) $old_value, true ) || in_array( self::EMAIL_EXTENSION, (array) $value, true ) ) {
			return;
		}
		$this->changed_settings['extension'] = true;

		// a REST request saves all settings one by one: adjust them at its end.
		if ( ! $this->is_rest_request() ) {
			$this->adjust_settings();
		}
	}

	/**
	 * Return whether this is a REST request.
	 *
	 * @return bool
	 */
	private function is_rest_request(): bool {
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}

	/**
	 * Adjust the setting, which the user has not changed, to the changed one.
	 *
	 * @return void
	 */
	private function adjust_settings(): void {
		// get and reset the changes, as the following changes call the hooks again.
		$changes                = $this->changed_settings;
		$this->changed_settings = array();

		// emails after synchronizations have been enabled: enable their option, too.
		if ( isset( $changes['email'] ) ) {
			$extensions = SynchronizationDialog::get_instance()->get_enabled_extensions();
			if ( ! in_array( self::EMAIL_EXTENSION, $extensions, true ) ) {
				$extensions[] = self::EMAIL_EXTENSION;
				update_option( self::OPTION_SYNC_EXTENSIONS, array_values( $extensions ) );
			}
			return;
		}

		// their option has been disabled: disable them.
		if ( isset( $changes['extension'] ) ) {
			update_option( $this->get_option_name( 'sync_completed', 'email' ), 0 );
		}
	}

	/**
	 * Adjust the settings after they have been saved via REST request and return the actual values.
	 *
	 * @param mixed $response The response.
	 *
	 * @return mixed
	 */
	public function adjust_settings_after_rest_request( mixed $response ): mixed {
		// bail if nothing has been changed.
		if ( empty( $this->changed_settings ) ) {
			return $response;
		}
		$this->adjust_settings();

		// bail if the response does not contain the settings.
		if ( ! $response instanceof WP_REST_Response || ! is_array( $response->get_data() ) ) {
			return $response;
		}

		// set the actual values.
		$data  = $response->get_data();
		$email = $this->get_option_name( 'sync_completed', 'email' );
		if ( array_key_exists( $email, $data ) ) {
			$data[ $email ] = absint( get_option( $email ) );
		}
		if ( array_key_exists( self::OPTION_SYNC_EXTENSIONS, $data ) ) {
			$data[ self::OPTION_SYNC_EXTENSIONS ] = SynchronizationDialog::get_instance()->get_enabled_extensions();
		}
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Return the own email address of an external source.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return string Empty string, if none is set or the option is disabled.
	 */
	private function get_email_of_source( int $term_id ): string {
		// bail if no external source is given or the option is disabled.
		if ( 0 === $term_id || ! in_array( self::EMAIL_EXTENSION, SynchronizationDialog::get_instance()->get_enabled_extensions(), true ) ) {
			return '';
		}

		// return the address, if it is valid.
		$email = (string) get_term_meta( $term_id, 'email', true );
		return is_email( $email ) ? $email : '';
	}

	/**
	 * Return whether an event is sent via a channel.
	 *
	 * @param string $event   The name of the event.
	 * @param string $channel The name of the channel.
	 * @param int    $term_id The ID of the external source, 0 for none.
	 *
	 * @return bool
	 */
	public function is_enabled( string $event, string $channel, int $term_id = 0 ): bool {
		// check the setting.
		if ( 1 === absint( get_option( $this->get_option_name( $event, $channel ), 0 ) ) ) {
			return true;
		}

		// an own address of an external source gets always the result of its synchronizations.
		return 'email' === $channel && in_array( $event, array( 'sync_completed', 'sync_failed' ), true ) && '' !== $this->get_email_of_source( $term_id );
	}

	/**
	 * Return whether an event is sent via any channel.
	 *
	 * @param string $event   The name of the event.
	 * @param int    $term_id The ID of the external source, 0 for none.
	 *
	 * @return bool
	 */
	public function is_event_enabled( string $event, int $term_id = 0 ): bool {
		foreach ( array_keys( $this->get_channels() ) as $channel ) {
			if ( $this->is_enabled( $event, $channel, $term_id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Return whether the daily check of the external sources is necessary.
	 *
	 * @return bool
	 */
	public function is_source_check_enabled(): bool {
		return $this->is_event_enabled( 'connection_lost' ) || $this->is_event_enabled( 'low_space' );
	}

	/**
	 * Add a message, which is sent at the end of this request, if its event is enabled.
	 *
	 * @param string $event    The name of the event.
	 * @param string $text     The text (without HTML).
	 * @param string $url      The URL for more information.
	 * @param string $label    The label for the URL.
	 * @param int    $term_id  The ID of the external source, 0 for none.
	 * @param string $key      A key, which prevents a second message for the same reason in this request.
	 * @param bool   $resolved True, if the problem is solved.
	 *
	 * @return bool True, if the message will be sent.
	 */
	public function add( string $event, string $text, string $url = '', string $label = '', int $term_id = 0, string $key = '', bool $resolved = false ): bool {
		// bail if the event is not enabled.
		if ( ! $this->is_event_enabled( $event, $term_id ) ) {
			return false;
		}

		// collect the messages of external sources with an own address separately.
		$group_term_id = '' !== $this->get_email_of_source( $term_id ) ? $term_id : 0;
		$group         = $event . '|' . ( $resolved ? 1 : 0 ) . '|' . $group_term_id;
		if ( ! isset( $this->messages[ $group ] ) ) {
			$this->messages[ $group ] = array(
				'event'    => $event,
				'resolved' => $resolved,
				'term_id'  => $group_term_id,
				'count'    => 0,
				'items'    => array(),
				'keys'     => array(),
			);
		}

		// bail if this reason has already been added.
		if ( '' !== $key ) {
			if ( in_array( $key, $this->messages[ $group ]['keys'], true ) ) {
				return true;
			}
			$this->messages[ $group ]['keys'][] = $key;
		}

		// add the message, but only count it, if there are too many of them.
		++$this->messages[ $group ]['count'];
		if ( count( $this->messages[ $group ]['items'] ) < self::MAX_ITEMS ) {
			$this->messages[ $group ]['items'][] = array(
				'text'  => trim( Helper::mask_credentials_in_text( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) ) ),
				'url'   => $url,
				'label' => $label,
			);
		}

		// send them at the end of this request (also after a timeout).
		if ( ! $this->is_planned ) {
			$this->is_planned = true;
			add_action( 'shutdown', array( $this, 'send' ), 5 );
		}
		return true;
	}

	/**
	 * Report a problem, if it has not been reported yet.
	 *
	 * @param string $event   The name of the event.
	 * @param string $key     The key of the object with the problem (e.g. the ID of the external source).
	 * @param string $text    The text (without HTML).
	 * @param string $url     The URL for more information.
	 * @param string $label   The label for the URL.
	 * @param int    $term_id The ID of the external source, 0 for none.
	 *
	 * @return void
	 */
	public function add_problem( string $event, string $key, string $text, string $url = '', string $label = '', int $term_id = 0 ): void {
		// bail if it has been reported.
		$states = $this->get_states();
		if ( isset( $states[ $event ][ $key ] ) ) {
			return;
		}

		// bail if the event is not enabled: it is reported, if it still exists after the event has been enabled.
		if ( ! $this->add( $event, $text, $url, $label, $term_id, $key ) ) {
			return;
		}

		// remember it.
		$states[ $event ][ $key ] = time();
		update_option( self::OPTION_STATES, $states, false );
	}

	/**
	 * Report that a problem is solved, if it has been reported before.
	 *
	 * @param string $event   The name of the event.
	 * @param string $key     The key of the object.
	 * @param string $text    The text (without HTML).
	 * @param int    $term_id The ID of the external source, 0 for none.
	 *
	 * @return void
	 */
	public function resolve_problem( string $event, string $key, string $text, int $term_id = 0 ): void {
		// bail if it has not been reported.
		if ( ! isset( $this->get_states()[ $event ][ $key ] ) ) {
			return;
		}

		// forget it and send the message.
		$this->forget_problems( $event, array( $key ) );
		$this->add( $event, $text, '', '', $term_id, $key, true );
	}

	/**
	 * Return the reported problems.
	 *
	 * @return array<string,array<int|string,int>>
	 */
	private function get_states(): array {
		$states = get_option( self::OPTION_STATES, array() );
		return is_array( $states ) ? $states : array();
	}

	/**
	 * Forget reported problems, so they are reported again.
	 *
	 * @param string            $event The name of the event.
	 * @param array<int,string> $keys  The keys of the objects.
	 *
	 * @return void
	 */
	private function forget_problems( string $event, array $keys ): void {
		$states = $this->get_states();
		foreach ( $keys as $key ) {
			unset( $states[ $event ][ $key ] );
		}
		if ( empty( $states[ $event ] ) ) {
			unset( $states[ $event ] );
		}
		if ( $states !== $this->get_states() ) {
			update_option( self::OPTION_STATES, $states, false );
		}
	}

	/**
	 * Forget the problems of a deleted external source.
	 *
	 * @param int    $term_id          The ID of the term.
	 * @param int    $term_taxonomy_id The ID of the term taxonomy.
	 * @param string $taxonomy         The name of the taxonomy.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function forget_source( int $term_id, int $term_taxonomy_id, string $taxonomy ): void {
		// bail if this is not an external source.
		if ( Taxonomy::get_instance()->get_name() !== $taxonomy ) {
			return;
		}
		foreach ( array( 'sync_failed', 'connection_lost', 'low_space' ) as $event ) {
			$this->forget_problems( $event, array( (string) $term_id ) );
		}
	}

	/**
	 * Send the collected messages.
	 *
	 * @return void
	 */
	public function send(): void {
		// get and reset the messages.
		$messages       = $this->messages;
		$this->messages = array();

		// bail if there are none.
		if ( empty( $messages ) ) {
			return;
		}

		// add the titles.
		$events = $this->get_events();
		foreach ( $messages as $group => $message ) {
			$event                       = $events[ $message['event'] ] ?? array();
			$messages[ $group ]['title'] = (string) ( $message['resolved'] ? ( $event['resolved'] ?? '' ) : ( $event['title'] ?? '' ) );
		}

		// send them via each channel.
		$sent = array();
		foreach ( $this->get_channels() as $channel => $settings ) {
			// get the messages for this channel.
			$list = array_filter( $messages, fn( array $message ): bool => $this->is_enabled( $message['event'], $channel, $message['term_id'] ) );
			if ( empty( $list ) || ! is_callable( $settings['callback'] ) ) {
				continue;
			}

			// send them.
			if ( true === call_user_func( $settings['callback'], array_values( $list ) ) ) {
				$sent += $list;
			}
		}

		// report problems, which could not be sent via any channel, again.
		foreach ( array_diff_key( $messages, $sent ) as $message ) {
			if ( ! $message['resolved'] ) {
				$this->forget_problems( $message['event'], $message['keys'] );
			}
		}
	}

	/**
	 * Send messages via email: one email per recipient.
	 *
	 * @param array<int,array<string,mixed>> $messages The messages.
	 *
	 * @return bool True, if all have been sent.
	 */
	public function send_via_email( array $messages ): bool {
		// sort the messages by their recipients.
		$recipients = array();
		foreach ( $messages as $message ) {
			$to = $this->get_email_of_source( absint( $message['term_id'] ) );
			if ( '' === $to ) {
				$to = $this->get_email();
			}

			/**
			 * Filter the recipient of a notification via email.
			 *
			 * @since 7.0.0 Available since 7.0.0.
			 * @param string              $to      The email address (several ones separated with comma), empty to prevent the email.
			 * @param array<string,mixed> $message The message.
			 */
			$to = (string) apply_filters( 'efml_notification_email_recipient', $to, $message );
			if ( '' !== $to ) {
				$recipients[ $to ][] = $message;
			}
		}

		// send one email to each of them.
		$result = true;
		foreach ( $recipients as $to => $list ) {
			// use the title as subject, if there is only one.
			$subject = 1 === count( $list ) ? (string) $list[0]['title'] : __( 'Notifications about your external files', 'external-files-in-media-library' );

			// send it.
			if ( ! $this->send_email( (string) $to, $subject, $list ) ) {
				Log::get_instance()->create( __( 'The notification could not be sent via email.', 'external-files-in-media-library' ), '', 'error' );
				$result = false;
			}
		}
		return $result;
	}

	/**
	 * Send a single email with the template "notification-email.php".
	 *
	 * @param string                         $to       The recipient.
	 * @param string                         $subject  The subject without the name of the website.
	 * @param array<int,array<string,mixed>> $messages The messages.
	 *
	 * @return bool True, if it has been sent.
	 */
	private function send_email( string $to, string $subject, array $messages ): bool {
		// check why it is sent: by the settings or by the own address of an external source.
		$settings_url = '';
		$sources_url  = '';
		$list         = array();
		foreach ( $messages as $message ) {
			$term_id = absint( $message['term_id'] );
			if ( 0 === $term_id || 1 === absint( get_option( $this->get_option_name( $message['event'], 'email' ), 0 ) ) ) {
				$settings_url = Settings::get_instance()->get_url( self::TAB );
			}
			if ( $term_id > 0 ) {
				$sources_url = Directory_Listing::get_instance()->get_listing_url();
			}

			// only use the documented values in the template.
			$list[] = array(
				'event'    => $message['event'],
				'title'    => $this->get_title_with_count( $message ),
				'resolved' => $message['resolved'],
				'items'    => $message['items'],
				'more'     => $this->get_text_for_more( $message ),
			);
		}

		// create the text, if necessary without the template of the theme.
		$template = Templates::get_instance()->get_template( self::EMAIL_TEMPLATE );
		try {
			$body = $this->get_template_output( $template, $subject, $list, $settings_url, $sources_url );
		} catch ( Throwable $e ) {
			/* translators: %1$s will be replaced by a path, %2$s by an error message. */
			Log::get_instance()->create( sprintf( __( 'The template %1$s for notifications via email could not be used: %2$s', 'external-files-in-media-library' ), '<code>' . esc_html( $template ) . '</code>', '<code>' . esc_html( $e->getMessage() ) . '</code>' ), '', 'error' );
			$body = $this->get_template_output( plugin_dir_path( EFML_PLUGIN ) . 'templates/' . self::EMAIL_TEMPLATE, $subject, $list, $settings_url, $sources_url );
		}

		// send it.
		return wp_mail( $to, '[' . wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) . '] ' . $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Return the output of a template for emails. The parameters are used in the template.
	 *
	 * @param string                         $template     The path of the template.
	 * @param string                         $subject      The subject without the name of the website.
	 * @param array<int,array<string,mixed>> $messages     The messages.
	 * @param string                         $settings_url The URL of the settings, empty if they would not disable the messages.
	 * @param string                         $sources_url  The URL of the list of external sources, empty if it is not relevant.
	 *
	 * @return string
	 * @throws Throwable If the template has an error.
	 * @noinspection PhpUnusedParameterInspection
	 */
	private function get_template_output( string $template, string $subject, array $messages, string $settings_url, string $sources_url ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Used in the template.
		$level = ob_get_level();
		ob_start();
		try {
			require $template;
			return (string) ob_get_clean();
		} catch ( Throwable $e ) {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			throw $e;
		}
	}

	/**
	 * Return the email address for notifications.
	 *
	 * @return string
	 */
	public function get_email(): string {
		$email = (string) get_option( self::OPTION_EMAIL, '' );
		return is_email( $email ) ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * Send messages via Slack.
	 *
	 * @param array<int,array<string,mixed>> $messages The messages.
	 *
	 * @return bool True, if they have been sent.
	 */
	public function send_via_slack( array $messages ): bool {
		// create the text.
		$text = '*' . $this->escape_for_slack( wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) ) . '* <' . home_url() . '>';
		foreach ( $messages as $message ) {
			$text .= "\n\n*" . $this->escape_for_slack( $this->get_title_with_count( $message ) ) . '*';
			foreach ( $message['items'] as $item ) {
				$text .= "\n• " . $this->escape_for_slack( $item['text'] ) . ( '' !== $item['url'] ? ' <' . str_replace( array( '|', '<', '>' ), array( '%7C', '%3C', '%3E' ), $item['url'] ) . '|' . $this->escape_for_slack( str_replace( '|', '-', $item['label'] ) ) . '>' : '' );
			}
			$more  = $this->get_text_for_more( $message );
			$text .= '' !== $more ? "\n• " . $this->escape_for_slack( $more ) : '';
		}

		// send it.
		$error = $this->post_to_slack( $text );
		if ( '' !== $error ) {
			Log::get_instance()->create( __( 'The notification could not be sent to Slack:', 'external-files-in-media-library' ) . ' <code>' . esc_html( $error ) . '</code>', '', 'error' );
			return false;
		}
		return true;
	}

	/**
	 * Send a text to the webhook of Slack.
	 *
	 * @param string $text The text.
	 *
	 * @return string The error, empty on success. It never contains the URL of the webhook.
	 */
	private function post_to_slack( string $text ): string {
		// get the URL.
		$url = trim( (string) get_option( self::OPTION_SLACK, '' ) );
		if ( '' === $url ) {
			return __( 'No webhook URL is set.', 'external-files-in-media-library' );
		}

		/**
		 * Filter the hosts, to which the notifications for Slack could be sent, e.g. for services, which accept the
		 * same webhooks.
		 *
		 * @since 7.0.0 Available since 7.0.0.
		 * @param array<int,string> $hosts List of hosts.
		 */
		$hosts = apply_filters( 'efml_notification_slack_hosts', array( 'hooks.slack.com', 'hooks.slack-gov.com' ) );

		// bail if the URL does not belong to Slack.
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), $hosts, true ) ) {
			return __( 'The webhook URL is not valid.', 'external-files-in-media-library' );
		}

		// send the request.
		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'        => (string) wp_json_encode( array( 'text' => $text ) ),
			)
		);

		// return the error, without the URL.
		if ( is_wp_error( $response ) ) {
			return str_replace( $url, '…', $response->get_error_message() );
		}
		if ( 200 !== absint( wp_remote_retrieve_response_code( $response ) ) ) {
			return 'HTTP ' . absint( wp_remote_retrieve_response_code( $response ) ) . ' ' . substr( wp_strip_all_tags( wp_remote_retrieve_body( $response ) ), 0, 100 );
		}
		return '';
	}

	/**
	 * Escape a text for Slack.
	 *
	 * @param string $text The text.
	 *
	 * @return string
	 */
	private function escape_for_slack( string $text ): string {
		return str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $text );
	}

	/**
	 * Return the title of a message with the count of its entries, if there are several ones.
	 *
	 * @param array<string,mixed> $message The message.
	 *
	 * @return string
	 */
	private function get_title_with_count( array $message ): string {
		return $message['title'] . ( absint( $message['count'] ) > 1 ? ' (' . number_format_i18n( absint( $message['count'] ) ) . ')' : '' );
	}

	/**
	 * Return the text for the entries, which are not in the message.
	 *
	 * @param array<string,mixed> $message The message.
	 *
	 * @return string
	 */
	private function get_text_for_more( array $message ): string {
		$more = absint( $message['count'] ) - count( $message['items'] );
		if ( $more <= 0 ) {
			return '';
		}
		/* translators: %1$s will be replaced by a number. */
		return sprintf( _n( 'and %1$s more', 'and %1$s more', $more, 'external-files-in-media-library' ), number_format_i18n( $more ) );
	}

	/**
	 * Send a test message by request.
	 *
	 * @return void
	 */
	public function send_test_by_request(): void {
		// check nonce.
		check_admin_referer( self::TEST_ACTION, 'nonce' );

		// bail if the user is not allowed to change the settings.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// send it via email.
		$text    = __( 'This is a test message. Notifications about your external files will reach you here.', 'external-files-in-media-library' );
		$results = array();
		$success = $this->send_email(
			$this->get_email(),
			__( 'Test message', 'external-files-in-media-library' ),
			array(
				array(
					'event'    => 'test',
					'title'    => __( 'Test message', 'external-files-in-media-library' ),
					'resolved' => false,
					'term_id'  => 0,
					'count'    => 1,
					'items'    => array(
						array(
							'text'  => $text,
							'url'   => '',
							'label' => '',
						),
					),
				),
			)
		);
		/* translators: %1$s will be replaced by an email address. */
		$results[] = $success ? sprintf( __( 'The email to %1$s has been sent.', 'external-files-in-media-library' ), '<em>' . esc_html( $this->get_email() ) . '</em>' ) : sprintf( __( 'The email to %1$s could not be sent.', 'external-files-in-media-library' ), '<em>' . esc_html( $this->get_email() ) . '</em>' );

		// send it to Slack, if it is configured.
		if ( '' !== (string) get_option( self::OPTION_SLACK, '' ) ) {
			$error     = $this->post_to_slack( '*' . $this->escape_for_slack( wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) ) . '* ' . $this->escape_for_slack( $text ) );
			$success   = $success && '' === $error;
			$results[] = '' === $error ? __( 'The message to Slack has been sent.', 'external-files-in-media-library' ) : __( 'The message to Slack could not be sent:', 'external-files-in-media-library' ) . ' <code>' . esc_html( $error ) . '</code>';
		}

		// show the result.
		$transient_obj = Transients::get_instance()->add();
		$transient_obj->set_type( $success ? 'success' : 'error' );
		$transient_obj->set_name( 'efml_notification_test' );
		$transient_obj->set_message( '<strong>' . __( 'Test message', 'external-files-in-media-library' ) . '</strong><br>' . implode( '<br>', $results ) );
		$transient_obj->save();

		// forward the user.
		wp_safe_redirect( Settings::get_instance()->get_url( self::TAB ) );
		exit;
	}

	/**
	 * Return the name of an external source.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return string
	 */
	private function get_source_name( int $term_id ): string {
		$term = get_term( $term_id, Taxonomy::get_instance()->get_name() );
		return $term instanceof WP_Term ? $term->name : '';
	}

	/**
	 * Report a completed synchronization.
	 *
	 * @param string               $url           The used URL.
	 * @param array<string,string> $term_data     The term data.
	 * @param int                  $term_id       The ID of the external source.
	 * @param bool                 $is_successful Whether the external source could be read completely.
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function sync_completed( string $url, array $term_data, int $term_id, bool $is_successful = true ): void {
		// bail if it was not successful or the external source is unknown.
		$name = $this->get_source_name( $term_id );
		if ( ! $is_successful || '' === $name ) {
			return;
		}

		/* translators: %1$s will be replaced by the name of an external source. */
		$text = sprintf( __( 'The synchronization of %1$s has been successfully completed.', 'external-files-in-media-library' ), $name );
		$this->resolve_problem( 'sync_failed', (string) $term_id, $text, $term_id );
		$this->add( 'sync_completed', $text, '', '', $term_id, (string) $term_id );
	}

	/**
	 * Report a failed synchronization.
	 *
	 * @param string $url     The used URL.
	 * @param int    $term_id The ID of the external source.
	 * @param string $reason  The reason (see the hook "efml_sync_failed").
	 *
	 * @return void
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function sync_failed( string $url, int $term_id, string $reason ): void {
		// bail if the external source is unknown.
		$name = $this->get_source_name( $term_id );
		if ( '' === $name ) {
			return;
		}

		// get the text.
		$text = match ( $reason ) {
			/* translators: %1$s will be replaced by the name of an external source. */
			'empty'       => __( '%1$s: no files were found anymore. The files in your media library have been kept.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by the name of an external source. */
			'incomplete'  => __( '%1$s: some subdirectories could not be read. All other files have been synchronized.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by the name of an external source. */
			'aborted'     => __( '%1$s: the former synchronization has been aborted before its end, e.g. by a timeout of your hosting.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by the name of an external source. */
			'unavailable' => __( '%1$s: the service of this external source could not be used, e.g. as its extension is not active.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by the name of an external source. */
			default       => __( '%1$s: the files could not be read or not completely.', 'external-files-in-media-library' ),
		};
		$this->add_problem( 'sync_failed', (string) $term_id, sprintf( $text, $name ), Settings::get_instance()->get_url( 'eml_logs' ), __( 'Open log', 'external-files-in-media-library' ), $term_id );
	}

	/**
	 * Report an import, whose files could not be listed.
	 *
	 * @param array<string,mixed> $run The run.
	 *
	 * @return void
	 */
	public function import_run_failed( array $run ): void {
		// this is a failed synchronization.
		if ( 'sync' === ( $run['type'] ?? '' ) ) {
			$this->sync_failed( (string) $run['url'], absint( $run['term_id'] ), 'not_readable' );
			return;
		}

		/* translators: %1$s will be replaced by a URL. */
		$this->import_failed( (string) ( $run['url'] ?? '' ), __( '%1$s: the files of this directory could not be listed or not completely.', 'external-files-in-media-library' ) );
	}

	/**
	 * Report an import with files, which could not be imported.
	 *
	 * @param array<string,mixed> $run The run.
	 *
	 * @return void
	 */
	public function import_run_finished( array $run ): void {
		// bail if this is not an import, if it has been cancelled by a user or if there are no errors.
		$errors = absint( $run['errors'] ?? 0 );
		if ( 'import' !== ( $run['type'] ?? '' ) || 'done' !== ( $run['state'] ?? '' ) || 0 === $errors ) {
			return;
		}

		/* translators: %1$s will be replaced by a URL, %2$s and %3$s by numbers. */
		$this->import_failed( (string) $run['url'], __( '%1$s: %2$s of %3$s files could not be imported.', 'external-files-in-media-library' ), array( number_format_i18n( $errors ), number_format_i18n( absint( $run['total'] ) ) ) );
	}

	/**
	 * Report a URL, which could not be imported via the queue.
	 *
	 * @param string $url The URL.
	 *
	 * @return void
	 */
	public function queue_import_failed( string $url ): void {
		/* translators: %1$s will be replaced by a URL. */
		$this->import_failed( $url, __( '%1$s: this URL could not be imported via the queue.', 'external-files-in-media-library' ) );
	}

	/**
	 * Report a failed import, unless the user sees the result in the import dialog.
	 *
	 * @param string            $url    The URL.
	 * @param string            $text   The text with a placeholder for the URL.
	 * @param array<int,string> $values Further values for the text.
	 *
	 * @return void
	 */
	private function import_failed( string $url, string $text, array $values = array() ): void {
		// bail if this is the import dialog.
		if ( Import_Runs::get_instance()->is_dialog_request() ) {
			return;
		}

		// show the URL without credentials and parameters, which could contain a signature.
		$public_url = (string) preg_replace( '/[?#].*$/s', '', Helper::mask_credentials_in_url( $url ) );
		$this->add( 'import_failed', sprintf( $text, $public_url, ...$values ), Settings::get_instance()->get_url( 'eml_logs' ), __( 'Open log', 'external-files-in-media-library' ), 0, md5( $url ) );
	}

	/**
	 * Report a file, which is not available anymore.
	 *
	 * @param File $external_file_obj The file.
	 *
	 * @return void
	 */
	public function file_unavailable( File $external_file_obj ): void {
		$this->add( 'file_unavailable', get_the_title( $external_file_obj->get_id() ), $this->get_url_of_file( $external_file_obj ), __( 'Show file', 'external-files-in-media-library' ) );
	}

	/**
	 * Report a file, which is available again.
	 *
	 * @param File $external_file_obj The file.
	 *
	 * @return void
	 */
	public function file_available_again( File $external_file_obj ): void {
		$this->add( 'file_unavailable', get_the_title( $external_file_obj->get_id() ), $this->get_url_of_file( $external_file_obj ), __( 'Show file', 'external-files-in-media-library' ), 0, '', true );
	}

	/**
	 * Return the URL to edit a file (WordPress returns it only for users, not via WP-Cron).
	 *
	 * @param File $external_file_obj The file.
	 *
	 * @return string
	 */
	private function get_url_of_file( File $external_file_obj ): string {
		return add_query_arg(
			array(
				'post'   => $external_file_obj->get_id(),
				'action' => 'edit',
			),
			admin_url( 'post.php' )
		);
	}

	/**
	 * Check the connection and the free storage space of all external sources, which are synchronized or used for the
	 * export.
	 *
	 * @return void
	 */
	public function check_sources(): void {
		// bail if this is a copy of the website.
		if ( ! $this->is_source_check_enabled() || Site_Copy::get_instance()->is_copy() ) {
			return;
		}

		// get the external sources.
		$term_ids = Export::get_instance()->get_export_terms();
		if ( 1 === absint( get_option( 'eml_sync' ) ) ) {
			$term_ids = array_merge( $term_ids, Synchronization::get_instance()->get_sync_terms() );
		}

		// check them.
		$failed = array();
		foreach ( array_unique( $term_ids ) as $term_id ) {
			if ( ! $this->check_source( $term_id, false ) ) {
				$failed[] = $term_id;
			}
		}

		// check the failed ones again, so a short interruption is not reported.
		foreach ( $failed as $term_id ) {
			$this->check_source( $term_id, true );
		}
	}

	/**
	 * Check a single external source.
	 *
	 * @param int  $term_id The ID of the external source.
	 * @param bool $report  Whether a failed connection is reported.
	 *
	 * @return bool False, if the connection failed.
	 */
	private function check_source( int $term_id, bool $report ): bool {
		// bail if it could not be used, as its credentials are defined for another server.
		if ( Services::get_instance()->is_source_blocked_by_constants( $term_id ) ) {
			return true;
		}

		// get the service: external sources, whose extension is not active, are shown in the dashboard and reported by their synchronization.
		$service = Connection_Test::get_instance()->get_service_by_name( (string) get_term_meta( $term_id, 'type', true ) );
		$data    = Taxonomy::get_instance()->get_entry( $term_id );
		$name    = $this->get_source_name( $term_id );
		if ( ! $service instanceof Service_Base || empty( $data ) || '' === $name ) {
			return true;
		}

		// use the settings of the owner of the external source.
		$user = get_user_by( 'id', absint( get_term_meta( $term_id, 'user_id', true ) ) );
		if ( $user instanceof WP_User ) {
			$service->set_user( $user );
		}

		// check the connection.
		$service->set_fields( is_array( $data['fields'] ?? null ) ? $data['fields'] : array() );
		$service->set_connection_test_directory( is_string( $data['directory'] ?? null ) ? $data['directory'] : '' );
		$result = $service->check_connection( $term_id );

		// report the problem.
		if ( '' !== $result['error'] ) {
			if ( $report ) {
				/* translators: %1$s will be replaced by the name of an external source, %2$s by an error message. */
				$this->add_problem( 'connection_lost', (string) $term_id, sprintf( __( '%1$s could not be reached: %2$s', 'external-files-in-media-library' ), $name, $result['error'] ), Directory_Listing::get_instance()->get_listing_url(), __( 'Check external sources', 'external-files-in-media-library' ), $term_id );
			}
			return false;
		}

		/* translators: %1$s will be replaced by the name of an external source. */
		$this->resolve_problem( 'connection_lost', (string) $term_id, sprintf( __( '%1$s is available again.', 'external-files-in-media-library' ), $name ), $term_id );

		// check the free storage space, if it is known.
		$limit = absint( get_option( self::OPTION_SPACE_LIMIT, 1024 ) ) * MB_IN_BYTES;
		if ( is_null( $result['free'] ) ) {
			return true;
		}
		$free = (string) size_format( max( 0, $result['free'] ), 1 );
		if ( $result['free'] < $limit ) {
			/* translators: %1$s will be replaced by the name of an external source, %2$s by a size like "2 GB". */
			$this->add_problem( 'low_space', (string) $term_id, sprintf( __( '%1$s: only %2$s are available.', 'external-files-in-media-library' ), $name, $free ), '', '', $term_id );
		} elseif ( $result['free'] >= $limit * 1.1 ) {
			// some more than the limit, so changes around it do not lead to a message each day.
			/* translators: %1$s will be replaced by the name of an external source, %2$s by a size like "2 GB". */
			$this->resolve_problem( 'low_space', (string) $term_id, sprintf( __( '%1$s: %2$s are available.', 'external-files-in-media-library' ), $name, $free ), $term_id );
		}
		return true;
	}
}
