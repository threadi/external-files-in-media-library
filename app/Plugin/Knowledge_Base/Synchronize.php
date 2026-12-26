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
 * Entry of the knowledge base: How do I keep a directory up to date?.
 */
class Synchronize extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'synchronize';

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
		return __( 'How do I keep a directory up to date?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Click on the state of the synchronization at your external source in %1$s, enable it and choose the interval. New and changed files are then taken over automatically.', 'external-files-in-media-library' ), $this->get_page_link( __( 'your external sources', 'external-files-in-media-library' ), Directory_Listing::get_instance()->get_listing_url() ) ),
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Files, which have been deleted on the source, only disappear from your media library, if you enable this in %1$s.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'the settings for synchronization', 'external-files-in-media-library' ), 'synchronization' ) ),
			$this->get_documentation_link( 'import/directories' )
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'synchronization, sync, automatic, interval, schedule', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
