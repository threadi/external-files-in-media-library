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
 * Entry of the knowledge base: Dropbox does not allow to share files.
 */
class Dropbox_Permission extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'dropbox_permission';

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
		return __( 'Dropbox does not allow to share files', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		$text  = $this->get_paragraphs(
			__( 'Exported files need a link, with which your visitors can load them. The app of your Dropbox connection is not allowed to create such links.', 'external-files-in-media-library' )
		);
		$text .= $this->get_list(
			array(
				__( 'Open your app in the app console of Dropbox and enable the permission "sharing.write" there.', 'external-files-in-media-library' ),
				__( 'Disconnect Dropbox in the settings of this plugin and connect it again, as new permissions are only valid for new connections.', 'external-files-in-media-library' ),
			),
			true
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
			__( 'The uploaded file has been removed from Dropbox again, as no shared link could be created for it. Check whether the app of your Dropbox connection is allowed to share files (permission "sharing.write").', 'external-files-in-media-library' ),
			'missing_scope',
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'Dropbox, sharing.write, missing_scope', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
