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
		$this->assertSame( 'efml_change_sync_state', $cell['toggle']['request']['action'] );
		$this->assertCount( 2, $cell['buttons'] );

		update_term_meta( $ftp, 'sync', 1 );
		$this->assertSame( 'on', Synchronization::get_instance()->get_dataview_cell( $ftp )['value'] );

		// a local directory could not be synchronized.
		$local = Taxonomy::get_instance()->add( 'local', 'file:///dataview/', array() );
		$cell  = Synchronization::get_instance()->get_dataview_cell( $local );
		$this->assertSame( 'unavailable', $cell['value'] );
		$this->assertNotEmpty( $cell['hint']['dialog'] );
		$this->assertArrayNotHasKey( 'toggle', $cell );

		// nothing could be switched, if the synchronization is disabled.
		update_option( 'eml_sync', 0 );
		$this->assertArrayNotHasKey( 'toggle', Synchronization::get_instance()->get_dataview_cell( $ftp ) );
	}

	/**
	 * Test the state of the export: it is locked without URL.
	 *
	 * @return void
	 */
	public function test_export(): void {
		$local = Taxonomy::get_instance()->add( 'local', 'file:///dataview-export/', array() );
		$this->assertTrue( Export::get_instance()->get_dataview_cell( $local )['toggle']['disabled'] );
		update_term_meta( $local, 'efml_export_url', 'https://example.com/export/' );
		$this->assertFalse( Export::get_instance()->get_dataview_cell( $local )['toggle']['disabled'] );

		// an enabled export to an unknown service shows a warning.
		$unknown = Taxonomy::get_instance()->add( 'unavailable', 'https://example.com/dataview/', array() );
		update_term_meta( $unknown, 'efml_export', 1 );
		$cell = Export::get_instance()->get_dataview_cell( $unknown );
		$this->assertTrue( $cell['toggle']['checked'] );
		$this->assertNotEmpty( $cell['warning'] );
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
