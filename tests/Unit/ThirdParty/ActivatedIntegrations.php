<?php
/**
 * Tests for integrations with other plugins, which are simulated as active.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ThirdParty;

use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ThirdParty\Downloadlist;
use ExternalFilesInMediaLibrary\ThirdParty\MediaLibraryAssistant;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test integrations with other plugins like a website with these plugins runs them.
 *
 * The plugins are marked as active via the option "active_plugins" and their taxonomies are registered, then the
 * integrations register their hooks via init(), like in a request.
 */
class ActivatedIntegrations extends externalFilesTests {
	/**
	 * The plugins, which are simulated as active in a test.
	 *
	 * @var array<int,string>
	 */
	private array $active_plugins = array();

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_filter( 'option_active_plugins', array( $this, 'add_active_plugins' ) );
		foreach ( array( 'dl_icon_lists', 'attachment_category', 'attachment_tag' ) as $taxonomy ) {
			unregister_taxonomy( $taxonomy );
		}
		$_POST = array();
		parent::tear_down();
	}

	/**
	 * Add the simulated plugins to the active plugins.
	 *
	 * @param mixed $plugins The active plugins.
	 *
	 * @return array<int,string>
	 */
	public function add_active_plugins( mixed $plugins ): array {
		return array_merge( is_array( $plugins ) ? $plugins : array(), $this->active_plugins );
	}

	/**
	 * Mark the given plugin as active.
	 *
	 * @param string $plugin_file The file of the plugin.
	 *
	 * @return void
	 */
	private function activate( string $plugin_file ): void {
		$this->active_plugins[] = $plugin_file;
		add_filter( 'option_active_plugins', array( $this, 'add_active_plugins' ) );
	}

	/**
	 * Return an external file.
	 *
	 * @return File
	 */
	private function add_external_file(): File {
		$attachment_id = self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );
		update_post_meta( $attachment_id, EFML_POST_META_URL, 'https://example.com/efml-integration.pdf' );
		update_post_meta( $attachment_id, EFML_POST_META_AVAILABILITY, 1 );
		$external_file_obj = Files::get_instance()->get_file( $attachment_id );
		$this->assertTrue( $external_file_obj->is_valid() );
		return $external_file_obj;
	}

	/**
	 * Test the integration of "Download List with Icons": its hooks are only used with the active plugin, the lists
	 * could be chosen for imports and synchronizations, and files are saved in them.
	 *
	 * @return void
	 */
	public function test_downloadlist(): void {
		$integration = Downloadlist::get_instance();

		// without the plugin no hook is used.
		$integration->init();
		$this->assertFalse( has_filter( 'efml_add_dialog', array( $integration, 'add_option_for_list_import' ) ) );

		// with the plugin its hooks are used.
		$this->activate( 'download-list-block-with-icons/download-list-block-with-icons.php' );
		register_taxonomy( 'dl_icon_lists', 'attachment' );
		$integration->init();
		$this->assertNotFalse( has_filter( 'efml_add_dialog', array( $integration, 'add_option_for_list_import' ) ) );

		// without lists the form of the synchronization is unchanged.
		$source = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->add( 'ftp', 'ftp://example.com/efml-dl/', array() );
		$this->assertSame( '<form>', apply_filters( 'efml_sync_configure_form', '<form>', $source ) );

		// with lists they could be chosen, the saved one is marked.
		$list = wp_insert_term( 'EFML list', 'dl_icon_lists' );
		$this->assertIsArray( $list );
		$list_id = absint( $list['term_id'] );
		do_action( 'efml_sync_save_config', array( 'term_id' => $source, 'downloadlistlist' => $list_id ) );
		$this->assertSame( $list_id, absint( get_term_meta( $source, 'downloadlistlist', true ) ) );
		$form = (string) apply_filters( 'efml_sync_configure_form', '<form>', $source );
		$this->assertStringContainsString( 'EFML list', $form );
		$this->assertMatchesRegularExpression( '/value="' . $list_id . '"[^>]*selected/', $form );

		// the import dialog offers the lists.
		$dialog = $integration->add_option_for_list_import( array( 'texts' => array() ) );
		$this->assertStringContainsString( 'EFML list', implode( '', $dialog['texts'] ) );

		// a file of an import is saved in the chosen list.
		$external_file_obj = $this->add_external_file();
		$_POST             = array( 'downloadlistlist' => (string) $list_id );
		$integration->save_file_in_list( $external_file_obj );
		$this->assertTrue( has_term( $list_id, 'dl_icon_lists', $external_file_obj->get_id() ) );

		// a file of a synchronization is saved in the list of its external source.
		$_POST = array();
		$other = $this->add_external_file();
		do_action( 'efml_before_sync', 'ftp://example.com/efml-dl/', array(), $source );
		do_action( 'efml_after_file_save', $other, array(), $other->get_url( true ) );
		$this->assertTrue( has_term( $list_id, 'dl_icon_lists', $other->get_id() ) );

		// the links to available external files get the attribute "external".
		$this->assertSame( 'external', apply_filters( 'downloadlist_rel_attribute', 'nofollow', array( 'id' => $external_file_obj->get_id() ) ) );
		$this->assertSame( 'nofollow', apply_filters( 'downloadlist_rel_attribute', 'nofollow', array() ) );

		// the setting of the list could be removed.
		do_action( 'efml_sync_save_config', array( 'term_id' => $source, 'downloadlistlist' => 0 ) );
		$this->assertSame( '', get_term_meta( $source, 'downloadlistlist', true ) );
	}

	/**
	 * Test the integration of "Media Library Assistant": categories could be chosen for synchronizations, and files of
	 * imports and synchronizations are saved in them.
	 *
	 * @return void
	 */
	public function test_media_library_assistant(): void {
		$integration = MediaLibraryAssistant::get_instance();
		$this->activate( 'media-library-assistant/index.php' );
		register_taxonomy( 'attachment_category', 'attachment' );
		register_taxonomy( 'attachment_tag', 'attachment' );
		$integration->init();
		$this->assertContains( $integration, (array) apply_filters( 'efml_folder_structure_integrations', array() ) );

		$category = wp_insert_term( 'EFML category', 'attachment_category' );
		$this->assertIsArray( $category );
		$category_id = absint( $category['term_id'] );

		// the categories could be chosen for a synchronization.
		$source = \easyDirectoryListingForWordPress\Taxonomy::get_instance()->add( 'ftp', 'ftp://example.com/efml-mla/', array() );
		$this->assertStringContainsString( 'EFML category', (string) apply_filters( 'efml_sync_configure_form', '<form>', $source ) );
		$_POST = array( 'fields' => array( 'mla_categories' => array( $category_id => 1 ) ) );
		do_action( 'efml_sync_save_config', array( 'term_id' => $source ) );
		$this->assertSame( array( $category_id ), array_map( 'absint', (array) get_term_meta( $source, 'mla_categories', true ) ) );

		// a file of an import is saved in the chosen categories.
		$external_file_obj = $this->add_external_file();
		$_POST             = array( 'mla_categories' => array( $category_id => 1 ) );
		$integration->save_url_in_categories( $external_file_obj );
		$this->assertTrue( has_term( $category_id, 'attachment_category', $external_file_obj->get_id() ) );

		// a file of a synchronization is saved in the categories of its external source.
		$_POST = array();
		$other = $this->add_external_file();
		do_action( 'efml_before_sync', 'ftp://example.com/efml-mla/', array(), $source );
		do_action( 'efml_after_file_save', $other, array(), $other->get_url( true ) );
		$this->assertTrue( has_term( $category_id, 'attachment_category', $other->get_id() ) );

		// the categories could be removed from the external source.
		$_POST = array( 'fields' => array() );
		do_action( 'efml_sync_save_config', array( 'term_id' => $source ) );
		$this->assertSame( '', get_term_meta( $source, 'mla_categories', true ) );
	}
}
