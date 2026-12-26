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
 * Entry of the knowledge base: What is the difference between an external and a local file?.
 */
class Real_Import extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'real_import';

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
		return __( 'What is the difference between an external and a local file?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'An external file stays on its external source: it needs no storage space on your hosting, but it is missing on your website, if it is deleted there. A local file is a copy on your hosting and independent of the source.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'You could switch single files: open the file in the media library and use "Switch to local" or "Import as real file". To copy all new files, enable %1$s.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'Real import of each file', 'external-files-in-media-library' ), 'eml_general', 'eml_real_import' ) )
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'hosting, copy, real import, save locally, download', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
