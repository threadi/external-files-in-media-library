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
 * Entry of the knowledge base: What is the proxy?.
 */
class Proxy extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'proxy';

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
		return __( 'What is the proxy?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'With the proxy, your website loads the external files and delivers them to your visitors. Their browsers do not contact the external source, which gets no IP addresses. The files are cached, so they are delivered fast.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'You enable it for each file type in %1$s. "Reset proxy cache" deletes the saved copies, e.g. if a file has been changed.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'the settings for delivery', 'external-files-in-media-library' ), 'eml_file_types' ) )
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'cache, delivery, privacy, GDPR, IP address', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
