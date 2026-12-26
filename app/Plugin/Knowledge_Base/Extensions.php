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
 * Entry of the knowledge base: Where do I find AWS S3, Google Drive and WebDAV?.
 */
class Extensions extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'extensions';

	/**
	 * The group of this entry.
	 *
	 * @var string
	 */
	protected string $group = 'support';

	/**
	 * Return the title: the question or the problem.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Where do I find AWS S3, Google Drive and WebDAV?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'These services are provided by free extensions. You find them in %1$s below "More services with free extensions" and install them there with one click.', 'external-files-in-media-library' ), $this->get_page_link( __( 'Media → Add external files', 'external-files-in-media-library' ), Directory_Listing::get_instance()->get_view_directory_url( false ) ) ),
			$this->get_documentation_link( 'extensions' )
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'extension, add-on, Nextcloud, S3, Hetzner, Google Cloud Storage, install service', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
