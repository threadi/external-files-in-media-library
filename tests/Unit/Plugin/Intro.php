<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\Plugin\Intro.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients;
use ExternalFilesInMediaLibrary\Plugin\Admin\Admin;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\Plugin\Intro.
 */
class Intro extends externalFilesTests {
	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		// bail if Driver.js is not available (it is copied via "npm run build").
		if ( ! file_exists( Helper::get_plugin_path() . 'admin/driverjs/driver.js.iife.js' ) ) {
			$this->markTestSkipped( 'Driver.js is not available.' );
		}

		// configure the hints like a request does it.
		Admin::get_instance()->configure_transients();
	}

	/**
	 * Clean up after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->delete_welcome_hint();
		$this->dequeue_intro();
		parent::tear_down();
	}

	/**
	 * Save the welcome hint with the button to start the intro, like the activation does it.
	 *
	 * @return void
	 */
	private function save_welcome_hint(): void {
		$transient_obj = Transients::get_instance()->add();
		$transient_obj->set_name( 'eml_welcome' );
		$transient_obj->set_message( '<a href="#" class="button button-primary efml-intro-start">Show me how it works</a>' );
		$transient_obj->set_type( 'success' );
		$transient_obj->save();
	}

	/**
	 * Delete the welcome hint and its dismissal.
	 *
	 * @return void
	 */
	private function delete_welcome_hint(): void {
		Transients::get_instance()->get_transient_by_name( 'eml_welcome' )->delete_dismiss();
		Helper::delete_hint( 'eml_welcome' );
	}

	/**
	 * Remove the scripts of the intro from the queue.
	 *
	 * Both are removed, as a script counts as enqueued as long as an enqueued script depends on it.
	 *
	 * @return void
	 */
	private function dequeue_intro(): void {
		wp_dequeue_script( 'efml-intro-custom' );
		wp_dequeue_script( 'efml-driver' );
	}

	/**
	 * Return whether the scripts of the intro are loaded on a page of the backend.
	 *
	 * @return bool
	 */
	private function is_intro_loaded(): bool {
		$this->dequeue_intro();
		\ExternalFilesInMediaLibrary\Plugin\Intro::get_instance()->add_js();
		return wp_script_is( 'efml-driver' );
	}

	/**
	 * Test that the scripts of the intro are only loaded, if the welcome hint with its button is shown to the user.
	 *
	 * @return void
	 */
	public function test_scripts_only_with_visible_welcome_hint(): void {
		$administrator = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$editor        = self::factory()->user->create( array( 'role' => 'editor' ) );

		// test 1: administrator with the welcome hint.
		wp_set_current_user( $administrator );
		$this->save_welcome_hint();
		$this->assertTrue( $this->is_intro_loaded() );

		// test 2: editor, who does not see the hints of the plugin.
		wp_set_current_user( $editor );
		$this->assertFalse( $this->is_intro_loaded() );

		// test 3: administrator after the welcome hint has been dismissed.
		wp_set_current_user( $administrator );
		Transients::get_instance()->get_transient_by_name( 'eml_welcome' )->add_dismiss( 365 );
		$this->assertFalse( $this->is_intro_loaded() );

		// test 4: administrator without the welcome hint (e.g. an older installation, which never dismissed it).
		$this->delete_welcome_hint();
		$this->assertFalse( $this->is_intro_loaded() );
	}
}
