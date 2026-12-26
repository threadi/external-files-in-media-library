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
 * Entry of the knowledge base: How do I ask questions in my own words?.
 */
class Ai extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'ai';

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
		return __( 'How do I ask questions in my own words?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'Connect WordPress with a provider for AI in "Settings → Connectors" (WordPress 7.0 or newer). The search of this help then answers complete questions. You find it with the button "Help" next to the title of our pages and in the command palette (Ctrl + K).', 'external-files-in-media-library' ),
			__( 'Your question and the texts of this help are sent to this provider, but no files, access data or addresses of your website. The costs depend on your provider.', 'external-files-in-media-library' )
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'AI, artificial intelligence, assistant, chat, connector, API key', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
