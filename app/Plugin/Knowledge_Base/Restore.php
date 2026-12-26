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
 * Entry of the knowledge base: How do I get my exported files back?.
 */
class Restore extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'restore';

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
		return __( 'How do I get my exported files back?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Use "Restore exported files" in %1$s. The files are loaded from the external source and saved again at their original place.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'the export settings', 'external-files-in-media-library' ), 'eml_export' ) ),
			__( 'Do this before you deactivate or delete this plugin, otherwise exported files are missing on your website.', 'external-files-in-media-library' )
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'restore, undo, uninstall, deactivate, stop offloading', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
