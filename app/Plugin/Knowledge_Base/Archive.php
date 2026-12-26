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
 * Entry of the knowledge base: The archive could not be opened.
 */
class Archive extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'archive';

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
		return __( 'The archive could not be opened', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'Supported are ZIP, .tar.gz and .gz without password. The file could be damaged or have another format.', 'external-files-in-media-library' ),
			__( 'Open the archive on your computer. If this works, save it again as ZIP without password. If it does not, load it again from its source.', 'external-files-in-media-library' )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array(
			__( 'ZIP-file could not be opened for extracting a file from it.', 'external-files-in-media-library' ),
			__( 'ZIP-file could not be saved as temp file.', 'external-files-in-media-library' ),
			__( 'ZIP-file to use for extracting a file does not exist.', 'external-files-in-media-library' ),
			__( 'Given URL is not compatible with any supported ZIP-format.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'ZIP, tar.gz, extract, unzip', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
