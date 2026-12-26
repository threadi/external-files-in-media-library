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
 * Entry of the knowledge base: The server does not allow to load the file.
 */
class Forbidden extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'forbidden';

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
		return __( 'The server does not allow to load the file', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		$text  = $this->get_paragraphs(
			__( 'The server has refused the request of your website. The file could be protected or the server blocks automatic requests, e.g. to prevent the embedding on other websites.', 'external-files-in-media-library' )
		);
		$text .= $this->get_list(
			array(
				__( 'Open the address in a private window of your browser. If you do not see the file there, it needs access data: enter them in the import dialog.', 'external-files-in-media-library' ),
				__( 'For storages like AWS S3 check whether your key is allowed to read this directory.', 'external-files-in-media-library' ),
				__( 'If you see the file in the private window, the owner of the server has to allow the access for your website.', 'external-files-in-media-library' ),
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
			$this->get_status_patterns( 403 ),
			array(
				'AccessDenied',
				'Access Denied',
				'http_403',
			)
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( '403, forbidden, access denied, hotlink, bot, blocked', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
