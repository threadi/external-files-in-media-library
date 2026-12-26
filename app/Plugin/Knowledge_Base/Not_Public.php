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
 * Entry of the knowledge base: Exported files are not publicly available.
 */
class Not_Public extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'not_public';

	/**
	 * The group of this entry.
	 *
	 * @var string
	 */
	protected string $group = 'export';

	/**
	 * Return the title: the question or the problem.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Exported files are not publicly available', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		$text  = $this->get_paragraphs(
			__( 'Your visitors could not load files directly from this storage. You have two options:', 'external-files-in-media-library' )
		);
		$text .= $this->get_list(
			array(
				__( 'Allow public access in the settings of your storage and check the address for public files at the external source.', 'external-files-in-media-library' ),
				__( 'Or enable "Prevent direct access at the source" in the export settings of the external source. Your website then delivers the files.', 'external-files-in-media-library' ),
			)
		);
		$text .= $this->get_paragraphs(
			$this->get_documentation_link( 'private-files' )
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
			__( 'The test file is not public available. Files could be imported and exported with the option "Prevent direct access at the source", but not exported as public files.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'public, bucket, ACL, permission, URL prefix', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
