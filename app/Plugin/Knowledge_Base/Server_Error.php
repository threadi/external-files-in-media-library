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
 * Entry of the knowledge base: The other server has a problem.
 */
class Server_Error extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'server_error';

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
		return __( 'The other server has a problem', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'The server, on which the file is saved, reports an error of its own. You could not solve it on your website.', 'external-files-in-media-library' ),
			__( 'Try it again later. If the problem stays, contact the owner of the server or the support of your provider.', 'external-files-in-media-library' )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array_merge(
			$this->get_status_patterns( 500, 502, 503 ),
			array(
				'Internal Server Error',
				'Bad Gateway',
				'Service Unavailable',
				'http_500',
				'http_502',
				'http_503',
			)
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( '500, 502, 503, internal server error, maintenance', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
