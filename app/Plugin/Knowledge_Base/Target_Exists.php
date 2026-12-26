<?php
/**
 * File with an entry of the knowledge base.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Knowledge_Base;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Knowledge_Base_Entry;

/**
 * Entry of the knowledge base: A file with this name already exists at the target.
 */
class Target_Exists extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'target_exists';

	/**
	 * The group of this entry.
	 *
	 * @var string
	 */
	protected string $group = 'export';

	/**
	 * Return the title: the question or the problem.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'A file with this name already exists at the target', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'The plugin does not overwrite files on your external source, as they could belong to something else.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Rename or delete the file there, if you do not need it, or enable %1$s, so files of the same name are saved in different folders.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'Use folders for exported files', 'external-files-in-media-library' ), 'eml_export', 'eml_export_folders' ) )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array(
			__( 'The file already exists on the FTP server and will not be overwritten. The file has not been exported.', 'external-files-in-media-library' ),
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'Target file %1$s already exist.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'overwrite, duplicate, same name', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
