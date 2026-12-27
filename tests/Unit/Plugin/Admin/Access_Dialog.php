<?php
/**
 * Tests for the dialog to change, who could load external files.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin\Admin;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Access_Rules;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Import;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the class ExternalFilesInMediaLibrary\Plugin\Admin\Access_Dialog.
 */
class Access_Dialog extends externalFilesTests {
	/**
	 * The attachment IDs of two external files.
	 *
	 * @var array<int,int>
	 */
	private array $ids = array();

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->ids = array();
		update_option( 'eml_allowed_mime_types', array_merge( (array) get_option( 'eml_allowed_mime_types' ), array( 'application/zip' ) ) );
		foreach ( array( 'pdf', 'zip' ) as $type ) {
			$url = self::get_test_file( $type, 'http' );
			Import::get_instance()->add_url( $url );
			$file_obj = Files::get_instance()->get_file_by_url( $url );
			$this->assertNotFalse( $file_obj );
			$this->ids[] = $file_obj->get_id();
		}
	}

	/**
	 * Return the object to test.
	 *
	 * @return \ExternalFilesInMediaLibrary\Plugin\Admin\Access_Dialog
	 */
	private function get_object(): \ExternalFilesInMediaLibrary\Plugin\Admin\Access_Dialog {
		return \ExternalFilesInMediaLibrary\Plugin\Admin\Access_Dialog::get_instance();
	}

	/**
	 * Request the dialog or save it and return the resulting dialog.
	 *
	 * @param string              $method  The method.
	 * @param array<string,mixed> $request The request.
	 *
	 * @return array<string,mixed>
	 */
	private function get_dialog( string $method, array $request ): array {
		$request['nonce'] = wp_create_nonce( \ExternalFilesInMediaLibrary\Plugin\Admin\Access_Dialog::NONCE );
		return (array) $this->call_ajax( array( $this->get_object(), $method ), $request )['json']['detail'];
	}

	/**
	 * Return the chosen modes, roles and users in a dialog.
	 *
	 * @param array<string,mixed> $dialog The dialog.
	 *
	 * @return array<int,string>
	 */
	private function get_checked( array $dialog ): array {
		preg_match_all( '#value="([^"]*)" ?checked=#', str_replace( "'", '"', implode( '', $dialog['texts'] ) ), $matches );
		return $matches[1];
	}

	/**
	 * The dialog for one and for several files.
	 *
	 * @return void
	 */
	public function test_files(): void {
		$rules = Access_Rules::get_instance();
		$user  = self::factory()->user->create( array( 'role' => 'subscriber', 'display_name' => '<b>Name</b>' ) );

		// without own rule.
		$dialog = $this->get_dialog( 'get_dialog_via_ajax', array( 'ids' => (string) $this->ids[0] ) );
		$this->assertSame( array( 'default' ), $this->get_checked( $dialog ) );
		$this->assertStringContainsString( get_the_title( $this->ids[0] ), $dialog['title'] );
		$this->assertStringNotContainsString( '<b>Name', implode( '', $dialog['texts'] ) );

		// save a selection and show it.
		$dialog = $this->get_dialog( 'save_via_ajax', array( 'ids' => (string) $this->ids[0], 'mode' => Access_Rules::MODE_SELECTED, 'roles' => array( 'editor' ), 'users' => array( (string) $user ) ) );
		$this->assertSame( 'location.reload();', $dialog['buttons'][0]['action'] );
		$this->assertSame( array( 'mode' => Access_Rules::MODE_SELECTED, 'roles' => array( 'editor' ), 'users' => array( $user ) ), $rules->get_file_rule( $this->ids[0] ) );
		$this->assertSame( array(), $rules->get_file_rule( $this->ids[1] ) );
		$this->assertSame( array( Access_Rules::MODE_SELECTED, 'editor', (string) $user ), $this->get_checked( $this->get_dialog( 'get_dialog_via_ajax', array( 'ids' => (string) $this->ids[0] ) ) ) );

		// several files with different rules: nothing is chosen.
		$ids    = implode( ',', $this->ids );
		$dialog = $this->get_dialog( 'get_dialog_via_ajax', array( 'ids' => $ids ) );
		$this->assertSame( array(), $this->get_checked( $dialog ) );
		$this->assertStringContainsString( 'different settings', implode( '', $dialog['texts'] ) );

		// save the same for both.
		$this->get_dialog( 'save_via_ajax', array( 'ids' => $ids, 'mode' => 'default' ) );
		$this->assertSame( array(), $rules->get_file_rule( $this->ids[0] ) );
		$this->assertSame( array( 'default' ), $this->get_checked( $this->get_dialog( 'get_dialog_via_ajax', array( 'ids' => $ids ) ) ) );
	}

	/**
	 * The dialog for an external source.
	 *
	 * @return void
	 */
	public function test_source(): void {
		$rules   = Access_Rules::get_instance();
		$term_id = Taxonomy::get_instance()->add( 'ftp', 'ftp://example.com/access/', array() );
		$this->assertSame( array( 'default' ), $this->get_checked( $this->get_dialog( 'get_dialog_via_ajax', array( 'term_id' => (string) $term_id ) ) ) );
		$this->assertSame( '', $this->get_object()->get_info_html( $term_id ) );
		$this->get_dialog( 'save_via_ajax', array( 'term_id' => (string) $term_id, 'mode' => Access_Rules::MODE_SELECTED, 'roles' => array( 'editor' ) ) );
		$this->assertSame( array( 'editor' ), $rules->get_source_rule( $term_id )['roles'] );
		$this->assertStringContainsString( 'Editor', $this->get_object()->change_column( 'FTP', 'type', $term_id ) );
		$this->assertSame( 'x', $this->get_object()->change_column( 'x', 'name', $term_id ) );
		$this->assertArrayHasKey( 'access', $this->get_object()->change_actions( array(), get_term( $term_id ) ) );
		$this->get_dialog( 'save_via_ajax', array( 'term_id' => (string) $term_id, 'mode' => 'default' ) );
		$this->assertSame( array(), $rules->get_source_rule( $term_id ) );
	}

	/**
	 * Faulty requests never change the access.
	 *
	 * @return void
	 */
	public function test_errors(): void {
		$rules = Access_Rules::get_instance();
		$rules->set_file_rule( $this->ids[0], Access_Rules::MODE_SELECTED, array( 'editor' ), array() );
		$rule = $rules->get_file_rule( $this->ids[0] );
		foreach ( array( array(), array( 'mode' => 'unknown' ), array( 'mode' => Access_Rules::MODE_SELECTED ) ) as $request ) {
			$this->assertSame( 'Error', $this->get_dialog( 'save_via_ajax', $request + array( 'ids' => (string) $this->ids[0] ) )['title'] );
		}

		// without a file, with an unknown one and one, which is not external.
		foreach ( array( '', '999999', (string) self::factory()->attachment->create(), (string) self::factory()->post->create() ) as $ids ) {
			$this->assertSame( 'Error', $this->get_dialog( 'save_via_ajax', array( 'ids' => $ids, 'mode' => 'default' ) )['title'] );
		}

		// others are not allowed to do it.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		foreach ( array( 'get_dialog_via_ajax', 'save_via_ajax' ) as $method ) {
			$this->assertSame( 'Error', $this->get_dialog( $method, array( 'ids' => (string) $this->ids[0], 'mode' => 'default' ) )['title'] );
		}
		$this->assertSame( $rule, $rules->get_file_rule( $this->ids[0] ) );
	}

	/**
	 * The bulk action in the media library opens the dialog for the chosen files.
	 *
	 * @return void
	 */
	public function test_bulk_action(): void {
		$actions = $this->get_object()->add_bulk_action( array() );
		$this->assertCount( 1, $actions );
		$name = (string) array_key_first( $actions );
		$url  = $this->get_object()->handle_bulk_action( 'https://example.com/upload.php', $name, array( '5', '7', 'x' ) );
		$this->assertStringContainsString( $name . '=5,7,0', $url );
		$this->assertSame( 'https://example.com/', $this->get_object()->handle_bulk_action( 'https://example.com/', 'delete', array( '5' ) ) );
		$this->assertContains( $name, $this->get_object()->add_removable_query_arg( array() ) );
		$show = fn( array $get ): string => $this->call_request( array( $this->get_object(), 'show_dialog_for_bulk_action' ), $get, array() )['output'];
		$this->assertSame( '', $show( array() ) );
		$this->assertStringContainsString( 'data-ids="5,7"', $show( array( $name => '5,7' ) ) );
	}

	/**
	 * The infos about the access of a file.
	 *
	 * @return void
	 */
	public function test_infos(): void {
		$file_obj = Files::get_instance()->get_file( $this->ids[0] );
		$info     = function () use ( $file_obj ): string {
			ob_start();
			$this->get_object()->show_file_info( $file_obj );
			return (string) ob_get_clean();
		};
		$this->assertStringContainsString( 'dashicons-unlock', $info() );
		$this->assertStringContainsString( 'efml-access-link', $info() );
		$this->assertSame( 'title', $this->get_object()->add_mark( 'title', $this->ids[0] ) );

		// with a rule.
		Access_Rules::get_instance()->set_file_rule( $this->ids[0], Access_Rules::MODE_SELECTED, array( 'editor' ), array() );
		$this->assertStringContainsString( 'dashicons-lock', $info() );
		$this->assertStringContainsString( 'dashicons-lock', $this->get_object()->add_mark( 'title', $this->ids[0] ) );
		$this->assertStringContainsString( 'Editor', $this->get_object()->add_to_file_info_dialog( array( 'texts' => array() ), $file_obj )['texts'][0] );
	}
}
