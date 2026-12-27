<?php
/**
 * Tests for the settings of the central media libraries in the network administration.
 *
 * Runs only in a multisite: WP_MULTISITE=1 vendor/bin/phpunit --filter NetworkSettingsMultisite
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use ExternalFilesInMediaLibrary\Plugin\Network\Media_Library;
use ExternalFilesInMediaLibrary\Plugin\Network\Move;
use ExternalFilesInMediaLibrary\Plugin\Network\Settings;
use ExternalFilesInMediaLibrary\Plugin\Network\Upload;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the class ExternalFilesInMediaLibrary\Plugin\Network\Settings.
 */
class NetworkSettingsMultisite extends externalFilesTests {
	/**
	 * The IDs of the websites, which are created one time for all tests of this class.
	 *
	 * @var array<int,int>
	 */
	private static array $sites = array();

	/**
	 * The ID of the main website.
	 *
	 * @var int
	 */
	private int $main = 0;

	/**
	 * The ID of the first further website.
	 *
	 * @var int
	 */
	private int $site_a = 0;

	/**
	 * The ID of the second further website.
	 *
	 * @var int
	 */
	private int $site_b = 0;

	/**
	 * Create the websites one time for all tests of this class: outside a test they get real tables (see the class
	 * MultisiteNetwork).
	 *
	 * @param \WP_UnitTest_Factory $factory The factory of the test framework.
	 *
	 * @return void
	 */
	public static function wpSetUpBeforeClass( \WP_UnitTest_Factory $factory ): void {
		if ( ! is_multisite() ) {
			return;
		}
		for ( $i = 0; $i < 2; $i++ ) {
			$blog_id       = absint( $factory->blog->create( array( 'path' => '/efml-network-settings-' . $i . '/' ) ) );
			self::$sites[] = $blog_id;

			// install the tables of the plugin in the website, like the activation does it.
			switch_to_blog( $blog_id );
			\ExternalFilesInMediaLibrary\Plugin\Log::get_instance()->install();
			\ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Queue::get_instance()->install();
			\ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs::get_instance()->install();
			restore_current_blog();
		}
	}

	/**
	 * Delete the websites of this class with their tables (including the tables of the plugin).
	 *
	 * @return void
	 */
	public static function wpTearDownAfterClass(): void {
		$add_plugin_tables = static function ( array $tables ): array {
			global $wpdb;
			foreach ( array( 'eml_logs', 'eml_queue', 'efml_import_runs' ) as $table ) {
				$tables[ $table ] = $wpdb->prefix . $table;
			}
			return $tables;
		};
		add_filter( 'wpmu_drop_tables', $add_plugin_tables );
		foreach ( self::$sites as $blog_id ) {
			if ( get_site( $blog_id ) ) {
				wp_delete_site( $blog_id );
			}
		}
		remove_filter( 'wpmu_drop_tables', $add_plugin_tables );
		self::$sites = array();
	}

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Runs only in a multisite (WP_MULTISITE=1).' );
		}

		// run as super administrator.
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		grant_super_admin( $user_id );
		wp_set_current_user( $user_id );

		// use the websites with the settings, which the activation saves there.
		$this->main   = get_current_blog_id();
		$this->site_a = self::$sites[0];
		$this->site_b = self::$sites[1];
		foreach ( self::$sites as $blog_id ) {
			switch_to_blog( $blog_id );
			\ExternalFilesInMediaLibrary\Plugin\Settings::get_instance()->save_missing_defaults();
			restore_current_blog();
		}

		// start without groups.
		$this->reset_network();
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->reset_network();
		parent::tear_down();
	}

	/**
	 * Remove the settings of the network.
	 *
	 * @return void
	 */
	private function reset_network(): void {
		foreach ( array( Media_Library::OPTION_GROUPS, Media_Library::OPTION_RULES, Media_Library::OPTION_SETTINGS, Upload::OPTION_ROLES, Move::OPTION, 'efml_media_library_site_id', 'efml_hide_options' ) as $option ) {
			delete_site_option( $option );
		}
		Media_Library::get_instance()->reset_sites();
	}

	/**
	 * Submit the form of the settings and return the result of the request.
	 *
	 * @param array<string,mixed> $post  The values of the form.
	 * @param string              $nonce The nonce (empty for the correct one).
	 *
	 * @return array{redirect: string|null, die: string|null, output: string}
	 */
	private function save( array $post, string $nonce = '' ): array {
		$post['_wpnonce'] = '' !== $nonce ? $nonce : wp_create_nonce( 'efml-network-settings' );
		$result           = $this->call_request( array( Settings::get_instance(), 'save_page' ), array(), wp_slash( $post ) );
		Media_Library::get_instance()->reset_sites();
		return $result;
	}

	/**
	 * Create a group with the main website as central media library and the first further website via the form.
	 *
	 * @return int The ID of the group.
	 */
	private function create_group(): int {
		$this->save( array( 'efml_groups' => array( 'new' => array( 'name' => 'Marketing', 'central' => (string) $this->main ) ) ) );
		$groups = Media_Library::get_instance()->get_groups();
		$this->assertCount( 1, $groups );
		$group_id = (int) array_key_first( $groups );
		$this->save(
			array(
				'efml_groups'        => array( $group_id => array( 'name' => 'Marketing', 'central' => (string) $this->main ) ),
				'efml_network_sites' => array( $this->site_a => array( 'group' => (string) $group_id ) ),
			)
		);
		$this->assertSame( array( $this->site_a ), Media_Library::get_instance()->get_groups()[ $group_id ]['sites'] );
		return $group_id;
	}

	/**
	 * Return the page in the network administration.
	 *
	 * @param array<string,string> $get The parameters of the URL.
	 *
	 * @return string
	 */
	private function get_page( array $get = array() ): string {
		return $this->call_request( array( Settings::get_instance(), 'show_page' ), $get )['output'];
	}

	/**
	 * Nothing is saved without a valid nonce or without the capability for the network.
	 *
	 * @return void
	 */
	public function test_save_requires_nonce_and_capability(): void {
		$post = array(
			'efml_groups'       => array( 'new' => array( 'name' => 'Marketing', 'central' => (string) $this->main ) ),
			'efml_hide_options' => '1',
		);

		// with a wrong nonce.
		$result = $this->save( $post, 'wrong' );
		$this->assertNull( $result['redirect'] );
		$this->assertNotNull( $result['die'] );

		// as administrator of a website, but not of the network.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$result = $this->save( $post );
		$this->assertNull( $result['redirect'] );
		$this->assertStringContainsString( 'not allowed', (string) $result['die'] );
		$this->assertSame( '', $this->get_page() );

		// nothing has been changed.
		$this->assertSame( array(), Media_Library::get_instance()->get_groups() );
		$this->assertSame( 0, absint( get_site_option( 'efml_hide_options', 0 ) ) );
	}

	/**
	 * A group is created, gets websites, is changed and removed via the form.
	 *
	 * @return void
	 */
	public function test_groups_via_form(): void {
		$group_id = $this->create_group();

		// the website uses the central media library.
		$this->assertSame( $this->main, Media_Library::get_instance()->get_central_for( $this->site_a ) );
		$this->assertSame( 0, Media_Library::get_instance()->get_central_for( $this->site_b ) );
		switch_to_blog( $this->site_a );
		$this->assertGreaterThan( 0, Media_Library::get_instance()->get_central_term_id() );
		restore_current_blog();

		// rename it: a website, whose group is not submitted, stays in it.
		$result = $this->save( array( 'efml_groups' => array( $group_id => array( 'name' => "Peter's <b>group</b>", 'central' => (string) $this->main ) ) ) );
		$this->assertStringContainsString( 'updated=true', (string) $result['redirect'] );
		$this->assertStringNotContainsString( 'efml_error', (string) $result['redirect'] );
		$group = Media_Library::get_instance()->get_groups()[ $group_id ];
		$this->assertSame( "Peter's group", $group['name'] );
		$this->assertSame( array( $this->site_a ), $group['sites'] );

		// the website leaves it.
		$this->save(
			array(
				'efml_groups'        => array( $group_id => array( 'name' => 'Marketing', 'central' => (string) $this->main ) ),
				'efml_network_sites' => array( $this->site_a => array( 'group' => '0' ) ),
			)
		);
		$this->assertSame( array(), Media_Library::get_instance()->get_groups()[ $group_id ]['sites'] );
		$this->assertSame( 0, Media_Library::get_instance()->get_central_for( $this->site_a ) );

		// remove the group.
		$this->save( array( 'efml_groups' => array( $group_id => array( 'name' => 'Marketing', 'central' => (string) $this->main, 'remove' => '1' ) ) ) );
		$this->assertSame( array(), Media_Library::get_instance()->get_groups() );
	}

	/**
	 * Faulty or contradictory values do not result in faulty groups.
	 *
	 * @return void
	 */
	public function test_groups_from_faulty_request(): void {
		$settings   = Settings::get_instance();
		$old_groups = array(
			3 => array(
				'name'    => 'Marketing',
				'central' => $this->main,
				'sites'   => array(),
			),
		);

		// no list, an unknown group, a group without central media library and a new one without name.
		$this->assertSame(
			array(),
			$settings->get_groups_from_request(
				$old_groups,
				array(
					1     => 'text',
					2     => array( 'name' => 'Unknown', 'central' => $this->main ),
					3     => array( 'name' => 'Marketing', 'central' => 0 ),
					'new' => array( 'name' => '', 'central' => $this->main ),
				),
				array()
			)
		);

		// each website could be the central media library of one group only and is no member of another one.
		$groups = $settings->get_groups_from_request(
			$old_groups,
			array(
				3     => array( 'name' => '', 'central' => $this->main ),
				'new' => array( 'name' => 'Second', 'central' => $this->main ),
			),
			array(
				$this->main   => array( 'group' => 3 ),
				$this->site_a => array( 'group' => 3 ),
				$this->site_b => array( 'group' => 99 ),
			)
		);
		$this->assertSame( array( 3 ), array_keys( $groups ) );
		$this->assertSame( array( $this->site_a ), $groups[3]['sites'] );
		$this->assertSame( get_blogaddress_by_id( $this->main ), $groups[3]['name'] );

		// a new group never gets the ID of an existing one.
		$groups = $settings->get_groups_from_request(
			$old_groups,
			array(
				'new' => array( 'name' => 'Second', 'central' => $this->site_a ),
				3     => array( 'name' => 'Marketing', 'central' => $this->main ),
			),
			array()
		);
		$this->assertEqualsCanonicalizing( array( 3, 4 ), array_keys( $groups ) );
		$this->assertSame( $this->site_a, $groups[4]['central'] );
	}

	/**
	 * The rules, roles and further settings are saved, unknown values are replaced by the safe default.
	 *
	 * @return void
	 */
	public function test_rules_and_settings(): void {
		$group_id = $this->create_group();
		$groups   = array( $group_id => array( 'name' => 'Marketing', 'central' => (string) $this->main ) );

		$this->save(
			array(
				'efml_groups'             => $groups,
				'efml_network_delete'     => 'none',
				'efml_network_visibility' => 'own',
				'efml_upload_roles'       => array( 'editor' ),
				'efml_network_sites'      => array(
					$this->site_a => array( 'group' => (string) $group_id, 'delete' => 'all', 'roles_shown' => '1', 'roles' => array( 'author' ) ),
					$this->site_b => array( 'group' => '0', 'delete' => '', 'roles_shown' => '1', 'roles_default' => '1', 'roles' => array( 'author' ) ),
				),
				'efml_settings'           => array( 'new_sites' => '0', 'leave' => 'remove', 'deleted_site' => 'delete', 'quota' => '1', 'dedupe' => '0', 'unknown' => '1' ),
			)
		);
		$rules = Media_Library::get_instance()->get_rules();
		$this->assertSame( 'none', $rules['delete'] );
		$this->assertSame( 'own', $rules['visibility'] );
		$this->assertSame( array( $this->site_a => array( 'delete' => 'all' ) ), $rules['sites'] );
		$this->assertSame( array( 'editor' ), Upload::get_instance()->get_default_roles() );
		$this->assertSame( array( 'author' ), Upload::get_instance()->get_site_roles( $this->site_a ) );
		$this->assertNull( Upload::get_instance()->get_site_roles( $this->site_b ) );
		foreach ( array( 'new_sites' => 0, 'leave' => 'remove', 'deleted_site' => 'delete', 'quota' => 1, 'dedupe' => 0 ) as $name => $value ) {
			$this->assertSame( $value, Media_Library::get_instance()->get_setting( $name ), $name );
		}
		$this->assertArrayNotHasKey( 'unknown', (array) get_site_option( Media_Library::OPTION_SETTINGS ) );

		// the page shows the saved values.
		$page = $this->get_page( array( 'updated' => 'true' ) );
		$this->assertStringContainsString( 'Settings saved.', $page );
		$this->assertStringContainsString( 'name="efml_groups[' . $group_id . '][name]" value="Marketing"', $page );
		$this->assertMatchesRegularExpression( '#name="efml_network_sites\[' . $this->site_a . '\]\[group\]">.*?<option value="' . $group_id . '"\s+selected#s', $page );
		$this->assertMatchesRegularExpression( '#name="efml_network_sites\[' . $this->site_a . '\]\[roles\]\[\]" value="author"\s+checked#', $page );
		$this->assertMatchesRegularExpression( '#name="efml_upload_roles\[\]" value="editor"\s+checked#', $page );
		$this->assertMatchesRegularExpression( '#<option value="remove"\s+selected#', $page );

		// unknown values.
		$this->save(
			array(
				'efml_groups'             => $groups,
				'efml_network_delete'     => 'everything',
				'efml_network_visibility' => 'nobody',
				'efml_network_sites'      => array( $this->site_a => array( 'group' => (string) $group_id, 'delete' => 'everything' ) ),
				'efml_settings'           => array( 'leave' => 'x', 'deleted_site' => 'x' ),
			)
		);
		$rules = Media_Library::get_instance()->get_rules();
		$this->assertSame( 'own', $rules['delete'] );
		$this->assertSame( 'all', $rules['visibility'] );
		$this->assertSame( array(), $rules['sites'] );
		$this->assertSame( 'local', Media_Library::get_instance()->get_setting( 'leave' ) );
		$this->assertSame( 'keep', Media_Library::get_instance()->get_setting( 'deleted_site' ) );

		// the roles of a website, which are not part of the form, are kept.
		$this->assertSame( array( 'author' ), Upload::get_instance()->get_site_roles( $this->site_a ) );
	}

	/**
	 * The option to hide the options of the plugin is applied in the websites of the groups, and also removed again.
	 *
	 * @return void
	 */
	public function test_hide_options(): void {
		$group_id = $this->create_group();
		$groups   = array( $group_id => array( 'name' => 'Marketing', 'central' => (string) $this->main ) );

		foreach ( array( 1, 0 ) as $hide ) {
			$this->save( array( 'efml_groups' => $groups, 'efml_hide_options' => (string) $hide ) );
			$this->assertSame( $hide, absint( get_site_option( 'efml_hide_options' ) ) );
			$this->assertSame( $this->main, Media_Library::get_instance()->get_central_for( $this->site_a ) );
			$this->assertSame( 1 === $hide, 1 === preg_match( '#name="efml_hide_options" value="1"\s+checked#', $this->get_page() ) );

			// the external source of the central media library exists still one time only.
			switch_to_blog( $this->site_a );
			$this->assertCount( 1, get_terms( array( 'taxonomy' => \easyDirectoryListingForWordPress\Taxonomy::get_instance()->get_name(), 'hide_empty' => false ) ) );
			restore_current_blog();
		}
	}

	/**
	 * A move of the central media library is started via the form. Until its end the groups could not be changed.
	 *
	 * @return void
	 */
	public function test_move_via_form(): void {
		$group_id = $this->create_group();

		// an impossible target: the error is shown and nothing is started.
		$result = $this->save( array( 'efml_groups' => array( $group_id => array( 'name' => 'Marketing', 'central' => (string) $this->main, 'move' => (string) $this->main ) ) ) );
		$this->assertFalse( Move::get_instance()->is_running() );
		parse_str( (string) wp_parse_url( (string) $result['redirect'], PHP_URL_QUERY ), $query );
		$this->assertStringContainsString( 'Choose a website of the group', (string) $query['efml_error'] );
		$this->assertStringContainsString( '<div class="notice notice-error"><p>Choose a website of the group', $this->get_page( array( 'efml_error' => (string) $query['efml_error'] ) ) );

		// the page offers the possible targets only.
		$this->assertMatchesRegularExpression( '#name="efml_groups\[' . $group_id . '\]\[move\]"><option value="0">[^<]*</option><option value="' . $this->site_a . '">[^<]*</option><option value="' . $this->site_b . '">[^<]*</option></select>#', $this->get_page() );

		// start the move. The other changes of the groups in this request are ignored.
		$result = $this->save( array( 'efml_groups' => array( $group_id => array( 'name' => 'Renamed', 'central' => (string) $this->main, 'move' => (string) $this->site_a ) ) ) );
		$this->assertStringNotContainsString( 'efml_error', (string) $result['redirect'] );
		$this->assertTrue( Move::get_instance()->is_running() );
		$this->assertSame( 'Marketing', Media_Library::get_instance()->get_groups()[ $group_id ]['name'] );
		$this->assertStringContainsString( 'A move is running.', $this->get_page() );

		// also a removal is ignored now.
		$this->save( array( 'efml_groups' => array( $group_id => array( 'name' => 'Marketing', 'central' => (string) $this->main, 'remove' => '1' ) ) ) );
		$this->assertArrayHasKey( $group_id, Media_Library::get_instance()->get_groups() );
	}

	/**
	 * The page is registered in the network administration, shows an unsafe error escaped and has the overview as tab.
	 *
	 * @return void
	 */
	public function test_page(): void {
		global $submenu;
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		Settings::get_instance()->add_page();
		$this->assertContains( Settings::PAGE, array_column( (array) ( $submenu['settings.php'] ?? array() ), 2 ) );

		// the hint at the former place of the settings.
		ob_start();
		Settings::get_instance()->add_settings();
		$this->assertStringContainsString( esc_url( Settings::get_instance()->get_url() ), (string) ob_get_clean() );

		$page = $this->get_page( array( 'efml_error' => '<script>alert(1)</script>' ) );
		$this->assertStringNotContainsString( '<script>alert(1)', $page );

		// without groups there is no list of websites.
		$this->assertStringContainsString( 'name="efml_groups[new][name]"', $page );
		$this->assertStringNotContainsString( 'efml_network_sites', $page );

		// the overview.
		$this->create_group();
		$overview = $this->get_page( array( 'tab' => 'overview' ) );
		$this->assertStringNotContainsString( 'efml_groups', $overview );
		$this->assertMatchesRegularExpression( '#nav-tab nav-tab-active">Overview<#', $overview );
	}
}
