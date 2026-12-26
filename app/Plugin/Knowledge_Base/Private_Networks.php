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
 * Entry of the knowledge base: The address belongs to a private network.
 */
class Private_Networks extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'private_networks';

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
		return __( 'The address belongs to a private network', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'WordPress does not load files from private networks (e.g. 192.168.x.x, 10.x.x.x or localhost), so nobody can use your website to reach other devices there. The address could also have a typo.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Do you want to use files of a server in your own network, e.g. a NAS? Then enable %1$s.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'Allow files from private networks', 'external-files-in-media-library' ), 'eml_advanced_files', 'efml_allow_private_networks' ) )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array(
			'A valid URL was not provided.',
			__( 'A valid URL was not provided.' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- this is a message of WordPress.
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'local network, intranet, NAS, localhost, blocked', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
