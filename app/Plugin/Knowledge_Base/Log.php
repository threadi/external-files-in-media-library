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
 * Entry of the knowledge base: How do I find the reason for an error?.
 */
class Log extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'log';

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
		return __( 'How do I find the reason for an error?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			/* translators: %1$s, %2$s will be replaced by links. */
			sprintf( __( '%1$s contains all errors, for many of them with a solution. If this does not help, enable %2$s, repeat the action and look into the log again.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'The log', 'external-files-in-media-library' ), 'eml_logs' ), $this->get_settings_link( __( 'Enable debug mode', 'external-files-in-media-library' ), 'eml_advanced_debug', 'efml_debug' ) )
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'log, debug, error message, details', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
