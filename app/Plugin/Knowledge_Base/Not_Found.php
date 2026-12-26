<?php
/**
 * File with an entry of the knowledge base.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Knowledge_Base;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Knowledge_Base_Entry;

/**
 * Entry of the knowledge base: The file does not exist at this address.
 */
class Not_Found extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'not_found';

	/**
	 * The group of this entry.
	 *
	 * @var string
	 */
	protected string $group = 'connection';

	/**
	 * Return the title: the question or the problem.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'The file does not exist at this address', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'The server is reachable, but there is no file at this address. It could have been deleted, moved or renamed, or the address has a typo. Many servers distinguish between upper and lower case.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Copy the address of the file again from its source. Is it a file you already use? With the filter "Not available on their external source" in the list view of %1$s you find all files, which are missing on their source.', 'external-files-in-media-library' ), $this->get_page_link( __( 'your media library', 'external-files-in-media-library' ), Helper::get_media_library_url() ) )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array_merge(
			$this->get_status_patterns( 404, 410 ),
			array(
				'http_404',
				'NoSuchKey',
				'NoSuchBucket',
				__( 'File-URL does not exist.', 'external-files-in-media-library' ),
				/* translators: The placeholders will be replaced by details of the error. */
				__( 'The given URL %1$s does not exist.', 'external-files-in-media-library' ),
				/* translators: The placeholders will be replaced by details of the error. */
				__( 'The directory %1$s does not exist.', 'external-files-in-media-library' ),
				/* translators: The placeholders will be replaced by details of the error. */
				__( 'The local path %1$s does not exist.', 'external-files-in-media-library' ),
			)
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( '404, 410, deleted, moved, not available, missing', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
