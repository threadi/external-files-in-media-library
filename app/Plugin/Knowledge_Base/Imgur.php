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
 * Entry of the knowledge base: Which addresses of Imgur could be used?.
 */
class Imgur extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'imgur';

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
		return __( 'Which addresses of Imgur could be used?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'Only addresses, which begin with "https://i.imgur", lead to the image itself. Right-click on the image on Imgur and copy its address. Addresses with "https://imgur" lead to a web page and could only be embedded.', 'external-files-in-media-library' ),
			__( 'Imgur rejects requests of local WordPress installations.', 'external-files-in-media-library' )
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'Imgur, image hosting', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
