<?php
/**
 * Tests for sharing external sources with other users.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin\Admin;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the class ExternalFilesInMediaLibrary\Plugin\Admin\Source_Sharing.
 */
class Source_Sharing extends externalFilesTests {
	/**
	 * The ID of the external source of an administrator.
	 *
	 * @var int
	 */
	private int $term_id = 0;

	/**
	 * The ID of an editor.
	 *
	 * @var int
	 */
	private int $editor_id = 0;

	/**
	 * Prepare the test environment: an external source of an administrator, used by an editor.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		update_option( 'eml_show_all_external_sources', 0 );
		$admin_id        = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_user_by( 'id', $this->editor_id )->add_cap( 'efml_cap_ftp' );
		wp_set_current_user( $admin_id );
		$this->term_id = Taxonomy::get_instance()->add(
			'ftp',
			'ftp://example.com/sharing/',
			array(
				'login'    => array( 'value' => 'example' ),
				'password' => array( 'value' => 'example' ),
			)
		);
		update_term_meta( $this->term_id, 'user_id', $admin_id );
		wp_set_current_user( $this->editor_id );
	}

	/**
	 * Return the object to test.
	 *
	 * @return \ExternalFilesInMediaLibrary\Plugin\Admin\Source_Sharing
	 */
	private function get_object(): \ExternalFilesInMediaLibrary\Plugin\Admin\Source_Sharing {
		return \ExternalFilesInMediaLibrary\Plugin\Admin\Source_Sharing::get_instance();
	}

	/**
	 * Test that an external source is only usable for others, if it is shared with them - and never changeable.
	 *
	 * @return void
	 */
	public function test_usage(): void {
		$this->assertFalse( $this->get_object()->is_source_usable_for_current_user( $this->term_id ) );

		// share it with the role.
		$this->get_object()->share( $this->term_id, array( 'editor', 'administrator', 'unknown' ), array() );
		$this->assertSame( array( 'editor' ), $this->get_object()->get_roles( $this->term_id ) );
		$this->assertTrue( $this->get_object()->is_source_usable_for_current_user( $this->term_id ) );
		$this->assertFalse( Directory_Listing::get_instance()->is_source_allowed_for_current_user( $this->term_id ) );
		$this->assertFalse( $this->get_object()->is_owner( $this->term_id ) );

		// share it with the user.
		$this->get_object()->share( $this->term_id, array(), array( $this->editor_id, 999999 ) );
		$this->assertSame( array( $this->editor_id ), $this->get_object()->get_user_ids( $this->term_id ) );
		$this->assertTrue( $this->get_object()->is_source_usable_for_current_user( $this->term_id ) );

		// the permission for the service is still necessary (deny it for the user, as the role could have it).
		get_user_by( 'id', $this->editor_id )->add_cap( 'efml_cap_ftp', false );
		wp_set_current_user( 0 );
		wp_set_current_user( $this->editor_id );
		$this->assertFalse( $this->get_object()->is_source_usable_for_current_user( $this->term_id ) );
	}

	/**
	 * Test that others could not delete an external source, also if it is shared with them.
	 *
	 * @return void
	 */
	public function test_deletion(): void {
		$this->get_object()->share( $this->term_id, array( 'editor' ), array() );
		$this->assertContains( 'do_not_allow', map_meta_cap( 'delete_term', $this->editor_id, $this->term_id ) );
		$this->assertContains( 'do_not_allow', map_meta_cap( 'edit_term', $this->editor_id, $this->term_id ) );

		// its owner could delete it.
		update_term_meta( $this->term_id, 'user_id', $this->editor_id );
		$this->assertNotContains( 'do_not_allow', map_meta_cap( 'delete_term', $this->editor_id, $this->term_id ) );
	}

	/**
	 * Return URLs and whether they belong to the external source.
	 *
	 * @return array<string,array{0:string,1:bool}>
	 */
	public function get_urls(): array {
		return array(
			'file'             => array( 'ftp://example.com/sharing/file.jpg', true ),
			'subdirectory'     => array( 'ftp://example.com/sharing/sub/file.jpg', true ),
			'directory'        => array( 'ftp://example.com/sharing', true ),
			'other directory'  => array( 'ftp://example.com/other/file.jpg', false ),
			'similar name'     => array( 'ftp://example.com/sharing-other/file.jpg', false ),
			'parent'           => array( 'ftp://example.com/sharing/../file.jpg', false ),
			'encoded parent'   => array( 'ftp://example.com/sharing/%2e%2e/file.jpg', false ),
			'other server'     => array( 'ftp://example.org/sharing/file.jpg', false ),
			'other port'       => array( 'ftp://example.com:2121/sharing/file.jpg', false ),
			'encoded host'     => array( 'ftp://example.com%2Fsharing%2F.example.org/file.jpg', false ),
			'own access data'  => array( 'ftp://user:pass@example.com/sharing/file.jpg', false ),
			'other protocol'   => array( 'https://example.org/file.jpg', false ),
		);
	}

	/**
	 * Test that the credentials are only used for files of the external source.
	 *
	 * @dataProvider get_urls
	 *
	 * @param string $url The URL.
	 * @param bool   $expected The expected result.
	 *
	 * @return void
	 */
	public function test_is_url_of_source( string $url, bool $expected ): void {
		$this->assertSame( $expected, $this->get_object()->is_url_of_source( $url, $this->term_id ) );
		$this->assertCount( $expected ? 1 : 0, $this->get_object()->filter_urls( array( $url ), $this->term_id ) );

		// the owner is not limited.
		update_term_meta( $this->term_id, 'user_id', $this->editor_id );
		$this->assertCount( 1, $this->get_object()->filter_urls( array( $url ), $this->term_id ) );
	}

	/**
	 * Test that the directory listing could be loaded without administrator rights, but not each service.
	 *
	 * @return void
	 */
	public function test_directory_listing(): void {
		do_action( 'rest_api_init' );
		$routes = rest_get_server()->get_routes();
		$this->assertTrue( call_user_func( $routes['/easy-directory-listing-for-wordpress/v1/directory'][0]['permission_callback'] ) );
		$this->assertFalse( current_user_can( \easyDirectoryListingForWordPress\Listings\Local::get_instance()->get_permission_name() ) );
	}

	/**
	 * Test that only the owner could save the external source.
	 *
	 * @return void
	 */
	public function test_remove_save_action(): void {
		$config = array( 'global_actions' => array( array( 'action' => 'location.reload();' ), array( 'action' => 'efml_save_as_directory( "ftp" );' ) ) );
		$this->assertCount( 1, $this->get_object()->remove_save_action( $config, $this->term_id )['global_actions'] );
		update_term_meta( $this->term_id, 'user_id', $this->editor_id );
		$this->assertCount( 2, $this->get_object()->remove_save_action( $config, $this->term_id )['global_actions'] );
	}

	/**
	 * Test that deleted users are removed from the sharing.
	 *
	 * @return void
	 */
	public function test_delete_user(): void {
		$other_id = self::factory()->user->create();
		$this->get_object()->share( $this->term_id, array(), array( $this->editor_id, $other_id ) );
		$this->get_object()->delete_user( $other_id );
		$this->assertSame( array( $this->editor_id ), $this->get_object()->get_user_ids( $this->term_id ) );
	}

	/**
	 * Request a dialog and return it.
	 *
	 * @param string              $method  The method.
	 * @param array<string,mixed> $request The request.
	 *
	 * @return array<string,mixed>
	 */
	private function get_dialog( string $method, array $request ): array {
		$request['nonce'] = wp_create_nonce( 'efml-sharing' );
		return (array) $this->call_ajax( array( $this->get_object(), $method ), $request )['json']['detail'];
	}

	/**
	 * Test the dialog and saving its values.
	 *
	 * @return void
	 */
	public function test_dialog(): void {
		// only administrators could share it, also if the user could use it.
		$this->get_object()->share( $this->term_id, array( 'editor' ), array() );
		foreach ( array( 'get_dialog_via_ajax', 'save_via_ajax' ) as $method ) {
			$this->assertSame( 'Error', $this->get_dialog( $method, array( 'term_id' => (string) $this->term_id ) )['title'] );
		}
		$this->assertSame( array( 'editor' ), $this->get_object()->get_roles( $this->term_id ) );
		wp_set_current_user( absint( get_term_meta( $this->term_id, 'user_id', true ) ) );
		foreach ( array( array(), array( 'term_id' => '999999' ) ) as $request ) {
			$this->assertSame( 'Error', $this->get_dialog( 'get_dialog_via_ajax', $request )['title'] );
		}

		// the dialog marks the chosen values and never contains the access data.
		get_role( 'editor' )->add_cap( EFML_CAP_NAME );
		$dialog = $this->get_dialog( 'get_dialog_via_ajax', array( 'term_id' => (string) $this->term_id ) );
		$texts  = implode( '', $dialog['texts'] );
		$this->assertStringContainsString( 'value="editor" checked', str_replace( "'", '"', $texts ) );
		$this->assertStringNotContainsString( 'value="administrator"', $texts );
		$this->assertStringNotContainsString( 'password', $texts );
		$this->assertStringContainsString( 'name="users[]" value="' . $this->editor_id . '">', $texts );

		// save another choice.
		$dialog = $this->get_dialog(
			'save_via_ajax',
			array(
				'term_id' => (string) $this->term_id,
				'roles'   => array( 'administrator', 'unknown' ),
				'users'   => array( (string) $this->editor_id, '999999' ),
			)
		);
		$this->assertStringContainsString( 'Shared with ' . get_user_by( 'id', $this->editor_id )->display_name, $dialog['texts'][0] );
		$this->assertSame( array(), $this->get_object()->get_roles( $this->term_id ) );
		$this->assertSame( array( $this->editor_id ), $this->get_object()->get_user_ids( $this->term_id ) );

		// remove the sharing.
		$dialog = $this->get_dialog( 'save_via_ajax', array( 'term_id' => (string) $this->term_id ) );
		$this->assertStringContainsString( 'not shared with other users', $dialog['texts'][0] );
		$this->assertSame( array(), $this->get_object()->get_user_ids( $this->term_id ) );
	}

	/**
	 * Test that each user only sees the info and the actions, which are intended for them.
	 *
	 * @return void
	 */
	public function test_info_and_actions(): void {
		$term    = get_term( $this->term_id );
		$actions = array( 'connect' => 'a', 'edit' => 'b', 'delete' => 'c' );
		$this->assertSame( '', $this->get_object()->get_info( $this->term_id ) );
		$this->get_object()->share( $this->term_id, array( 'editor' ), array() );
		$owner = get_user_by( 'id', absint( get_term_meta( $this->term_id, 'user_id', true ) ) );
		$this->assertSame( 'Shared by ' . $owner->display_name, $this->get_object()->get_info( $this->term_id ) );
		$this->assertSame( array( 'connect' ), array_keys( $this->get_object()->change_actions( $actions, $term ) ) );
		$this->assertSame( '', $this->get_object()->change_column( 'content', 'efml_export', $this->term_id ) );
		$this->assertSame( 'content', $this->get_object()->change_column( 'content', 'name', $this->term_id ) );

		// as owner.
		wp_set_current_user( $owner->ID );
		$this->assertSame( 'Shared with Editor', $this->get_object()->get_info( $this->term_id ) );
		$this->assertSame( array( 'connect', 'edit', 'delete', 'share' ), array_keys( $this->get_object()->change_actions( $actions, $term ) ) );
		$this->assertSame( 'content', $this->get_object()->change_column( 'content', 'efml_export', $this->term_id ) );
		$this->assertStringContainsString( 'Shared with Editor', $this->get_object()->change_column( 'FTP', 'type', $this->term_id ) );
	}

	/**
	 * Test that external sources of others could not be deleted via bulk action.
	 *
	 * @return void
	 */
	public function test_bulk_deletion(): void {
		$own_id = Taxonomy::get_instance()->add( 'ftp', 'ftp://example.com/own/', array() );
		update_term_meta( $own_id, 'user_id', $this->editor_id );
		$delete = function ( array $ids, string $taxonomy ): ?string {
			$post = array(
				'delete_tags' => array_map( 'strval', $ids ),
				'taxonomy'    => $taxonomy,
			);
			return $this->call_request( array( $this->get_object(), 'prevent_bulk_deletion_of_sources_of_others' ), array(), $post )['die'];
		};
		$name = Taxonomy::get_instance()->get_name();
		$this->assertNull( $delete( array( $own_id ), $name ) );
		$this->assertNull( $delete( array( 999999 ), $name ) );
		$this->assertNull( $delete( array( $this->term_id ), 'category' ) );
		$this->assertNotNull( $delete( array( $own_id, $this->term_id ), $name ) );
	}
}
