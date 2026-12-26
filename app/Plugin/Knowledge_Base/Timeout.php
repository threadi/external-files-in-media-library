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
 * Entry of the knowledge base: The server does not answer in time.
 */
class Timeout extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'timeout';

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
		return __( 'The server does not answer in time', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		$text  = $this->get_paragraphs(
			__( 'Your website has waited too long for an answer. The server could be slow or not reachable, or the file is very large.', 'external-files-in-media-library' )
		);
		$text .= $this->get_list(
			array(
				__( 'Open the address in your browser. If this does not work either, try it again later or contact the owner of the server.', 'external-files-in-media-library' ),
				/* translators: %1$s will be replaced by a link to a setting. */
				sprintf( __( 'If it only takes long, increase %1$s.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'Max. Timeout in seconds', 'external-files-in-media-library' ), 'eml_advanced_files', 'eml_timeout' ) ),
				__( 'If it works in your browser, ask your hosting provider whether connections from your website to this server are blocked.', 'external-files-in-media-library' ),
			)
		);
		return $text;
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array_merge(
			$this->get_status_patterns( 408, 504 ),
			array(
				'cURL error 28',
				'timed out',
				'Timeout was reached',
				'Request Timeout',
				'Gateway Timeout',
				'Gateway Time-out',
				'Maximum execution time',
			)
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'timeout, slow, aborted, time limit', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
