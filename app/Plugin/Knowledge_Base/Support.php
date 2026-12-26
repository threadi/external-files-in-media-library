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
 * Entry of the knowledge base: Where do I get further help?.
 */
class Support extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'support';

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
		return __( 'Where do I get further help?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Ask in %1$s. Describe what you have done, what you expected and what happened, and add the technical details of the message. Remove access data before.', 'external-files-in-media-library' ), '<a href="' . esc_url( Helper::get_plugin_support_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'our forum', 'external-files-in-media-library' ) . Helper::get_a11n_window_hint() . '</a>' ),
			$this->get_documentation_link( 'features' )
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'support, forum, contact, bug, feedback', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
