<?php
/**
 * Tests for the protection of external sources with exported files against their deletion.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use easyDirectoryListingForWordPress\Init;
use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Abilities;
use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ReflectionProperty;
use WP_Error;
use WPDieException;

/**
 * Object to test the deletion of external sources with exported files.
 */
class ExportSourceDeletion extends externalFilesTests {

	/**
	 * The term ID of the external source with an exported file.
	 *
	 * @var int
	 */
	private int $term_with_files = 0;

	/**
	 * The term ID of the external source without exported files.
	 *
	 * @var int
	 */
	private int $term_without_files = 0;

	/**
	 * Prepare two external sources, one of them with an exported file.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		// use an administrator, who could delete external sources.
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$user    = get_user_by( 'id', $user_id );
		$user->add_cap( EFML_CAP_NAME );
		foreach ( Init::get_instance()->get_capabilities() as $capability ) {
			$user->add_cap( $capability );
		}
		wp_set_current_user( $user_id );

		// create the external sources.
		$this->term_with_files    = Taxonomy::get_instance()->add( 'local', 'file:///tmp/efml-with-files/', array() );
		$this->term_without_files = Taxonomy::get_instance()->add( 'local', 'file:///tmp/efml-without-files/', array() );

		// add an exported file to the first one.
		$this->add_exported_file( array( $this->term_with_files ) );

		// forget the cached lists of earlier tests.
		$this->reset_cache();
	}

	/**
	 * Add an attachment, which is marked as exported to the given external sources.
	 *
	 * @param array<int|string,int> $sources The list of external sources (as saved in "efml_export_sources").
	 *
	 * @return int
	 */
	private function add_exported_file( array $sources ): int {
		$attachment_id = self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );
		update_post_meta( $attachment_id, EFML_POST_META_URL, 'file:///tmp/efml-with-files/example.pdf' );
		update_post_meta( $attachment_id, 'eml_exported_file', time() );
		update_post_meta( $attachment_id, 'efml_export_sources', $sources );
		return $attachment_id;
	}

	/**
	 * Forget the cached lists of exported files.
	 *
	 * @return void
	 */
	private function reset_cache(): void {
		$property = new ReflectionProperty( Export::class, 'exported_files_by_term' );
		$property->setValue( Export::get_instance(), array() );
	}

	/**
	 * Test the detection of exported files.
	 *
	 * @return void
	 */
	public function test_has_exported_files(): void {
		$this->assertTrue( Export::get_instance()->has_exported_files( $this->term_with_files ) );
		$this->assertFalse( Export::get_instance()->has_exported_files( $this->term_without_files ) );
		$this->assertNotEmpty( Export::get_instance()->get_source_deletion_problem( $this->term_with_files ) );
		$this->assertEmpty( Export::get_instance()->get_source_deletion_problem( $this->term_without_files ) );
	}

	/**
	 * Test a list of external sources, which contains the ID only as index of an entry: the file has not been
	 * exported to this external source.
	 *
	 * @return void
	 */
	public function test_id_as_index_is_not_an_export(): void {
		$this->add_exported_file( array( $this->term_without_files => $this->term_with_files ) );
		$this->reset_cache();

		$this->assertFalse( Export::get_instance()->has_exported_files( $this->term_without_files ) );
	}

	/**
	 * Test the list of exported files, which is loaded once per request.
	 *
	 * @return void
	 */
	public function test_list_is_loaded_once(): void {
		$queries = array();
		$counter = static function ( string $query ) use ( &$queries ): string {
			$queries[] = $query;
			return $query;
		};
		add_filter( 'query', $counter );
		Export::get_instance()->has_exported_files( $this->term_with_files );
		$first = count( $queries );
		Export::get_instance()->has_exported_files( $this->term_with_files );
		Export::get_instance()->get_source_deletion_problem( $this->term_with_files );
		$second = count( $queries ) - $first;
		Export::get_instance()->has_exported_files( $this->term_without_files );
		$third = count( $queries ) - $first - $second;
		remove_filter( 'query', $counter );

		$this->assertGreaterThan( 0, $first );
		$this->assertEquals( 0, $second );
		$this->assertEquals( 1, $third );
	}

	/**
	 * Test the list of exported files after the deletion of an exported file: it is loaded again.
	 *
	 * @return void
	 */
	public function test_list_is_reset_after_deletion(): void {
		// load the list.
		$this->assertFalse( Export::get_instance()->has_exported_files( $this->term_without_files ) );

		// a file exported in another way (e.g. by another request) is not in the loaded list.
		$this->add_exported_file( array( $this->term_without_files ) );
		$this->assertFalse( Export::get_instance()->has_exported_files( $this->term_without_files ) );

		// the deletion of an exported file resets the lists.
		$attachment_id = self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );
		Export::get_instance()->delete_exported_file( $attachment_id );
		$this->assertTrue( Export::get_instance()->has_exported_files( $this->term_without_files ) );
	}

	/**
	 * Test the deletion via the ability: it is refused for the external source with exported files.
	 *
	 * @return void
	 */
	public function test_delete_via_ability(): void {
		$result = Abilities::get_instance()->delete_source( array( 'source_id' => $this->term_with_files ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertEquals( 'efml_source_has_exported_files', $result->get_error_code() );
		$this->assertNotNull( get_term( $this->term_with_files, Taxonomy::get_instance()->get_name() ) );

		$this->assertTrue( Abilities::get_instance()->delete_source( array( 'source_id' => $this->term_without_files ) ) );
		$this->assertNull( get_term( $this->term_without_files, Taxonomy::get_instance()->get_name() ) );
	}

	/**
	 * Test the deletion via wp_delete_term() (e.g. by the bulk action in the list of external sources).
	 *
	 * @return void
	 */
	public function test_delete_via_wp_delete_term(): void {
		try {
			wp_delete_term( $this->term_with_files, Taxonomy::get_instance()->get_name() );
			$this->fail( 'The external source with exported files has been deleted.' );
		} catch ( WPDieException $e ) {
			$this->assertNotEmpty( $e->getMessage() );
		}
		$this->assertNotNull( get_term( $this->term_with_files, Taxonomy::get_instance()->get_name() ) );

		$this->assertTrue( wp_delete_term( $this->term_without_files, Taxonomy::get_instance()->get_name() ) );
	}

	/**
	 * Test the capability to delete the external sources.
	 *
	 * @return void
	 */
	public function test_capability_to_delete(): void {
		$this->assertFalse( current_user_can( 'delete_term', $this->term_with_files ) );
		$this->assertTrue( current_user_can( 'delete_term', $this->term_without_files ) );
	}

	/**
	 * Test the protection, if the export is not enabled anymore: the delete link is hidden and the hooks are used.
	 *
	 * @return void
	 */
	public function test_protection_without_enabled_export(): void {
		update_option( 'eml_export', 0 );
		Export::get_instance()->init();

		$this->assertNotFalse( has_filter( 'efml_directory_listing_item_actions', array( Export::get_instance(), 'remove_listing_delete_action' ) ) );
		$this->assertNotFalse( has_filter( 'map_meta_cap', array( Export::get_instance(), 'prevent_deletion_of_source_by_capability' ) ) );
		$this->assertNotFalse( has_action( 'pre_delete_term', array( Export::get_instance(), 'prevent_deletion_of_source' ) ) );

		$term    = get_term( $this->term_with_files, Taxonomy::get_instance()->get_name() );
		$actions = Export::get_instance()->remove_listing_delete_action( array( 'delete' => 'link' ), $term );
		$this->assertArrayNotHasKey( 'delete', $actions );
	}
}
