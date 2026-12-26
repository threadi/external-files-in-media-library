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
 * Entry of the knowledge base: How do I save storage space on my hosting?.
 */
class Offload extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'offload';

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
		return __( 'How do I save storage space on my hosting?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		$text  = $this->get_paragraphs(
			__( 'Export your files to an external source. They are then deleted on your hosting, but stay in your media library and in your posts.', 'external-files-in-media-library' )
		);
		$text .= $this->get_list(
			array(
				__( 'Save a directory of your storage as external source.', 'external-files-in-media-library' ),
				/* translators: %1$s will be replaced by a link to a setting. */
				sprintf( __( 'Enable %1$s and choose this external source.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'the export', 'external-files-in-media-library' ), 'eml_export', 'eml_export' ) ),
				__( 'Click on "Export now" to export your existing files. New files are exported automatically.', 'external-files-in-media-library' ),
			),
			true
		);
		$text .= $this->get_paragraphs(
			$this->get_documentation_link( 'features' )
		);
		return $text;
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'offload, cloud, S3, move files, disk space', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
