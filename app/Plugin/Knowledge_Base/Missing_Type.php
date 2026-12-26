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
 * Entry of the knowledge base: The server does not tell the type of the file.
 */
class Missing_Type extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'missing_type';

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
		return __( 'The server does not tell the type of the file', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'Without its type, WordPress does not know how to handle the file.', 'external-files-in-media-library' ),
			__( 'Check whether the address leads directly to the file. If it does, the owner of the server has to configure the type ("Content-Type"). Alternatively, download the file and upload it to your media library.', 'external-files-in-media-library' )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array(
			__( 'Specified URL response without mime-type.', 'external-files-in-media-library' ),
			__( 'File-URL does not have a mime-type.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'MIME type, content type, unknown file', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
