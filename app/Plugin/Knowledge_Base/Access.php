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
 * Entry of the knowledge base: How do I define who can load my files?.
 */
class Access extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'access';

	/**
	 * The group of this entry.
	 *
	 * @var string
	 */
	protected string $group = 'delivery';

	/**
	 * Return the title: the question or the problem.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'How do I define who can load my files?', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'By default, everyone who knows the address could load a file. You could restrict this to logged-in users or to chosen roles and users: for all files with %1$s, for a whole external source or for a single file with "Change access".', 'external-files-in-media-library' ), $this->get_settings_link( __( 'Who can load external files', 'external-files-in-media-library' ), 'eml_proxy', 'eml_proxy_access' ) ),
			$this->get_documentation_link( 'file-access' )
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'protect, members, logged-in users, roles, restrict, download', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
