<?php
/**
 * Tests for the support of the plugin MediaCommander.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ThirdParty;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\Plugin\Request;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\MediaCommanderTrait;

/**
 * Object to test the support of MediaCommander, which saves its folders in own tables.
 */
class MediaCommander extends externalFilesTests {
	use MediaCommanderTrait;

	/**
	 * Return the integration, initialized with the active plugin.
	 *
	 * @param int|null $security_profile The security profile of the folders of the media library.
	 *
	 * @return \ExternalFilesInMediaLibrary\ThirdParty\MediaCommander
	 */
	private function get_integration( ?int $security_profile = -1 ): \ExternalFilesInMediaLibrary\ThirdParty\MediaCommander {
		$this->enable_mediacommander( $security_profile );
		$integration = \ExternalFilesInMediaLibrary\ThirdParty\MediaCommander::get_instance();
		$integration->init();
		return $integration;
	}

	/**
	 * Return an imported external file.
	 *
	 * @return File
	 */
	private function get_external_file(): File {
		$url = self::get_test_file( 'pdf', 'http' );
		$this->assertTrue( \ExternalFilesInMediaLibrary\ExternalFiles\Import::get_instance()->add_url( $url ) );
		$external_file_obj = Files::get_instance()->get_file_by_url( $url );
		$this->assertInstanceOf( File::class, $external_file_obj );
		return $external_file_obj;
	}

	/**
	 * Test the availability: only with the active plugin and enabled folders of the media library.
	 *
	 * @return void
	 */
	public function test_availability(): void {
		$integration = $this->get_integration();
		$this->assertTrue( $integration->is_folder_structure_available() );
		$this->assertContains( $integration, \ExternalFilesInMediaLibrary\ExternalFiles\Folder_Structure::get_instance()->get_integrations() );

		// the Pro version.
		update_option( 'active_plugins', array( 'mediacommander-pro/mediacommander.php' ) );
		$this->assertTrue( $integration->is_folder_structure_available() );

		// without the plugin.
		update_option( 'active_plugins', array() );
		$this->assertFalse( $integration->is_folder_structure_available() );

		// with disabled folders of the media library.
		$this->enable_mediacommander( null );
		$this->assertFalse( $integration->is_folder_structure_available() );
	}

	/**
	 * Test the selection of the folders: only folders of the media library, which the actual user could use, as tree.
	 *
	 * @return void
	 */
	public function test_folder_selection(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		$integration = $this->get_integration();
		$photos      = $this->add_mediacommander_folder( 'Photos' );
		$holidays    = $this->add_mediacommander_folder( 'Holidays', $photos );
		$this->add_mediacommander_folder( 'Personal', 0, $user_id );
		$this->add_mediacommander_folder( 'Posts', 0, 0, 'post' );
		$term_id = Taxonomy::get_instance()->add( 'local', 'file:///tmp/efml-mediacommander/', array() );
		update_term_meta( $term_id, 'mediacommander_folder', $holidays );

		// the configuration of the synchronization marks the chosen folder.
		$form = $integration->add_folder_selection( '', $term_id );
		$this->assertStringContainsString( '<option value="' . $photos . '">Photos</option>', $form );
		$this->assertStringContainsString( '<option value="' . $holidays . '" selected=\'selected\'>— Holidays</option>', $form );
		$this->assertStringNotContainsString( 'Personal', $form );
		$this->assertStringNotContainsString( 'Posts', $form );

		// the dialog of the import.
		$dialog = $integration->add_option_for_folder_import( array( 'texts' => array() ) );
		$this->assertCount( 1, $dialog['texts'] );
		$this->assertStringContainsString( 'name="mediacommander_folder"', $dialog['texts'][0] );

		// with personal folders the user sees only its own folders.
		$this->enable_mediacommander( -2 );
		$this->add_mediacommander_folder( 'Common' );
		$this->add_mediacommander_folder( 'Mine', 0, $user_id );
		$form = $integration->add_folder_selection( '', $term_id );
		$this->assertStringContainsString( 'Mine', $form );
		$this->assertStringNotContainsString( 'Common', $form );

		// without folders nothing is added.
		$this->enable_mediacommander();
		$this->assertSame( '', $integration->add_folder_selection( '', $term_id ) );
		$this->assertSame( array( 'texts' => array() ), $integration->add_option_for_folder_import( array( 'texts' => array() ) ) );
	}

	/**
	 * Test the saving of the folder of the synchronization: only folders, which the user could use, are saved.
	 *
	 * @return void
	 */
	public function test_save_sync_settings(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		$integration = $this->get_integration();
		$photos      = $this->add_mediacommander_folder( 'Photos' );
		$personal    = $this->add_mediacommander_folder( 'Personal', 0, $user_id + 1 );
		$term_id     = Taxonomy::get_instance()->add( 'local', 'file:///tmp/efml-mediacommander/', array() );

		$integration->save_sync_settings( array( 'term_id' => (string) $term_id, 'mediacommander_folder' => (string) $photos ) );
		$this->assertSame( $photos, absint( get_term_meta( $term_id, 'mediacommander_folder', true ) ) );

		// a folder of another user is not saved.
		$integration->save_sync_settings( array( 'term_id' => (string) $term_id, 'mediacommander_folder' => (string) $personal ) );
		$this->assertSame( '', get_term_meta( $term_id, 'mediacommander_folder', true ) );

		// no folder removes the setting.
		update_term_meta( $term_id, 'mediacommander_folder', $photos );
		$integration->save_sync_settings( array( 'term_id' => (string) $term_id, 'mediacommander_folder' => '0' ) );
		$this->assertSame( '', get_term_meta( $term_id, 'mediacommander_folder', true ) );
	}

	/**
	 * Test the import in the folder, which has been chosen in the dialog.
	 *
	 * @return void
	 */
	public function test_import_in_chosen_folder(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		$integration = $this->get_integration();
		$photos      = $this->add_mediacommander_folder( 'Photos' );
		$personal    = $this->add_mediacommander_folder( 'Personal', 0, $user_id + 1 );

		// the import with chosen folder assigns the file to it.
		Request::set_test_values( INPUT_POST, array( 'mediacommander_folder' => (string) $photos ) );
		$external_file_obj = $this->get_external_file();
		$this->assertSame( array( $photos => false ), $this->get_mediacommander_assignments( $external_file_obj->get_id() ) );
		$this->assertSame( 1, $this->get_mediacommander_folders()[ $photos ]['count'] );

		// a folder of another user is not used.
		Request::set_test_values( INPUT_POST, array( 'mediacommander_folder' => (string) $personal ) );
		$integration->save_url_in_folder( $external_file_obj );
		$this->assertSame( array( $photos => false ), $this->get_mediacommander_assignments( $external_file_obj->get_id() ) );
	}

	/**
	 * Test the assignment of a file: it leaves its other folder of the same owner, its links and its folders of other
	 * owners are kept, the counters are updated.
	 *
	 * @return void
	 */
	public function test_assign_file_moves_it(): void {
		$integration   = $this->get_integration();
		$old           = $this->add_mediacommander_folder( 'Old' );
		$linked        = $this->add_mediacommander_folder( 'Linked' );
		$personal      = $this->add_mediacommander_folder( 'Personal', 0, 5 );
		$new           = $this->add_mediacommander_folder( 'New' );
		$attachment_id = self::factory()->attachment->create_upload_object( TESTS_PLUGIN_DIR . '/tests/Data/example.pdf' );
		$this->add_to_mediacommander_folder( $attachment_id, $old );
		$this->add_to_mediacommander_folder( $attachment_id, $linked, true );
		$this->add_to_mediacommander_folder( $attachment_id, $personal );

		$integration->assign_file( $attachment_id, $new );
		$integration->assign_file( $attachment_id, $new );

		$this->assertSame(
			array(
				$linked   => true,
				$personal => false,
				$new      => false,
			),
			$this->get_mediacommander_assignments( $attachment_id )
		);
		$folders = $this->get_mediacommander_folders();
		$this->assertSame( 0, $folders[ $old ]['count'] );
		$this->assertSame( 1, $folders[ $new ]['count'] );

		// a folder, which does not exist, changes nothing.
		$integration->assign_file( $attachment_id, 9999 );
		$this->assertCount( 3, $this->get_mediacommander_assignments( $attachment_id ) );
	}

	/**
	 * Test the folders, which are created: subfolders get the owner of their parent, existing folders are used.
	 *
	 * @return void
	 */
	public function test_get_or_create_folder(): void {
		$integration = $this->get_integration( -2 );
		$personal    = $this->add_mediacommander_folder( 'Personal', 0, 7 );

		$holidays = $integration->get_or_create_folder( $personal, 'Holidays' );
		$this->assertGreaterThan( 0, $holidays );
		$this->assertSame( $holidays, $integration->get_or_create_folder( $personal, 'Holidays' ) );
		$this->assertTrue( $integration->folder_exists( $holidays ) );
		$folder = $this->get_mediacommander_folders()[ $holidays ];
		$this->assertSame( 'Holidays', $folder['title'] );
		$this->assertSame( $personal, $folder['parent'] );
		$this->assertSame( 7, $folder['owner'] );

		// a parent, which does not exist.
		$this->assertSame( 0, $integration->get_or_create_folder( 9999, 'Holidays' ) );
		$this->assertFalse( $integration->folder_exists( 9999 ) );
		$this->assertFalse( $integration->folder_exists( 0 ) );
	}

	/**
	 * Test the folder, under which the structure is created.
	 *
	 * @return void
	 */
	public function test_target_folder(): void {
		$integration = $this->get_integration();
		$photos      = $this->add_mediacommander_folder( 'Photos' );
		$term_id     = Taxonomy::get_instance()->add( 'local', 'file:///tmp/efml-mediacommander/', array() );

		// common folders: the top level without chosen folder.
		$this->assertSame( 0, $integration->get_target_folder( $term_id ) );

		// the chosen folder.
		update_term_meta( $term_id, 'mediacommander_folder', $photos );
		$this->assertSame( $photos, $integration->get_target_folder( $term_id ) );

		// a chosen folder, which does not exist anymore.
		update_term_meta( $term_id, 'mediacommander_folder', 9999 );
		$this->assertSame( -1, $integration->get_target_folder( $term_id ) );

		// personal folders without user (e.g. via cron) could not use the top level.
		delete_term_meta( $term_id, 'mediacommander_folder' );
		$this->enable_mediacommander( -2 );
		wp_set_current_user( 0 );
		$this->assertSame( -1, $integration->get_target_folder( $term_id ) );
		$this->assertSame( 0, $integration->get_or_create_folder( 0, 'Photos' ) );

		// with user they use its top level.
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
		$this->assertSame( 0, $integration->get_target_folder( $term_id ) );
		$folder_id = $integration->get_or_create_folder( 0, 'Photos' );
		$this->assertSame( $user_id, $this->get_mediacommander_folders()[ $folder_id ]['owner'] );
	}

	/**
	 * Test that the replacement of files of MediaCommander is removed only for external files.
	 *
	 * @return void
	 */
	public function test_replace_media_only_for_local_files(): void {
		$integration = $this->get_integration();
		$fields      = array( 'mediacommander-replace-media' => array( 'html' => 'button' ) );

		$external_file_obj = $this->get_external_file();
		$this->assertSame( array(), $integration->remove_replace_media( $fields, get_post( $external_file_obj->get_id() ) ) );

		$attachment_id = self::factory()->attachment->create_upload_object( TESTS_PLUGIN_DIR . '/tests/Data/example.pdf' );
		$this->assertSame( $fields, $integration->remove_replace_media( $fields, get_post( $attachment_id ) ) );
	}
}
