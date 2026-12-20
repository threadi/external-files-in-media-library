<?php
/**
 * Tests for the handlers of requests in the backend (AJAX and actions), with the values of a request.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Queue;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the handlers of requests in the backend.
 */
class RequestHandlers extends externalFilesTests {
	/**
	 * The directory of the external sources.
	 *
	 * @var string
	 */
	private string $directory = '';

	/**
	 * Prepare each test: an administrator and a directory, which is allowed for local external sources.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->directory = trailingslashit( get_temp_dir() ) . 'efml-handlers-' . uniqid() . '/';
		wp_mkdir_p( $this->directory );
		add_filter( 'efml_file_base', array( $this, 'get_directory' ) );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_filter( 'efml_file_base', array( $this, 'get_directory' ) );
		Helper::delete_directory_recursively( $this->directory );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Return the directory of the external sources.
	 *
	 * @return string
	 */
	public function get_directory(): string {
		return $this->directory;
	}

	/**
	 * Return the ID of a new local external source.
	 *
	 * @return int
	 */
	private function add_source(): int {
		$term_id = Taxonomy::get_instance()->add( 'local', 'file://' . $this->directory, array( 'path' => array( 'value' => $this->directory ) ) );
		$this->assertGreaterThan( 0, $term_id );
		return $term_id;
	}

	/**
	 * Test the addition, the change of the name and the deletion of an external source like in the backend.
	 *
	 * @return void
	 */
	public function test_external_source_via_ajax(): void {
		$handlers = Directory_Listing::get_instance();

		// without a valid nonce nothing happens.
		$this->assertSame( '-1', $this->call_ajax( array( $handlers, 'add_archive_via_ajax' ), array( 'type' => 'local' ) )['die'] );

		// add it.
		$result = $this->call_ajax(
			array( $handlers, 'add_archive_via_ajax' ),
			array(
				'nonce'  => wp_create_nonce( 'eml-add-archive-nonce' ),
				'type'   => 'local',
				'url'    => 'file://' . $this->directory,
				'fields' => array( 'path' => array( 'value' => $this->directory ) ),
			)
		);
		$this->assertSame( 'The external source has been saved', $result['json']['detail']['title'] ?? '', $result['output'] );
		$terms = get_terms(
			array(
				'taxonomy'   => Taxonomy::get_instance()->get_name(),
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		$this->assertCount( 1, $terms );
		$term_id = absint( $terms[0] );

		// an unknown service is rejected.
		$result = $this->call_ajax(
			array( $handlers, 'add_archive_via_ajax' ),
			array(
				'nonce' => wp_create_nonce( 'eml-add-archive-nonce' ),
				'type'  => 'efml-unknown',
				'url'   => 'https://example.com/',
			)
		);
		$this->assertSame( 'Error', $result['json']['detail']['title'] ?? '' );
		$this->assertStringContainsString( 'The external source is unknown.', implode( '', $result['json']['detail']['texts'] ?? array() ) );

		// change its name: the special characters are saved as entities, like filter_input() returns them.
		$result = $this->call_ajax(
			array( $handlers, 'save_new_listing_name_via_ajax' ),
			array(
				'nonce'   => wp_create_nonce( 'efml-change-term-name' ),
				'term_id' => $term_id,
				'name'    => 'My <source>',
			)
		);
		$this->assertSame( 'Name has been changed', $result['json']['detail']['title'] ?? '' );
		$this->assertSame( 'My &lt;source&gt;', get_term( $term_id )->name );

		// without a name it is not changed.
		$result = $this->call_ajax(
			array( $handlers, 'save_new_listing_name_via_ajax' ),
			array(
				'nonce'   => wp_create_nonce( 'efml-change-term-name' ),
				'term_id' => $term_id,
			)
		);
		$this->assertSame( 'Error', $result['json']['detail']['title'] ?? '' );

		// delete it.
		$result = $this->call_ajax(
			array( $handlers, 'delete_archive_via_ajax' ),
			array(
				'nonce'   => wp_create_nonce( 'eml-delete-archive-nonce' ),
				'term_id' => $term_id,
			)
		);
		$this->assertSame( 'The external source has been deleted', $result['json']['detail']['title'] ?? '', $result['output'] );
		$this->assertNull( get_term( $term_id ) );

		// without an ID nothing is deleted.
		$result = $this->call_ajax( array( $handlers, 'delete_archive_via_ajax' ), array( 'nonce' => wp_create_nonce( 'eml-delete-archive-nonce' ) ) );
		$this->assertStringContainsString( 'No entry given.', implode( '', $result['json']['detail']['texts'] ?? array() ) );
	}

	/**
	 * Test that the external source of another user could not be changed or deleted by an editor.
	 *
	 * @return void
	 */
	public function test_external_source_of_another_user(): void {
		$term_id = $this->add_source();
		update_term_meta( $term_id, 'user_id', get_current_user_id() );
		update_option( 'eml_directory_listing_hide_not_own_archives', 1 );

		// an editor sees only its own external sources.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		if ( Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term_id ) ) {
			$this->markTestSkipped( 'Editors are allowed to use the external sources of other users with this configuration.' );
		}
		$result = $this->call_ajax(
			array( Directory_Listing::get_instance(), 'delete_archive_via_ajax' ),
			array(
				'nonce'   => wp_create_nonce( 'eml-delete-archive-nonce' ),
				'term_id' => $term_id,
			)
		);
		$this->assertInstanceOf( \WP_Term::class, get_term( $term_id ) );
		$this->assertNotSame( 'The external source has been deleted', $result['json']['detail']['title'] ?? '' );
	}

	/**
	 * Test the change of the export state of an external source like in the list of external sources.
	 *
	 * @return void
	 */
	public function test_export_state_via_ajax(): void {
		$term_id = $this->add_source();

		// enable it.
		$result = $this->call_ajax(
			array( Export::get_instance(), 'export_state_change_via_ajax' ),
			array(
				'nonce'   => wp_create_nonce( 'efml-export-state-nonce' ),
				'term_id' => $term_id,
				'state'   => 1,
			)
		);
		$this->assertTrue( $result['json']['success'] ?? false, $result['output'] );
		$this->assertNotEmpty( get_term_meta( $term_id, 'efml_export', true ) );

		// disable it.
		$this->call_ajax(
			array( Export::get_instance(), 'export_state_change_via_ajax' ),
			array(
				'nonce'   => wp_create_nonce( 'efml-export-state-nonce' ),
				'term_id' => $term_id,
				'state'   => 0,
			)
		);
		$this->assertEmpty( get_term_meta( $term_id, 'efml_export', true ) );

		// without an external source it fails.
		$result = $this->call_ajax( array( Export::get_instance(), 'export_state_change_via_ajax' ), array( 'nonce' => wp_create_nonce( 'efml-export-state-nonce' ) ) );
		$this->assertFalse( $result['json']['success'] ?? true );

		// a user without the capability could not change it.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$result = $this->call_ajax(
			array( Export::get_instance(), 'export_state_change_via_ajax' ),
			array(
				'nonce'   => wp_create_nonce( 'efml-export-state-nonce' ),
				'term_id' => $term_id,
				'state'   => 1,
			)
		);
		$this->assertFalse( $result['json']['success'] ?? true );
		$this->assertEmpty( get_term_meta( $term_id, 'efml_export', true ) );
	}

	/**
	 * Test the change of the state of the synchronization of an external source like in the list of external sources.
	 *
	 * @return void
	 */
	public function test_sync_state_via_ajax(): void {
		$term_id = $this->add_source();
		update_option( 'eml_sync', 1 );
		Synchronization::get_instance()->init();

		$result = $this->call_ajax(
			array( Synchronization::get_instance(), 'sync_state_change_via_ajax' ),
			array(
				'nonce'   => wp_create_nonce( 'efml-sync-state-nonce' ),
				'term_id' => $term_id,
				'state'   => 1,
			)
		);
		$this->assertTrue( $result['json']['success'] ?? false, $result['output'] );
		$this->assertSame( 1, absint( get_term_meta( $term_id, 'sync', true ) ) );

		$this->call_ajax(
			array( Synchronization::get_instance(), 'sync_state_change_via_ajax' ),
			array(
				'nonce'   => wp_create_nonce( 'efml-sync-state-nonce' ),
				'term_id' => $term_id,
				'state'   => 0,
			)
		);
		$this->assertSame( 0, absint( get_term_meta( $term_id, 'sync', true ) ) );

		// without an external source it fails.
		$result = $this->call_ajax( array( Synchronization::get_instance(), 'sync_state_change_via_ajax' ), array( 'nonce' => wp_create_nonce( 'efml-sync-state-nonce' ) ) );
		$this->assertFalse( $result['json']['success'] ?? true );
	}

	/**
	 * Test the checks of the AJAX handlers of the synchronization: they fail without a known service or without an
	 * external source.
	 *
	 * @return void
	 */
	public function test_sync_handlers_check_their_values(): void {
		update_option( 'eml_sync', 1 );
		Synchronization::get_instance()->init();

		foreach ( array( 'sync_via_ajax' => 'efml-sync-nonce', 'delete_synced_via_ajax' => 'efml-deleted-synced-nonce' ) as $handler => $nonce ) {
			// without a service.
			$result = $this->call_ajax( array( Synchronization::get_instance(), $handler ), array( 'nonce' => wp_create_nonce( $nonce ) ) );
			$this->assertFalse( $result['json']['success'] ?? true, $handler );

			// with an unknown service.
			$result = $this->call_ajax(
				array( Synchronization::get_instance(), $handler ),
				array(
					'nonce'  => wp_create_nonce( $nonce ),
					'method' => 'efml-unknown',
					'term'   => 1,
				)
			);
			$this->assertFalse( $result['json']['success'] ?? true, $handler );

			// without an external source.
			$result = $this->call_ajax(
				array( Synchronization::get_instance(), $handler ),
				array(
					'nonce'  => wp_create_nonce( $nonce ),
					'method' => 'ftp',
				)
			);
			$this->assertFalse( $result['json']['success'] ?? true, $handler );
		}
	}

	/**
	 * Test the deletion of a single entry and the clearing of the queue like via the links in the backend.
	 *
	 * @return void
	 */
	public function test_queue_actions_via_request(): void {
		$queue = Queue::get_instance();
		$queue->clear();
		$this->assertTrue( $queue->add( 'https://example.com/efml-queue-1.pdf', array() ) );
		$this->assertTrue( $queue->add( 'https://example.com/efml-queue-2.pdf', array() ) );
		$entries = $queue->get_urls();
		$this->assertCount( 2, $entries );

		// without a valid nonce nothing happens.
		$result = $this->call_request( array( $queue, 'delete_entry_by_request' ), array( 'id' => $entries[0]['id'] ) );
		$this->assertNull( $result['redirect'] );
		$this->assertCount( 2, $queue->get_urls() );

		// delete one entry.
		$result = $this->call_request(
			array( $queue, 'delete_entry_by_request' ),
			array(
				'nonce' => wp_create_nonce( 'eml-queue-delete-entry' ),
				'id'    => $entries[0]['id'],
			)
		);
		$this->assertNotNull( $result['redirect'] );
		$this->assertCount( 1, $queue->get_urls() );

		// clear the queue.
		$result = $this->call_request( array( $queue, 'clear_by_request' ), array( 'nonce' => wp_create_nonce( 'eml-queue-clear' ) ) );
		$this->assertNotNull( $result['redirect'] );
		$this->assertCount( 0, $queue->get_urls() );
	}

	/**
	 * Test that the roles of the settings for external sources get their capabilities, also if the settings are saved
	 * with their default values (new installation) and during the update of an existing installation.
	 *
	 * @return void
	 */
	public function test_default_roles_get_capabilities_of_sources(): void {
		$role = get_role( 'administrator' );

		// a new installation saves the default value.
		$role->remove_cap( EFML_CAP_NAME . '_delete' );
		delete_option( 'eml_sources_delete' );
		$checked = get_option( \ExternalFilesInMediaLibrary\Plugin\Settings::DEFAULTS_OPTION );
		if ( is_array( $checked ) ) {
			unset( $checked['eml_sources_delete'] );
			update_option( \ExternalFilesInMediaLibrary\Plugin\Settings::DEFAULTS_OPTION, $checked );
		}
		\ExternalFilesInMediaLibrary\Plugin\Settings::get_instance()->save_missing_defaults();
		$this->assertTrue( get_role( 'administrator' )->has_cap( EFML_CAP_NAME . '_delete' ) );

		// the update gives the capabilities of the saved settings.
		get_role( 'administrator' )->remove_cap( EFML_CAP_NAME . '_delete' );
		$method = new \ReflectionMethod( \ExternalFilesInMediaLibrary\Plugin\Update::class, 'version620' );
		$method->invoke( \ExternalFilesInMediaLibrary\Plugin\Update::get_instance() );
		$this->assertTrue( get_role( 'administrator' )->has_cap( EFML_CAP_NAME . '_delete' ) );

		// so an administrator could delete an external source (e.g. via "Undo" after adding it).
		$term_id = $this->add_source();
		$result  = $this->call_ajax(
			array( Directory_Listing::get_instance(), 'delete_archive_via_ajax' ),
			array(
				'nonce'   => wp_create_nonce( 'eml-delete-archive-nonce' ),
				'term_id' => $term_id,
			)
		);
		$this->assertSame( 'The external source has been deleted', $result['json']['detail']['title'] ?? '', $result['output'] );
	}
}
