<?php
/**
 * File as base for each plugin source.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Admin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

/**
 * Define the base object for plugin sources.
 */
class Plugin_Sources_Base {
	/**
	 * Name of this source.
	 *
	 * @var string
	 */
	protected string $name = '';

	/**
	 * The reason, why the last file could not be loaded.
	 *
	 * @var string
	 */
	protected string $error = '';

	/**
	 * Return the name of this schedule.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * Return the reason, why the last file could not be loaded, for the user.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @return string Empty string, if it is unknown.
	 */
	public function get_error(): string {
		return $this->error;
	}

	/**
	 * Return the absolute path of the given file from the external source.
	 *
	 * Returns an empty string on any failure.
	 *
	 * @param array<string,mixed> $config The specific configuration.
	 *
	 * @return string
	 */
	public function get_file( array $config ): string {
		if ( empty( $config ) ) {
			return '';
		}
		return '';
	}

	/**
	 * Return the description for the given source.
	 *
	 * @param array<string,mixed> $config The configuration of a service.
	 *
	 * @return string
	 */
	public function get_description( array $config ): string {
		// bail if empty.
		if ( empty( $config ) ) {
			return '';
		}

		// return nothing as base entry.
		return '';
	}
}
