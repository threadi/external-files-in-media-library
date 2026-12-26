<?php
/**
 * File with an entry of the knowledge base.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Knowledge_Base;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing;
use ExternalFilesInMediaLibrary\Plugin\Knowledge_Base_Entry;

/**
 * Entry of the knowledge base: The directory could not be read completely.
 */
class Sync_Incomplete extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'sync_incomplete';

	/**
	 * The group of this entry.
	 *
	 * @var string
	 */
	protected string $group = 'sources';

	/**
	 * Return the title: the question or the problem.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'The directory could not be read completely', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'The external source has not returned all files. For your safety, nothing has been deleted from your media library.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Mostly the next synchronization works again. If it does not, use "Check connection" in %1$s to find the reason.', 'external-files-in-media-library' ), $this->get_page_link( __( 'your external sources', 'external-files-in-media-library' ), Directory_Listing::get_instance()->get_listing_url() ) )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array(
			__( 'The files of the directory could not be listed completely. The files listed until now are imported, but no files are deleted during a synchronization.', 'external-files-in-media-library' ),
			__( 'Synchronization cleanup has been skipped as no files could be read from the external source.', 'external-files-in-media-library' ),
			__( 'The files of the external source could not be listed, so the chosen changes have not been made.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'deleted files, cleanup, skipped, sync', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
