<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\Plugin\Roles.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\Plugin\Roles.
 */
class Roles extends externalFilesTests {
	/**
	 * Reset the environment after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		foreach ( array( 'editor', 'author' ) as $role ) {
			get_role( $role )->remove_cap( 'efml_cap_testservice' );
		}
		remove_all_filters( 'pre_option_eml_user_forbidden' );
		parent::tear_down();
	}

	/**
	 * Test if the capability of a service is only set for the given roles.
	 *
	 * @return void
	 */
	public function test_save_capabilities_for_service(): void {
		$obj = \ExternalFilesInMediaLibrary\Plugin\Roles::get_instance();

		// set for editors.
		$this->assertSame( array( 'editor' ), $obj->save_capabilities_for_service( array( 'editor' ), array(), 'eml_service_testservice_allowed_roles' ) );
		$this->assertTrue( get_role( 'editor' )->has_cap( 'efml_cap_testservice' ) );
		$this->assertFalse( get_role( 'author' )->has_cap( 'efml_cap_testservice' ) );

		// change to authors: editors lose the capability.
		$obj->save_capabilities_for_service( array( 'author' ), array( 'editor' ), 'eml_service_testservice_allowed_roles' );
		$this->assertFalse( get_role( 'editor' )->has_cap( 'efml_cap_testservice' ) );
		$this->assertTrue( get_role( 'author' )->has_cap( 'efml_cap_testservice' ) );

		// null does not change anything.
		$this->assertSame( array(), $obj->save_capabilities_for_service( null, array(), 'eml_service_testservice_allowed_roles' ) );
		$this->assertTrue( get_role( 'author' )->has_cap( 'efml_cap_testservice' ) );
	}

	/**
	 * Test if forbidden users lose the capability to use external files.
	 *
	 * @return void
	 */
	public function test_check_user_cap_for_forbidden_users(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$obj     = \ExternalFilesInMediaLibrary\Plugin\Roles::get_instance();
		$allcaps = array(
			EFML_CAP_NAME   => true,
			'upload_files' => true,
		);

		// not forbidden.
		$this->assertSame( $allcaps, $obj->check_user_cap( $allcaps, array( EFML_CAP_NAME ) ) );

		// forbidden (set via filter, as the saving of the setting only allows users known during the initialization).
		add_filter(
			'pre_option_eml_user_forbidden',
			static function () use ( $user_id ) {
				return array( (string) $user_id );
			}
		);
		$result = $obj->check_user_cap( $allcaps, array( EFML_CAP_NAME ) );
		$this->assertArrayNotHasKey( EFML_CAP_NAME, $result );
		$this->assertArrayHasKey( 'upload_files', $result );

		// other capabilities are not changed.
		$this->assertSame( $allcaps, $obj->check_user_cap( $allcaps, array( 'upload_files' ) ) );
	}

	/**
	 * Test the list of users for the settings: with their names, without the actual user if wished, and without
	 * loading the meta data of all users.
	 *
	 * @return void
	 */
	public function test_get_user_for_settings(): void {
		global $wpdb;

		$actual_user = self::factory()->user->create( array( 'display_name' => 'Actual user' ) );
		$other_user  = self::factory()->user->create( array( 'display_name' => 'Other user' ) );
		wp_set_current_user( $actual_user );
		wp_cache_flush();

		// get the list and count the queries, which load the meta data of the users (in a multisite the membership of
		// the users in the website is checked via their meta data, which is not counted).
		$meta_queries = 0;
		$counter      = static function ( string $query ) use ( &$meta_queries, $wpdb ): string {
			if ( preg_match( '/SELECT\s+user_id,\s*meta_key,\s*meta_value\s+FROM\s+' . preg_quote( $wpdb->usermeta, '/' ) . '/i', $query ) ) {
				++$meta_queries;
			}
			return $query;
		};
		add_filter( 'query', $counter );
		$users            = \ExternalFilesInMediaLibrary\Plugin\Roles::get_instance()->get_user_for_settings();
		$users_without_me = \ExternalFilesInMediaLibrary\Plugin\Roles::get_instance()->get_user_for_settings( true );
		remove_filter( 'query', $counter );

		$this->assertSame( 0, $meta_queries );
		$this->assertSame( 'Actual user', $users[ (string) $actual_user ] );
		$this->assertSame( 'Other user', $users[ (string) $other_user ] );
		$this->assertArrayNotHasKey( (string) $actual_user, $users_without_me );
		$this->assertSame( 'Other user', $users_without_me[ (string) $other_user ] );
		wp_set_current_user( 0 );
	}
}
