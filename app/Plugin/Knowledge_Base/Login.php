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
 * Entry of the knowledge base: The access data are not accepted.
 */
class Login extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'login';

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
		return __( 'The access data are not accepted', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		$text  = $this->get_paragraphs(
			__( 'The server is reachable, but refuses the login. Check user name and password for typos and spaces at the end.', 'external-files-in-media-library' )
		);
		$text .= $this->get_list(
			array(
				__( 'Has the password been changed? Then open the external source in "Your external sources" and enter the new one.', 'external-files-in-media-library' ),
				__( 'Some providers need an own password for apps (e.g. Nextcloud with two-factor authentication) or enable access via FTP only on request.', 'external-files-in-media-library' ),
			)
		);
		$text .= $this->get_paragraphs(
			/* translators: %1$s will be replaced by a link. */
			sprintf( __( 'With "Check connection" in %1$s you see which step fails.', 'external-files-in-media-library' ), $this->get_page_link( __( 'your external sources', 'external-files-in-media-library' ), Directory_Listing::get_instance()->get_listing_url() ) )
		);
		return $text;
	}

	/**
	 * Return the texts, by which this entry is found for an error message.
	 *
	 * @return array<int,string>
	 */
	public function get_patterns(): array {
		return array_merge(
			$this->get_status_patterns( 401 ),
			array(
				__( 'The server does not accept the login or the password.', 'external-files-in-media-library' ),
				__( 'The login or the password is missing.', 'external-files-in-media-library' ),
				'InvalidAccessKeyId',
				'SignatureDoesNotMatch',
				'invalid_grant',
				'Login incorrect',
			)
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'login, password, credentials, 401, wrong password, FTP', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
