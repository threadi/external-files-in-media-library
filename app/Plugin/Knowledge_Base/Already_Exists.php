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
 * Entry of the knowledge base: The file is already in your media library.
 */
class Already_Exists extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'already_exists';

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
		return __( 'The file is already in your media library', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Each external file is added only once. You do not have to do anything: search for its name in %1$s and use it from there.', 'external-files-in-media-library' ), $this->get_page_link( __( 'your media library', 'external-files-in-media-library' ), Helper::get_media_library_url() ) ),
			__( 'You do not find it? Then look in the trash of the media library, if it is enabled.', 'external-files-in-media-library' )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array(
			__( 'Specified URL already exists in your media library.', 'external-files-in-media-library' ),
			__( 'The specified URL already exists in your media library.', 'external-files-in-media-library' ),
			__( 'Specified URL already exist in your media library.', 'external-files-in-media-library' ),
			__( 'Given file already exists in your media library.', 'external-files-in-media-library' ),
			__( 'This file is already in your media library.', 'external-files-in-media-library' ),
			__( 'URL is already in the queue.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'duplicate, twice, again, existing', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
