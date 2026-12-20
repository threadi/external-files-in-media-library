<?php
/**
 * Tests for the values of requests.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use ExternalFilesInMediaLibrary\Plugin\Request as Request_Values;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the values of requests.
 */
class Request extends externalFilesTests {
	/**
	 * Test that the values of a test are filtered like filter_input() does it with the same filter.
	 *
	 * @return void
	 */
	public function test_values_are_filtered_like_filter_input(): void {
		Request_Values::set_test_values(
			INPUT_POST,
			array(
				'number' => '12abc',
				'text'   => '<b>"Test"</b>',
				'url'    => 'https://example.com/a b',
				'list'   => array( '1', 'x2' ),
				'empty'  => '',
			)
		);

		$this->assertSame( filter_var( '12abc', FILTER_SANITIZE_NUMBER_INT ), Request_Values::get( INPUT_POST, 'number', FILTER_SANITIZE_NUMBER_INT ) );
		$this->assertSame( '&lt;b&gt;&quot;Test&quot;&lt;/b&gt;', Request_Values::get( INPUT_POST, 'text', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		$this->assertSame( 'https://example.com/ab', Request_Values::get( INPUT_POST, 'url', FILTER_SANITIZE_URL ) );
		$this->assertSame( '', Request_Values::get( INPUT_POST, 'empty', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );

		// an array is only returned, if the flag requires one, like filter_input().
		$this->assertFalse( Request_Values::get( INPUT_POST, 'list', FILTER_SANITIZE_NUMBER_INT ) );
		$this->assertSame( array( '1', '2' ), Request_Values::get( INPUT_POST, 'list', FILTER_SANITIZE_NUMBER_INT, FILTER_REQUIRE_ARRAY ) );

		// a missing variable returns null, with FILTER_NULL_ON_FAILURE false, like filter_input().
		$this->assertNull( Request_Values::get( INPUT_POST, 'missing', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		$this->assertFalse( Request_Values::get( INPUT_POST, 'missing', FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE ) );
		$this->assertFalse( Request_Values::get( INPUT_POST, 'missing', FILTER_VALIDATE_INT, array( 'flags' => FILTER_NULL_ON_FAILURE ) ) );
	}

	/**
	 * Test that the values of a test are only used for their type of input and only until they are reset.
	 *
	 * @return void
	 */
	public function test_values_are_separated_by_type_and_reset(): void {
		Request_Values::set_test_values( INPUT_GET, array( 'page' => 'eml_settings' ) );

		$this->assertSame( 'eml_settings', Request_Values::get( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );

		// without values for POST, the request is used, which has no values on the command line.
		$this->assertNull( Request_Values::get( INPUT_POST, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		$this->assertSame( filter_input( INPUT_POST, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ), Request_Values::get( INPUT_POST, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );

		// an empty list uses the request again.
		Request_Values::set_test_values( INPUT_GET, array() );
		$this->assertNull( Request_Values::get( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );

		// the reset uses the request again for all types.
		Request_Values::set_test_values( INPUT_GET, array( 'page' => 'x' ) );
		Request_Values::set_test_values( INPUT_POST, array( 'page' => 'y' ) );
		Request_Values::reset_test_values();
		$this->assertNull( Request_Values::get( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		$this->assertNull( Request_Values::get( INPUT_POST, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
	}
}
