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
 * Entry of the knowledge base: How do I add videos from YouTube or Vimeo?.
 */
class Youtube extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'youtube';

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
		return __( 'How do I add videos from YouTube or Vimeo?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Choose YouTube or Vimeo in %1$s or enter the address of the video as external URL. The video stays with the provider and is embedded, so it needs no storage space.', 'external-files-in-media-library' ), $this->get_page_link( __( 'Media → Add external files', 'external-files-in-media-library' ), Directory_Listing::get_instance()->get_view_directory_url( false ) ) ),
			__( 'The provider gets the IP address of your visitors. Name this in your privacy policy and use a consent plugin, if necessary.', 'external-files-in-media-library' ),
			$this->get_documentation_link( 'import/youtube' )
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'video, YouTube, Vimeo, playlist, channel', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
