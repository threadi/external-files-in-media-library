<?php
/**
 * Merge the coverage of several test runs (e.g. single site and multisite) and write the reports.
 *
 * Usage: php bin/coverage-merge.php <directory with *.cov files> [<directory for the HTML report>]
 *
 * The files are written by PHPUnit with "--coverage-php". The script writes a text summary to the console, a Clover
 * report ("clover.xml") into the given directory and, if a second directory is given, an HTML report there.
 *
 * Files, which have not been loaded during the tests, are counted with 0 %, but not loaded here: each file of this
 * plugin starts with "defined( 'ABSPATH' ) || exit;", which would end this script without a report.
 *
 * @package external-files-in-media-library
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions

// bail if this is not called on the command line.
if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

// get the directory with the coverage of the runs.
$efml_directory = isset( $argv[1] ) ? rtrim( (string) $argv[1], '/\\' ) : '';
if ( '' === $efml_directory || ! is_dir( $efml_directory ) ) {
	fwrite( STDERR, "Usage: php bin/coverage-merge.php <directory with *.cov files> [<directory for the HTML report>]\n" );
	exit( 1 );
}

// load the classes of PHPUnit.
require dirname( __DIR__ ) . '/vendor/autoload.php';

// merge the coverage of all runs.
$efml_coverage = null;
foreach ( glob( $efml_directory . '/*.cov' ) as $efml_file ) {
	$efml_run = include $efml_file;
	if ( ! $efml_run instanceof SebastianBergmann\CodeCoverage\CodeCoverage ) {
		fwrite( STDERR, 'The file ' . $efml_file . " does not contain a coverage.\n" );
		exit( 1 );
	}
	if ( null === $efml_coverage ) {
		$efml_coverage = $efml_run;
		continue;
	}
	$efml_coverage->merge( $efml_run );
}

// bail if no coverage has been found.
if ( null === $efml_coverage ) {
	fwrite( STDERR, 'No coverage (*.cov) found in ' . $efml_directory . "\n" );
	exit( 1 );
}

// count files without coverage, but do not load them (see above).
$efml_coverage->doNotProcessUncoveredFiles();
$efml_coverage->includeUncoveredFiles();

// write the reports.
echo ( new SebastianBergmann\CodeCoverage\Report\Text( 50, 90, false, true ) )->process( $efml_coverage, false );
( new SebastianBergmann\CodeCoverage\Report\Clover() )->process( $efml_coverage, $efml_directory . '/clover.xml' );
if ( ! empty( $argv[2] ) ) {
	( new SebastianBergmann\CodeCoverage\Report\Html\Facade() )->process( $efml_coverage, (string) $argv[2] );
}
