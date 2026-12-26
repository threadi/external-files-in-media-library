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
 * Entry of the knowledge base: There is no storage space left.
 */
class Storage_Full extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'storage_full';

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
		return __( 'There is no storage space left', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'Your hosting or your external source is full, so the file could not be saved.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Delete files you do not need anymore or extend your storage. To get a message in time, enable %1$s. If your hosting is full, you could also move files to an external source, see the help for the export.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'the notification about low storage space', 'external-files-in-media-library' ), 'eml_notifications' ) )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array_merge(
			$this->get_status_patterns( 507 ),
			array(
				'No space left on device',
				'Insufficient Storage',
				'insufficient_space',
				'storageQuotaExceeded',
				'Disk quota exceeded',
				__( 'The archive could not be extracted, as it would not fit into the free disk space of your hosting.', 'external-files-in-media-library' ),
			)
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'disk full, quota, space, memory', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
