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
 * Entry of the knowledge base: You are not allowed to use this service.
 */
class Permission extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'permission';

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
		return __( 'You are not allowed to use this service', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'Administrators define for each service, which roles could use it.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Ask your administrator to allow it for your role in %1$s.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'the permissions', 'external-files-in-media-library' ), 'eml_permissions' ) )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array(
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'The URL could not be used, as you are not allowed to import files from %1$s.', 'external-files-in-media-library' ),
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'The URL could not be added to the queue, as you are not allowed to import files from %1$s.', 'external-files-in-media-library' ),
			__( 'Missing permission to use this service for external files! Contact your administrator for clarification.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'permission, role, user, rights, capability', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
