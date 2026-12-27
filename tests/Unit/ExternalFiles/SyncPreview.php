<?php
/**
 * Tests for the preview of synchronizations.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs;
use ExternalFilesInMediaLibrary\ExternalFiles\Sync_Preview;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use ExternalFilesInMediaLibrary\Plugin\Update;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\SynchronizationTrait;

/**
 * Object to test the preview of synchronizations.
 */
class SyncPreview extends externalFilesTests {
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
	 * Create an external source with 3 files and synchronize it.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->enable_synchronization();
		// use our service, as local directories could not be synchronized in the backend otherwise.
		add_filter(
			'efml_directory_listing_objects',
			static function (): array {
				return array( self::get_local_service_with_sync() );
			},
			200
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->path = trailingslashit( (string) realpath( get_temp_dir() ) ) . 'efml-preview-' . uniqid() . '/';
		mkdir( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		$this->add_file( 'keep.jpg', 'example-red.jpg' );
		$this->add_file( 'change.jpg', 'example-green.jpg' );
		$this->add_file( 'remove.png', 'example-blue.png' );
		$this->term_id = Taxonomy::get_instance()->add( 'local', 'file://' . $this->path, array( 'path' => array( 'value' => $this->path ) ) );
		$this->run_sync( 'cron', 'file://' . $this->path, $this->term_id );
		$this->assertSame( array( 'change.jpg', 'keep.jpg', 'remove.png' ), $this->get_names() );
	}

	/**
	 * Remove the files.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		array_map( 'unlink', (array) glob( $this->path . '*' ) );
		rmdir( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		parent::tear_down();
	}

	/**
	 * Add a file to the external source.
	 *
	 * @param string $name   The name.
	 * @param string $source The name of the test file.
	 * @param int    $age    The age of the file in seconds.
	 *
	 * @return void
	 */
	private function add_file( string $name, string $source, int $age = DAY_IN_SECONDS ): void {
		copy( trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Data/ftp/' . $source, $this->path . $name );
		touch( $this->path . $name, time() - $age ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch
		clearstatcache();
	}

	/**
	 * Change the external source: 1 new, 1 changed, 1 removed, 1 not allowed and 1 unchanged file.
	 *
	 * @return void
	 */
	private function change_source(): void {
		$this->add_file( 'new.jpg', 'example-red.jpg' );
		$this->add_file( 'change.jpg', 'example-red.jpg', HOUR_IN_SECONDS );
		unlink( $this->path . 'remove.png' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		$this->add_file( 'program.exe', 'example-red.jpg' );
	}

	/**
	 * Return the names of the files of the external source in the media library.
	 *
	 * @return array<int,string>
	 */
	private function get_names(): array {
		$names = array();
		foreach ( Synchronization::get_instance()->get_files_for_cleanup( $this->term_id ) as $attachment_id ) {
			$names[] = wp_basename( (string) get_post_meta( $attachment_id, EFML_POST_META_URL, true ) );
		}
		sort( $names );
		return $names;
	}

	/**
	 * Return the external file with the given name.
	 *
	 * @param string $name The name.
	 *
	 * @return int
	 */
	private function get_file_id( string $name ): int {
		$file = Files::get_instance()->get_file_by_url( 'file://' . $this->path . $name );
		return $file ? $file->get_id() : 0;
	}

	/**
	 * Call the AJAX handler.
	 *
	 * @param callable            $handler The handler.
	 * @param array<string,mixed> $data    Additional data.
	 *
	 * @return array<string,mixed>
	 */
	private function request( callable $handler, array $data = array() ): array {
		$result = @$this->call_ajax( // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$handler,
			array_merge(
				array(
					'nonce'  => wp_create_nonce( 'efml-sync-nonce' ),
					'method' => 'local',
					'term'   => $this->term_id,
				),
				$data
			)
		);
		$this->assertIsArray( $result['json'], 'Unexpected answer: ' . $result['output'] );
		return $result['json'];
	}

	/**
	 * Load the preview like the backend and return the counts.
	 *
	 * @return array<string,int>
	 */
	private function load_preview(): array {
		$answer = $this->request( array( Sync_Preview::get_instance(), 'send_preview' ) );
		$this->assertTrue( $answer['success'] );
		$this->assertArrayHasKey( 'dialog', $answer['data'] );
		return get_transient( Sync_Preview::TRANSIENT . get_current_user_id() )['counts'];
	}

	/**
	 * Synchronize only the given changes.
	 *
	 * @param array<int,string> $changes The changes.
	 *
	 * @return array<string,mixed>
	 */
	private function sync_changes( array $changes ): array {
		return $this->request( array( Synchronization::get_instance(), 'sync_via_ajax' ), array( 'changes' => $changes ) );
	}

	/**
	 * The requests of the preview are registered together with the synchronization.
	 *
	 * @return void
	 */
	public function test_requests_are_registered(): void {
		$this->assertNotFalse( has_action( 'wp_ajax_efml_get_sync_preview' ) );
		$this->assertNotFalse( has_action( 'wp_ajax_efml_set_sync_preview' ) );
	}

	/**
	 * The preview counts each kind of change and does not change anything.
	 *
	 * @return void
	 */
	public function test_preview(): void {
		$this->change_source();
		$change_id = $this->get_file_id( 'change.jpg' );
		$before    = get_post_meta( $change_id );

		$answer = $this->request( array( Sync_Preview::get_instance(), 'send_preview' ) );
		$dialog = $answer['data']['dialog']['detail'];
		$html   = implode( '', $dialog['texts'] );
		$this->assertStringContainsString( 'Add 1 new file<', $html );
		$this->assertStringContainsString( 'Update 1 changed file<', $html );
		$this->assertStringContainsString( 'Remove 1 file,', $html );
		$this->assertStringContainsString( '1 file cannot be processed.', $html );
		$this->assertStringContainsString( 'program.exe: This file type is not allowed.', $html );
		$this->assertStringContainsString( '1 file remains unchanged.', $html );
		$this->assertSame( array( 'Synchronize', 'Cancel', 'Disable preview' ), array_column( $dialog['buttons'], 'text' ) );
		$this->assertSame( array( 'efml-sync-start', 'primary' ), array( $dialog['buttons'][0]['className'], $dialog['buttons'][0]['variant'] ) );
		$this->assertSame( 'efml_sync_update_button', $dialog['callback'] );

		// nothing has been changed.
		$this->assertSame( array( 'change.jpg', 'keep.jpg', 'remove.png' ), $this->get_names() );
		$this->assertSame( $before, get_post_meta( $change_id ) );
		$this->assertFalse( has_filter( 'efml_external_file_infos', array( \ExternalFilesInMediaLibrary\ExternalFiles\Export::get_instance(), 'prevent_sync_of_exported_file' ) ) );
	}

	/**
	 * Data provider: the chosen changes and the resulting files.
	 *
	 * @return array<string,array<int,mixed>>
	 */
	public function provide_changes(): array {
		return array(
			'all'         => array( array( 'new', 'update', 'remove' ), array( 'change.jpg', 'keep.jpg', 'new.jpg' ), true ),
			'only new'    => array( array( 'new' ), array( 'change.jpg', 'keep.jpg', 'new.jpg', 'remove.png' ), false ),
			'only update' => array( array( 'update' ), array( 'change.jpg', 'keep.jpg', 'remove.png' ), true ),
			'only remove' => array( array( 'remove' ), array( 'change.jpg', 'keep.jpg' ), false ),
		);
	}

	/**
	 * Only the chosen changes are made and the others are shown again by the next preview.
	 *
	 * @dataProvider provide_changes
	 *
	 * @param array<int,string> $changes The chosen changes.
	 * @param array<int,string> $names   The expected files.
	 * @param bool              $updated Whether the changed file is updated.
	 *
	 * @return void
	 */
	public function test_chosen_changes( array $changes, array $names, bool $updated ): void {
		$this->change_source();
		$keep_id   = $this->get_file_id( 'keep.jpg' );
		$change_id = $this->get_file_id( 'change.jpg' );
		$state     = get_post_meta( $change_id, Sync_Preview::STATE_META, true );
		$this->assertNotEmpty( $state );

		$loaded = array();
		add_action(
			'efml_before_file_save',
			static function ( array $file_data ) use ( &$loaded ): void {
				$loaded[] = wp_basename( $file_data['url'] );
			}
		);

		$this->load_preview();
		$this->assertTrue( $this->sync_changes( $changes )['success'] );

		$this->assertSame( $names, $this->get_names() );
		$this->assertSame( $keep_id, $this->get_file_id( 'keep.jpg' ) );
		$this->assertSame( $change_id, $this->get_file_id( 'change.jpg' ) );
		$this->assertNotContains( 'keep.jpg', $loaded );
		$this->assertSame( $updated, in_array( 'change.jpg', $loaded, true ) );
		$this->assertSame( $updated, get_post_meta( $change_id, Sync_Preview::STATE_META, true ) !== $state );
		$this->assertSame( '', get_term_meta( $this->term_id, Sync_Preview::SELECTION_META, true ) );

		// the next preview shows only the changes, which have not been made.
		$counts = $this->load_preview();
		$this->assertSame( in_array( 'new', $changes, true ) ? 0 : 1, $counts['new'] );
		$this->assertSame( $updated ? 0 : 1, $counts['update'] );
		$this->assertSame( in_array( 'remove', $changes, true ) ? 0 : 1, $counts['remove'] );
	}

	/**
	 * Files, which vanished after the preview, are kept, as the user has not seen them.
	 *
	 * @return void
	 */
	public function test_remove_only_files_of_the_preview(): void {
		$this->change_source();
		$this->load_preview();
		unlink( $this->path . 'keep.jpg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		$this->sync_changes( array( 'remove' ) );
		$this->assertSame( array( 'change.jpg', 'keep.jpg' ), $this->get_names() );
	}

	/**
	 * Files of the preview, which exist again during the synchronization, are kept.
	 *
	 * @return void
	 */
	public function test_file_exists_again(): void {
		$this->change_source();
		$this->load_preview();
		$this->add_file( 'remove.png', 'example-blue.png' );
		$this->sync_changes( array( 'remove' ) );
		$this->assertSame( array( 'change.jpg', 'keep.jpg', 'remove.png' ), $this->get_names() );
	}

	/**
	 * Without a preview nothing is synchronized, if changes are given: all changes would be made otherwise.
	 *
	 * @return void
	 */
	public function test_sync_with_changes_needs_a_preview(): void {
		$this->change_source();
		$this->assertFalse( $this->sync_changes( array( 'new' ) )['success'] );
		$this->load_preview();
		$this->assertFalse( $this->sync_changes( array( 'unknown' ) )['success'] );
		$this->assertSame( array( 'change.jpg', 'keep.jpg', 'remove.png' ), $this->get_names() );
	}

	/**
	 * The automatic synchronization makes all changes, also after a selection has been left by an aborted request.
	 *
	 * @return void
	 */
	public function test_automatic_synchronization_makes_all_changes(): void {
		$this->change_source();
		update_term_meta( $this->term_id, Sync_Preview::SELECTION_META, array( 'changes' => array( 'new' ), 'remove' => array() ) );
		$this->run_sync( 'cron', 'file://' . $this->path, $this->term_id );
		$this->assertSame( array( 'change.jpg', 'keep.jpg', 'new.jpg' ), $this->get_names() );
		$this->assertSame( 2, $this->load_preview()['unchanged'] - 1 );
	}

	/**
	 * The chosen changes are also used, if synchronizations should not run in the background.
	 *
	 * @return void
	 */
	public function test_without_background(): void {
		update_option( 'eml_sync_without_background', 1 );
		$this->change_source();
		$this->load_preview();
		$this->sync_changes( array( 'new' ) );
		$this->assertSame( array( 'change.jpg', 'keep.jpg', 'new.jpg', 'remove.png' ), $this->get_names() );
	}

	/**
	 * Without background the dialog continues the synchronization with several requests, so none runs into a timeout.
	 *
	 * @return void
	 */
	public function test_dialog_continues_synchronization(): void {
		update_option( 'eml_sync_without_background', 1 );
		$this->change_source();
		$this->load_preview();

		// each request has only time for a single step.
		$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
		add_filter( 'efml_import_run_time_limit', '__return_zero' );
		add_action(
			'efml_after_file_save',
			static function (): void {
				usleep( 20000 );
			}
		);
		$runs_obj = Import_Runs::get_instance();
		$handler  = array( Synchronization::get_instance(), 'sync_via_ajax' );
		$answer   = $this->request( $handler, array( 'changes' => array( 'new', 'update', 'remove' ), 'in_parts' => 1 ) );
		$this->assertTrue( $answer['data']['continue'] );
		$this->assertTrue( $runs_obj->is_sync_continued_by_dialog( $this->term_id ) );

		// it is not processed in the background and not started again meanwhile.
		$runs_obj->process();
		$this->assertTrue( $runs_obj->is_sync_continued_by_dialog( $this->term_id ) );
		$this->assertNotSame( '', Synchronization::get_instance()->get_running_problem( $this->term_id ) );

		// use the usual time for the following requests.
		remove_filter( 'efml_import_run_time_limit', '__return_zero' );
		$count = 0;
		do {
			$_SERVER['REQUEST_TIME_FLOAT'] = microtime( true );
			$answer                        = $this->request( $handler, array( 'continue' => 1 ) );
			++$count;
		} while ( ! empty( $answer['data']['continue'] ) && $count < 10 );
		$this->assertLessThan( 10, $count );
		$this->assertTrue( $answer['success'] );
		$this->assertSame( array( 'change.jpg', 'keep.jpg', 'new.jpg' ), $this->get_names() );
		$this->assertSame( '', get_term_meta( $this->term_id, Sync_Preview::SELECTION_META, true ) );
		$this->assertSame( '', Synchronization::get_instance()->get_running_problem( $this->term_id ) );

		// a further request does nothing.
		$this->assertTrue( $this->request( $handler, array( 'continue' => 1 ) )['success'] );
	}

	/**
	 * Unchanged files are loaded again, if chosen.
	 *
	 * @return void
	 */
	public function test_load_unchanged_files_again(): void {
		$count = 0;
		add_action(
			'efml_before_file_save',
			static function () use ( &$count ): void {
				++$count;
			}
		);
		$this->assertSame( 3, $this->load_preview()['unchanged'] );
		$this->sync_changes( array( 'unchanged' ) );
		$this->assertSame( 3, $count );
		$this->assertCount( 3, $this->get_names() );
	}

	/**
	 * Files, which have been synchronized before version 7.0.0, are compared by their size and time.
	 *
	 * @return void
	 */
	public function test_files_without_state(): void {
		foreach ( array( 'keep.jpg', 'change.jpg', 'remove.png' ) as $name ) {
			delete_post_meta( $this->get_file_id( $name ), Sync_Preview::STATE_META );
		}
		$this->assertSame( 3, $this->load_preview()['unchanged'] );

		// change only the time.
		touch( $this->path . 'keep.jpg', time() + HOUR_IN_SECONDS ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch
		clearstatcache();
		$this->assertSame( 1, $this->load_preview()['update'] );
	}

	/**
	 * No files are removed, if this is disabled or the external source is empty.
	 *
	 * @return void
	 */
	public function test_nothing_to_remove(): void {
		update_option( 'eml_sync_delete_unused_files_after_sync', 0 );
		$this->change_source();
		$this->assertSame( 0, $this->load_preview()['remove'] );

		update_option( 'eml_sync_delete_unused_files_after_sync', 1 );
		array_map( 'unlink', (array) glob( $this->path . '*' ) );
		$this->assertSame( 0, $this->load_preview()['remove'] );
	}

	/**
	 * The limits for the synchronization are used: files outside of them are not added, existing ones are removed.
	 *
	 * @return void
	 */
	public function test_limits(): void {
		$this->add_file( 'new.png', 'example-blue.png' );
		update_term_meta( $this->term_id, 'eml_sync_file_types', array( 'image/jpeg' ) );
		update_option( 'eml_sync_extensions', array( 'sync_by_file_type' ) );
		\ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Sync_By_File_Type::get_instance()->init();
		$counts = $this->load_preview();
		$this->assertSame( 0, $counts['new'] );
		$this->assertSame( 2, $counts['unchanged'] );
		$this->assertSame( 1, $counts['remove'] );
	}

	/**
	 * Large external sources are compared in several requests.
	 *
	 * @return void
	 */
	public function test_several_requests(): void {
		$this->change_source();
		$preview_obj = Sync_Preview::get_instance();
		$preview     = $preview_obj->create_preview( $this->term_id, array(), microtime( true ) + 10 );
		$this->assertTrue( $preview['done'] );

		// use pages with one file.
		$add_pages = static function (): int {
			return 1;
		};
		add_filter( 'efml_file_list_page_size', $add_pages );
		$parts   = 0;
		$preview = array();
		do {
			$preview = $preview_obj->create_preview( $this->term_id, $preview, 0.0 );
			++$parts;
		} while ( ! $preview['done'] && $parts < 20 );
		$this->assertSame( array( 1, 1, 1, 1, 1 ), array_values( $preview['counts'] ) );
	}

	/**
	 * The dialogs depend on the global setting, the permission and the setting of the user.
	 *
	 * @return void
	 */
	public function test_settings(): void {
		$get_action = function (): string {
			return (string) wp_json_encode( Synchronization::get_instance()->get_sync_now_dialog( self::get_local_service_with_sync(), $this->term_id ) );
		};
		$this->assertStringContainsString( 'efml_sync_load_preview', $get_action() );

		// the user hides it and shows it again.
		$answer = $this->request( array( Sync_Preview::get_instance(), 'save_user_setting' ), array( 'hide' => 1 ) );
		$this->assertStringContainsString( 'Enable preview', (string) wp_json_encode( $answer ) );
		$this->assertStringContainsString( 'efml_sync_from_directory', $get_action() );
		$this->assertSame( '1', get_user_meta( get_current_user_id(), Sync_Preview::USER_META, true ) );
		$answer = $this->request( array( Sync_Preview::get_instance(), 'save_user_setting' ), array( 'hide' => 0 ) );
		$this->assertStringContainsString( 'efml_sync_load_preview', (string) wp_json_encode( $answer ) );
		$this->assertStringContainsString( 'efml_sync_load_preview', $get_action() );

		// it is part of the profile.
		$this->assertArrayHasKey( Sync_Preview::USER_SETTING, apply_filters( 'efml_user_settings', array() ) );

		// it is disabled for all.
		update_option( Sync_Preview::OPTION, 0 );
		$this->assertStringNotContainsString( 'preview', $get_action() );
		$this->assertArrayNotHasKey( Sync_Preview::USER_SETTING, apply_filters( 'efml_user_settings', array() ) );
		$this->assertFalse( $this->request( array( Sync_Preview::get_instance(), 'send_preview' ) )['success'] );
		update_option( Sync_Preview::OPTION, 1 );

		// the role is not allowed to use it, but to synchronize.
		$user = self::factory()->user->create_and_get( array( 'role' => 'author' ) );
		$user->add_cap( 'efml_cap_tools_sync' );
		wp_set_current_user( $user->ID );
		$this->assertStringNotContainsString( 'preview', $get_action() );
		$user->add_cap( 'efml_cap_tools_sync_preview' );
		wp_set_current_user( 0 );
		wp_set_current_user( $user->ID );
		$this->assertStringContainsString( 'efml_sync_load_preview', $get_action() );
	}

	/**
	 * The setting is enabled by default and the update adds the capability.
	 *
	 * @return void
	 */
	public function test_defaults(): void {
		$setting = Settings::get_instance()->get_settings_obj()->get_setting( Sync_Preview::OPTION );
		if ( $setting ) {
			$this->assertSame( 1, $setting->get_default() );
		}

		get_role( 'editor' )->remove_cap( 'efml_cap_tools_sync_preview' );
		get_role( 'administrator' )->remove_cap( 'efml_cap_tools_sync_preview' );
		Update::get_instance()->add_sync_preview_capability();
		$this->assertTrue( get_role( 'editor' )->has_cap( 'efml_cap_tools_sync_preview' ) );
		$this->assertTrue( get_role( 'administrator' )->has_cap( 'efml_cap_tools_sync_preview' ) );
		$this->assertFalse( get_role( 'author' )->has_cap( 'efml_cap_tools_sync_preview' ) );
	}

	/**
	 * Test that the dialog tells about a failed synchronization instead of a success.
	 *
	 * @return void
	 */
	public function test_failed_synchronization_is_shown(): void {
		$handler = array( Synchronization::get_instance(), 'sync_via_ajax' );

		// a successful synchronization does not return its own dialog.
		$answer = $this->request( $handler );
		$this->assertTrue( $answer['success'] );
		$this->assertArrayNotHasKey( 'data', $answer );

		// the directory does not contain any file anymore.
		$backup = rtrim( $this->path, '/' ) . '-backup';
		rename( $this->path, $backup ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		mkdir( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		try {
			$empty = $this->request( $handler );

			// the directory does not exist anymore.
			rmdir( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			$missing = $this->request( $handler );
		} finally {
			if ( is_dir( $this->path ) ) {
				rmdir( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			}
			rename( $backup, $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		}
		$this->assertFalse( $empty['success'] );
		$this->assertSame( 'Synchronization failed', $empty['data']['dialog']['detail']['title'] );
		$this->assertStringContainsString( 'no files were found anymore', $empty['data']['dialog']['detail']['texts'][0] );
		$this->assertFalse( $missing['success'] );
		$this->assertStringContainsString( 'could not be read', $missing['data']['dialog']['detail']['texts'][0] );
		$this->assertContains( 'Open log', array_column( $missing['data']['dialog']['detail']['buttons'], 'text' ) );

		// the problem is forgotten with the next successful synchronization.
		$this->assertTrue( $this->request( $handler )['success'] );
		$this->assertSame( '', get_term_meta( $this->term_id, Synchronization::FAILURE_META, true ) );
	}
}
