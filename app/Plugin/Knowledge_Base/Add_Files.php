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
 * Entry of the knowledge base: How do I add external files?.
 */
class Add_Files extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'add_files';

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
		return __( 'How do I add external files?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Go to %1$s and choose where your files are saved: an address in the web, an FTP server, Dropbox or another service. Then choose the files.', 'external-files-in-media-library' ), $this->get_page_link( __( 'Media → Add external files', 'external-files-in-media-library' ), Directory_Listing::get_instance()->get_view_directory_url( false ) ) ),
			__( 'Do you only have the address of a file? Click there on "Add external URLs" and enter one address per line. The files then appear in your media library and are used like all others.', 'external-files-in-media-library' ),
			$this->get_documentation_link( 'quickstart' )
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'import, URL, link, insert, start, new files', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
