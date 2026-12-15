<?php
/**
 * Tests for the colors in the styles of this plugin in the backend.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin\Admin;

use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test that the styles use the colors of WordPress: the color of the admin color scheme for accents, the
 * grays and the colors for states of WordPress for everything else.
 */
class Colors extends externalFilesTests {
	/**
	 * The fixed colors, which are allowed: the grays and the colors for states (error, success, warning) of the
	 * backend of WordPress and its components.
	 *
	 * @var array<int,string>
	 */
	private const ALLOWED = array(
		// grays and black and white.
		'#fff',
		'#ffffff',
		'#000',
		'#000000',
		'#1d2327',
		'#2c3338',
		'#3c434a',
		'#50575e',
		'#646970',
		'#757575',
		'#787c82',
		'#8c8f94',
		'#949494',
		'#a7aaad',
		'#c3c4c7',
		'#dcdcde',
		'#f0f0f1',
		'#f6f7f7',
		// states.
		'#d63638',
		'#b32d2e',
		'#00a32a',
		'#008a20',
		'#dba617',
		'#996800',
		// the stars of the review request: an intended exception (see principle 7 in AGENTS.md).
		'#d4af37',
	);

	/**
	 * Return the colors of a style, which are not the fallback of the color of the admin color scheme.
	 *
	 * @param string $css The style.
	 *
	 * @return array<int,string>
	 */
	private function get_fixed_colors( string $css ): array {
		// remove comments and the fallbacks of the color of the admin color scheme.
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		$css = (string) preg_replace( '#var\(\s*--wp-admin-theme-color[a-z0-9-]*\s*,\s*\#[0-9a-f]{3,6}\s*\)#i', '', $css );

		// collect the hex colors and the named colors.
		preg_match_all( '/#[0-9a-f]{6}\b|#[0-9a-f]{3}\b|:\s*(?:red|green|blue|orange|yellow|grey|gray|purple)\b/i', $css, $matches );
		return array_map( static fn( $color ) => strtolower( trim( ltrim( $color, ':' ) ) ), $matches[0] );
	}

	/**
	 * Test that the styles of this plugin use only the colors of WordPress.
	 *
	 * @return void
	 */
	public function test_styles_use_colors_of_wordpress(): void {
		$files = glob( Helper::get_plugin_dir() . 'admin/*.css' );
		$this->assertNotEmpty( $files );

		foreach ( (array) $files as $file ) {
			$css        = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$not_listed = array_values( array_diff( $this->get_fixed_colors( $css ), self::ALLOWED ) );
			$this->assertSame( array(), $not_listed, basename( $file ) . ' uses fixed colors instead of var(--wp-admin-theme-color) or the colors of WordPress.' );
		}
	}
}
