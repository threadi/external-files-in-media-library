<?php
/**
 * File, which handles the Multisite support as own protocol.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Services\Multisite;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base;
use ExternalFilesInMediaLibrary\ExternalFiles\Source_Metadata;
use ExternalFilesInMediaLibrary\ExternalFiles\Import;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocols\Http;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Services\Multisite;
use WP_Filesystem_Base;
use WP_Post;
use WP_Query;

/**
 * Object to handle different protocols.
 */
class Protocol extends Protocol_Base {
	/**
	 * The internal protocol name.
	 *
	 * @var string
	 */
	protected string $name = 'multisite';

	/**
	 * Return whether the file using this protocol is available.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return true;
	}

	/**
	 * Check if URL is compatible with the given protocol.
	 *
	 * @return bool
	 */
	public function is_url_compatible(): bool {
		// get the fields.
		$fields = $this->get_fields();

		// bail if fields does not contain a website-entry for multisite-setting.
		if ( ! isset( $fields['website'] ) ) {
			return false;
		}

		// return true to mark this file as compatible with this protocol handler.
		return true;
	}

	/**
	 * Check format of given URL.
	 *
	 * @param string $url The URL to check.
	 *
	 * @return bool
	 */
	public function check_url( string $url ): bool {
		// bail if empty URL is given.
		if ( empty( $url ) ) {
			return false;
		}

		// return true as Multisite URLs are available.
		return true;
	}

	/**
	 * Return infos about single given URL.
	 *
	 * @param string $url The URL to check.
	 *
	 * @return array<string,mixed>
	 */
	public function get_url_info( string $url ): array {
		// use the data of the attachment, if the URL is an external file of a website in this network.
		$file = $this->get_external_url_info( $url );
		if ( ! empty( $file ) ) {
			return $file;
		}

		// get the fields.
		$fields = $this->get_fields();

		// get the HTTP protocol handler.
		$http_protocol_handler = new Http( $url );
		$http_protocol_handler->set_fields( $fields );

		// get the info for the given URL.
		$url_info = $http_protocol_handler->get_url_info( $url );

		// add a marker for used service in the file infos.
		$url_info['service'] = $this->get_name();

		// get the blog ID.
		$blog_id = absint( $fields['website']['value'] );

		// bail if blog ID is not given.
		if ( 0 === $blog_id ) {
			return array();
		}

		// bail if the actual user is not allowed to access this blog.
		if ( ! Multisite::get_instance()->is_blog_allowed( $blog_id ) ) {
			return array();
		}

		// switch to the other site.
		switch_to_blog( $blog_id );

		/**
		 * Get the attachment ID for the given URL.
		 *
		 * Goal: attachment_url_to_postid( $url );
		 *
		 * But: does not work because of this Core bug: core.trac.wordpress.org/ticket/25650
		 *
		 * Our solution:
		 * 1. Get the file path without the domain.
		 * 2. Query for it in "_wp_attached_file" in the postmeta table.
		 */
		$path   = str_replace( trailingslashit( get_blogaddress_by_id( $blog_id ) ) . 'wp-content/uploads/', '', $url );
		$query  = array(
			'post_type'   => 'attachment',
			'post_status' => 'any',
			'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filter for meta.
				array(
					'key'     => '_wp_attached_file',
					'value'   => $path,
					'compare' => '=',
				),
			),
		);
		$result = new WP_Query( $query );

		// bail on no result.
		$posts = (array) $result->posts;
		if ( empty( $posts ) ) {
			// return to our blog.
			restore_current_blog();

			// return the collected URL info without optimized data.
			return $url_info;
		}

		// get the post object.
		$post_obj = reset( $posts );

		// bail if post object could not be loaded.
		if ( ! $post_obj instanceof WP_Post ) {
			// return to our blog.
			restore_current_blog();

			// return the collected URL info without optimized data.
			return $url_info;
		}

		// use its title in URL infos.
		$url_info['title'] = $post_obj->post_title;

		// use its alternative text, caption and description.
		$url_info[ Source_Metadata::FILE_DATA_KEY ] = Source_Metadata::get_instance()->get_values( $post_obj->ID );

		// return to our blog.
		restore_current_blog();

		// return the URL info.
		return $url_info;
	}

	/**
	 * Return temp file from given URL.
	 *
	 * @param string             $url The given URL.
	 * @param WP_Filesystem_Base $filesystem The file system handler.
	 *
	 * @return bool|string
	 */
	public function get_temp_file( string $url, WP_Filesystem_Base $filesystem ): bool|string {
		// use a copy of the local file of the website, if the URL is a file of a website in this network.
		$tmp_file = $this->get_local_temp_file( $url );
		if ( is_string( $tmp_file ) ) {
			return $tmp_file;
		}

		// load the file from its external source, if it is an external file of a website in this network (e.g. a
		// file of the central media library, which has been exported).
		$tmp_file = $this->get_external_temp_file( $url, $filesystem );
		if ( is_string( $tmp_file ) ) {
			return $tmp_file;
		}

		// get the HTTP protocol handler.
		$http_protocol_handler = new Http( $url );
		$http_protocol_handler->set_fields( $this->get_fields() );

		// return the results from the HTTP handler.
		return $http_protocol_handler->get_temp_file( $url, $filesystem );
	}

	/**
	 * Return a temporary copy of the local file of the given URL of a website in this network (false if it is none).
	 *
	 * The websites of a network use the same server: the file is copied instead of loaded via HTTP.
	 *
	 * @param string $url The URL.
	 *
	 * @return false|string
	 */
	private function get_local_temp_file( string $url ): false|string {
		// bail if the temporary file should not be saved (the HTTP handler logs this).
		/** This filter is documented in app/ExternalFiles/Protocols/Http.php */
		if ( ! apply_filters( 'efml_save_temp_file', true, $url ) ) {
			return false;
		}

		// get the website of the URL.
		$blog_id = Multisite::get_instance()->get_blog_id_by_url( $url );
		$address = (string) get_blogaddress_by_id( $blog_id );

		// bail if it is no website of this network or if the actual user is not allowed to access it.
		if ( 0 === $blog_id || ! Multisite::get_instance()->is_blog_allowed( $blog_id ) ) {
			return false;
		}

		// get the upload directory of the website.
		switch_to_blog( $blog_id );
		$upload_dir = wp_get_upload_dir();
		restore_current_blog();

		// get the local file: it must be in the upload directory of the website.
		$path      = realpath( ABSPATH . rawurldecode( (string) wp_parse_url( substr( $url, strlen( $address ) ), PHP_URL_PATH ) ) );
		$base_path = realpath( (string) $upload_dir['basedir'] );
		if ( ! is_string( $path ) || ! is_string( $base_path ) || ! str_starts_with( $path, trailingslashit( $base_path ) ) || ! is_file( $path ) ) {
			return false;
		}

		// copy it to a temporary file.
		$tmp_file = wp_tempnam( basename( $path ) );
		if ( ! copy( $path, $tmp_file ) ) {
			wp_delete_file( $tmp_file );
			return false;
		}

		// return the temporary file.
		return $tmp_file;
	}

	/**
	 * Return a temporary copy of the given URL of an external file of a website in this network (false if it is none).
	 *
	 * The file is loaded in its website with its own protocol and access data, e.g. from the external source of an
	 * exported file of the central media library. Its URL could not be loaded via HTTP, as its local file does not
	 * exist anymore.
	 *
	 * @param string             $url        The URL.
	 * @param WP_Filesystem_Base $filesystem The file system handler.
	 *
	 * @return false|string
	 */
	private function get_external_temp_file( string $url, WP_Filesystem_Base $filesystem ): false|string {
		// bail if the temporary file should not be saved (the HTTP handler logs this).
		/** This filter is documented in app/ExternalFiles/Protocols/Http.php */
		if ( ! apply_filters( 'efml_save_temp_file', true, $url ) ) {
			return false;
		}

		// get the file.
		$file = $this->get_external_network_file( $url );

		// bail if it is none.
		if ( empty( $file ) ) {
			return false;
		}

		// load it in its website.
		switch_to_blog( $file['blog_id'] );
		try {
			$tmp_file = Multisite::get_instance()->get_temp_file_of_attachment( $file['attachment_id'], $filesystem );
		} finally {
			restore_current_blog();
		}

		// return the result.
		return $tmp_file;
	}

	/**
	 * Return the website and the attachment of the given URL of an external file of a website in this network, which
	 * the actual user could access. Returns an empty array, if it is none.
	 *
	 * @param string $url           The URL.
	 * @param bool   $include_local True to return also local files of the website.
	 *
	 * @return array{blog_id: int, attachment_id: int}|array{}
	 */
	private function get_external_network_file( string $url, bool $include_local = false ): array {
		// get the website of the external source of the file.
		$fields  = $this->get_fields();
		$blog_id = isset( $fields['website']['value'] ) ? absint( $fields['website']['value'] ) : 0;

		// get the file.
		$file = Multisite::get_instance()->get_external_network_file( $url, $blog_id, $include_local );

		// bail if it is none or if the actual user is not allowed to access its website.
		if ( empty( $file ) || ! Multisite::get_instance()->is_blog_allowed( $file['blog_id'] ) ) {
			return array();
		}

		// return the file.
		return $file;
	}

	/**
	 * Return the infos about the given URL of a file of a website in this network (an empty array, if the URL is not
	 * the URL of such a file).
	 *
	 * The infos come from the attachment on this server: no HTTP request to the own server is needed (it could be
	 * blocked) and the URL of an exported file could not be loaded via HTTP (its local file does not exist anymore).
	 *
	 * @param string $url The URL.
	 *
	 * @return array<string,mixed>
	 */
	private function get_external_url_info( string $url ): array {
		// get the file: also a local file, as the infos come from the attachment on this server (no HTTP request).
		$file = $this->get_external_network_file( $url, true );

		// bail if it is none.
		if ( empty( $file ) ) {
			return array();
		}

		// get its data in its website.
		switch_to_blog( $file['blog_id'] );
		$post     = get_post( $file['attachment_id'] );
		$metadata = wp_get_attachment_metadata( $file['attachment_id'] );
		$name     = Multisite::get_instance()->get_file_name( $file['attachment_id'] );
		$values   = Source_Metadata::get_instance()->get_values( $file['attachment_id'] );
		restore_current_blog();

		// bail if the attachment could not be loaded.
		if ( ! $post instanceof WP_Post ) {
			return array();
		}

		// collect the infos.
		$results = array(
			'title'         => '' !== $name ? $name : basename( $url ),
			'filesize'      => is_array( $metadata ) ? absint( $metadata['filesize'] ?? 0 ) : 0, // @phpstan-ignore nullCoalesce.offset (not every file has its size in its metadata)
			'mime-type'     => $post->post_mime_type,
			'local'         => false,
			'url'           => $url,
			'last-modified' => absint( strtotime( $post->post_modified_gmt ) ),
		);

		// use its alternative text, caption and description.
		if ( ! empty( $values ) ) {
			$results[ Source_Metadata::FILE_DATA_KEY ] = $values;
		}

		// save the file locally, if the settings of this website require it for its type (like for other URLs).
		$http_protocol_handler = new Http( $url );
		$http_protocol_handler->set_fields( $this->get_fields() );
		$results['local'] = $http_protocol_handler->url_should_be_saved_local( $url, $results['mime-type'] );

		// bail if this file must not be loaded during an import (e.g. as it is too large).
		if ( $results['local'] && Import::get_instance()->is_file_loading_prevented( $results ) ) {
			return array();
		}

		// load the file, if it should be saved locally.
		if ( $results['local'] ) {
			$results['tmp-file'] = $this->get_temp_file( $url, Helper::get_wp_filesystem() );
		}

		// return the infos.
		return $results;
	}

	/**
	 * Return the files of the website of this network, whose address is the actual URL, like the HTTP protocol returns
	 * them for a directory listing.
	 *
	 * @return array<int|string,array<string,mixed>>
	 */
	private function get_website_files(): array {
		// use the HTTP protocol handler as object of the hooks, as before.
		$instance = new Http( $this->get_url() );
		$instance->set_fields( $this->get_fields() );

		/** This filter is documented in app/ExternalFiles/Protocols/Http.php */
		$results = apply_filters_deprecated( 'eml_filter_url_response', array( array(), $this->get_url(), $instance ), '5.0.0', 'efml_filter_url_response' );

		/** This filter is documented in app/ExternalFiles/Protocols/Http.php */
		$results = apply_filters( 'efml_filter_url_response', $results, $this->get_url(), $instance );

		// bail if no files have been found.
		if ( empty( $results ) || ! is_array( $results ) ) {
			return array();
		}

		// bail if URL is already in media library.
		if ( $this->check_for_duplicate( $this->get_url() ) ) {
			Log::get_instance()->create( __( 'The specified URL already exists in your media library.', 'external-files-in-media-library' ), esc_url( $this->get_url() ), 'error', 0, Import::get_instance()->get_identifier() );
			return array();
		}

		// return the result as array for import this as single URL.
		if ( isset( $results['title'] ) ) { // @phpstan-ignore isset.offset
			return array( $results );
		}

		// return the result as list of files.
		return $results; // @phpstan-ignore return.type
	}

	/**
	 * Return infos to each given URL.
	 *
	 * @return array<int|string,array<string,mixed>> List of files with its infos.
	 */
	public function get_url_infos(): array {
		// get the files of a website of this network directly, without an HTTP request to the own server (e.g. the files
		// of the central media library for the synchronization).
		if ( Multisite::get_instance()->get_blog_id_by_address( $this->get_url() ) > 0 ) {
			return $this->get_website_files();
		}

		// use the data of the attachment, if the URL is a file of a website in this network.
		$file = $this->get_external_url_info( $this->get_url() );
		if ( ! empty( $file ) ) {
			// bail if the URL is already in the media library.
			if ( $this->check_for_duplicate( $this->get_url() ) ) {
				Log::get_instance()->create( __( 'Specified URL already exists in your media library.', 'external-files-in-media-library' ), esc_url( $this->get_url() ), 'error', 0, Import::get_instance()->get_identifier() );
				return array();
			}

			$files    = array( $file );
			$instance = $this;
			/** This filter is documented in app/ExternalFiles/Protocols/Http.php */
			return apply_filters( 'efml_external_files_infos', $files, $instance );
		}

		// get the HTTP protocol handler.
		$http_protocol_handler = new Http( $this->get_url() );
		$http_protocol_handler->set_fields( $this->get_fields() );

		// return the results from the HTTP handler.
		return $http_protocol_handler->get_url_infos();
	}

	/**
	 * Return whether this URL could change its hosting.
	 *
	 * @return bool
	 */
	public function can_change_hosting(): bool {
		// only a website, which leaves its group, could save the files of the central media library locally.
		return \ExternalFilesInMediaLibrary\Plugin\Network\Membership::get_instance()->is_making_local();
	}

	/**
	 * Return whether files of this protocol could be imported as real files, which lose their external connection.
	 *
	 * Like for the hosting: only a website, which leaves its group, could save these files locally.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return bool
	 */
	public function can_be_real_file(): bool {
		return $this->can_change_hosting();
	}

	/**
	 * Return the title of this protocol object.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return Multisite::get_instance()->get_label();
	}

	/**
	 * Return whether this URL could be checked for availability.
	 *
	 * @return bool
	 */
	public function can_check_availability(): bool {
		return false;
	}
}
