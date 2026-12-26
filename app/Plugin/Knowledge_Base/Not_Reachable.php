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
 * Entry of the knowledge base: The server is not reachable.
 */
class Not_Reachable extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'not_reachable';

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
		return __( 'The server is not reachable', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		$text  = $this->get_paragraphs(
			__( 'The server exists, but does not accept the connection of your website.', 'external-files-in-media-library' )
		);
		$text .= $this->get_list(
			array(
				__( 'Open the address in your browser. If this does not work either, the server is offline at the moment.', 'external-files-in-media-library' ),
				__( 'Check whether the address contains the right port, if one is necessary.', 'external-files-in-media-library' ),
				__( 'If it works in your browser, a firewall blocks your website. Ask your hosting provider or the owner of the server.', 'external-files-in-media-library' ),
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
			'cURL error 7:',
			'Failed to connect',
			'Couldn\'t connect to server',
			'Connection refused',
			'No route to host',
			'Network is unreachable',
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'The server %1$s could not be reached.', 'external-files-in-media-library' ),
			__( 'DropBox could not be reached.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'refused, offline, firewall, port', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
