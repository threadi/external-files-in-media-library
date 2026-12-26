<?php
/**
 * Tests for the scripts and styles of this plugin in the backend.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin\Admin;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients;
use ExternalFilesInMediaLibrary\ExternalFiles\Restore;
use ExternalFilesInMediaLibrary\Plugin\Admin\Admin;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use WP_Screen;

/**
 * Object to test the scripts and styles of this plugin in the backend.
 */
class Scripts extends externalFilesTests {
	/**
	 * The handle of the script for the command palette of WordPress.
	 *
	 * The command palette is available on every page of the backend, so its script is loaded on every page and is
	 * not part of the other tests (see test_command_palette_on_every_page()).
	 */
	private const COMMAND_PALETTE = 'external-files-in-media-library-commands';

	/**
	 * Prepare each test: an administrator without hints of this plugin.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( 'etfw_transients', array() );
		$this->reset_scripts();
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->reset_scripts();
		parent::tear_down();
	}

	/**
	 * Remove all added scripts and styles.
	 *
	 * @return void
	 */
	private function reset_scripts(): void {
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;

		// easy-transients-for-wordpress adds its files only once per request.
		$property = new \ReflectionProperty( Transients::class, 'files_enqueued' );
		$property->setValue( Transients::get_instance(), false );
	}

	/**
	 * Add the scripts and styles for the given page like WordPress and return the added ones of this plugin.
	 *
	 * @param string $hook The hook of the page.
	 *
	 * @return array<int,string>
	 */
	private function get_scripts_for_page( string $hook ): array {
		set_current_screen( $hook );
		do_action( 'admin_enqueue_scripts', $hook );
		return $this->get_plugin_scripts();
	}

	/**
	 * Add the scripts and styles for the list of terms of the given taxonomy like WordPress and return the added ones
	 * of this plugin.
	 *
	 * @param string $taxonomy The taxonomy.
	 *
	 * @return array<int,string>
	 */
	private function get_scripts_for_terms( string $taxonomy ): array {
		$screen           = WP_Screen::get( 'edit-tags' );
		$screen->taxonomy = $taxonomy;
		$screen->set_current_screen();
		do_action( 'admin_enqueue_scripts', 'edit-tags.php' );
		return $this->get_plugin_scripts();
	}

	/**
	 * Return the added scripts and styles of this plugin, including its libraries, except the script for the command
	 * palette.
	 *
	 * @return array<int,string>
	 */
	private function get_plugin_scripts(): array {
		$handles = array();
		foreach ( array( 'js' => wp_scripts(), 'css' => wp_styles() ) as $type => $dependencies ) {
			foreach ( $dependencies->queue as $handle ) {
				$src = (string) ( $dependencies->registered[ $handle ]->src ?? '' );
				if ( self::COMMAND_PALETTE !== $handle && str_starts_with( $src, Helper::get_plugin_url() ) ) {
					$handles[] = $type . ':' . $handle;
				}
			}
		}
		sort( $handles );
		return $handles;
	}

	/**
	 * Add a hint of this plugin.
	 *
	 * @param string $message The message of the hint.
	 *
	 * @return void
	 */
	private function add_hint( string $message ): void {
		$transient_obj = Transients::get_instance()->add();
		$transient_obj->set_name( 'efml_test_hint' );
		$transient_obj->set_message( $message );
		$transient_obj->set_type( 'success' );
		$transient_obj->save();
	}

	/**
	 * Test that a page without anything of this plugin (e.g. the list of posts) gets no scripts and styles of it.
	 *
	 * @return void
	 */
	public function test_no_scripts_on_other_pages(): void {
		$this->assertSame( array(), $this->get_scripts_for_page( 'edit.php' ) );
		$this->assertSame( array(), $this->get_scripts_for_page( 'index.php' ) );
	}

	/**
	 * Test that the script for the command palette is loaded on every page: the command palette of WordPress is
	 * available everywhere.
	 *
	 * @return void
	 */
	public function test_command_palette_on_every_page(): void {
		// bail if the scripts have not been built (e.g. without "npm run build").
		if ( ! file_exists( Helper::get_plugin_path() . 'js/commands/commands.asset.php' ) ) {
			$this->markTestSkipped( 'The script for the command palette has not been built.' );
		}

		set_current_screen( 'edit.php' );
		do_action( 'admin_enqueue_scripts', 'edit.php' );
		$this->assertTrue( wp_script_is( self::COMMAND_PALETTE ) );
	}

	/**
	 * Test that the libraries do not add the scripts on every page anymore.
	 *
	 * @return void
	 */
	public function test_libraries_do_not_add_scripts_on_every_page(): void {
		$this->assertFalse( has_action( 'admin_enqueue_scripts', array( Settings::get_instance()->get_settings_obj(), 'add_dialog' ) ) );
		$this->assertFalse( has_action( 'admin_enqueue_scripts', array( Transients::get_instance(), 'add_scripts' ) ) );
	}

	/**
	 * Test that the pages of this plugin get the dialogs and the styles.
	 *
	 * @return void
	 */
	public function test_scripts_on_pages_of_the_plugin(): void {
		foreach ( array( 'upload.php', 'settings_page_eml_settings', 'media_page_efml_local_directories' ) as $hook ) {
			$this->reset_scripts();
			$scripts = $this->get_scripts_for_page( $hook );
			$this->assertContains( 'js:easy-dialog-for-wordpress', $scripts, $hook );
			$this->assertContains( 'css:easy-dialog-for-wordpress', $scripts, $hook );
			$this->assertContains( 'css:eml-public-admin', $scripts, $hook );
			$this->assertContains( 'js:eml-admin', $scripts, $hook );
		}
	}

	/**
	 * Test that the list of plugins gets only the styles for the links of this plugin.
	 *
	 * @return void
	 */
	public function test_scripts_on_list_of_plugins(): void {
		$this->assertSame( array( 'css:eml-public-admin' ), $this->get_scripts_for_page( 'plugins.php' ) );
	}

	/**
	 * Test that the dialog before the deactivation adds the scripts for dialogs in the list of plugins.
	 *
	 * @return void
	 */
	public function test_deactivation_dialog_adds_dialog_scripts(): void {
		$this->get_scripts_for_page( 'plugins.php' );

		// add an exported file, so the dialog is shown.
		$attachment_id = self::factory()->attachment->create();
		update_post_meta( $attachment_id, 'eml_exported_file', 'https://example.com/file.pdf' );

		$links = Restore::get_instance()->add_deactivation_dialog( array( 'deactivate' => '<a href="plugins.php?action=deactivate">Deactivate</a>' ) );

		$this->assertStringContainsString( 'easy-dialog-for-wordpress', $links['deactivate'] );
		$this->assertContains( 'js:easy-dialog-for-wordpress', $this->get_plugin_scripts() );
		$this->assertContains( 'css:easy-dialog-for-wordpress', $this->get_plugin_scripts() );
	}

	/**
	 * Test that a hint of this plugin adds the scripts and styles for hints, but no dialog.
	 *
	 * @return void
	 */
	public function test_scripts_for_hint(): void {
		$this->add_hint( 'A hint.' );

		$this->assertSame( array( 'css:eml-public-admin', 'css:etfw-transients', 'js:easy-transients-for-wordpress' ), $this->get_scripts_for_page( 'edit.php' ) );
	}

	/**
	 * Test that a hint of this plugin with a dialog adds also the scripts for dialogs.
	 *
	 * @return void
	 */
	public function test_scripts_for_hint_with_dialog(): void {
		$this->add_hint( 'A hint. <a href="#" class="button easy-dialog-for-wordpress" data-dialog="{}">Do it</a>' );

		$scripts = $this->get_scripts_for_page( 'edit.php' );
		$this->assertContains( 'js:easy-dialog-for-wordpress', $scripts );
		$this->assertContains( 'js:easy-transients-for-wordpress', $scripts );
	}

	/**
	 * Test that a hint, which has been added after the scripts, adds its scripts before the hints are shown.
	 *
	 * @return void
	 */
	public function test_scripts_for_hint_added_later(): void {
		$this->assertSame( array(), $this->get_scripts_for_page( 'edit.php' ) );

		$this->add_hint( 'A hint.' );
		ob_start();
		do_action( 'admin_notices' );
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'A hint.', $output );
		$this->assertContains( 'js:easy-transients-for-wordpress', $this->get_plugin_scripts() );
	}

	/**
	 * Test that a user, who does not see the hints, gets no scripts for them.
	 *
	 * @return void
	 */
	public function test_no_scripts_for_hint_without_capability(): void {
		$this->add_hint( 'A hint.' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( array(), $this->get_scripts_for_page( 'edit.php' ) );
		$this->assertTrue( Admin::get_instance()->is_plugin_page( 'upload.php' ) );
	}

	/**
	 * Test that the list of the categories of posts gets no scripts of this plugin, but the list of external sources.
	 *
	 * The library for the directory listing adds its scripts on every list of terms: it is not part of this test.
	 *
	 * @return void
	 */
	public function test_scripts_on_lists_of_terms(): void {
		$scripts = array_values( array_filter( $this->get_scripts_for_terms( 'category' ), static fn( $handle ) => ! str_contains( $handle, 'easy-directory-listing' ) ) );
		$this->assertSame( array(), $scripts );

		$this->reset_scripts();
		$scripts = $this->get_scripts_for_terms( Taxonomy::get_instance()->get_name() );
		$this->assertContains( 'js:easy-dialog-for-wordpress', $scripts );
		$this->assertContains( 'js:eml-admin', $scripts );
		$this->assertContains( 'js:efml-connection-test', $scripts );
	}
}
