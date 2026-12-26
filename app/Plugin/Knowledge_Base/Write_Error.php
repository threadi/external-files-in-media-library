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
 * Entry of the knowledge base: WordPress could not save a file.
 */
class Write_Error extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'write_error';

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
		return __( 'WordPress could not save a file', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'Your website is not allowed to write in a directory of your hosting or there is no space left.', 'external-files-in-media-library' ),
			__( '"Tools → Site Health" shows under "Info → Filesystem permissions", which directories are not writable. Ask your hosting provider to allow it for the uploads directory.', 'external-files-in-media-library' )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array(
			__( 'The temporary file could not be saved.', 'external-files-in-media-library' ),
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'Temp file could not be created because of the following error: %1$s', 'external-files-in-media-library' ),
			__( 'Temp file could not be saved during adding this file for proxy! Uses protocol handler:', 'external-files-in-media-library' ),
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'File could not be saved in the proxy cache %1$s.', 'external-files-in-media-library' ),
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'The folder %1$s could not be created.', 'external-files-in-media-library' ),
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'The directory %1$s is not writable for WordPress.', 'external-files-in-media-library' ),
			'Permission denied',
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'permissions, uploads directory, temp file, write, chmod', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
