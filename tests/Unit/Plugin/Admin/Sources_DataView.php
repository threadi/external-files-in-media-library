<?php
/**
 * Tests for the data of the external sources in their DataView.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin\Admin;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the class ExternalFilesInMediaLibrary\Plugin\Admin\Sources_DataView.
 */
class Sources_DataView extends externalFilesTests {
	/**
	 * Prepare the test environment.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( 'eml_export', 1 );
		update_option( 'eml_sync', 1 );
		\ExternalFilesInMediaLibrary\Services\Local::get_instance()->init();
		\ExternalFilesInMediaLibrary\Services\Ftp::get_instance()->init();
	}

	/**
	 * Test the state of the synchronization.
	 *
	 * @return void
	 */
	public function test_synchronization(): void {
		$ftp = Taxonomy::get_instance()->add( 'ftp', 'ftp://example.com/dataview/', array() );
		update_term_meta( $ftp, 'sync', 0 );
		$cell = Synchronization::get_instance()->get_dataview_cell( $ftp );
		$this->assertSame( 'off', $cell['value'] );
		$this->assertSame( 'efml_get_sync_config_dialog', $cell['state']['request']['action'] );
		$this->assertFalse( $cell['actions']['synchronize']['disabled'] );
		$this->assertNotEmpty( $cell['actions']['synchronize']['dialog'] );

		update_term_meta( $ftp, 'sync', 1 );
		update_term_meta( $ftp, 'interval', 'daily' );
		$cell = Synchronization::get_instance()->get_dataview_cell( $ftp );
		$this->assertSame( 'on', $cell['value'] );
		$this->assertSame( wp_get_schedules()['daily']['display'], $cell['state']['label'] );

		// a local directory could not be synchronized.
		$local = Taxonomy::get_instance()->add( 'local', 'file:///dataview/', array() );
		$cell  = Synchronization::get_instance()->get_dataview_cell( $local );
		$this->assertSame( 'unavailable', $cell['value'] );
		$this->assertNotEmpty( $cell['hint']['dialog'] );
		$this->assertArrayNotHasKey( 'state', $cell );
		$this->assertTrue( $cell['actions']['synchronize']['disabled'] );

		// nothing could be changed, if the synchronization is disabled, but there is a hint.
		update_option( 'eml_sync', 0 );
		$cell = Synchronization::get_instance()->get_dataview_cell( $ftp );
		$this->assertArrayNotHasKey( 'state', $cell );
		$this->assertNotEmpty( $cell['hint']['dialog'] );
		$this->assertTrue( $cell['actions']['synchronize']['disabled'] );
	}

	/**
	 * Test the state of the export: a hint is shown without URL.
	 *
	 * @return void
	 */
	public function test_export(): void {
		$local = Taxonomy::get_instance()->add( 'local', 'file:///dataview-export/', array() );
		$this->assertNotEmpty( Export::get_instance()->get_dataview_cell( $local )['text'] );
		update_term_meta( $local, 'efml_export_url', 'https://example.com/export/' );
		$cell = Export::get_instance()->get_dataview_cell( $local );
		$this->assertArrayNotHasKey( 'text', $cell );
		$this->assertSame( 'off', $cell['value'] );
		$this->assertSame( 'efml_get_export_config_dialog', $cell['state']['request']['action'] );

		// an enabled export to an unknown service shows a warning and could be disabled.
		$unknown = Taxonomy::get_instance()->add( 'unavailable', 'https://example.com/dataview/', array() );
		update_term_meta( $unknown, 'efml_export', 1 );
		$cell = Export::get_instance()->get_dataview_cell( $unknown );
		$this->assertSame( 'on', $cell['value'] );
		$this->assertStringContainsString( 'efml_export_disable(' . $unknown . ')', $cell['state']['dialog']['buttons'][0]['action'] );
		$this->assertNotEmpty( $cell['warning'] );

		// there is a hint, if the export is disabled.
		update_option( 'eml_export', 0 );
		$this->assertNotEmpty( Export::get_instance()->get_dataview_cell( $local )['hint']['dialog'] );
	}

	/**
	 * Test the actions: the settings are always available, the name replaces the link to open it, files are deleted via a single action.
	 *
	 * @return void
	 */
	public function test_actions(): void {
		$object = \ExternalFilesInMediaLibrary\Plugin\Admin\Sources_DataView::get_instance();
		$ftp    = Taxonomy::get_instance()->add( 'ftp', 'ftp://example.com/dataview-actions/', array() );
		$cell   = array(
			'html'  => '',
			'value' => '',
		);
		$item   = array(
			'url'     => 'https://example.com/',
			'cells'   => array(
				'type'              => $cell,
				'synchronization'   => $cell,
				'synced_files'      => $cell,
				'efml_export'       => $cell,
				'efml_export_files' => $cell,
			),
			'actions' => array(
				'connect' => array( 'label' => 'Open now' ),
				'rename'  => array( 'label' => 'Rename' ),
				'other'   => array( 'label' => 'Other plugin' ),
			),
		);

		// without any files.
		$actions = $object->change_item( $item, get_term( $ftp ) )['actions'];
		$this->assertArrayNotHasKey( 'connect', $actions );
		$this->assertArrayNotHasKey( 'delete_files', $actions );
		$this->assertArrayNotHasKey( 'position', $actions['other'] );
		$this->assertTrue( $actions['synchronize']['primary'] );
		$this->assertSame( 'efml_get_export_config_dialog', $actions['efml_export_settings']['request']['action'] );
		$this->assertSame( 'efml_get_sync_config_dialog', $actions['synchronization_settings']['request']['action'] );
		$this->assertLessThan( $actions['rename']['position'], $actions['synchronize']['position'] );

		// the name is not a link, if there is no URL.
		$this->assertArrayHasKey( 'connect', $object->change_item( array_merge( $item, array( 'url' => '' ) ), get_term( $ftp ) )['actions'] );

		// with exported files only: use their dialog.
		$exported = Taxonomy::get_instance()->add( 'ftp', 'ftp://example.com/dataview-exported/', array() );
		$this->add_exported_file( $exported );
		$actions = $object->change_item( $item, get_term( $exported ) )['actions'];
		$this->assertStringContainsString( 'efml_delete_exported_files', $actions['delete_files']['html'] );

		// with synchronized files, too: the user chooses, each button opens the dialog to confirm it.
		$both = Taxonomy::get_instance()->add( 'ftp', 'ftp://example.com/dataview-both/', array() );
		$this->add_exported_file( $both );
		$synced = self::factory()->attachment->create();
		update_post_meta( $synced, EFML_POST_META_URL, 'ftp://example.com/dataview-both/synced.jpg' );
		update_post_meta( $synced, 'eml_synced_time', time() );
		wp_set_object_terms( $synced, $both, Taxonomy::get_instance()->get_name() );
		$actions = $object->change_item( $item, get_term( $both ) )['actions'];
		$buttons = $actions['delete_files']['dialog']['buttons'];
		$this->assertCount( 3, $buttons );
		$this->assertStringContainsString( 'efml_delete_synced_from_directory', $buttons[0]['action'] );
		$this->assertStringContainsString( 'efml_delete_exported_files', $buttons[1]['action'] );
	}

	/**
	 * Add a file, which has been exported to an external source.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return void
	 */
	private function add_exported_file( int $term_id ): void {
		$attachment_id = self::factory()->attachment->create();
		update_post_meta( $attachment_id, EFML_POST_META_URL, 'https://example.com/exported-' . $term_id . '.jpg' );
		update_post_meta( $attachment_id, 'eml_exported_file', time() );
		update_post_meta( $attachment_id, 'efml_export_sources', array( $term_id ) );
	}

	/**
	 * Save the settings of a synchronization.
	 *
	 * @param array<string,int|string> $fields The fields.
	 *
	 * @return void
	 */
	private function save_settings( array $fields ): void {
		$this->call_ajax(
			array( \ExternalFilesInMediaLibrary\ExternalFiles\SynchronizationDialog::get_instance(), 'save_via_ajax' ),
			array(
				'nonce'  => wp_create_nonce( 'efml-sync-save-config-nonce' ),
				'fields' => $fields,
			)
		);
	}

	/**
	 * Test that the automatic synchronization is enabled and disabled via its settings.
	 *
	 * @return void
	 */
	public function test_save_state_of_synchronization(): void {
		$ftp = Taxonomy::get_instance()->add( 'ftp', 'ftp://example.com/dataview-state/', array() );
		update_term_meta( $ftp, 'sync', 0 );
		foreach ( array( 1, 0 ) as $state ) {
			$this->save_settings(
				array(
					'term_id'  => $ftp,
					'interval' => 'daily',
					'sync'     => $state,
				)
			);
			$this->assertSame( $state, absint( get_term_meta( $ftp, 'sync', true ) ) );
			$this->assertSame( 1 === $state, false !== Synchronization::get_instance()->get_schedule_by_term_id( $ftp ) );
		}

		// the state is not changed, if it is not given.
		Synchronization::get_instance()->set_state( $ftp, 1 );
		$this->save_settings(
			array(
				'term_id'  => $ftp,
				'interval' => 'hourly',
			)
		);
		$this->assertSame( 1, absint( get_term_meta( $ftp, 'sync', true ) ) );
	}

	/**
	 * Test that only existing columns are used, so users without permission do not get data of a tool.
	 *
	 * @return void
	 */
	public function test_columns_of_user(): void {
		$object = \ExternalFilesInMediaLibrary\Plugin\Admin\Sources_DataView::get_instance();
		$ftp    = Taxonomy::get_instance()->add( 'ftp', 'ftp://example.com/dataview-user/', array() );
		$cell   = array(
			'html'  => '',
			'value' => '',
		);

		$this->assertSame( array( 'type' ), array_keys( $object->change_columns( array( 'type' => array() ) ) ) );
		$this->assertSame(
			array( 'synchronization', 'type' ),
			array_keys(
				$object->change_columns(
					array(
						'type'            => array(),
						'synced_files'    => array(),
						'synchronization' => array(),
					)
				)
			)
		);

		$item = $object->change_item(
			array(
				'cells'   => array( 'type' => $cell ),
				'actions' => array(),
			),
			get_term( $ftp )
		);
		$this->assertSame( array( 'type' ), array_keys( $item['cells'] ) );
	}
}
