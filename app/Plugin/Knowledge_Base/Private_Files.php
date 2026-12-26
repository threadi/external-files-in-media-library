<?php
/**
 * File with an entry of the knowledge base.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Knowledge_Base;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Knowledge_Base_Entry;

/**
 * Entry of the knowledge base: How do I protect files at the external source?.
 */
class Private_Files extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'private_files';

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
		return __( 'How do I protect files at the external source?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'Enable "Prevent direct access at the source" in the export settings of your external source. Nobody could then load the files directly from there, only your website delivers them, e.g. to buyers in WooCommerce.', 'external-files-in-media-library' ),
			$this->get_documentation_link( 'private-files' )
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'private, signed URL, direct access, WooCommerce, downloads, bucket', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
