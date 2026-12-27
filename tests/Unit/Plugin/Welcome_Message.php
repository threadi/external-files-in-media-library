<?php
/**
 * Tests for the message, which is shown after the installation.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Install;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the message, which is shown after the installation.
 */
class Welcome_Message extends externalFilesTests {
	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		Helper::delete_hint( 'eml_welcome' );
		parent::tear_down();
	}

	/**
	 * Return the parameters of the links in the given message.
	 *
	 * @param string $message The message.
	 *
	 * @return array<int,array<string,string>>
	 */
	private function get_links( string $message ): array {
		preg_match_all( '/href="([^"#][^"]*)"/', $message, $matches );
		return array_map(
			static function ( string $url ): array {
				wp_parse_str( (string) wp_parse_url( html_entity_decode( $url ), PHP_URL_QUERY ), $parameters );
				return $parameters;
			},
			$matches[1]
		);
	}

	/**
	 * The message leads to the dialog for URLs, to the quickstart and to the media library, also if it is created without
	 * any user (e.g. via WP CLI).
	 *
	 * @return void
	 */
	public function test_links(): void {
		wp_set_current_user( 0 );
		$message = Install::get_instance()->get_welcome_message();
		$links   = $this->get_links( $message );
		$this->assertCount( 3, $links );
		$this->assertStringContainsString( 'media-new.php?efml_add_urls=1', $links[0]['forward'] );
		$this->assertSame( \ExternalFilesInMediaLibrary\Plugin\Setup::get_instance()->get_url(), $links[1]['forward'] );
		$this->assertSame( Helper::get_media_library_url(), $links[2]['forward'] );
		foreach ( $links as $link ) {
			$this->assertSame( 'efml_hide_welcome', $link['action'] );
		}
	}

	/**
	 * The links contain a valid nonce for the user, who sees the message.
	 *
	 * @return void
	 */
	public function test_nonce_is_valid_for_each_user(): void {
		// save the message without any user.
		wp_set_current_user( 0 );
		$transient_obj = Transients::get_instance()->add();
		$transient_obj->set_name( 'eml_welcome' );
		$transient_obj->set_message( Install::get_instance()->get_welcome_message() );
		$transient_obj->set_type( 'success' );
		$transient_obj->save();

		// check it for two users.
		foreach ( array( 1, 2 ) as $ignored ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
			$links = $this->get_links( Transients::get_instance()->get_transient_by_name( 'eml_welcome' )->get_message() );
			$this->assertCount( 3, $links );
			foreach ( $links as $link ) {
				$this->assertSame( 1, wp_verify_nonce( $link['nonce'], 'efml-hide-welcome' ) );
			}
		}

		// other values are not changed.
		$this->assertFalse( get_transient( 'eml_not_existing' ) );
		$this->assertSame( 'test', \ExternalFilesInMediaLibrary\Plugin\Admin\Admin::get_instance()->refresh_welcome_nonce( 'test' ) );
	}
}
