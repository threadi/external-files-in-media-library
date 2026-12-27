<?php
/**
 * Tests for the abilities to synchronize external sources.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\Plugin\Admin\Source_Sharing;
use ExternalFilesInMediaLibrary\Services\Local;
use ExternalFilesInMediaLibrary\Tests\AbilitiesTrait;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\SynchronizationTrait;

/**
 * Object to test these abilities.
 */
class AbilitiesSync extends externalFilesTests {
	use AbilitiesTrait;
	use SynchronizationTrait;

	/**
	 * The path of the external source.
	 *
	 * @var string
	 */
	private string $path = '';

	/**
	 * The ID of the external source.
	 *
	 * @var int
	 */
	private int $term_id = 0;

	/**
	 * Create an external source with 2 files.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->require_abilities();
		$this->enable_synchronization();
		add_filter(
			'efml_directory_listing_objects',
			static function (): array {
				return array( Local::get_instance() );
			},
			200
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->path = trailingslashit( (string) realpath( get_temp_dir() ) ) . 'efml-abilities-' . uniqid() . '/';
		mkdir( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		$this->add_file( 'one.jpg', 'example-red.jpg' );
		$this->add_file( 'two.jpg', 'example-green.jpg' );
		$this->term_id = Taxonomy::get_instance()->add( 'local', 'file://' . $this->path, array( 'path' => array( 'value' => $this->path ) ) );
	}

	/**
	 * Remove the files.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		if ( '' !== $this->path ) {
			array_map( 'unlink', (array) glob( $this->path . '*' ) );
			rmdir( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		parent::tear_down();
	}

	/**
	 * Add a file to the external source.
	 *
	 * @param string $name   The name.
	 * @param string $source The name of the test file.
	 *
	 * @return void
	 */
	private function add_file( string $name, string $source ): void {
		copy( trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Data/ftp/' . $source, $this->path . $name );
	}

	/**
	 * Return the number of files of the external source in the media library.
	 *
	 * @return int
	 */
	private function count_files(): int {
		return count( $this->run_ability( 'list-files', array( 'source_id' => $this->term_id ) )['files'] );
	}

	/**
	 * The preview changes nothing, the synchronization makes these changes.
	 *
	 * @return void
	 */
	public function test_preview_and_sync(): void {
		$input   = array( 'source_id' => $this->term_id );
		$preview = $this->run_ability( 'preview-sync', $input );
		$this->assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$this->assertTrue( $preview['done'] );
		$this->assertTrue( $preview['complete'] );
		$this->assertSame( array( 2, 0, 0 ), array( $preview['counts']['new'], $preview['counts']['remove'], $preview['counts']['unchanged'] ) );
		$this->assertEqualsCanonicalizing( array( 'one.jpg', 'two.jpg' ), $preview['names']['new'] );
		$this->assertSame( 0, $this->count_files() );

		// make these changes.
		$result = $this->run_ability( 'sync-source', $input );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( 2, $result['synced_count'] );
		$this->assertSame( 2, $this->count_files() );
		$this->assertFalse( get_option( 'eml_sync_running' ) );

		// remove a file.
		unlink( $this->path . 'two.jpg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		$preview = $this->run_ability( 'preview-sync', $input );
		$this->assertSame( array( 0, 1, 1 ), array( $preview['counts']['new'], $preview['counts']['remove'], $preview['counts']['unchanged'] ) );
		$this->assertSame( 2, $this->count_files() );
		$this->run_ability( 'sync-source', $input );
		$this->assertSame( 1, $this->count_files() );
	}

	/**
	 * The preview of a large external source is created in several steps.
	 *
	 * @return void
	 */
	public function test_preview_in_steps(): void {
		// each step has no time left and each page only one file.
		add_filter( 'efml_file_list_page_size', static fn() => 1 );
		add_filter( 'efml_import_run_time_limit', static fn() => 0 );
		$input  = array( 'source_id' => $this->term_id );
		$listed = array();
		do {
			$preview  = $this->run_ability( 'preview-sync', $input );
			$listed[] = $preview['listed'];
		} while ( ! $preview['done'] && count( $listed ) < 10 );
		$this->assertTrue( $preview['done'] );
		$this->assertSame( 1, $listed[0] );
		$this->assertGreaterThan( 1, count( $listed ) );
		$this->assertSame( 2, $preview['listed'] );
		$this->assertSame( 2, $preview['counts']['new'] );
		$this->assertFalse( get_transient( 'efml_ability_preview_' . get_current_user_id() . '_' . $this->term_id ) );

		// the next call starts a new one.
		$this->assertSame( $listed[0], $this->run_ability( 'preview-sync', $input )['listed'] );
	}

	/**
	 * The preview is not possible in these cases.
	 *
	 * @return void
	 */
	public function test_preview_errors(): void {
		$input = array( 'source_id' => $this->term_id );
		$this->assert_error( 'efml_source_not_found', 'preview-sync', array( 'source_id' => 999999 ) );
		update_option( 'eml_sync_preview', 0 );
		$this->assert_error( 'efml_preview_disabled', 'preview-sync', $input );
		update_option( 'eml_sync_preview', 1 );
		update_option( 'eml_sync', 0 );
		foreach ( array( 'preview-sync', 'sync-source', 'set-sync-settings' ) as $name ) {
			$this->assert_error( 'efml_sync_disabled', $name, $input );
		}
	}

	/**
	 * The automatic synchronization is configured.
	 *
	 * @return void
	 */
	public function test_set_sync_settings(): void {
		$input = array( 'source_id' => $this->term_id );
		$sync  = Synchronization::get_instance();
		$this->assert_error( 'efml_missing_settings', 'set-sync-settings', $input );
		$this->assert_error( 'efml_unknown_interval', 'set-sync-settings', $input + array( 'interval' => 'sometimes' ) );
		$this->assert_error( 'efml_unknown_interval', 'set-sync-settings', $input + array( 'interval' => 'eml_disable_check' ) );

		// the interval alone does not enable it.
		$sync->set_state( $this->term_id, 0 );
		$result = $this->run_ability( 'set-sync-settings', $input + array( 'interval' => 'efml_24hourly' ) );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( array( false, 'efml_24hourly', '' ), array( $result['source']['sync_enabled'], $result['source']['sync_interval'], $result['next_run'] ) );
		$this->assertFalse( $sync->get_schedule_by_term_id( $this->term_id ) );

		// enable it twice with this interval.
		foreach ( array( 1, 2 ) as $ignored ) {
			$result = $this->run_ability( 'set-sync-settings', $input + array( 'enabled' => true ) );
			$this->assertTrue( $result['source']['sync_enabled'] );
			$this->assertNotSame( '', $result['next_run'] );
			$this->assertSame( 'efml_24hourly', $sync->get_schedule_by_term_id( $this->term_id )->get_interval() );
			$this->assertSame( 1, $this->count_schedules() );
		}

		// change the interval of the running schedule.
		$result = $this->run_ability( 'set-sync-settings', $input + array( 'interval' => 'efml_hourly' ) );
		$this->assertSame( array( true, 'efml_hourly' ), array( $result['source']['sync_enabled'], $result['source']['sync_interval'] ) );
		$this->assertSame( 'efml_hourly', $sync->get_schedule_by_term_id( $this->term_id )->get_interval() );
		$this->assertSame( 1, $this->count_schedules() );

		// disable it: the interval is kept.
		$result = $this->run_ability( 'set-sync-settings', $input + array( 'enabled' => false ) );
		$this->assertSame( array( false, 'efml_hourly', '' ), array( $result['source']['sync_enabled'], $result['source']['sync_interval'], $result['next_run'] ) );
		$this->assertSame( 0, $this->count_schedules() );
	}

	/**
	 * Return the number of schedules for the external source.
	 *
	 * @return int
	 */
	private function count_schedules(): int {
		$count = 0;
		foreach ( _get_cron_array() as $hooks ) {
			foreach ( $hooks['eml_sync'] ?? array() as $event ) {
				$count += absint( $event['args']['term_id'] ?? 0 ) === $this->term_id ? 1 : 0;
			}
		}
		return $count;
	}

	/**
	 * The connection is tested without saving a file.
	 *
	 * @return void
	 */
	public function test_test_source(): void {
		$input  = array( 'source_id' => $this->term_id );
		$before = glob( $this->path . '*' );
		$time   = filemtime( $this->path );
		$result = $this->run_ability( 'test-source', $input );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( array( $this->term_id, true, '' ), array( $result['source_id'], $result['success'], $result['error'] ) );
		$this->assertGreaterThan( 0, $result['free_space'] );
		$this->assertSame( $before, glob( $this->path . '*' ) );
		clearstatcache();
		$this->assertSame( $time, filemtime( $this->path ) );

		// the directory does not exist anymore.
		rename( $this->path, untrailingslashit( $this->path ) . '-moved' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		$result = $this->run_ability( 'test-source', $input );
		rename( untrailingslashit( $this->path ) . '-moved', $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		$this->assertFalse( $result['success'] );
		$this->assertNotSame( '', $result['error'] );

		// services without the test and unknown external sources.
		$this->assert_error( 'efml_source_not_found', 'test-source', array( 'source_id' => 999999 ) );
		$imgur = Taxonomy::get_instance()->add( 'imgur', 'https://imgur.com/example', array() );
		$this->assert_error( 'efml_connection_test_not_supported', 'test-source', array( 'source_id' => $imgur ) );
	}

	/**
	 * Users without the permission could not use the external source of another user.
	 *
	 * @return void
	 */
	public function test_permissions(): void {
		// a user, with whom it is shared, could import from it, but not change or synchronize it.
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		Source_Sharing::get_instance()->share( $this->term_id, array(), array( $editor ) );
		get_user_by( 'id', $editor )->add_cap( EFML_CAP_NAME );
		get_user_by( 'id', $editor )->add_cap( 'efml_cap_tools_sync' );
		wp_set_current_user( $editor );
		$input = array( 'source_id' => $this->term_id );
		$this->assert_error( 'efml_not_allowed', 'preview-sync', $input );
		$this->assert_error( 'efml_not_allowed', 'set-sync-settings', $input + array( 'enabled' => true ) );
		$this->assert_error( 'efml_not_allowed', 'test-source', $input );
		$this->assert_error( 'ability_invalid_permissions', 'get-source-access', $input );

		// others not at all.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		foreach ( array( 'preview-sync', 'set-sync-settings', 'test-source', 'get-source-access' ) as $name ) {
			$this->assert_error( 'ability_invalid_permissions', $name, $input );
		}
	}
}
