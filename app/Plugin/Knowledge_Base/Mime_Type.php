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
 * Entry of the knowledge base: The file type is not allowed.
 */
class Mime_Type extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'mime_type';

	/**
	 * The group of this entry.
	 *
	 * @var string
	 */
	protected string $group = 'import';

	/**
	 * Return the title: the question or the problem.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'The file type is not allowed', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		$text  = $this->get_paragraphs(
			__( 'This plugin only adds files of the types you have allowed.', 'external-files-in-media-library' )
		);
		$text .= $this->get_list(
			array(
				/* translators: %1$s will be replaced by a link to a setting. */
				sprintf( __( 'Enable the type in %1$s and import the file again.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'Select allowed mime-types', 'external-files-in-media-library' ), 'eml_general', 'eml_allowed_mime_types' ) ),
				__( 'Is the type "text/html"? Then the address leads to a web page and not to the file itself, e.g. to a preview or a login. Use the address of the download.', 'external-files-in-media-library' ),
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
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'Specified URL response with a not allowed mime-type %1$s.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'MIME type, file format, not allowed, not supported, PDF, ZIP, SVG', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
