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
 * Entry of the knowledge base: An extension could not be installed or updated.
 */
class Signature extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'signature';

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
		return __( 'An extension could not be installed or updated', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		$text  = $this->get_paragraphs(
			__( 'Our extensions are loaded from GitHub and only installed, if their signature proves that the file has not been changed.', 'external-files-in-media-library' )
		);
		$text .= $this->get_list(
			array(
				__( 'Update "External Files in Media Library" to its newest version.', 'external-files-in-media-library' ),
				__( 'Try it again later. GitHub could be unreachable or limits the requests of your server.', 'external-files-in-media-library' ),
				__( 'If the message stays, please report it in our forum. Do not install the file from another source.', 'external-files-in-media-library' ),
			)
		);
		$text .= $this->get_paragraphs(
			$this->get_documentation_link( 'extensions' )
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
			__( 'This release is not signed. For your safety, it is not installed.', 'external-files-in-media-library' ),
			__( 'The signature of this release is not valid: the file could have been changed. For your safety, it is not installed.', 'external-files-in-media-library' ),
			__( 'The signature of this release could not be loaded from GitHub. Please try again later.', 'external-files-in-media-library' ),
			__( 'The update does not come from the GitHub repository of this extension.', 'external-files-in-media-library' ),
			__( 'The plugin could not be downloaded. Please check whether your server can reach GitHub, or install the plugin manually.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'add-on, signature, GitHub, download, plugin', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
