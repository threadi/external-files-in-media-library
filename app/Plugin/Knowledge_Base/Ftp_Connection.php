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
 * Entry of the knowledge base: The connection to the FTP or SFTP server failed.
 */
class Ftp_Connection extends Knowledge_Base_Entry {
	/**
	 * The internal name.
	 *
	 * @var string
	 */
	protected string $name = 'ftp_connection';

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
		return __( 'The connection to the FTP or SFTP server failed', 'external-files-in-media-library' );
	}

	/**
	 * Return the answer or solution as HTML.
	 *
	 * @return string
	 */
	public function get_text(): string {
		$text  = $this->get_paragraphs(
			__( 'Either the address of the server or your access data are wrong, or your hosting blocks the connection.', 'external-files-in-media-library' )
		);
		$text .= $this->get_list(
			array(
				__( 'Check the start of the address: "ftp://" for FTP, "ftps://" for encrypted FTP and "sftp://" for SFTP. These are different protocols.', 'external-files-in-media-library' ),
				__( 'Check user name and password.', 'external-files-in-media-library' ),
				__( 'Ask your hosting provider whether your website is allowed to connect to other servers via FTP (port 21) or SFTP (port 22).', 'external-files-in-media-library' ),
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
		return array(
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'FTP-Connection failed. Check the servername %1$s and the given credentials. Error: %2$s', 'external-files-in-media-library' ),
			/* translators: The placeholders will be replaced by details of the error. */
			__( 'SSH/SFTP-Connection failed. Check the server-name %1$s and the given credentials. Error: %2$s', 'external-files-in-media-library' ),
			__( 'The connection to the FTP server failed. Check the server and the credentials.', 'external-files-in-media-library' ),
			__( 'SFTP-Connection failed.', 'external-files-in-media-library' ),
			__( 'Could not get FTP-connection.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return further search terms, separated by commas.
	 *
	 * @return string
	 */
	public function get_keywords(): string {
		return _x( 'FTP, FTPS, SFTP, SSH, port', 'search terms for a help text, separated by commas', 'external-files-in-media-library' );
	}
}
