<?php
/**
 * Trait for tests, which export files to a local directory as external source.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Services\Local;

/**
 * Create a local directory as external source with enabled export, like a user does it in the backend.
 *
 * Usage in set_up(): $this->enable_local_export( array( 'eml_export_do_not_delete_local_files' => 1 ) );
 * Usage in tear_down(): $this->disable_local_export();
 * Tests with their own settings of the export only create the external source: $this->add_local_export_source().
 *
 * The hooks of the export are not registered here, as tests need them in different ways: call
 * Export::get_instance()->init() after this, like a request with enabled export does it.
 */
trait LocalExportTrait {
	/**
	 * The directory, which is used as external source.
	 *
	 * @var string
	 */
	protected string $export_directory = '';

	/**
	 * The ID of the external source.
	 *
	 * @var int
	 */
	protected int $export_term_id = 0;

	/**
	 * Create the directory as external source, enable the export for it and return its ID.
	 *
	 * The settings of the export are the ones, which most tests need: the export of local files is enabled, the local
	 * files are deleted after the export, without folders and not in the background. The given options replace them.
	 *
	 * @param array<string,mixed> $options The options of the export to change (name => value).
	 * @param string              $prefix  The beginning of the name of the directory.
	 *
	 * @return int
	 */
	protected function enable_local_export( array $options = array(), string $prefix = 'efml-export-' ): int {
		// create the directory as external source.
		$this->add_local_export_source( $prefix );

		// enable the export for it, with its public URL.
		update_option( 'eml_export_main_source', 0 );
		Export::get_instance()->set_state_for_term( $this->export_term_id, 1 );
		update_term_meta( $this->export_term_id, 'efml_export_url', 'https://example.com/export/' );

		// save the settings of the export.
		$defaults = array(
			'eml_export'                           => 1,
			'eml_export_local_files'               => 1,
			'eml_export_do_not_delete_local_files' => 0,
			'eml_export_folders'                   => 0,
			'eml_export_in_background'             => 0,
		);
		foreach ( array_merge( $defaults, $options ) as $name => $value ) {
			update_option( $name, $value );
		}

		// return the ID of the external source.
		return $this->export_term_id;
	}

	/**
	 * Create the directory as external source and return its ID, without enabling the export and without settings.
	 *
	 * For tests, which need their own settings of the export (e.g. other external sources or a website of a network):
	 * the external source is created in the actual website.
	 *
	 * @param string $prefix The beginning of the name of the directory.
	 *
	 * @return int
	 */
	protected function add_local_export_source( string $prefix = 'efml-export-' ): int {
		// create the directory and allow it as base directory for local files.
		$this->export_directory = trailingslashit( get_temp_dir() ) . $prefix . uniqid() . '/';
		wp_mkdir_p( $this->export_directory );
		add_filter( 'efml_file_base', array( $this, 'get_export_directory' ) );

		// use the local service as export object.
		Local::get_instance()->init();

		// create the external source.
		$this->export_term_id = Taxonomy::get_instance()->add( 'local', 'file://' . $this->export_directory, array( 'path' => array( 'value' => $this->export_directory ) ) );
		$this->assertGreaterThan( 0, $this->export_term_id );

		// return its ID.
		return $this->export_term_id;
	}

	/**
	 * Remove the directory of the external source and its filter (in tear_down()).
	 *
	 * @return void
	 */
	protected function disable_local_export(): void {
		remove_filter( 'efml_file_base', array( $this, 'get_export_directory' ) );
		if ( '' !== $this->export_directory ) {
			Helper::delete_directory_recursively( $this->export_directory );
		}
		$this->export_directory = '';
		$this->export_term_id   = 0;
	}

	/**
	 * Return the directory of the external source (for the filter "efml_file_base").
	 *
	 * @return string
	 */
	public function get_export_directory(): string {
		return $this->export_directory;
	}
}
