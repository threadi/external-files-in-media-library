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
 * Entry of the knowledge base: Dropbox does not accept the connection anymore.
 */
class Dropbox extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'dropbox';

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
		return __( 'Dropbox does not accept the connection anymore', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		return $this->get_paragraphs(
			__( 'Dropbox has ended the connection, e.g. as the access has been revoked in your Dropbox account, the app has been deleted there or its permissions have been changed.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'Open %1$s, disconnect Dropbox and connect it again. Your files in the media library are kept.', 'external-files-in-media-library' ), $this->get_settings_link( __( 'the Dropbox settings', 'external-files-in-media-library' ), 'services' ) )
		);
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array(
			__( 'DropBox does not accept the connection of your website anymore.', 'external-files-in-media-library' ),
			__( 'DropBox client could not be loaded. Please check your DropBox connection.', 'external-files-in-media-library' ),
			__( 'Your website is not connected with DropBox. Connect it in the settings first.', 'external-files-in-media-library' ),
			__( 'Error during check of DropBox access token:', 'external-files-in-media-library' ),
			__( 'Got error from DropBox OAuth response to refresh the token', 'external-files-in-media-library' ),
			'expired_access_token',
			'invalid_access_token',
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'Dropbox, token, reconnect, app', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
