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
 * Entry of the knowledge base: The server could not be found.
 */
class Unknown_Server extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'unknown_server';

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
		return __( 'The server could not be found', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'There is no server with this address. Mostly it has a typo or the domain does not exist anymore.', 'external-files-in-media-library' ),
			__( 'Check the address, e.g. by opening it in your browser. It must be complete, e.g. "https://example.com/file.pdf". If it works there, ask your hosting provider whether your website can resolve foreign domains.', 'external-files-in-media-library' )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array(
			'cURL error 6:',
			'Could not resolve host',
			'getaddrinfo',
			'Name or service not known',
			__( 'Could not get scheme and host from given URL.', 'external-files-in-media-library' ),
			__( 'The address of the server is not valid.', 'external-files-in-media-library' ),
			__( 'The address of the server is missing.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'DNS, domain, typo, host', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
