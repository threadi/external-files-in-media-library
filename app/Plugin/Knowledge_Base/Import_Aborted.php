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
 * Entry of the knowledge base: The import has been aborted.
 */
class Import_Aborted extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'import_aborted';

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
		return __( 'The import has been aborted', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		$text  = $this->get_paragraphs(
			__( 'Your hosting has stopped the import, as it took too long or needed too much memory. Files imported until then are kept.', 'external-files-in-media-library' )
		);
		$text .= $this->get_list(
			array(
				__( 'Start the import again: files, which already exist, are skipped.', 'external-files-in-media-library' ),
				__( 'Use the option to add the files to the queue. They are then imported step by step in the background.', 'external-files-in-media-library' ),
				__( 'For very large files ask your hosting provider for a higher time and memory limit of PHP.', 'external-files-in-media-library' ),
			)
		);
		return $text;
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array(
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'The processing of this file has been aborted %1$d times (e.g. by a timeout or an error of PHP). It is skipped.', 'external-files-in-media-library' ),
			'Allowed memory size',
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'memory, time limit, stops, many files, queue', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
