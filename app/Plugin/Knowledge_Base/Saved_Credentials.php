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
 * Entry of the knowledge base: The saved access data could not be read.
 */
class Saved_Credentials extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'saved_credentials';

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
		return __( 'The saved access data could not be read', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'Access data are saved encrypted. After a move of your website, the key for them could be missing.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Open the external source in %1$s and enter the access data again.', 'external-files-in-media-library' ), $this->get_page_link( __( 'your external sources', 'external-files-in-media-library' ), Directory_Listing::get_instance()->get_listing_url() ) )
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
			__( 'The saved access data of the run %1$d (external source %2$d) could not be read. Its files are imported without access data. Start the import or the synchronization again.', 'external-files-in-media-library' ),
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'The saved access data of the entry %1$d in the queue could not be read. The URL is imported without access data.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'encryption, key, moved website, crypt, password', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
