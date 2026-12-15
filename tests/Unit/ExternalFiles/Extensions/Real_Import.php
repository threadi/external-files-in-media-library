<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Real_Import.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles\Extensions;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Real_Import.
 */
class Real_Import extends externalFilesTests {

	/**
	 * Test if a URL is imported as real local file, if this is requested for an import
	 * and the extension is not enabled for the synchronization.
	 *
	 * @return void
	 */
	public function test_real_import_saves_local_file(): void {
		// the extension is not enabled for the synchronization.
		update_option( 'eml_sync_extensions', array() );

		// get the amount of files before the import.
		$count = $this->get_media_file_count();

		// import the URL as real file.
		$_POST['real_import'] = 1;
		$result               = \ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( self::get_test_file( 'pdf', 'http' ) );
		unset( $_POST['real_import'] );
		$this->assertTrue( $result );

		// a file has been added, but not as external file.
		$this->assertSame( $count + 1, $this->get_media_file_count() );
		$this->assertFalse( \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_file_by_url( self::get_test_file( 'pdf', 'http' ) ) );

		// get the added file.
		$attachments = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'any',
				'numberposts' => 1,
				'orderby'     => 'ID',
				'order'       => 'DESC',
			)
		);
		$this->assertCount( 1, $attachments );

		// it is a complete local file.
		$this->assertSame( 'application/pdf', $attachments[0]->post_mime_type );
		$this->assertNotEmpty( $attachments[0]->post_title );
		$file = get_attached_file( $attachments[0]->ID );
		$this->assertIsString( $file );
		$this->assertFileExists( $file );
		$this->assertEmpty( get_post_meta( $attachments[0]->ID, EFML_POST_META_URL, true ) );
	}

	/**
	 * Tear down after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		unset( $_POST['real_import'], $_REQUEST['real_import'] );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Log in a new user with the capability for external files and optional the capability for real imports.
	 *
	 * @param bool $with_real_import True to give the user the capability for real imports.
	 *
	 * @return void
	 */
	private function login_user( bool $with_real_import ): void {
		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$user->add_cap( EFML_CAP_NAME );
		if ( $with_real_import ) {
			$user->add_cap( 'efml_cap_tools_real_import' );
		}
		wp_set_current_user( $user->ID );
	}

	/**
	 * Test that the request for a real import is ignored for a user without the permission for it, so the URL is
	 * imported as external file (e.g. a manipulated AJAX request of the import dialog).
	 *
	 * @return void
	 */
	public function test_request_of_user_without_permission_is_ignored(): void {
		// the extension is not enabled for the synchronization.
		update_option( 'eml_sync_extensions', array() );

		// a user without the permission for real imports requests it.
		$this->login_user( false );
		$_POST['real_import']    = 1;
		$_REQUEST['real_import'] = 1;

		// the request is checked before it is processed.
		\ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Real_Import::get_instance()->remove_not_allowed_request();
		$this->assertArrayNotHasKey( 'real_import', $_POST );
		$this->assertArrayNotHasKey( 'real_import', $_REQUEST );

		// the URL is imported as external file.
		$this->assertTrue( \ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( self::get_test_file( 'pdf', 'http' ) ) );
		$external_file_obj = \ExternalFilesInMediaLibrary\ExternalFiles\Files::get_instance()->get_file_by_url( self::get_test_file( 'pdf', 'http' ) );
		$this->assertInstanceOf( \ExternalFilesInMediaLibrary\ExternalFiles\File::class, $external_file_obj );
		$this->assertTrue( $external_file_obj->is_valid() );
	}

	/**
	 * Test that the request for a real import is used for a user with the permission for it.
	 *
	 * @return void
	 */
	public function test_request_of_user_with_permission_is_used(): void {
		// the extension is not enabled for the synchronization.
		update_option( 'eml_sync_extensions', array() );

		// a user with the permission for real imports requests it.
		$this->login_user( true );
		$_POST['real_import'] = 1;

		// the request is kept.
		\ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Real_Import::get_instance()->remove_not_allowed_request();
		$this->assertSame( 1, $_POST['real_import'] );
		$this->assertTrue( \ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Real_Import::get_instance()->import_local_on_real_import( false ) );
	}

	/**
	 * Test that requests without a logged-in user (e.g. cron and WP CLI) keep the real import.
	 *
	 * @return void
	 */
	public function test_request_without_user_is_used(): void {
		wp_set_current_user( 0 );
		$_POST['real_import'] = 1;

		\ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Real_Import::get_instance()->remove_not_allowed_request();
		$this->assertSame( 1, $_POST['real_import'] );
	}

	/**
	 * Test that the request is checked before the actions of the backend and of the REST API are processed.
	 *
	 * @return void
	 */
	public function test_check_is_registered_for_backend_and_rest_api(): void {
		$real_import_obj = \ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Real_Import::get_instance();
		$this->assertSame( 1, has_action( 'admin_init', array( $real_import_obj, 'remove_not_allowed_request' ) ) );
		$this->assertNotFalse( has_filter( 'rest_request_before_callbacks', array( $real_import_obj, 'remove_not_allowed_request_in_rest' ) ) );

		// the REST API check removes the request and returns the response unchanged.
		$this->login_user( false );
		$_POST['real_import'] = 1;
		$this->assertSame( 'response', $real_import_obj->remove_not_allowed_request_in_rest( 'response' ) );
		$this->assertArrayNotHasKey( 'real_import', $_POST );
	}

	/**
	 * Test that the import dialog shows the option for real imports only to users with the permission for it.
	 *
	 * @return void
	 */
	public function test_option_in_import_dialog_only_with_permission(): void {
		// enable the extension for the import dialog.
		update_option( 'eml_import_extensions', array( 'real_import' ) );
		$real_import_obj = \ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Real_Import::get_instance();

		// without permission: no option.
		$this->login_user( false );
		$dialog = $real_import_obj->add_option_in_form( array( 'texts' => array() ), array() );
		$this->assertEmpty( $dialog['texts'] );

		// with permission: the option.
		$this->login_user( true );
		$dialog = $real_import_obj->add_option_in_form( array( 'texts' => array() ), array() );
		$this->assertCount( 1, $dialog['texts'] );
		$this->assertStringContainsString( 'name="real_import"', $dialog['texts'][0] );
	}

	/**
	 * Test that a user without the permission for real imports could neither see nor change this setting of an
	 * external source for its synchronization.
	 *
	 * @return void
	 */
	public function test_sync_setting_only_with_permission(): void {
		// enable the extension for the synchronization.
		update_option( 'eml_sync_extensions', array( 'real_import' ) );
		$real_import_obj = \ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Real_Import::get_instance();

		// create an external source with enabled real import.
		$term    = wp_insert_term( 'https://example.com/real-import/', \easyDirectoryListingForWordPress\Taxonomy::get_instance()->get_name() );
		$term_id = absint( $term['term_id'] );
		update_term_meta( $term_id, 'real_import', 1 );

		// without permission: the option is not shown and saving the form does not remove the setting.
		$this->login_user( false );
		$this->assertStringNotContainsString( 'real_import', $real_import_obj->add_option_on_sync_config( '', $term_id ) );
		$real_import_obj->save_sync_settings( array( 'term_id' => (string) $term_id ) );
		$this->assertSame( '1', (string) get_term_meta( $term_id, 'real_import', true ) );

		// with permission: the option is shown and could be disabled.
		$this->login_user( true );
		$this->assertStringContainsString( 'name="real_import"', $real_import_obj->add_option_on_sync_config( '', $term_id ) );
		$real_import_obj->save_sync_settings( array( 'term_id' => (string) $term_id ) );
		$this->assertSame( '', (string) get_term_meta( $term_id, 'real_import', true ) );
	}
}
