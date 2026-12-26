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
 * Entry of the knowledge base: The file is too large or too small.
 */
class File_Size extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'file_size';

	/**
	 * The group of this entry.
	 *
	 * @var string
	 */
	protected string $group = 'import';

	/**
	 * Return the title: the question or the problem.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'The file is too large or too small', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'The size of the file is outside of the limits in your settings.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Check %1$s. Limits could also be set for a file type, a service or a single external source; the most specific one is used.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'Maximum file size (in MB)', 'external-files-in-media-library' ), 'eml_general', 'eml_import_max_size' ) )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array(
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'The file %1$s in the archive is larger than the allowed size of %2$s and will not be extracted.', 'external-files-in-media-library' ),
			'exceeds the maximum upload size',
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'size limit, big file, maximum, minimum', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
