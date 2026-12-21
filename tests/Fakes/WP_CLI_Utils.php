<?php
/**
 * Minimal version of the helper functions of WP-CLI for the tests (only in separate processes).
 *
 * @package external-files-in-media-library
 */

namespace WP_CLI\Utils;

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound

/**
 * Minimal progress bar, which counts its steps.
 */
class Fake_Progress_Bar {
	/**
	 * The counted steps.
	 *
	 * @var int
	 */
	public int $ticks = 0;

	/**
	 * Whether it has been finished.
	 *
	 * @var bool
	 */
	public bool $finished = false;

	/**
	 * Count a step.
	 *
	 * @param int $increment The steps.
	 *
	 * @return void
	 */
	public function tick( int $increment = 1 ): void {
		$this->ticks += $increment;
	}

	/**
	 * Finish it.
	 *
	 * @return void
	 */
	public function finish(): void {
		$this->finished = true;
	}
}

/**
 * Return a progress bar.
 *
 * @param string $message The message.
 * @param int    $count   The number of steps.
 *
 * @return Fake_Progress_Bar
 */
function make_progress_bar( string $message, int $count ): Fake_Progress_Bar {
	\WP_CLI::$messages[] = array( 'progress', $message );
	return new Fake_Progress_Bar();
}

/**
 * Output the given items.
 *
 * @param string       $format The format.
 * @param array<mixed> $items  The items.
 * @param array|string $fields The fields.
 *
 * @return void
 */
function format_items( string $format, array $items, array|string $fields ): void {
	\WP_CLI::$messages[] = array( 'items', (string) wp_json_encode( $items ) );
}
