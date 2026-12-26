<?php
/**
 * Tests for the DataView to choose a service: its data and the settings of the users.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin\Admin;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the class ExternalFilesInMediaLibrary\Plugin\Admin\Services_DataView.
 */
class Services_DataView extends externalFilesTests {
	/**
	 * Prepare the test environment.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Return the object to test.
	 *
	 * @return \ExternalFilesInMediaLibrary\Plugin\Admin\Services_DataView
	 */
	private function get_object(): \ExternalFilesInMediaLibrary\Plugin\Admin\Services_DataView {
		return \ExternalFilesInMediaLibrary\Plugin\Admin\Services_DataView::get_instance();
	}

	/**
	 * Test that the DataView is not used in WordPress before 7.0.
	 *
	 * @return void
	 */
	public function test_not_usable_in_old_wordpress(): void {
		$version               = $GLOBALS['wp_version'];
		$GLOBALS['wp_version'] = '6.9.4'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		try {
			$this->assertFalse( $this->get_object()->is_usable() );
		} finally {
			$GLOBALS['wp_version'] = $version; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}

	/**
	 * Test the data of the services.
	 *
	 * @return void
	 */
	public function test_services(): void {
		$services = array_column( $this->get_object()->get_configuration()['services'], null, 'id' );

		// the import of URLs is shown next to the title.
		$this->assertArrayNotHasKey( 'import', $services );

		// a usable service leads to its own page.
		$this->assertStringContainsString( 'method=ftp', $services['ftp']['url'] );
		$this->assertSame( array( 'sync', 'export', 'constants' ), $services['ftp']['features'] );
		$this->assertNull( $services['ftp']['extension'] );

		// an extension has no URL, but the data for its dialog.
		$extensions = array_filter( $services, static fn( array $service ): bool => null !== $service['extension'] );
		$this->assertNotEmpty( $extensions );
		foreach ( $extensions as $service ) {
			$this->assertSame( '', $service['url'] );
			$this->assertNotEmpty( $service['extension']['title'] );
		}
	}

	/**
	 * Test the state of services, which are not usable yet.
	 *
	 * @return void
	 */
	public function test_disabled_state(): void {
		// a link is used as URL and as label of the button.
		$this->assertSame(
			array(
				'description' => '',
				'url'         => 'https://example.com/wp-admin/options-general.php?page=a&tab=b',
				'connect'     => 'Connect',
			),
			$this->get_object()->get_disabled_state( '<a class="connect button" href="https://example.com/wp-admin/options-general.php?page=a&#038;tab=b">Connect</a>' )
		);

		// a text without link explains the state.
		$this->assertSame(
			array(
				'description' => 'Requirements not matched!',
				'url'         => '',
				'connect'     => '',
			),
			$this->get_object()->get_disabled_state( '<span>Requirements not matched!</span>' )
		);

		// a service without any hint gets an explanation.
		$this->assertNotSame( '', $this->get_object()->get_disabled_state( '' )['description'] );

		// a URL, which is not allowed, is not used.
		$this->assertSame( '', $this->get_object()->get_disabled_state( '<a href="javascript:alert(1)">Connect</a>' )['url'] );
	}

	/**
	 * Test that the uninstallation removes only our settings from the preferences of all users.
	 *
	 * @return void
	 */
	public function test_uninstall_of_user_settings(): void {
		global $wpdb;
		$meta_key = $wpdb->get_blog_prefix() . 'persisted_preferences';
		$scope    = \ExternalFilesInMediaLibrary\Plugin\Admin\Services_DataView::PREFERENCES_SCOPE;
		$modified = '2026-01-01T00:00:00.000Z';

		// add a user with our settings and settings of the editor and one without our settings.
		$with_settings    = self::factory()->user->create();
		$without_settings = self::factory()->user->create();
		$editor           = array( 'core/edit-post' => array( 'welcomeGuide' => false ) );
		update_user_meta( $with_settings, $meta_key, array_merge( $editor, array( $scope => array( 'services_view' => array( 'type' => 'table' ) ), '_modified' => $modified ) ) );
		update_user_meta( $without_settings, $meta_key, array_merge( $editor, array( '_modified' => $modified ) ) );

		$this->get_object()->uninstall();

		// our settings are gone, the settings of the editor are kept and the copy in the browser is outdated.
		$preferences = get_user_meta( $with_settings, $meta_key, true );
		$this->assertArrayNotHasKey( $scope, $preferences );
		$this->assertSame( $editor['core/edit-post'], $preferences['core/edit-post'] );
		$this->assertGreaterThan( strtotime( $modified ), strtotime( $preferences['_modified'] ) );

		// the other user is unchanged.
		$this->assertSame( $modified, get_user_meta( $without_settings, $meta_key, true )['_modified'] );
	}

	/**
	 * Test the title with the main actions: they are in one element, so each line of them starts at the same position.
	 *
	 * @return void
	 */
	public function test_header(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		\ExternalFilesInMediaLibrary\Plugin\Admin\Services_DataView::get_instance()->render();
		$html = (string) ob_get_clean();
		$this->assertSame( 1, preg_match( '#<div class="efml-page-header">(.*?)</div>#s', $html, $matches ) );
		$this->assertStringContainsString( '<h1 class="wp-heading-inline">', $matches[1] );
		$this->assertSame( substr_count( $html, 'page-title-action' ), substr_count( $matches[1], 'page-title-action' ) );
		$this->assertGreaterThan( 1, substr_count( $matches[1], 'page-title-action' ) );
	}
}
