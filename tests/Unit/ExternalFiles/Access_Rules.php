<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\ExternalFiles\Access_Rules and the protected files.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Local_Urls;
use ExternalFilesInMediaLibrary\ExternalFiles\Protected_Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Proxy;
use ExternalFilesInMediaLibrary\ExternalFiles\Tables;
use ExternalFilesInMediaLibrary\Plugin\Admin\Access_Dialog;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test who could load external files.
 */
class Access_Rules extends externalFilesTests {

	/**
	 * The object to test.
	 *
	 * @var \ExternalFilesInMediaLibrary\ExternalFiles\Access_Rules
	 */
	private \ExternalFilesInMediaLibrary\ExternalFiles\Access_Rules $rules;

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->rules = \ExternalFilesInMediaLibrary\ExternalFiles\Access_Rules::get_instance();
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		// move the files back and remove the directory.
		Protected_Files::get_instance()->uninstall();
		foreach ( (array) glob( wp_get_upload_dir()['basedir'] . '/efml-access-test*' ) as $file ) {
			wp_delete_file( (string) $file );
		}
		foreach ( array( '', '_roles', '_users' ) as $name ) {
			delete_option( 'eml_proxy_access' . $name );
		}
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Return the ID of an external file.
	 *
	 * @param bool $local True to save it locally.
	 *
	 * @return int
	 */
	private function add_file( bool $local = false ): int {
		$url           = self::get_test_file( 'pdf', 'http' );
		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => 'efml-access-test.pdf',
				'post_mime_type' => 'application/pdf',
			)
		);
		$this->assertIsInt( $attachment_id );
		update_post_meta( $attachment_id, EFML_POST_META_URL, $url );
		update_post_meta( $attachment_id, EFML_POST_META_AVAILABILITY, 1 );
		update_post_meta( $attachment_id, '_wp_attached_file', $local ? 'efml-access-test.pdf' : $url );
		if ( $local ) {
			file_put_contents( wp_get_upload_dir()['basedir'] . '/efml-access-test.pdf', 'test' );
			update_post_meta( $attachment_id, 'eml_locally_saved', 1 );
		}
		return $attachment_id;
	}

	/**
	 * Return the ID of an external source, optionally with a file.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return int
	 */
	private function add_source( int $attachment_id ): int {
		$term = wp_insert_term( 'efml-access-' . wp_generate_password( 8, false ), Taxonomy::get_instance()->get_name() );
		$this->assertIsArray( $term );
		wp_set_object_terms( $attachment_id, $term['term_id'], Taxonomy::get_instance()->get_name() );
		return $term['term_id'];
	}

	/**
	 * Return the ID of a new user.
	 *
	 * @param string $role The role.
	 *
	 * @return int
	 */
	private function add_user( string $role ): int {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'efml-' . strtolower( wp_generate_password( 8, false ) ),
				'user_pass'  => wp_generate_password(),
				'role'       => $role,
			)
		);
		$this->assertIsInt( $user_id );
		return $user_id;
	}

	/**
	 * Test that all files are public without any setting.
	 *
	 * @return void
	 */
	public function test_default_is_public(): void {
		$attachment_id = $this->add_file();
		$this->assertFalse( $this->rules->is_restricted( $attachment_id ) );
		$this->assertTrue( $this->rules->is_access_allowed( $attachment_id, 0 ) );
	}

	/**
	 * Test that the rule of a file is used before the one of its source, and this one before the one of the website.
	 *
	 * @return void
	 */
	public function test_order_of_rules(): void {
		$attachment_id = $this->add_file();
		$term_id       = $this->add_source( $attachment_id );
		$subscriber    = $this->add_user( 'subscriber' );

		// the website.
		update_option( 'eml_proxy_access', 'users' );
		$this->assertSame( 'global', $this->rules->get_rules( $attachment_id )['origin'] );
		$this->assertTrue( $this->rules->is_access_allowed( $attachment_id, $subscriber ) );
		$this->assertFalse( $this->rules->is_access_allowed( $attachment_id, 0 ) );

		// the external source.
		$this->rules->set_source_rule( $term_id, 'selected', array( 'author' ) );
		$this->assertSame( 'source', $this->rules->get_rules( $attachment_id )['origin'] );
		$this->assertFalse( $this->rules->is_access_allowed( $attachment_id, $subscriber ) );

		// the file, which could also be less strict.
		$this->rules->set_file_rule( $attachment_id, 'public' );
		$this->assertSame( 'file', $this->rules->get_rules( $attachment_id )['origin'] );
		$this->assertTrue( $this->rules->is_access_allowed( $attachment_id, 0 ) );

		// back to the default.
		$this->rules->set_file_rule( $attachment_id, 'default' );
		$this->assertSame( 'source', $this->rules->get_rules( $attachment_id )['origin'] );
	}

	/**
	 * Test that the rule of an external source is also used in the backend for users, who do not see this source.
	 *
	 * @return void
	 */
	public function test_source_of_other_user(): void {
		update_option( 'eml_show_all_external_sources', 0 );
		Tables::get_instance()->init();

		// add a file with a protected external source of an administrator.
		wp_set_current_user( $this->add_user( 'administrator' ) );
		$attachment_id = $this->add_file();
		$term_id       = $this->add_source( $attachment_id );
		update_term_meta( $term_id, 'user_id', get_current_user_id() );
		$this->rules->set_source_rule( $term_id, 'users' );

		// an author does not see this external source in the backend, but its rule is used.
		wp_set_current_user( $this->add_user( 'author' ) );
		set_current_screen( 'upload' );
		$this->assertNotContains( $term_id, get_terms( array( 'taxonomy' => Taxonomy::get_instance()->get_name(), 'hide_empty' => false, 'fields' => 'ids' ) ) );
		get_the_terms( $attachment_id, Taxonomy::get_instance()->get_name() );
		$this->assertTrue( $this->rules->is_restricted( $attachment_id ) );

		// also for files, which are assigned to it by this user (e.g. during the export of an upload).
		$own_file = $this->add_file();
		wp_set_object_terms( $own_file, $term_id, Taxonomy::get_instance()->get_name() );
		$this->assertTrue( $this->rules->is_restricted( $own_file ) );

		// and outside the backend.
		set_current_screen( 'front' );
		$this->assertTrue( $this->rules->is_restricted( $attachment_id ) );
		$this->assertFalse( $this->rules->is_access_allowed( $attachment_id, 0 ) );
	}

	/**
	 * Test the selection of roles and users.
	 *
	 * @return void
	 */
	public function test_selected_roles_and_users(): void {
		$attachment_id = $this->add_file();
		$subscriber    = $this->add_user( 'subscriber' );
		$this->rules->set_file_rule( $attachment_id, 'selected', array( 'author' ), array( $subscriber ) );

		$this->assertTrue( $this->rules->is_access_allowed( $attachment_id, $this->add_user( 'author' ) ) );
		$this->assertTrue( $this->rules->is_access_allowed( $attachment_id, $subscriber ) );
		$this->assertFalse( $this->rules->is_access_allowed( $attachment_id, $this->add_user( 'subscriber' ) ) );
		$this->assertTrue( $this->rules->is_access_allowed( $attachment_id, $this->add_user( 'administrator' ) ) );
		$this->assertTrue( $this->rules->is_access_allowed( $attachment_id, $this->add_user( 'editor' ) ) );
	}

	/**
	 * Test that a file with a rule is delivered by the proxy, even if it is disabled for its type, and not cached by others.
	 *
	 * @return void
	 */
	public function test_proxy_is_required(): void {
		update_option( 'eml_pdf_proxy', 0 );
		$attachment_id = $this->add_file();
		$file_obj      = Files::get_instance()->get_file( $attachment_id );
		$this->assertFalse( $file_obj->is_proxy_required() );

		$this->rules->set_file_rule( $attachment_id, 'users' );
		$this->assertTrue( $file_obj->is_proxy_required() );
		$this->assertStringStartsWith( 'private', Proxy::get_instance()->get_cache_control( $file_obj ) );
		$this->assertFalse( apply_filters( 'efml_proxy_allow_delivery', true, $file_obj ) );
		wp_set_current_user( $this->add_user( 'subscriber' ) );
		$this->assertTrue( apply_filters( 'efml_proxy_allow_delivery', true, $file_obj ) );
	}

	/**
	 * Test that the files of a deleted external source do not become public.
	 *
	 * @return void
	 */
	public function test_deleted_source(): void {
		$attachment_id = $this->add_file();
		$term_id       = $this->add_source( $attachment_id );
		$this->rules->set_source_rule( $term_id, 'users' );
		$this->rules->keep_rule_of_deleted_source( $term_id, Taxonomy::get_instance()->get_name() );
		$this->assertSame( 'users', $this->rules->get_file_rule( $attachment_id )['mode'] ?? '' );
	}

	/**
	 * Test that a locally saved file is moved to the protected directory and back.
	 *
	 * @return void
	 */
	public function test_protected_file(): void {
		$attachment_id = $this->add_file( true );
		$public_file   = wp_get_upload_dir()['basedir'] . '/efml-access-test.pdf';
		$public_url    = (string) wp_get_attachment_url( $attachment_id );

		// protect it.
		$this->rules->set_file_rule( $attachment_id, 'users' );
		Protected_Files::get_instance()->run_checks();
		$this->assertTrue( Protected_Files::get_instance()->is_stored( $attachment_id ) );
		$this->assertFileDoesNotExist( $public_file );
		$this->assertFileExists( Protected_Files::get_instance()->get_absolute_path( $attachment_id ) );

		// its URL must not contain the name of the directory.
		$url = (string) wp_get_attachment_url( $attachment_id );
		$this->assertStringContainsString( 'emlproxy=' . $attachment_id . '/efml-access-test.pdf', $url );
		$this->assertStringNotContainsString( 'efml-protected', $url );
		$this->assertSame( $attachment_id, Protected_Files::get_instance()->get_requested_file( 'efml-access-test.pdf', $attachment_id )['id'] ?? 0 );
		$this->assertSame( array(), Protected_Files::get_instance()->get_requested_file( 'other.pdf', $attachment_id ) );

		// its former URL is known.
		$this->assertSame( $attachment_id, Local_Urls::get_instance()->get_attachment_of_local_file( 'efml-access-test.pdf' ) );

		// make it public again.
		$this->rules->set_file_rule( $attachment_id, 'public' );
		Protected_Files::get_instance()->run_checks();
		$this->assertFalse( Protected_Files::get_instance()->is_stored( $attachment_id ) );
		$this->assertFileExists( $public_file );
		$this->assertSame( $public_url, (string) wp_get_attachment_url( $attachment_id ) );
	}

	/**
	 * Test that the names in the URLs of a protected image are the names on the external source.
	 *
	 * @return void
	 */
	public function test_names_of_protected_image(): void {
		$directory     = wp_get_upload_dir()['basedir'] . '/';
		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => 'efml-access-image.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		$this->assertIsInt( $attachment_id );

		// use local names, which WordPress has changed: scaled and with a number.
		$files = array(
			'efml-access-test-image-1-scaled.jpg'  => 'efml-access-image.jpg',
			'efml-access-test-image-1.jpg'         => 'efml-access-image-original.jpg',
			'efml-access-test-image-1-300x400.jpg' => 'efml-access-image-300x400.jpg',
		);
		foreach ( array_keys( $files ) as $name ) {
			file_put_contents( $directory . $name, $name );
		}
		update_post_meta( $attachment_id, '_wp_attached_file', 'efml-access-test-image-1-scaled.jpg' );
		update_post_meta(
			$attachment_id,
			'_wp_attachment_metadata',
			array(
				'width'          => 1920,
				'height'         => 2560,
				'file'           => 'efml-access-test-image-1-scaled.jpg',
				'original_image' => 'efml-access-test-image-1.jpg',
				'sizes'          => array(
					'medium' => array(
						'file'      => 'efml-access-test-image-1-300x400.jpg',
						'width'     => 300,
						'height'    => 400,
						'mime-type' => 'image/jpeg',
					),
				),
			)
		);
		update_post_meta( $attachment_id, EFML_POST_META_URL, 'https://example.com/efml-access-image.jpg' );
		update_post_meta( $attachment_id, 'eml_locally_saved', 1 );
		$this->rules->set_file_rule( $attachment_id, 'users' );
		Protected_Files::get_instance()->run_checks();
		$this->assertTrue( Protected_Files::get_instance()->is_stored( $attachment_id ) );

		// check the URLs.
		$path = 'emlproxy=' . $attachment_id . '/';
		$this->assertStringEndsWith( $path . 'efml-access-image.jpg', (string) wp_get_attachment_url( $attachment_id ) );
		$this->assertStringEndsWith( $path . 'efml-access-image-original.jpg', (string) wp_get_original_image_url( $attachment_id ) );
		$this->assertStringContainsString( 'efml-access-image-300x400.jpg', (string) wp_get_attachment_image_url( $attachment_id, 'medium' ) );
		$srcset = (string) wp_get_attachment_image_srcset( $attachment_id, 'medium' );
		$this->assertStringContainsString( 'efml-access-image-300x400.jpg', $srcset );
		$this->assertStringContainsString( 'efml-access-image.jpg', $srcset );
		$this->assertStringNotContainsString( 'scaled', $srcset );

		// each name leads to its file, also with the local names and former titles.
		$get_name = static function ( string $name ) use ( $attachment_id ): string {
			return Protected_Files::get_instance()->get_requested_file( $name, $attachment_id )['name'] ?? '';
		};
		foreach ( $files as $local_name => $proxy_name ) {
			$this->assertSame( $local_name, $get_name( $proxy_name ) );
			$this->assertSame( $local_name, $get_name( $local_name ) );
			$this->assertSame( $local_name, file_get_contents( Protected_Files::get_instance()->get_absolute_path( $attachment_id, $local_name ) ) );
		}
		add_post_meta( $attachment_id, Files::FORMER_TITLES_META, 'efml-access-image.jpg' );
		Files::get_instance()->get_file( $attachment_id )->set_title( 'A nice image' );
		$this->assertStringEndsWith( $path . 'efml-access-test-image-1.jpg', (string) wp_get_attachment_url( $attachment_id ) );
		$this->assertSame( 'efml-access-test-image-1-300x400.jpg', $get_name( 'efml-access-image-300x400.jpg' ) );
		$this->assertSame( '', $get_name( 'unknown.jpg' ) );

		// an external file is not handled here.
		$external_id = $this->add_file();
		$this->assertSame( array(), Protected_Files::get_instance()->get_requested_file( Files::get_instance()->get_file( $external_id )->get_title(), $external_id ) );
	}

	/**
	 * Test that a new public file with the same name is not overwritten.
	 *
	 * @return void
	 */
	public function test_existing_file_is_not_overwritten(): void {
		$attachment_id = $this->add_file( true );
		$public_file   = wp_get_upload_dir()['basedir'] . '/efml-access-test.pdf';
		$this->rules->set_file_rule( $attachment_id, 'users' );
		Protected_Files::get_instance()->run_checks();
		file_put_contents( $public_file, 'other' );
		$this->rules->set_file_rule( $attachment_id, 'public' );
		Protected_Files::get_instance()->run_checks();
		$this->assertSame( 'other', file_get_contents( $public_file ) );
		$moved_file = (string) get_attached_file( $attachment_id );
		$this->assertSame( 'test', file_get_contents( $moved_file ) );
		wp_delete_file( $moved_file );
		rmdir( dirname( $moved_file ) );
	}

	/**
	 * Test who could save a rule via the dialog.
	 *
	 * @return void
	 */
	public function test_save_via_dialog(): void {
		$attachment_id = $this->add_file();

		// editors are not allowed to do this by default.
		foreach ( array(
			'editor'        => array(),
			'administrator' => array( 'author' ),
		) as $role => $expected ) {
			wp_set_current_user( $this->add_user( $role ) );
			$this->call_ajax(
				array( Access_Dialog::get_instance(), 'save_via_ajax' ),
				array(
					'nonce' => wp_create_nonce( Access_Dialog::NONCE ),
					'ids'   => (string) $attachment_id,
					'mode'  => 'selected',
					'roles' => array( 'author' ),
				)
			);
			$this->assertSame( $expected, $this->rules->get_file_rule( $attachment_id )['roles'] ?? array() );
		}
	}
}
