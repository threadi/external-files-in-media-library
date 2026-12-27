<?php
/**
 * Trait with helpers for the tests of abilities.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests;

use ExternalFilesInMediaLibrary\ExternalFiles\Abilities;
use WP_Error;

/**
 * Helpers for the tests of abilities.
 *
 * The abilities are run like AI agents do it: WordPress checks their input, the permission and their output, too.
 * tests/Unit/ExternalFiles/AbilitiesCompleteness.php searches for the calls of run_ability(), so write the name of the
 * ability directly in the call.
 */
trait AbilitiesTrait {
	/**
	 * Skip the test, if the Abilities API does not exist (before WordPress 6.9).
	 *
	 * @return void
	 */
	protected function require_abilities(): void {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API is not available in this WordPress version.' );
		}
	}

	/**
	 * Run an ability of this plugin.
	 *
	 * @param string $name  The name without the plugin prefix.
	 * @param mixed  $input The input.
	 *
	 * @return mixed
	 */
	protected function run_ability( string $name, mixed $input = null ): mixed {
		$ability = wp_get_ability( Abilities::PREFIX . $name );
		$this->assertInstanceOf( \WP_Ability::class, $ability, $name );
		return $ability->execute( $input );
	}

	/**
	 * Check that an ability results in an error.
	 *
	 * @param string $code  The expected code.
	 * @param string $name  The name of the ability.
	 * @param mixed  $input The input.
	 *
	 * @return void
	 */
	protected function assert_error( string $code, string $name, mixed $input = null ): void {
		$result = $this->run_ability( $name, $input );
		$this->assertInstanceOf( WP_Error::class, $result, $name );
		$this->assertSame( $code, $result->get_error_code(), $result->get_error_message() );
	}
}
