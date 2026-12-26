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
 * Entry of the knowledge base: The secure connection to the server failed.
 */
class Ssl extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'ssl';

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
		return __( 'The secure connection to the server failed', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		$text  = $this->get_paragraphs(
			__( 'The certificate of the server is expired, belongs to another address or is not trusted. Your website then does not load anything from there.', 'external-files-in-media-library' )
		);
		$text .= $this->get_list(
			array(
				__( 'Open the address in your browser. If it shows a warning, the owner of the server has to renew the certificate.', 'external-files-in-media-library' ),
				__( 'Check whether the address is correct, e.g. with or without "www".', 'external-files-in-media-library' ),
				__( 'If your browser does not show a warning, ask your hosting provider to update the list of trusted certificates on your server.', 'external-files-in-media-library' ),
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
		return array(
			'cURL error 60',
			'cURL error 35',
			'cURL error 51',
			'cURL error 58',
			'SSL certificate problem',
			'certificate verify failed',
			'SSL operation failed',
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'SSL, TLS, HTTPS, certificate', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
