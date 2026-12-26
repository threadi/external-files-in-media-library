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
 * Entry of the knowledge base: How do I find external images in my posts?.
 */
class Content_Files extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'content_files';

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
		return __( 'How do I find external images in my posts?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'Images, which are embedded in your posts by their address, are loaded directly from the other server by your visitors. The plugin finds them and delivers them via your website, if you want this. Your posts are not changed.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Open %1$s and click on "Find files in contents" (WordPress 7.0 or newer).', 'external-files-in-media-library' ), $this->get_page_link( __( 'Media → Add external files', 'external-files-in-media-library' ), Directory_Listing::get_instance()->get_view_directory_url( false ) ) ),
			$this->get_documentation_link( 'content-files' )
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'content, embedded images, other server, GDPR, privacy, hotlink', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
