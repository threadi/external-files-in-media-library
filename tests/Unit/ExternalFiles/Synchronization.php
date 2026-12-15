<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\ExternalFiles\Synchronization.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\SynchronizationTrait;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\ExternalFiles\Synchronization.
 */
class Synchronization extends externalFilesTests {
	use SynchronizationTrait;

	/**
	 * Test if the synchronized files of an external source are not deleted, if the external source
	 * could not be read during the synchronization (e.g., it is not reachable).
	 *
	 * @return void
	 */
	public function test_sync_does_not_delete_files_if_source_is_not_readable(): void {
		// use the synchronization with the settings of a new installation (unused files are deleted).
		$this->enable_synchronization();

		// create the external source with a URL, which is not readable.
		$url     = self::get_faulty_test_file( 'pdf', 'http' );
		$term_id = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->add( 'http', $url, array() );
		$this->assertGreaterThan( 0, $term_id );

		// add a file and assign it to this external source as synchronized file.
		$this->assertTrue( \ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( self::get_test_file( 'pdf', 'http' ) ) );
		$external_file_obj = \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_file_by_url( self::get_test_file( 'pdf', 'http' ) );
		$this->assertInstanceOf( \ExternalFilesInMediaLibrary\ExternalFiles\File::class, $external_file_obj );
		$attachment_id = $external_file_obj->get_id();
		wp_set_object_terms( $attachment_id, $term_id, \easyDirectoryListingForWordPress\Taxonomy::get_instance()->get_name() );
		\ExternalFilesInMediaLibrary\ExternalFiles\Synchronization::get_instance()->mark_as_synced( $external_file_obj );

		// run the synchronization.
		\ExternalFilesInMediaLibrary\ExternalFiles\Synchronization::get_instance()->sync( $url, \easyDirectoryListingForWordPress\Taxonomy::get_instance()->get_entry( $term_id ), $term_id );

		// the file must still exist.
		$this->assertInstanceOf( \WP_Post::class, get_post( $attachment_id ) );
		$this->assertInstanceOf( \ExternalFilesInMediaLibrary\ExternalFiles\File::class, \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_file_by_url( self::get_test_file( 'pdf', 'http' ) ) );
	}

	/**
	 * Marker whether the synchronization was marked as running during the import.
	 *
	 * @var bool
	 */
	private bool $was_running_during_import = false;

	/**
	 * Save whether the synchronization is marked as running.
	 *
	 * @return void
	 */
	public function check_running_state(): void {
		$this->was_running_during_import = \ExternalFilesInMediaLibrary\ExternalFiles\Synchronization::get_instance()->is_running();
	}

	/**
	 * Test if a synchronization is only marked as running while it is running.
	 *
	 * @return void
	 */
	public function test_is_running(): void {
		$sync_obj = \ExternalFilesInMediaLibrary\ExternalFiles\Synchronization::get_instance();

		// not running before the synchronization.
		$this->assertFalse( $sync_obj->is_running() );

		// create the external source with a URL, which is not readable.
		$url     = self::get_faulty_test_file( 'pdf', 'http' );
		$term_id = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->add( 'http', $url, array() );
		$this->assertGreaterThan( 0, $term_id );

		// run the synchronization and check the state during the import.
		add_action( 'efml_before_import', array( $this, 'check_running_state' ) );
		$sync_obj->sync( $url, \easyDirectoryListingForWordPress\Taxonomy::get_instance()->get_entry( $term_id ), $term_id );
		remove_action( 'efml_before_import', array( $this, 'check_running_state' ) );
		$this->assertTrue( $this->was_running_during_import );

		// not running after the synchronization.
		$this->assertFalse( $sync_obj->is_running() );
	}

	/**
	 * Test if the protection against the deletion of synchronized files is active again after deleting synchronized files.
	 *
	 * @return void
	 */
	public function test_prevent_deletion_is_active_after_deleting_synced_files(): void {
		$obj      = \ExternalFilesInMediaLibrary\ExternalFiles\Synchronization::get_instance();
		$priority = has_filter( 'pre_delete_attachment', array( $obj, 'prevent_deletion' ) );

		$term_id = self::factory()->term->create( array( 'taxonomy' => \easyDirectoryListingForWordPress\Taxonomy::get_instance()->get_name() ) );
		$obj->delete_synced_files( $term_id );

		$this->assertSame( $priority, has_filter( 'pre_delete_attachment', array( $obj, 'prevent_deletion' ) ) );
	}

	/**
	 * The hooks, which have been active during the import of the synchronization.
	 *
	 * @var array<string,mixed>
	 */
	private array $hooks_during_import = array();

	/**
	 * Save the hooks and credentials, which are active during the import of the synchronization.
	 *
	 * @return void
	 */
	public function check_hooks_during_import(): void {
		$sync_obj                  = \ExternalFilesInMediaLibrary\ExternalFiles\Synchronization::get_instance();
		$this->hooks_during_import = array(
			'duplicate_check' => has_filter( 'efml_duplicate_check', array( $sync_obj, 'disable_duplicate_check' ) ),
			'mark_as_synced'  => has_action( 'efml_after_file_save', array( $sync_obj, 'mark_as_synced' ) ),
			'sftp_file_check' => has_action( 'efml_sftp_directory_import_file_check', array( $sync_obj, 'update_url_count' ) ),
			'fields'          => \ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->get_fields(),
		);
	}

	/**
	 * Test if the credentials and hooks of a synchronization are only used during its import and are removed afterward,
	 * so following imports in the same request are not changed by them.
	 *
	 * @return void
	 */
	public function test_credentials_and_hooks_are_removed_after_sync(): void {
		$sync_obj = \ExternalFilesInMediaLibrary\ExternalFiles\Synchronization::get_instance();
		$import   = \ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance();

		// create the external source with credentials.
		$url     = self::get_test_file( 'pdf', 'http' );
		$fields  = array(
			'login'    => array( 'value' => 'user' ),
			'password' => array( 'value' => 'secret' ),
		);
		$term_id = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->add( 'http', $url, $fields );
		$this->assertGreaterThan( 0, $term_id );
		$term_data = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->get_entry( $term_id );

		// run the synchronization and check the state during the import.
		add_action( 'efml_before_import', array( $this, 'check_hooks_during_import' ) );
		$sync_obj->sync( $url, $term_data, $term_id );
		remove_action( 'efml_before_import', array( $this, 'check_hooks_during_import' ) );

		// the hooks and credentials have been used during the import.
		$this->assertSame( 10, $this->hooks_during_import['duplicate_check'] );
		$this->assertSame( 10, $this->hooks_during_import['mark_as_synced'] );
		$this->assertSame( 10, $this->hooks_during_import['sftp_file_check'] );
		$this->assertSame( $term_data['fields'] ?? array(), $this->hooks_during_import['fields'] );

		// they are removed after the synchronization.
		$this->assertFalse( has_filter( 'efml_duplicate_check', array( $sync_obj, 'disable_duplicate_check' ) ) );
		$this->assertFalse( has_action( 'efml_after_file_save', array( $sync_obj, 'mark_as_synced' ) ) );
		$this->assertFalse( has_filter( 'efml_file_import_attachment', array( $sync_obj, 'get_attachment_id' ) ) );
		$this->assertSame( array(), $import->get_fields() );
		$this->assertSame( 0, $import->get_term_id() );

		// a following import of the same URL is detected as duplicate again.
		$count = $this->get_media_file_count();
		$this->assertGreaterThan( 0, $count );
		$this->assertFalse( $import->add_url( $url ) );
		$this->assertSame( $count, $this->get_media_file_count() );
	}

	/**
	 * Test if credentials set before a synchronization are restored afterward.
	 *
	 * @return void
	 */
	public function test_previous_credentials_are_restored_after_sync(): void {
		$import = \ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance();
		$fields = array( 'login' => array( 'value' => 'other' ) );
		$import->set_fields( $fields );

		// run the synchronization of a not readable source.
		$url     = self::get_faulty_test_file( 'pdf', 'http' );
		$term_id = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->add( 'http', $url, array() );
		\ExternalFilesInMediaLibrary\ExternalFiles\Synchronization::get_instance()->sync( $url, \easyDirectoryListingForWordPress\Taxonomy::get_instance()->get_entry( $term_id ), $term_id );

		// the previous credentials are used again.
		$this->assertSame( $fields, $import->get_fields() );
		$import->set_fields( array() );
	}

	/**
	 * Add a synchronized external file of a new external source and return its attachment ID.
	 *
	 * @return int
	 */
	private function add_synced_file(): int {
		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => 'synced',
				'post_mime_type' => 'application/pdf',
				'post_status'    => 'inherit',
			)
		);
		$this->assertIsInt( $attachment_id );
		update_post_meta( $attachment_id, EFML_POST_META_URL, 'https://example.com/synced.pdf' );
		update_post_meta( $attachment_id, 'eml_synced_time', time() );
		$term_id = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->add( 'http', 'https://example.com/', array() );
		wp_set_object_terms( $attachment_id, $term_id, \easyDirectoryListingForWordPress\Taxonomy::get_instance()->get_name() );
		return $attachment_id;
	}

	/**
	 * Return the output of the synchronization info in the media library for the given file.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return string
	 */
	private function get_sync_info( int $attachment_id ): string {
		ob_start();
		\ExternalFilesInMediaLibrary\ExternalFiles\Synchronization::get_instance()->show_sync_info_in_table( $attachment_id );
		return (string) ob_get_clean();
	}

	/**
	 * Test that a synchronized file, whose deletion is prevented, is marked in the media library, so its checkbox for
	 * the bulk actions is hidden via CSS, and only then.
	 *
	 * @return void
	 */
	public function test_marker_for_protected_synced_file(): void {
		update_option( 'eml_sync_delete_file_on_archive_deletion', 1 );
		$attachment_id = $this->add_synced_file();
		$this->assertStringContainsString( 'efml-sync-protected', $this->get_sync_info( $attachment_id ) );
		$this->assertTrue( \ExternalFilesInMediaLibrary\ExternalFiles\Synchronization::get_instance()->is_protected_from_deletion( $attachment_id ) );

		// not marked, if the deletion is allowed via the filter.
		add_filter( 'efml_sync_prevent_deletion', '__return_false' );
		$this->assertStringNotContainsString( 'efml-sync-protected', $this->get_sync_info( $attachment_id ) );
		remove_filter( 'efml_sync_prevent_deletion', '__return_false' );

		// not marked, if the setting is disabled.
		update_option( 'eml_sync_delete_file_on_archive_deletion', 0 );
		$this->assertStringNotContainsString( 'efml-sync-protected', $this->get_sync_info( $attachment_id ) );
		$this->assertStringContainsString( 'dashicons-clock', $this->get_sync_info( $attachment_id ) );
	}

	/**
	 * Test that the deletion of a protected synchronized file is still prevented.
	 *
	 * @return void
	 */
	public function test_protected_synced_file_could_not_be_deleted(): void {
		$this->enable_synchronization();
		$attachment_id = $this->add_synced_file();

		$this->assertFalse( wp_delete_attachment( $attachment_id, true ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $attachment_id ) );
	}

	/**
	 * Test that the media library does not load all external files to hide the checkboxes of synchronized files.
	 *
	 * @return void
	 */
	public function test_media_library_does_not_load_all_files(): void {
		$this->enable_synchronization();
		$this->add_synced_file();

		// count the loading of all external files.
		$count    = 0;
		$callback = static function ( array $query ) use ( &$count ): array {
			++$count;
			return $query;
		};
		add_filter( 'efml_files_query', $callback );

		// run the callbacks of this plugin for the head of the media library (the ones of WordPress need a complete
		// request).
		$GLOBALS['pagenow'] = 'upload.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		ob_start();
		foreach ( $GLOBALS['wp_filter']['admin_head']->callbacks ?? array() as $callbacks ) {
			foreach ( $callbacks as $entry ) {
				if ( is_array( $entry['function'] ) && is_object( $entry['function'][0] ) && str_starts_with( get_class( $entry['function'][0] ), 'ExternalFilesInMediaLibrary\\' ) ) {
					call_user_func( $entry['function'] );
				}
			}
		}
		ob_end_clean();
		remove_filter( 'efml_files_query', $callback );

		$this->assertSame( 0, $count );
	}

	/**
	 * Test that the style hides the checkbox in the rows with the marker.
	 *
	 * @return void
	 */
	public function test_style_hides_checkbox_of_marked_rows(): void {
		$css = (string) file_get_contents( \ExternalFilesInMediaLibrary\Plugin\Helper::get_plugin_dir() . 'admin/style.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertStringContainsString( '#the-list tr:has(.efml-sync-protected) > .check-column input { display: none }', $css );
	}
}
