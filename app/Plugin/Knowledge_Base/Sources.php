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
 * Entry of the knowledge base: What is an external source?.
 */
class Sources extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'sources';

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
		return __( 'What is an external source?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'An external source is a saved directory with its access data, e.g. a folder on your FTP server or in Dropbox. You open it again with one click, synchronize it with your media library or export files to it.', 'external-files-in-media-library' ),
			/* translators: %1$s, %2$s will be replaced by links. */
			sprintf( __( 'Open a directory in %1$s and save it as external source. You find it in %2$s.', 'external-files-in-media-library' ), $this->get_page_link( __( 'Media → Add external files', 'external-files-in-media-library' ), Directory_Listing::get_instance()->get_view_directory_url( false ) ), $this->get_page_link( __( 'your external sources', 'external-files-in-media-library' ), Directory_Listing::get_instance()->get_listing_url() ) )
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'directory, saved connection, folder', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
