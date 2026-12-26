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
 * Entry of the knowledge base: An image is not shown on my website.
 */
class Not_Displayed extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'not_displayed';

	/**
	 * The group of this entry.
	 *
	 * @var string
	 */
	protected string $group = 'delivery';

	/**
	 * Return the title: the question or the problem.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'An image is not shown on my website', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_list(
			array(
				/* translators: %1$s will be replaced by a link. */
				sprintf( __( 'Open the file in %1$s: is it marked as not available? Then it is missing on its external source.', 'external-files-in-media-library' ), $this->get_page_link( __( 'your media library', 'external-files-in-media-library' ), Helper::get_media_library_url() ) ),
				/* translators: %1$s will be replaced by a link to a setting. */
				sprintf( __( 'Use "Reset proxy cache" in %1$s and clear the cache of your cache plugin.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'the proxy settings', 'external-files-in-media-library' ), 'eml_proxy', 'eml_proxy_clear' ) ),
				__( 'Is the access to the file restricted? Then visitors, who are not allowed to load it, do not see it.', 'external-files-in-media-library' ),
			)
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'broken image, missing, blank, not visible, frontend', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
