<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\Plugin\Notifications.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Availability;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Import;
use ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Schedules\Check_Sources;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients;
use ExternalFilesInMediaLibrary\Plugin\Update;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\SynchronizationTrait;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\Plugin\Notifications.
 */
class Notifications extends externalFilesTests {
	use SynchronizationTrait;

	/**
	 * The webhook used in the tests.
	 *
	 * @var string
	 */
	private const WEBHOOK = 'https://hooks.slack.com/services/T000/B000/secret';

	/**
	 * The local directory for the tests.
	 *
	 * @var string
	 */
	private string $directory = '';

	/**
	 * The ID of the external source.
	 *
	 * @var int
	 */
	private int $term_id = 0;

	/**
	 * The requests to Slack.
	 *
	 * @var array<int,array{url: string, text: string}>
	 */
	private array $slack = array();

	/**
	 * The response code of Slack.
	 *
	 * @var int
	 */
	private int $slack_code = 200;

	/**
	 * The object to test.
	 *
	 * @var \ExternalFilesInMediaLibrary\Plugin\Notifications
	 */
	private \ExternalFilesInMediaLibrary\Plugin\Notifications $notifications;

	/**
	 * Prepare each test: a local external source with files and a simulated Slack.
	 *
	 * @return void
	 */
	public function set_up(): void {
		global $wpdb;
		parent::set_up();
		$wpdb->query( 'DELETE FROM ' . $wpdb->prefix . 'efml_import_runs' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( 'DELETE FROM ' . $wpdb->prefix . 'eml_queue' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// create the external source.
		$this->directory = trailingslashit( wp_upload_dir()['basedir'] ) . 'efml-notifications-' . strtolower( wp_generate_password( 8, false, false ) ) . '/';
		wp_mkdir_p( $this->directory );
		copy( trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Data/ftp/example-red.jpg', $this->directory . 'image.jpg' );
		$this->enable_synchronization();
		$this->term_id = Taxonomy::get_instance()->add( 'local', 'file://' . $this->directory, array() );
		wp_update_term(
			$this->term_id,
			Taxonomy::get_instance()->get_name(),
			array(
				'name' => 'My source',
				'slug' => 'my-source',
			)
		);
		update_term_meta( $this->term_id, 'sync', 1 );

		// use the real recipients (nothing is sent in the tests).
		remove_filter( 'wp_mail', array( externalFilesTests::class, 'filter_wp_mail' ) );

		// simulate Slack.
		add_filter(
			'pre_http_request',
			function ( $result, $args, $url ) {
				if ( ! str_contains( $url, 'slack' ) ) {
					return $result;
				}
				$this->slack[] = array(
					'url'  => $url,
					'text' => json_decode( $args['body'], true )['text'],
				);
				return array(
					'headers'  => array(),
					'body'     => 200 === $this->slack_code ? 'ok' : 'invalid_token',
					'response' => array(
						'code'    => $this->slack_code,
						'message' => '',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			1,
			3
		);

		// start without messages.
		$this->notifications = \ExternalFilesInMediaLibrary\Plugin\Notifications::get_instance();
		$this->notifications->send();
		reset_phpmailer_instance();
		$this->slack = array();
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE `option_name` LIKE %s', $wpdb->options, $wpdb->esc_like( Synchronization::LOCK_OPTION ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		Helper::delete_directory_recursively( $this->directory );
		reset_phpmailer_instance();
		parent::tear_down();
	}

	/**
	 * Enable an event for a channel.
	 *
	 * @param string $event   The event.
	 * @param string $channel The channel.
	 *
	 * @return void
	 */
	private function enable( string $event, string $channel = 'email' ): void {
		if ( 'slack' === $channel ) {
			update_option( \ExternalFilesInMediaLibrary\Plugin\Notifications::OPTION_SLACK, self::WEBHOOK );
		}
		update_option( $this->notifications->get_option_name( $event, $channel ), 1 );
	}

	/**
	 * Send the collected messages like at the end of a request and return the new emails.
	 *
	 * @return array<int,array{to: string, subject: string, body: string}>
	 */
	private function get_mails(): array {
		reset_phpmailer_instance();
		$this->notifications->send();
		return array_map(
			static fn( array $mail ): array => array(
				'to'      => $mail['to'][0][0],
				'subject' => $mail['subject'],
				'body'    => $mail['body'],
			),
			tests_retrieve_phpmailer_instance()->mock_sent
		);
	}

	/**
	 * Without any setting nothing is sent, checked or saved.
	 *
	 * @return void
	 */
	public function test_nothing_by_default(): void {
		foreach ( array_keys( $this->notifications->get_events() ) as $event ) {
			$this->assertFalse( $this->notifications->is_event_enabled( $event ), $event );
		}
		$this->run_sync( 'cron', 'file://' . $this->directory, $this->term_id );
		$this->notifications->sync_failed( '', $this->term_id, 'not_readable' );
		$this->assertSame( array(), $this->get_mails() );
		$this->assertFalse( get_option( \ExternalFilesInMediaLibrary\Plugin\Notifications::OPTION_STATES ) );
		$this->assertFalse( ( new Check_Sources() )->is_enabled() );
	}

	/**
	 * The table in the settings has a row per event and a column per channel, also for own ones.
	 *
	 * @return void
	 */
	public function test_settings_table(): void {
		$settings_obj = Settings::get_instance()->get_settings_obj();
		foreach ( array( 'sync_completed', 'sync_failed', 'connection_lost', 'file_unavailable', 'low_space', 'import_failed' ) as $event ) {
			foreach ( array( 'email', 'slack' ) as $channel ) {
				$setting = $settings_obj->get_setting( 'efml_notify_' . $event . '_' . $channel );
				$this->assertNotFalse( $setting );
				$this->assertSame( 0, $setting->get_default() );
			}
		}
		$table = $settings_obj->get_setting( 'efml_notification_table' )->get_field();
		$this->assertSame( 6, $table->get_row_count() );
		$this->assertCount( 3, $table->get_columns() );
	}

	/**
	 * A completed synchronization is sent to the global address, in the backend and via cron.
	 *
	 * @dataProvider provide_sync_requests
	 *
	 * @param string $request The request.
	 *
	 * @return void
	 */
	public function test_sync_completed( string $request ): void {
		update_option( \ExternalFilesInMediaLibrary\Plugin\Notifications::OPTION_EMAIL, 'team@example.com' );
		$this->enable( 'sync_completed' );
		$this->run_sync( $request, 'file://' . $this->directory, $this->term_id );
		$mails = $this->get_mails();
		$this->assertCount( 1, $mails );
		$this->assertSame( 'team@example.com', $mails[0]['to'] );
		$this->assertStringContainsString( 'Synchronization completed', $mails[0]['subject'] );
		$this->assertStringContainsString( 'My source', $mails[0]['body'] );
	}

	/**
	 * Without an own address the one of the administration is used.
	 *
	 * @return void
	 */
	public function test_default_email(): void {
		$this->assertSame( get_option( 'admin_email' ), $this->notifications->get_email() );
	}

	/**
	 * A failed synchronization is reported once, never as completed, and its end, too.
	 *
	 * @dataProvider provide_sync_requests
	 *
	 * @param string $request The request.
	 *
	 * @return void
	 */
	public function test_sync_failed( string $request ): void {
		$this->enable( 'sync_completed' );
		$this->enable( 'sync_failed' );
		$url = 'file://' . $this->directory;
		$this->run_sync( $request, $url, $this->term_id );
		$this->get_mails();

		// the directory is not available.
		rename( rtrim( $this->directory, '/' ), rtrim( $this->directory, '/' ) . '-moved' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->run_sync( $request, $url, $this->term_id );
		$mails = $this->get_mails();
		$this->run_sync( $request, $url, $this->term_id );
		$second_mails = $this->get_mails();
		rename( rtrim( $this->directory, '/' ) . '-moved', rtrim( $this->directory, '/' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertCount( 1, $mails );
		$this->assertStringContainsString( 'Synchronization failed', $mails[0]['subject'] );
		$this->assertStringNotContainsString( 'successfully', $mails[0]['body'] );
		$this->assertSame( array(), $second_mails );

		// it is available again.
		$this->run_sync( $request, $url, $this->term_id );
		$mails = $this->get_mails();
		$this->assertCount( 1, $mails );
		$this->assertStringContainsString( 'Synchronization works again', $mails[0]['body'] );
	}

	/**
	 * A directory without files is only a problem, if it had files before.
	 *
	 * @return void
	 */
	public function test_sync_of_empty_directory(): void {
		$this->enable( 'sync_failed' );
		$url = 'file://' . $this->directory;
		wp_delete_file( $this->directory . 'image.jpg' );
		$this->run_sync( 'cron', $url, $this->term_id );
		$this->assertSame( array(), $this->get_mails() );

		copy( trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Data/ftp/example-red.jpg', $this->directory . 'image.jpg' );
		$this->run_sync( 'cron', $url, $this->term_id );
		wp_delete_file( $this->directory . 'image.jpg' );
		$this->run_sync( 'cron', $url, $this->term_id );
		$mails = $this->get_mails();
		$this->assertCount( 1, $mails );
		$this->assertStringContainsString( 'no files were found anymore', $mails[0]['body'] );
	}

	/**
	 * A synchronization, which has been stopped e.g. by a timeout, is reported by the next one.
	 *
	 * @return void
	 */
	public function test_aborted_sync(): void {
		global $wpdb;
		$this->enable( 'sync_failed' );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->options,
			array(
				'option_name'  => Synchronization::LOCK_OPTION . $this->term_id,
				'option_value' => (string) ( time() - DAY_IN_SECONDS ),
				'autoload'     => 'off',
			)
		);
		$this->run_sync( 'cron', 'file://' . $this->directory, $this->term_id );
		$mails = $this->get_mails();
		$this->assertCount( 1, $mails );
		$this->assertStringContainsString( 'has been aborted', $mails[0]['body'] );
	}

	/**
	 * The own address of an external source gets the result of its synchronizations, also without the global setting.
	 *
	 * @return void
	 */
	public function test_own_email_of_source(): void {
		update_option( 'eml_sync_extensions', array( 'email' ) );
		update_term_meta( $this->term_id, 'email', 'source@example.com' );
		$this->run_sync( 'cron', 'file://' . $this->directory, $this->term_id );
		$mails = $this->get_mails();
		$this->assertCount( 1, $mails );
		$this->assertSame( 'source@example.com', $mails[0]['to'] );

		// the settings would not disable it, so only the external source is linked.
		$this->assertStringContainsString( 'edit-tags.php?taxonomy=', $mails[0]['body'] );
		$this->assertStringNotContainsString( 'tab=eml_notifications', $mails[0]['body'] );

		// other events of this external source go to it, too, the ones of others to the global address.
		$this->enable( 'connection_lost' );
		$this->notifications->add( 'connection_lost', 'A', '', '', $this->term_id );
		$this->notifications->add( 'connection_lost', 'B' );
		$this->assertEqualsCanonicalizing( array( 'source@example.com', get_option( 'admin_email' ) ), array_column( $this->get_mails(), 'to' ) );

		// it is not used, if the option is disabled.
		update_option( 'eml_sync_extensions', array() );
		$this->run_sync( 'cron', 'file://' . $this->directory, $this->term_id );
		$this->assertSame( array(), $this->get_mails() );
	}

	/**
	 * A lost connection is reported once and its return, too.
	 *
	 * @return void
	 */
	public function test_connection_lost(): void {
		$this->enable( 'connection_lost' );
		$this->assertTrue( ( new Check_Sources() )->is_enabled() );
		$this->notifications->check_sources();
		$this->assertSame( array(), $this->get_mails() );

		rename( rtrim( $this->directory, '/' ), rtrim( $this->directory, '/' ) . '-moved' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->notifications->check_sources();
		$mails = $this->get_mails();
		$this->notifications->check_sources();
		$second_mails = $this->get_mails();
		rename( rtrim( $this->directory, '/' ) . '-moved', rtrim( $this->directory, '/' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertCount( 1, $mails );
		$this->assertStringContainsString( 'My source could not be reached', $mails[0]['body'] );

		// the footer links the settings of the notifications.
		$this->assertStringContainsString( 'tab=eml_notifications">in the plugin settings here</a>', $mails[0]['body'] );
		$this->assertStringNotContainsString( 'your address is set for the external source', $mails[0]['body'] );
		$this->assertSame( array(), $second_mails );

		// no test file has been saved.
		$this->assertSame( array( $this->directory . 'image.jpg' ), glob( $this->directory . '*' ) );

		$this->notifications->check_sources();
		$mails = $this->get_mails();
		$this->assertCount( 1, $mails );
		$this->assertStringContainsString( 'restored', $mails[0]['subject'] );
	}

	/**
	 * Copies of the website do not check anything.
	 *
	 * @return void
	 */
	public function test_no_check_on_copies(): void {
		$this->enable( 'connection_lost' );
		add_filter( 'efml_is_website_copy', '__return_true' );
		Helper::delete_directory_recursively( $this->directory );
		$this->notifications->check_sources();
		$this->assertSame( array(), $this->get_mails() );
	}

	/**
	 * Low storage space is reported once and only solved with some more than the limit.
	 *
	 * @return void
	 */
	public function test_low_space(): void {
		// the default limit must not be used: the system, which runs the tests, could have less free space.
		update_option( \ExternalFilesInMediaLibrary\Plugin\Notifications::OPTION_SPACE_LIMIT, 1 );
		$this->enable( 'low_space' );
		$this->notifications->check_sources();
		$this->assertSame( array(), $this->get_mails() );

		$free = (int) disk_free_space( $this->directory );
		update_option( \ExternalFilesInMediaLibrary\Plugin\Notifications::OPTION_SPACE_LIMIT, (int) ( $free / MB_IN_BYTES ) + 10000 );
		$this->notifications->check_sources();
		$mails = $this->get_mails();
		$this->assertCount( 1, $mails );
		$this->assertStringContainsString( 'Storage space is running out', $mails[0]['subject'] );
		$this->notifications->check_sources();
		$this->assertSame( array(), $this->get_mails() );

		// slightly more than the limit.
		update_option( \ExternalFilesInMediaLibrary\Plugin\Notifications::OPTION_SPACE_LIMIT, (int) ( $free / MB_IN_BYTES * 0.95 ) );
		$this->notifications->check_sources();
		$this->assertSame( array(), $this->get_mails() );

		update_option( \ExternalFilesInMediaLibrary\Plugin\Notifications::OPTION_SPACE_LIMIT, 1 );
		$this->notifications->check_sources();
		$this->assertCount( 1, $this->get_mails() );
	}

	/**
	 * Files, whose availability has been changed, are reported together.
	 *
	 * @return void
	 */
	public function test_file_availability(): void {
		$this->enable( 'file_unavailable', 'slack' );
		$url = self::get_test_file( 'pdf', 'http' );
		$this->assertTrue( Import::get_instance()->add_url( $url ) );
		$id = Files::get_instance()->get_file_by_url( $url )->get_id();
		$available = true;
		add_filter(
			'efml_check_url_availability',
			static function () use ( &$available ): bool {
				return $available;
			}
		);
		foreach ( array( 'not available anymore', '', 'available again', '' ) as $index => $text ) {
			$available   = $index > 1;
			$this->slack = array();
			Availability::get_instance()->check_files();
			$this->notifications->send();
			if ( '' === $text ) {
				$this->assertSame( array(), $this->slack );
				continue;
			}
			$this->assertCount( 1, $this->slack );
			$this->assertStringContainsString( $text, $this->slack[0]['text'] );
			$this->assertStringContainsString( 'post.php?post=' . $id, $this->slack[0]['text'] );
		}
	}

	/**
	 * Failed imports are reported without credentials and signatures, but not in the dialog or after a cancellation.
	 *
	 * @return void
	 */
	public function test_import_failed(): void {
		$this->enable( 'import_failed' );
		$run = array(
			'type'    => 'import',
			'state'   => 'done',
			'url'     => 'ftp://user:secret@example.com/directory/?signature=abc',
			'term_id' => 0,
			'errors'  => 2,
			'total'   => 5,
		);
		do_action( 'efml_import_run_failed', $run );
		do_action( 'efml_import_run_finished', $run );
		$mails = $this->get_mails();
		$this->assertCount( 1, $mails );
		$this->assertStringContainsString( 'ftp://example.com/directory/', $mails[0]['body'] );
		$this->assertStringNotContainsString( 'secret', $mails[0]['body'] );
		$this->assertStringNotContainsString( 'signature', $mails[0]['body'] );

		do_action( 'efml_import_run_finished', $run );
		$this->assertStringContainsString( '2 of 5 files', $this->get_mails()[0]['body'] );

		$run['state'] = 'cancelled';
		do_action( 'efml_import_run_finished', $run );
		$run['state']  = 'done';
		$run['errors'] = 0;
		do_action( 'efml_import_run_finished', $run );
		$run['type']   = 'export';
		$run['errors'] = 3;
		do_action( 'efml_import_run_finished', $run );
		$this->assertSame( array(), $this->get_mails() );
	}

	/**
	 * A URL, which could not be imported via the queue, is reported.
	 *
	 * @return void
	 */
	public function test_failed_queue_entry(): void {
		$this->enable( 'import_failed' );
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		get_user_by( 'id', $user_id )->add_cap( EFML_CAP_NAME );
		get_user_by( 'id', $user_id )->add_cap( 'efml_cap_local' );
		wp_set_current_user( $user_id );
		$queue = \ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Queue::get_instance();
		copy( $this->directory . 'image.jpg', $this->directory . 'missing.jpg' );
		$this->assertTrue( $queue->add( 'file://' . $this->directory . 'missing.jpg', array() ) );
		wp_delete_file( $this->directory . 'missing.jpg' );
		@$queue->process_queue(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$mails = $this->get_mails();
		$this->assertCount( 1, $mails );
		$this->assertStringContainsString( 'missing.jpg', $mails[0]['body'] );
	}

	/**
	 * Many entries are only counted, texts are escaped for each channel and all is sent together.
	 *
	 * @return void
	 */
	public function test_format(): void {
		$this->enable( 'file_unavailable' );
		$this->enable( 'file_unavailable', 'slack' );
		$this->enable( 'low_space' );
		for ( $i = 1; $i <= 12; $i++ ) {
			$this->notifications->add( 'file_unavailable', 'File ' . $i . ' <!channel> & more', 'https://example.org/?a=1&b=2', 'Show' );
		}
		$this->notifications->add( 'low_space', 'Space' );
		$mails = $this->get_mails();
		$this->assertCount( 1, $mails );
		$this->assertStringContainsString( '(12)', $mails[0]['body'] );
		$this->assertStringContainsString( 'File 10', $mails[0]['body'] );
		$this->assertStringNotContainsString( 'File 11', $mails[0]['body'] );
		$this->assertStringContainsString( 'and 2 more', $mails[0]['body'] );
		$this->assertStringContainsString( 'Space', $mails[0]['body'] );
		$this->assertCount( 1, $this->slack );
		$this->assertSame( self::WEBHOOK, $this->slack[0]['url'] );
		$this->assertStringNotContainsString( '<!channel>', $this->slack[0]['text'] );
		$this->assertStringContainsString( '<https://example.org/?a=1&b=2|Show>', $this->slack[0]['text'] );
		$this->assertStringNotContainsString( 'Space', $this->slack[0]['text'] );
	}

	/**
	 * The webhook is saved encrypted and only used for Slack. A failed message is reported again.
	 *
	 * @return void
	 */
	public function test_slack_errors(): void {
		global $wpdb;
		$this->enable( 'connection_lost', 'slack' );
		$option = \ExternalFilesInMediaLibrary\Plugin\Notifications::OPTION_SLACK;
		$this->assertSame( self::WEBHOOK, get_option( $option ) );
		$this->assertStringNotContainsString( 'slack', (string) $wpdb->get_var( $wpdb->prepare( 'SELECT `option_value` FROM %i WHERE `option_name` = %s', $wpdb->options, $option ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Slack does not accept it: it is sent again.
		$this->slack_code = 403;
		$this->notifications->add_problem( 'connection_lost', '5', 'Lost' );
		$this->notifications->send();
		$this->slack_code = 200;
		$this->notifications->add_problem( 'connection_lost', '5', 'Lost' );
		$this->notifications->send();
		$this->notifications->add_problem( 'connection_lost', '5', 'Lost' );
		$this->notifications->send();
		$this->assertCount( 2, $this->slack );

		// other hosts are not used.
		update_option( $option, 'https://slack.example.com/services/' );
		$this->assertFalse( $this->notifications->send_via_slack( array() ) );
		$this->assertCount( 2, $this->slack );
	}

	/**
	 * Own channels and events could be added.
	 *
	 * @return void
	 */
	public function test_own_channel(): void {
		$received = array();
		add_filter(
			'efml_notification_channels',
			static function ( array $channels ) use ( &$received ): array {
				$channels['own'] = array(
					'title'    => 'Own',
					'callback' => static function ( array $messages ) use ( &$received ): bool {
						$received = $messages;
						return true;
					},
				);
				return $channels;
			}
		);
		$this->enable( 'low_space', 'own' );
		$this->notifications->add( 'low_space', 'Text' );
		$this->assertSame( array(), $this->get_mails() );
		$this->assertCount( 1, $received );
		$this->assertSame( 'Text', $received[0]['items'][0]['text'] );
	}

	/**
	 * The email after synchronizations and its option for the synchronization are changed together.
	 *
	 * @return void
	 */
	public function test_connected_settings(): void {
		$option = $this->notifications->get_option_name( 'sync_completed', 'email' );
		update_option( 'eml_sync_extensions', array( 'sync_by_size' ) );
		update_option( $option, 1 );
		$this->assertSame( array( 'sync_by_size', 'email' ), get_option( 'eml_sync_extensions' ) );
		update_option( 'eml_sync_extensions', array( 'sync_by_size' ) );
		$this->assertSame( 0, absint( get_option( $option ) ) );

		// disabling the email keeps the addresses of single external sources usable, Slack does not need the option.
		update_option( $option, 1 );
		update_option( $option, 0 );
		$this->assertContains( 'email', get_option( 'eml_sync_extensions' ) );
		update_option( 'eml_sync_extensions', array() );
		$this->enable( 'sync_completed', 'slack' );
		$this->assertSame( array(), get_option( 'eml_sync_extensions' ) );
	}

	/**
	 * The DataView saves all settings with one REST request, in any order: only the change of the user counts.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_connected_settings_via_rest(): void {
		define( 'REST_REQUEST', true );
		$option = $this->notifications->get_option_name( 'sync_completed', 'email' );

		// save the given values in both orders and return the result.
		$save = function ( int $email, array $extensions ) use ( $option ): array {
			$values = array(
				$option               => $email,
				'eml_sync_extensions' => $extensions,
			);
			$start  = array( get_option( $option ), get_option( 'eml_sync_extensions' ) );
			foreach ( array( $values, array_reverse( $values, true ) ) as $list ) {
				update_option( 'eml_sync_extensions', $start[1] );
				update_option( $option, $start[0] );
				apply_filters( 'rest_request_after_callbacks', new WP_REST_Response( array() ), array(), new WP_REST_Request() );
				foreach ( $list as $name => $value ) {
					update_option( $name, $value );
				}
				$data = apply_filters( 'rest_request_after_callbacks', new WP_REST_Response( $values ), array(), new WP_REST_Request() )->get_data();
				$this->assertSame( absint( get_option( $option ) ), $data[ $option ] );
				$this->assertSame( get_option( 'eml_sync_extensions' ), $data['eml_sync_extensions'] );
			}
			return array( absint( get_option( $option ) ), get_option( 'eml_sync_extensions' ) );
		};
		update_option( $option, 0 );
		update_option( 'eml_sync_extensions', array() );
		apply_filters( 'rest_request_after_callbacks', new WP_REST_Response( array() ), array(), new WP_REST_Request() );
		$this->assertSame( array( 1, array( 'email' ) ), $save( 1, array() ) );
		$this->assertSame( array( 0, array() ), $save( 1, array() ) );
	}

	/**
	 * The former setting for emails after synchronizations is used after the update.
	 *
	 * @return void
	 */
	public function test_update(): void {
		$method = new \ReflectionMethod( Update::class, 'convert_sync_email' );
		$option = $this->notifications->get_option_name( 'sync_completed', 'email' );

		// only addresses of external sources: nobody gets new emails.
		update_option( 'eml_sync_extensions', array( 'email' ) );
		$method->invoke( Update::get_instance() );
		$this->assertSame( 0, absint( get_option( $option ) ) );

		// with a saved address.
		update_option( 'email_sync_email', 'old@example.com' );
		$method->invoke( Update::get_instance() );
		$this->assertSame( 1, absint( get_option( $option ) ) );
		$this->assertSame( 'old@example.com', $this->notifications->get_email() );
		$this->assertFalse( get_option( 'email_sync_email' ) );
	}

	/**
	 * The test message is only sent by administrators.
	 *
	 * @return void
	 */
	public function test_test_message(): void {
		$request = array( 'nonce' => '' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$request['nonce'] = wp_create_nonce( 'efml_send_test_notification' );
		$this->call_request( array( $this->notifications, 'send_test_by_request' ), $request );
		$this->assertCount( 0, tests_retrieve_phpmailer_instance()->mock_sent );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request['nonce'] = wp_create_nonce( 'efml_send_test_notification' );
		update_option( \ExternalFilesInMediaLibrary\Plugin\Notifications::OPTION_SLACK, self::WEBHOOK );
		$this->slack_code = 404;
		$result           = $this->call_request( array( $this->notifications, 'send_test_by_request' ), $request );
		$this->assertStringContainsString( 'tab=eml_notifications', (string) $result['redirect'] );
		$this->assertCount( 1, tests_retrieve_phpmailer_instance()->mock_sent );
		$this->assertCount( 1, $this->slack );
		$message = Transients::get_instance()->get_transient_by_name( 'efml_notification_test' )->get_message();
		$this->assertStringContainsString( 'HTTP 404', $message );
		$this->assertStringNotContainsString( 'secret', $message );
	}

	/**
	 * The template for emails could be replaced by the (child) theme. If it has an error, ours is used.
	 *
	 * @return void
	 */
	public function test_template_of_theme(): void {
		$this->enable( 'connection_lost' );
		$theme     = get_temp_dir() . 'efml-theme-' . wp_generate_password( 8, false );
		$directory = $theme . '/' . basename( dirname( EFML_PLUGIN ) );
		wp_mkdir_p( $directory );
		$filter = static fn(): string => $theme;
		add_filter( 'stylesheet_directory', $filter );
		wp_set_template_globals();

		$bodies = array();
		$level  = ob_get_level();
		foreach ( array( '<h1><?php echo esc_html( $subject . "|" . $messages[0]["title"] . "|" . $messages[0]["items"][0]["text"] . "|" . $settings_url . $sources_url ); ?></h1>', 'broken <?php ob_start(); undefined_function();' ) as $index => $content ) {
			file_put_contents( $directory . '/notification-email.php', $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$this->notifications->add( 'connection_lost', 'A <b>text</b> ' . $index );
			$bodies[] = $this->get_mails()[0]['body'];
		}

		remove_filter( 'stylesheet_directory', $filter );
		wp_set_template_globals();
		wp_delete_file( $directory . '/notification-email.php' );
		rmdir( $directory ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		rmdir( $theme ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		$this->assertStringStartsWith( '<h1>Connection to an external source lost|Connection to an external source lost|A text 0|http', $bodies[0] );
		$this->assertStringContainsString( 'A text 1', $bodies[1] );
		$this->assertStringContainsString( 'in the plugin settings here', $bodies[1] );
		$this->assertStringNotContainsString( 'broken', $bodies[1] );
		$this->assertSame( $level, ob_get_level() );
	}

	/**
	 * An invalid address is not saved, a deleted external source is forgotten.
	 *
	 * @return void
	 */
	public function test_cleanup(): void {
		$this->assertSame( '', $this->notifications->sanitize_email( 'no email' ) );
		$this->assertSame( 'a@example.com', $this->notifications->sanitize_email( ' a@example.com ' ) );

		$this->enable( 'sync_failed' );
		$this->notifications->sync_failed( '', $this->term_id, 'not_readable' );
		$this->get_mails();
		$this->assertNotEmpty( get_option( \ExternalFilesInMediaLibrary\Plugin\Notifications::OPTION_STATES ) );
		wp_delete_term( $this->term_id, Taxonomy::get_instance()->get_name() );
		$this->assertSame( array(), get_option( \ExternalFilesInMediaLibrary\Plugin\Notifications::OPTION_STATES ) );
	}

	/**
	 * The problem of a finished run.
	 *
	 * @return void
	 */
	public function test_problem_of_listing(): void {
		$run = array(
			'type'           => 'sync',
			'state'          => 'done',
			'listing_failed' => 0,
			'total'          => 0,
			'skipped'        => 0,
		);
		$obj = Import_Runs::get_instance();
		$this->assertSame( 'empty', $obj->get_problem_of_listing( $run ) );
		$this->assertSame( '', $obj->get_problem_of_listing( array_merge( $run, array( 'total' => 1 ) ) ) );
		$this->assertSame( 'not_readable', $obj->get_problem_of_listing( array_merge( $run, array( 'listing_failed' => 1 ) ) ) );
		$this->assertSame( 'cancelled', $obj->get_problem_of_listing( array_merge( $run, array( 'state' => 'cancelled' ) ) ) );
	}
}
