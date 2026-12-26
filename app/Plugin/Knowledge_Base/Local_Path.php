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
 * Entry of the knowledge base: The path is outside of the allowed directory.
 */
class Local_Path extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'local_path';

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
		return __( 'The path is outside of the allowed directory', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'For safety, only files in the directory of your website are used, not from other places of the server.', 'external-files-in-media-library' ),
			__( 'Copy the files into a directory of your website, e.g. in "wp-content/uploads". Developers could change the allowed directory via the hook "efml_file_base".', 'external-files-in-media-library' ),
			$this->get_documentation_link( 'import/file' )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array(
			__( 'The requested local file is not located in the allowed directory for local files.', 'external-files-in-media-library' ),
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'The directory %1$s is not located in the allowed directory for local files.', 'external-files-in-media-library' ),
			__( 'The URL could not be added to the queue, as the local file is not located in the allowed directory for local files.', 'external-files-in-media-library' ),
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'The target %1$s is not located in the allowed directory for local files.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'local file, file://, directory, document root', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
