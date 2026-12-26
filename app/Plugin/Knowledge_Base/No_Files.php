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
 * Entry of the knowledge base: No files were found.
 */
class No_Files extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'no_files';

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
		return __( 'No files were found', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		$text  = $this->get_paragraphs(
			__( 'The address could be read, but no usable file was found there.', 'external-files-in-media-library' )
		);
		$text .= $this->get_list(
			array(
				__( 'Check whether the directory exists and contains files.', 'external-files-in-media-library' ),
				/* translators: %1$s will be replaced by a link to a setting. */
				sprintf( __( 'Files of not allowed types are skipped. You choose the types in %1$s.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'Select allowed mime-types', 'external-files-in-media-library' ), 'eml_general', 'eml_allowed_mime_types' ) ),
				__( 'A web address of a directory only works, if the server shows a list of its files there. Otherwise, use FTP or enter the addresses of the files.', 'external-files-in-media-library' ),
			)
		);
		$text .= $this->get_paragraphs(
			$this->get_documentation_link( 'import/directories' )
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
			__( 'No files to import were found.', 'external-files-in-media-library' ),
			__( 'FTP-directory returns no files.', 'external-files-in-media-library' ),
			__( 'SFTP-directory returns no files.', 'external-files-in-media-library' ),
			__( 'The presumed directory URL does not contain any linked files.', 'external-files-in-media-library' ),
			__( 'The presumed directory URL could not be loaded.', 'external-files-in-media-library' ),
			__( 'Files could not be loaded from directory.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'empty directory, nothing found, directory listing', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
