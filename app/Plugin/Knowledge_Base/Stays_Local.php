<?php
/**
 * File with an entry of the knowledge base.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Knowledge_Base;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing;
use ExternalFilesInMediaLibrary\Plugin\Knowledge_Base_Entry;

/**
 * Entry of the knowledge base: Why is my file not exported?.
 */
class Stays_Local extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'stays_local';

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
		return __( 'Why is my file not exported?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		$text  = $this->get_paragraphs(
			__( 'The file is not lost, it is used as local file. Check these points:', 'external-files-in-media-library' )
		);
		$text .= $this->get_list(
			array(
				/* translators: %1$s will be replaced by a link to a setting. */
				sprintf( __( 'Is %1$s enabled in the settings?', 'external-files-in-media-library' ), $this->get_settings_link( __( 'the export', 'external-files-in-media-library' ), 'eml_export', 'eml_export' ) ),
				/* translators: %1$s will be replaced by a link. */
				sprintf( __( 'Is the export enabled for at least one of %1$s and does "Check connection" work there?', 'external-files-in-media-library' ), $this->get_page_link( __( 'your external sources', 'external-files-in-media-library' ), Directory_Listing::get_instance()->get_listing_url() ) ),
				__( 'Does the file match the file types and sizes, which you have chosen for the export?', 'external-files-in-media-library' ),
			)
		);
		$text .= $this->get_paragraphs(
			__( 'Afterward, you can export the local files with "Export now" in the export settings.', 'external-files-in-media-library' )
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
			__( 'No external source is enabled for the export.', 'external-files-in-media-library' ),
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'The file has not been exported and stays local: %1$s', 'external-files-in-media-library' ),
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'The uploaded file is not exported and stays local: %1$s', 'external-files-in-media-library' ),
			__( 'The file could not be exported to the main external source for exports. It stays local and is not exported to the other external sources.', 'external-files-in-media-library' ),
			__( 'New files in your media library are not exported at the moment.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'offload, upload, local, S3, not exported', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
