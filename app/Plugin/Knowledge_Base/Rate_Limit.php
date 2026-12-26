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
 * Entry of the knowledge base: The server has received too many requests.
 */
class Rate_Limit extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'rate_limit';

	/**
	 * The group of this entry.
	 *
	 * @var string
	 */
	protected string $group = 'connection';

	/**
	 * Return the title: the question or the problem.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'The server has received too many requests', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'The provider limits how many files could be loaded in a short time. Nothing is broken.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Wait some minutes and try it again. For many files use the import via the queue and reduce %1$s.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'the amount of files per cycle', 'external-files-in-media-library' ), 'eml_queue_table', 'eml_queue_limit' ) )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array_merge(
			$this->get_status_patterns( 429 ),
			array(
				'Too Many Requests',
				'rate limit',
				'too_many_requests',
				'http_429',
			)
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( '429, limit, throttled', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
