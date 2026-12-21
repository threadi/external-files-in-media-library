<?php
/**
 * File to read the values of the actual request.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

/**
 * Read the values of the actual request via filter_input().
 *
 * During a request this object uses only filter_input(), with the given filter and its options. Tests could set the
 * values of a request, as filter_input() does not see any values on the command line: they are filtered with the same
 * filter and options via filter_var() then. This is only possible if the constant EFML_PHPUNIT is defined (by the
 * bootstrap of the tests), values of a request never become values of a test.
 *
 * @since 6.2.0 Available since 6.2.0.
 */
class Request {
	/**
	 * The values of a test (type of input => name => value).
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private static array $test_values = array();

	/**
	 * Return the filtered value of the given variable of the actual request, like filter_input() does it.
	 *
	 * Returns null if the variable does not exist (false, if the flag FILTER_NULL_ON_FAILURE is used), and false if the
	 * filter fails (null with FILTER_NULL_ON_FAILURE), like filter_input().
	 *
	 * @param INPUT_GET|INPUT_POST    $type    The type of input: INPUT_GET or INPUT_POST.
	 * @param string                  $name    The name of the variable.
	 * @param int                     $filter  The filter to use.
	 * @param array<string,mixed>|int $options The options or the flags of the filter.
	 *
	 * @return mixed
	 */
	public static function get( int $type, string $name, int $filter = FILTER_DEFAULT, array|int $options = 0 ): mixed {
		// use the values of a test, if it has set them.
		if ( defined( 'EFML_PHPUNIT' ) && isset( self::$test_values[ $type ] ) ) {
			// return the value for a missing variable like filter_input().
			if ( ! array_key_exists( $name, self::$test_values[ $type ] ) ) {
				return self::has_flag( $options, FILTER_NULL_ON_FAILURE ) ? false : null;
			}

			// return the value with the same filter.
			return filter_var( self::$test_values[ $type ][ $name ], $filter, $options );
		}

		// return the value of the request.
		return filter_input( $type, $name, $filter, $options );
	}

	/**
	 * Return whether the given options or flags contain the given flag.
	 *
	 * @param array<string,mixed>|int $options The options or flags.
	 * @param int                     $flag    The flag.
	 *
	 * @return bool
	 */
	private static function has_flag( array|int $options, int $flag ): bool {
		// get the flags.
		$flags = is_array( $options ) ? absint( $options['flags'] ?? 0 ) : $options;

		// return whether the flag is set.
		return ( $flags & $flag ) === $flag;
	}

	/**
	 * Set the values of the request for a test, or use the request again with an empty list.
	 *
	 * Does nothing outside of tests (if the constant EFML_PHPUNIT is not defined).
	 *
	 * @param INPUT_GET|INPUT_POST $type   The type of input: INPUT_GET or INPUT_POST.
	 * @param array<string,mixed>  $values The values (name => value).
	 *
	 * @return void
	 */
	public static function set_test_values( int $type, array $values ): void {
		// bail outside of tests.
		if ( ! defined( 'EFML_PHPUNIT' ) ) {
			return;
		}

		// use the request again, if no values are given.
		if ( empty( $values ) ) {
			unset( self::$test_values[ $type ] );
			return;
		}

		// save the values.
		self::$test_values[ $type ] = $values;
	}

	/**
	 * Use the request again for all types of input (e.g. after a test).
	 *
	 * @return void
	 */
	public static function reset_test_values(): void {
		self::$test_values = array();
	}
}
