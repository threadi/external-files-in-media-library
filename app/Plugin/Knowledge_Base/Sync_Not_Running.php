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
 * Entry of the knowledge base: My files are not synchronized automatically.
 */
class Sync_Not_Running extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'sync_not_running';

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
		return __( 'My files are not synchronized automatically', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		$text  = $this->get_list(
			array(
				__( 'Check in "Your external sources" whether the synchronization is enabled there.', 'external-files-in-media-library' ),
				__( 'WordPress starts scheduled tasks only, if someone visits your website. On websites with few visitors they run late. Ask your hosting provider for a real cron job.', 'external-files-in-media-library' ),
				__( 'On copies of your website (e.g. staging) scheduled synchronizations are paused. A hint in the backend informs you about it.', 'external-files-in-media-library' ),
			)
		);
		$text .= $this->get_paragraphs(
			__( 'Under "Tools → Site Health" you see whether scheduled tasks are missing.', 'external-files-in-media-library' )
		);
		return $text;
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'cron, WP-Cron, schedule, does not run, sync', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
