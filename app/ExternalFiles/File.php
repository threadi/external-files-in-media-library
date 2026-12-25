<?php
/**
 * This file contains a model-object for a single File.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use Error;
use ExternalFilesInMediaLibrary\ExternalFiles\Results\Url_Result;
use easyDirectoryListingForWordPress\Crypt;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Services\Services;
use finfo;

/**
 * Initialize the model for single external file-object.
 */
class File {
	/**
	 * The context for the encryption of the fields (access data) of the file.
	 *
	 * Fields saved before this context has been used stay readable.
	 */
	public const FIELDS_CONTEXT = 'attachment_fields';

	/**
	 * The attachment-id of this file (post.ID).
	 *
	 * @var int
	 */
	private int $id = 0;

	/**
	 * External URL of this file.
	 *
	 * @var string
	 */
	private string $url = '';

	/**
	 * Title of the file.
	 *
	 * @var string
	 */
	private string $title = '';

	/**
	 * The availability of this file.
	 *
	 * @var bool
	 */
	private bool $availability = false;

	/**
	 * The size of the file.
	 *
	 * @var int
	 */
	private int $filesize = 0;

	/**
	 * The mime-type of the file.
	 *
	 * @var string
	 */
	private string $mime_type = '';

	/**
	 * The temporary files with the content of files during their import, with the attachment ID as key (not saved;
	 * for all objects of a file, as each request of a file returns a new object).
	 *
	 * @var array<int,string>
	 */
	private static array $temp_files = array();

	/**
	 * The files to deliver by the proxy instead of the cached files (attachment ID => absolute path).
	 *
	 * @var array<int,string>
	 */
	private static array $delivery_files = array();

	/**
	 * Constructor for this object.
	 *
	 * @param int $attachment_id    The ID of the attachment.
	 */
	public function __construct( int $attachment_id = 0 ) {
		// set the ID in the object.
		$this->set_id( $attachment_id );
	}

	/**
	 * Return the ID.
	 *
	 * @return int
	 */
	public function get_id(): int {
		return $this->id;
	}

	/**
	 * Set the ID.
	 *
	 * @param int $id   The ID of the attachment.
	 * @return void
	 */
	private function set_id( int $id ): void {
		$this->id = $id;
	}

	/**
	 * Return the external URL.
	 *
	 * @param bool $unproxied Whether this call could be use proxy (true) or not (false).
	 *
	 * @return string
	 */
	public function get_url( bool $unproxied = false ): string {
		// if external URL not known in the object, get it now.
		if ( empty( $this->url ) ) {
			$url = get_post_meta( $this->get_id(), EFML_POST_META_URL, true );

			// bail if returned value is not a string.
			if ( ! is_string( $url ) ) {
				return '';
			}

			// set the url.
			$this->url = $url;
		}

		// bail if proxy URL should not be used.
		if ( $unproxied ) {
			return $this->url;
		}

		$instance = $this;

		// show deprecated warning for the old hook name.
		$true = apply_filters_deprecated( 'eml_file_prevent_proxied_url', array( true, $instance ), '5.0.0', 'efml_file_prevent_proxied_url' );

		/**
		 * Filter whether file should be proxied.
		 *
		 * @since 3.0.0 Available since 3.0.0.
		 * @param bool $true False to disable proxy-URL.
		 * @param File $instance The external file object.
		 */
		if ( ! apply_filters( 'efml_file_prevent_proxied_url', $true, $instance ) ) {
			return $this->get_public_url();
		}

		// return the URL of the proxy.
		return Proxy::get_instance()->get_file_url( $this->get_id(), $this->get_title() );
	}

	/**
	 * Return the public URL of the given URL of this file (its own URL, if none is given).
	 *
	 * HTTP-URLs are returned unchanged. Files exported via FTP or to a local directory are saved with their FTP-URL or
	 * their path, which browsers could not load. If their external source has a public URL (the URL for exported files
	 * in its export settings), the URL below it is returned, e.g. "https://example.com/files/image-300x200.jpg" for
	 * "file:///var/www/files/image-300x200.jpg". Otherwise the given URL is returned unchanged.
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @param string $url The URL (e.g. of a size of this file), empty for the URL of this file.
	 *
	 * @return string
	 */
	public function get_public_url( string $url = '' ): string {
		// use the URL of this file, if none is given.
		if ( '' === $url ) {
			$url = $this->get_url( true );
		}

		// use HTTP-URLs and URLs of private files unchanged.
		$public_url = $url;
		if ( '' !== $url && ! $this->is_http_url( $url ) && ! $this->is_private() && absint( get_post_meta( $this->get_id(), 'eml_exported_file', true ) ) > 0 ) {
			// check the external sources of this file.
			$term_ids = wp_get_object_terms( $this->get_id(), \easyDirectoryListingForWordPress\Taxonomy::get_instance()->get_name(), array( 'fields' => 'ids' ) );
			foreach ( is_array( $term_ids ) ? $term_ids : array() as $term_id ) {
				// get its path and its public URL.
				$path       = (string) get_term_meta( absint( $term_id ), 'path', true );
				$export_url = (string) get_term_meta( absint( $term_id ), 'efml_export_url', true );

				// bail if one of them is missing, the public URL is no HTTP-URL or the URL is not located in the path.
				if ( '' === $path || '' === $export_url || ! $this->is_http_url( $export_url ) || ! str_starts_with( $url, trailingslashit( $path ) ) ) {
					continue;
				}

				// get the URL below the public URL.
				$public_url = trailingslashit( $export_url ) . ltrim( substr( $url, strlen( trailingslashit( $path ) ) ), '/' );
				break;
			}
		}

		$instance = $this;
		/**
		 * Filter the public URL of a URL of an external file.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 * @param string $public_url The public URL (the given URL, if none is known).
		 * @param string $url        The given URL.
		 * @param File   $instance   The external file object.
		 */
		return (string) apply_filters( 'efml_file_public_url', $public_url, $url, $instance );
	}

	/**
	 * Return whether the given URL is an HTTP-URL, which browsers could load.
	 *
	 * @param string $url The URL.
	 *
	 * @return bool
	 */
	private function is_http_url( string $url ): bool {
		return in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ), array( 'http', 'https' ), true );
	}

	/**
	 * Set the external URL.
	 *
	 * @param string $url  The URL for this attachment-file.
	 * @return void
	 */
	public function set_url( string $url ): void {
		// set in the database.
		update_post_meta( $this->get_id(), EFML_POST_META_URL, $url );

		// set in the object.
		$this->url = $url;
	}

	/**
	 * Remove the external URL.
	 *
	 * @return void
	 */
	public function remove_url(): void {
		delete_post_meta( $this->get_id(), EFML_POST_META_URL );
	}

	/**
	 * Return the title of this attachment.
	 *
	 * @return string
	 */
	public function get_title(): string {
		if ( empty( $this->title ) ) {
			remove_filter( 'the_title', 'wptexturize' );
			$this->title = get_the_title( $this->get_id() );
			add_filter( 'the_title', 'wptexturize' );
		}
		return $this->title;
	}

	/**
	 * Set the title of this attachment.
	 *
	 * @param string $title The title for this attachment-file.
	 * @return void
	 */
	public function set_title( string $title ): void {
		// set in the database.
		$query = array(
			'ID'         => $this->get_id(),
			'post_title' => $title,
		);
		wp_update_post( $query );

		// set in the object.
		$this->title = $title;
	}

	/**
	 * Return the mime-type of this attachment.
	 *
	 * @return string
	 */
	public function get_mime_type(): string {
		// return value, if it is already known.
		if ( ! empty( $this->mime_type ) ) {
			return $this->mime_type;
		}

		// get the mime type setting of this post.
		$mime_type = get_post_mime_type( $this->get_id() );

		// bail if returned value is not a string.
		if ( ! is_string( $mime_type ) ) {
			return '';
		}

		// set the value.
		$this->mime_type = $mime_type;

		// return the mime type.
		return $mime_type;
	}

	/**
	 * Set the mime-type of this attachment.
	 *
	 * @param string $mime_type The mime-type of this attachment-file.
	 * @return void
	 */
	public function set_mime_type( string $mime_type ): void {
		// set in the database.
		$query = array(
			'ID'             => $this->get_id(),
			'post_mime_type' => $mime_type,
		);
		wp_update_post( $query );

		// get the metadata for this attachment.
		$meta = (array) wp_get_attachment_metadata( $this->get_id(), true );

		// set the mime type.
		$meta['mime_type'] = $mime_type;

		// save the updated metadata.
		wp_update_attachment_metadata( $this->get_id(), $meta );
	}

	/**
	 * Return whether the file using this protocol is available.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		// get value from the database.
		if ( empty( $this->availability ) ) {
			$this->availability = 1 === absint( get_post_meta( $this->get_id(), EFML_POST_META_AVAILABILITY, true ) );
		}

		$instance = $this;

		// show deprecated warning for the old hook name.
		$this->availability = apply_filters_deprecated( 'eml_file_availability', array( $this->availability, $instance ), '5.0.0', 'efml_file_availability' );

		/**
		 * Filter and return the availability of an external file.
		 *
		 * @since 1.0.0 Available since 1.0.0.
		 *
		 * @param bool $availability The given availability.
		 * @param File $instance The file object.
		 */
		return apply_filters( 'efml_file_availability', $this->availability, $instance );
	}

	/**
	 * Set the availability of this file.
	 *
	 * @param bool $availability    The availability of this file (true/false).
	 *
	 * @return void
	 */
	public function set_availability( bool $availability ): void {
		// set in the database.
		update_post_meta( $this->get_id(), EFML_POST_META_AVAILABILITY, $availability );

		// set in the object.
		$this->availability = $availability;
	}

	/**
	 * Delete the availability of this file.
	 *
	 * @return void
	 */
	public function remove_availability(): void {
		delete_post_meta( $this->get_id(), EFML_POST_META_AVAILABILITY );
	}

	/**
	 * Return whether the mime-type of this file is allowed (true) or not (false).
	 *
	 * @return bool
	 */
	public function is_mime_type_allowed(): bool {
		return in_array( $this->get_mime_type(), Helper::get_allowed_mime_types(), true );
	}

	/**
	 * Return whether this object is valid.
	 * It must have an external URL.
	 *
	 * @return bool
	 */
	public function is_valid(): bool {
		return ! empty( $this->get_url( true ) );
	}

	/**
	 * Set the temporary file with the content of this file, which exists during its import (e.g. after the download
	 * from an FTP server). It is not saved: file types could use it to read the metadata of the file.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param string $temp_file The absolute path of the temporary file, an empty string to remove it.
	 *
	 * @return void
	 */
	public function set_temp_file( string $temp_file ): void {
		// remove it.
		if ( '' === $temp_file ) {
			unset( self::$temp_files[ $this->get_id() ] );
			return;
		}

		// set it.
		self::$temp_files[ $this->get_id() ] = $temp_file;
	}

	/**
	 * Return the temporary file with the content of this file, if it exists during its import.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @return string
	 */
	public function get_temp_file(): string {
		$temp_file = self::$temp_files[ $this->get_id() ] ?? '';
		return '' !== $temp_file && file_exists( $temp_file ) ? $temp_file : '';
	}

	/**
	 * Get file size.
	 *
	 * @return int
	 */
	public function get_filesize(): int {
		// return value if it is already known.
		if ( ! empty( $this->filesize ) ) {
			return $this->filesize;
		}

		// get value from the database.
		$meta = wp_get_attachment_metadata( $this->get_id(), true );

		// bail if file size is not in meta.
		if ( empty( $meta['filesize'] ) ) {
			return 0;
		}

		// set file size.
		$this->filesize = $meta['filesize'];

		// return the file size.
		return $this->filesize;
	}

	/**
	 * Set file size.
	 *
	 * @param int $file_size The size of the file.
	 *
	 * @return void
	 */
	public function set_filesize( int $file_size ): void {
		// get the meta-data for this attachment.
		$meta = (array) wp_get_attachment_metadata( $this->get_id(), true );

		// add the file size.
		$meta['filesize'] = $file_size;

		// update the meta data.
		wp_update_attachment_metadata( $this->get_id(), $meta );

		// set the file size in the object.
		$this->filesize = $file_size;
	}

	/**
	 * Return attachment-file-setting.
	 *
	 * @return string
	 */
	public function get_attachment_url(): string {
		// get the value from DB.
		$attachment_url = get_post_meta( $this->get_id(), '_wp_attached_file', true );

		// bail if value is not a string.
		if ( ! is_string( $attachment_url ) ) {
			return '';
		}

		// return the attachment URL.
		return $attachment_url;
	}

	/**
	 * Return whether this URL-file is locally saved.
	 *
	 * @return bool
	 */
	public function is_locally_saved(): bool {
		return 1 === absint( get_post_meta( $this->get_id(), 'eml_locally_saved', true ) );
	}

	/**
	 * Return whether this file must be delivered via the proxy, independent of the proxy setting of its file type.
	 *
	 * This is the case for files, which are not saved locally and whose URL could not be loaded by a browser,
	 * e.g. files exported via FTP (with an "ftp://" URL) or to a local directory (with a "file://" URL), and for
	 * files, which are saved privately on their external source.
	 *
	 * @return bool
	 */
	public function is_proxy_required(): bool {
		// bail if file is locally saved, as WordPress delivers it then (except it is protected).
		if ( $this->is_locally_saved() ) {
			return Protected_Files::get_instance()->is_stored( $this->get_id() );
		}

		// get the URL of this file.
		$url = $this->get_url( true );

		// the proxy is required, if the file is saved privately on its external source or if its URL is not an
		// HTTP-URL without public URL (e.g. exported via FTP or to a local directory without public URL).
		// It is also required, if not everyone is allowed to load the file.
		$required = '' !== $url && ( $this->is_private() || Access_Rules::get_instance()->is_restricted( $this->get_id() ) || ! $this->is_http_url( $this->get_public_url( $url ) ) );

		/**
		 * Filter whether the given file must be delivered via the proxy, independent of the proxy setting
		 * of its file type.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 * @param bool $required True if the proxy is required.
		 * @param File $external_file_obj The external file object.
		 */
		return (bool) apply_filters( 'efml_file_proxy_required', $required, $this );
	}

	/**
	 * Return whether this file is saved privately on its external source.
	 *
	 * Private files are not public available on their external source. They are always delivered via the proxy.
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @return bool
	 */
	public function is_private(): bool {
		return 1 === absint( get_post_meta( $this->get_id(), 'efml_private_file', true ) );
	}

	/**
	 * Return whether this file has been exported from the media library to an external source.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return bool
	 */
	public function is_exported(): bool {
		return absint( get_post_meta( $this->get_id(), 'eml_exported_file', true ) ) > 0;
	}

	/**
	 * Set whether this file is saved privately on its external source.
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @param bool $private_file Whether the file is private (true) or not (false).
	 *
	 * @return void
	 */
	public function set_private( bool $private_file ): void {
		// remove the marker, if the file is not private.
		if ( ! $private_file ) {
			$this->remove_private();
			return;
		}

		// set in the database.
		update_post_meta( $this->get_id(), 'efml_private_file', 1 );
	}

	/**
	 * Remove the marker for a private file.
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @return void
	 */
	public function remove_private(): void {
		delete_post_meta( $this->get_id(), 'efml_private_file' );
	}

	/**
	 * Set if this file is locally saved.
	 *
	 * @param bool $locally_saved Whether the file is locally saved (true) or not (false).
	 *
	 * @return void
	 */
	public function set_is_local_saved( bool $locally_saved ): void {
		// set in the database.
		update_post_meta( $this->get_id(), 'eml_locally_saved', $locally_saved );
	}

	/**
	 * Remove the marker for a locally saved file.
	 *
	 * @return void
	 */
	public function remove_local_saved(): void {
		delete_post_meta( $this->get_id(), 'eml_locally_saved' );
	}

	/**
	 * Return whether this file has been cached.
	 *
	 * Also check the cache of the file and return false it time to renew the cache is reached.
	 *
	 * @return bool
	 */
	public function is_cached(): bool {
		// bail if file is not marked as cached in the database.
		if ( empty( get_post_meta( $this->get_id(), 'eml_proxied', true ) ) ) {
			return false;
		}

		// get path for cached file.
		$cached_file = $this->get_cache_file();

		// bail if cached file does not exist.
		if ( ! file_exists( $cached_file ) ) {
			return false;
		}

		// return value depending on check if cached file has reached its max age.
		return ! $this->get_file_type_obj()->is_cache_expired();
	}

	/**
	 * Add the file to cache for proxy.
	 *
	 * @return void
	 */
	public function add_to_proxy(): void {
		// bail if finfo is not available.
		if ( ! class_exists( 'finfo' ) ) {
			return;
		}

		// bail if file type should not be cached in proxy.
		if ( ! $this->get_file_type_obj()->is_proxy_enabled() ) {
			// add log entry.
			Log::get_instance()->create( __( 'Proxy is disabled for the used file type.', 'external-files-in-media-library' ), $this->get_url( true ), 'info', 2 );

			// do nothing more.
			return;
		}

		// bail if file is locally saved.
		if ( $this->is_locally_saved() ) {
			// add log entry.
			Log::get_instance()->create( __( 'File has been locally saved and must not be cached for proxy.', 'external-files-in-media-library' ), $this->get_url( true ), 'info', 2 );

			// do nothing more.
			return;
		}

		// disable the check for unsafe URLs during the download of them for the proxy: the filter is removed in any
		// case, also on errors.
		add_filter( 'efml_http_header_args', array( $this, 'disable_check_for_unsafe_urls' ) );
		try {
			$this->save_in_proxy_cache();
		} finally {
			remove_filter( 'efml_http_header_args', array( $this, 'disable_check_for_unsafe_urls' ) );
		}
	}

	/**
	 * Save the file in the cache of the proxy.
	 *
	 * Runs with the filter, which disables the check for unsafe URLs, if requests to private networks are allowed.
	 *
	 * @since 6.2.0 Available since 6.2.0 (before part of add_to_proxy()).
	 *
	 * @return void
	 */
	private function save_in_proxy_cache(): void {
		// get the handler for this URL depending on its protocol.
		$protocol_handler_obj = $this->get_protocol_handler_obj();

		// bail if no protocol handler could be loaded.
		if ( ! $protocol_handler_obj instanceof Protocol_Base ) {
			// add log entry.
			Log::get_instance()->create( __( 'Protocol handler for the given URL could not be found!', 'external-files-in-media-library' ), $this->get_url( true ), 'error' );

			// do nothing more.
			return;
		}

		// set the fields.
		$protocol_handler_obj->set_fields( $this->get_fields() );

		// use the mime type of this file, which has been validated during its import.
		$mime_type = $this->get_mime_type();

		// do not proxy this file if no mime-type is set.
		if ( '' === $mime_type ) {
			// add log entry.
			Log::get_instance()->create( __( 'Mime type for the file is not set!', 'external-files-in-media-library' ), $this->get_url( true ), 'error' );

			// do nothing more.
			return;
		}

		// get used WP Filesystem handler.
		$wp_filesystem = Helper::get_wp_filesystem();

		// get the file as temp file.
		$tmp_file = $protocol_handler_obj->get_temp_file( $this->get_url( true ), $wp_filesystem );

		// bail if temp file could not be loaded.
		if ( ! is_string( $tmp_file ) ) {
			// add log entry.
			Log::get_instance()->create( __( 'Temp file could not be saved during adding this file for proxy! Uses protocol handler:', 'external-files-in-media-library' ) . ' <em>' . $protocol_handler_obj->get_title() . '</em>', $this->get_url( true ), 'error' );

			// do nothing more.
			return;
		}

		// bail if the file is empty.
		if ( 0 === wp_filesize( $tmp_file ) ) {
			// add log entry.
			Log::get_instance()->create( __( 'File is empty! Found during adding this file for proxy!', 'external-files-in-media-library' ), $this->get_url( true ), 'error' );

			// delete the temporary file.
			$protocol_handler_obj->cleanup_temp_file( $tmp_file );

			// do nothing more.
			return;
		}

		// check mime-type of the binary-data and compare it with header-data.
		// (directly on the file, so it is not loaded completely into memory).
		$binary_data_info = new finfo( FILEINFO_MIME_TYPE );
		$binary_mime_type = $binary_data_info->file( $tmp_file );
		if ( $binary_mime_type !== $mime_type ) {
			// add log entry.
			Log::get_instance()->create( __( 'Mime type mismatch during adding this file for proxy!', 'external-files-in-media-library' ), $this->get_url( true ), 'error' );

			// delete the temporary file.
			$protocol_handler_obj->cleanup_temp_file( $tmp_file );

			// do nothing more.
			return;
		}

		// set path including md5-filename and extension.
		$path = $this->get_cache_file();

		// move the temporary file to the path (or copy it, if it could not be moved).
		// this does not load the complete file into memory.
		try {
			$saved = $wp_filesystem->move( $tmp_file, $path, true ) || $wp_filesystem->copy( $tmp_file, $path, true );

			// set the permissions like put_contents() does it, as the temporary file could have others.
			if ( $saved ) {
				$wp_filesystem->chmod( $path );
			}

			// delete the temporary file, if it still exists.
			$protocol_handler_obj->cleanup_temp_file( $tmp_file );
		} catch ( Error $e ) {
			// create the error entry.
			$error_obj = new Url_Result();
			$error_obj->set_result_text( __( 'Error occurred during requesting this file.', 'external-files-in-media-library' ) );
			$error_obj->set_url( $this->get_url( true ) );
			$error_obj->set_error( true );

			// add the error object to the list of errors.
			Results::get_instance()->add( $error_obj );

			// add log entry.
			Log::get_instance()->create( __( 'The following error occurred:', 'external-files-in-media-library' ) . ' <code>' . $e->getMessage() . '</code>', $this->get_url( true ), 'error' );

			// delete the temporary file.
			$protocol_handler_obj->cleanup_temp_file( $tmp_file );

			// do nothing more.
			return;
		}

		// bail if the file could not be saved (e.g. as the cache directory is not writable).
		if ( ! $saved ) {
			/* translators: %1$s will be replaced by the path. */
			Log::get_instance()->create( sprintf( __( 'File could not be saved in the proxy cache %1$s.', 'external-files-in-media-library' ), '<code>' . esc_html( $path ) . '</code>' ), $this->get_url( true ), 'error' );

			// do nothing more.
			return;
		}

		// add log entry.
		Log::get_instance()->create( __( 'File has been added to proxy cache.', 'external-files-in-media-library' ), $this->get_url( true ), 'info', 2 );

		// save that file has been cached.
		update_post_meta( $this->get_id(), 'eml_proxied', time() );
	}

	/**
	 * Return the cache-filename for this file.
	 * It does also contain the path.
	 *
	 * @param array<int,int> $size The requested size.
	 *
	 * @return string
	 */
	public function get_cache_file( array $size = array() ): string {
		// get filename.
		$filename = md5( $this->get_url( true ) ) . '.' . $this->get_file_extension();

		// check size.
		if ( ! empty( $size ) ) {
			$filename = md5( $this->get_url( true ) ) . '-' . $size[0] . 'x' . $size[1] . '.' . $this->get_file_extension();
		}

		// get path for cache directory.
		$path = Proxy::get_instance()->get_cache_directory();

		// return resulting string without further checks.
		return $path . $filename;
	}

	/**
	 * Set the file, which the proxy delivers for this file in this request instead of its cached file.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param string $path The absolute path.
	 *
	 * @return void
	 */
	public function set_delivery_file( string $path ): void {
		self::$delivery_files[ $this->get_id() ] = $path;
	}

	/**
	 * Return the file, which the proxy delivers for this file: its cached file or a file from the protected directory.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param array<int,int> $size The requested size.
	 *
	 * @return string
	 */
	public function get_delivery_file( array $size = array() ): string {
		return self::$delivery_files[ $this->get_id() ] ?? $this->get_cache_file( $size );
	}

	/**
	 * Return file-extension based on mime-type of the file.
	 *
	 * @return string
	 */
	public function get_file_extension(): string {
		// get all possible mime-types.
		$mime_types = Helper::get_possible_mime_types();

		// return known extension for this mime-type.
		if ( ! empty( $mime_types[ $this->get_mime_type() ] ) ) {
			return $mime_types[ $this->get_mime_type() ]['ext'];
		}

		// return empty string.
		return '';
	}

	/**
	 * If file is deleted, delete also its proxy cache.
	 *
	 * @return void
	 */
	public function delete_cache(): void {
		// mark the file as changed, so the URLs of the proxy get a new version.
		Proxy::get_instance()->set_changed( $this->get_id() );

		// bail if is not cached.
		if ( ! $this->is_cached() ) {
			return;
		}

		// clear the cache.
		wp_delete_file( $this->get_cache_file() );

		// delete the marker.
		delete_post_meta( $this->get_id(), 'eml_proxied' );
	}

	/**
	 * Save the fields on the object.
	 *
	 * @param array<string,array<string,mixed>> $fields The fields.
	 *
	 * @return void
	 */
	public function set_fields( array $fields ): void {
		// bail if no login is given.
		if ( empty( $fields ) ) {
			return;
		}

		// save as encrypted value in the database.
		update_post_meta( $this->get_id(), 'eml_fields', Crypt::get_instance()->encrypt( Helper::get_json( $fields ), self::FIELDS_CONTEXT ) );
	}

	/**
	 * Remove the fields for this file.
	 *
	 * @return void
	 */
	public function remove_fields(): void {
		delete_post_meta( $this->get_id(), 'eml_fields' );
	}

	/**
	 * Return decrypted fields.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function get_fields(): array {
		// get the fields for this file.
		$field_encoded_json = get_post_meta( $this->get_id(), 'eml_fields', true );

		// bail if no string returned.
		if ( ! is_string( $field_encoded_json ) ) {
			return array();
		}

		// bail if string is empty.
		if ( empty( $field_encoded_json ) ) {
			return array();
		}

		// return decrypted string.
		$fields = json_decode( Crypt::get_instance()->decrypt( $field_encoded_json, self::FIELDS_CONTEXT ), true );

		// bail if fields is not an array.
		if ( ! is_array( $fields ) ) {
			return array();
		}

		// return the fields.
		return $fields;
	}

	/**
	 * Return whether this file is using credentials.
	 *
	 * @return bool
	 */
	public function has_credentials(): bool {
		// prepare the return value.
		$has_credentials = false;

		// get the fields incl. the values of constants for the service of this file.
		$fields = Services::get_instance()->apply_constants_to_fields( $this->get_fields(), Services::get_instance()->get_service_names_for_constants( $this->get_service_name() ), $this->get_url( true ) );

		// check for credential fields.
		foreach ( $fields as $field ) {
			// bail if field is not an array.
			if ( ! is_array( $field ) ) {
				continue;
			}

			// bail if this field has no credential marker set.
			if ( ! isset( $field['credential'] ) ) {
				continue;
			}

			// bail if credential marker is false.
			if ( ! $field['credential'] ) {
				continue;
			}

			// bail if no value is set.
			if ( empty( $field['value'] ) ) {
				continue;
			}

			// mark that this file is using credentials.
			$has_credentials = true;
		}

		// return the resulting value.
		return $has_credentials;
	}

	/**
	 * Switch hosting of this file from extern to local.
	 *
	 * The process:
	 * 1. Get the external URL as temporary local file.
	 * 2. Import the temporary file in media library.
	 * 3. Copy the settings of the newly uploaded file in media library to the target file.
	 * 4. Set attributes on target file to match as local saved external URL.
	 *
	 * @param bool $for_real_import True, if the file loses its external connection afterward (since 6.3.0): this is also
	 *                              possible for files, whose hosting could not be changed.
	 *
	 * @return bool
	 */
	public function switch_to_local( bool $for_real_import = false ): bool {
		// embed the files of WordPress for media_handle_sideload(): they are only loaded in the backend, not in REST,
		// cron or WP CLI requests.
		require_once ABSPATH . 'wp-admin/includes/image.php'; // @phpstan-ignore requireOnce.fileNotFound
		require_once ABSPATH . 'wp-admin/includes/file.php'; // @phpstan-ignore requireOnce.fileNotFound
		require_once ABSPATH . 'wp-admin/includes/media.php'; // @phpstan-ignore requireOnce.fileNotFound

		// get WP Filesystem-handler.
		$wp_filesystem = Helper::get_wp_filesystem();

		// get the handler for this URL depending on its protocol.
		$protocol_handler_obj = $this->get_protocol_handler_obj();

		// bail if no protocol handler could be loaded.
		if ( ! $protocol_handler_obj ) {
			// log this event.
			Log::get_instance()->create( __( 'Protocol handler for URL could not be found.', 'external-files-in-media-library' ), $this->get_url( true ), 'error' );

			// do nothing more.
			return false;
		}

		// bail if protocol does not support external hosting (not relevant, if the file loses its external connection).
		if ( ! ( $for_real_import ? $protocol_handler_obj->can_be_real_file() : $protocol_handler_obj->can_change_hosting() ) ) {
			// log this event.
			Log::get_instance()->create( __( 'Files from this service must remain saved external.', 'external-files-in-media-library' ), $this->get_url( true ), 'error' );

			// do nothing more.
			return false;
		}

		// get the upload directory settings.
		$upload_dir = wp_get_upload_dir();

		$instance = $this;
		/**
		 * Run tasks before we switch a file to local.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param File $instance The file object.
		 */
		do_action( 'efml_switch_to_local_before', $instance );

		// prevent duplicate check for this file.
		add_filter( 'efml_duplicate_check', array( $this, 'prevent_checks' ), 10, 2 );
		add_filter( 'efml_locale_file_check', array( $this, 'prevent_checks' ), 10, 2 );

		// get external file infos.
		$file_data = $protocol_handler_obj->get_url_infos();

		// remove prevent duplicate check for this file.
		remove_filter( 'efml_duplicate_check', array( $this, 'prevent_checks' ) );
		remove_filter( 'efml_locale_file_check', array( $this, 'prevent_checks' ) );

		// bail if no file data could be loaded.
		if ( empty( $file_data ) ) {
			// log this event.
			Log::get_instance()->create( __( 'File info for URL could not be loaded.', 'external-files-in-media-library' ), $this->get_url( true ), 'error' );

			/**
			 * Run additional tasks if the switch to local hosting of an external file failed.
			 *
			 * @since 5.5.0 Available since 5.5.0.
			 * @param File $instance The file object.
			 */
			do_action( 'efml_switch_to_local_failed', $instance );

			// do nothing more.
			return false;
		}

		// prepare import of the temporary file via WP-own functions.
		$file_array = array(
			'name'     => $this->get_local_file_name(),
			'type'     => $file_data[0]['mime-type'],
			'tmp_name' => '',
			'error'    => '0',
			'size'     => $file_data[0]['filesize'],
			'url'      => $this->get_url(),
		);

		// prepare import of post data for the attachment.
		$post_array = array(
			'post_author' => Helper::get_current_user_id(),
		);

		// get temp file for the external URL.
		$tmp_file = $protocol_handler_obj->get_temp_file( $this->get_url( true ), $wp_filesystem );

		// bail if no temp file could be loaded.
		if ( ! is_string( $tmp_file ) ) {
			// log this event.
			Log::get_instance()->create( __( 'The temporary file could not be saved.', 'external-files-in-media-library' ), $this->get_url( true ), 'error' );

			/**
			 * Run additional tasks if the switch to local hosting of an external file failed.
			 *
			 * @since 5.5.0 Available since 5.5.0.
			 * @param File $instance The file object.
			 */
			do_action( 'efml_switch_to_local_failed', $instance );

			// do nothing more.
			return false;
		}

		// remember the URL in the attachment-setting, to restore it if the file could not be saved.
		$attached_file = get_post_meta( $this->get_id(), '_wp_attached_file', true );

		// remove URL from attachment-setting to prevent new file names by WP.
		delete_post_meta( $this->get_id(), '_wp_attached_file' );

		// set the temp file for side load to insert the file in media library.
		$file_array['tmp_name'] = $tmp_file;

		// save the temporary file in media library and get its attachment ID.
		try {
			$temp_attachment_id = media_handle_sideload( $file_array, 0, null, $post_array );
		} catch ( \Throwable $e ) {
			$temp_attachment_id = new \WP_Error( 'efml_switch_to_local_sideload', $e->getMessage() );
		}

		// bail on error.
		if ( is_wp_error( $temp_attachment_id ) ) {
			// restore the URL in the attachment-setting, so the file stays usable as external file.
			if ( ! empty( $attached_file ) ) {
				update_post_meta( $this->get_id(), '_wp_attached_file', $attached_file );
			}

			// remove the temporary file, if it still exists.
			if ( $wp_filesystem->exists( $tmp_file ) ) {
				$wp_filesystem->delete( $tmp_file );
			}

			// log this event.
			Log::get_instance()->create( __( 'Inserting temporary file resulted in error:', 'external-files-in-media-library' ) . ' <code>' . esc_html( (string) wp_json_encode( $temp_attachment_id->get_error_messages() ) ) . '</code>', $this->get_url( true ), 'error' );

			/**
			 * Run additional tasks if the switch to local hosting of an external file failed.
			 *
			 * @since 5.5.0 Available since 5.5.0.
			 * @param File $instance The file object.
			 */
			do_action( 'efml_switch_to_local_failed', $instance );

			// do nothing more.
			return false;
		}

		// get metadata from uploaded temporary file.
		$temp_meta_data = wp_get_attachment_metadata( $temp_attachment_id );

		// create an array for metadata of we got "false" from metadata request.
		if ( ! is_array( $temp_meta_data ) ) {
			$temp_meta_data = array();
		}

		// get the local URL of the temporary file.
		$local_full_path = wp_get_attachment_url( $temp_attachment_id );

		// bail if no URL returned.
		if ( empty( $local_full_path ) ) {
			// log this event.
			Log::get_instance()->create( __( 'Local URL could not be loaded.', 'external-files-in-media-library' ), $this->get_url( true ), 'error' );

			// delete the temporary attachment.
			wp_delete_attachment( $temp_attachment_id, true );

			/**
			 * Run additional tasks if the switch to local hosting of an external file failed.
			 *
			 * @since 5.5.0 Available since 5.5.0.
			 * @param File $instance The file object.
			 */
			do_action( 'efml_switch_to_local_failed', $instance );

			// do nothing more.
			return false;
		}

		// get the local path as relative path.
		$local_path = str_replace( trailingslashit( $upload_dir['baseurl'] ), '', $local_full_path );

		// set our local relative path on metadata.
		$temp_meta_data['file'] = $local_path;

		// remember the former metadata, to restore them if the local file is missing at the end.
		$former_meta_data = get_post_meta( $this->get_id(), '_wp_attachment_metadata', true );

		// copy the relevant settings of the new uploaded file to the original file.
		wp_update_attachment_metadata( $this->get_id(), $temp_meta_data );

		// set the local relative path on the file.
		update_post_meta( $this->get_id(), '_wp_attached_file', $local_path );

		// set setting for this file to local.
		$this->set_is_local_saved( true );

		// get the absolute path of the local file.
		$local_file = get_attached_file( $temp_attachment_id, true );

		// delete the temporary attachment without its files, which this file uses now (the file itself, its sizes and
		// its original image): WordPress deletes only the files, which are named in the post meta of the attachment.
		foreach ( array( '_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes' ) as $meta_key ) {
			delete_post_meta( $temp_attachment_id, $meta_key );
		}
		wp_delete_attachment( $temp_attachment_id, true );

		// bail if the local file does not exist (e.g. as another plugin has deleted it together with the temporary
		// attachment): the file stays an external file.
		if ( ! is_string( $local_file ) || ! $wp_filesystem->exists( $local_file ) ) {
			// delete the remaining local files of the sizes.
			if ( is_string( $local_file ) ) {
				wp_delete_attachment_files( $this->get_id(), $temp_meta_data, array(), $local_file );
			}

			// restore the external file.
			if ( ! empty( $attached_file ) ) {
				update_post_meta( $this->get_id(), '_wp_attached_file', $attached_file );
			}
			if ( is_array( $former_meta_data ) ) {
				update_post_meta( $this->get_id(), '_wp_attachment_metadata', $former_meta_data );
			} else {
				delete_post_meta( $this->get_id(), '_wp_attachment_metadata' );
			}
			$this->set_is_local_saved( false );

			// log this event.
			Log::get_instance()->create( __( 'The local file does not exist after its download. The file stays an external file.', 'external-files-in-media-library' ), $this->get_url( true ), 'error' );

			/**
			 * Run additional tasks if the switch to local hosting of an external file failed.
			 *
			 * @since 5.5.0 Available since 5.5.0.
			 * @param File $instance The file object.
			 */
			do_action( 'efml_switch_to_local_failed', $instance );

			// do nothing more.
			return false;
		}

		// clear cache.
		$this->delete_cache();
		$this->delete_thumbs();

		/**
		 * Run tasks after we switch a file to local.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param int $attachment_id The attachment ID.
		 * @param File $instance The file object.
		 */
		do_action( 'efml_switch_to_local_after', $this->get_id(), $instance );

		// return true if switch was successfully.
		return true;
	}

	/**
	 * Return the file name to use, if this file is saved locally.
	 *
	 * WordPress only accepts file names with an allowed extension. The title is used, if it is a valid file name
	 * (like on any import). Otherwise, e.g. if the title has been changed or is a description from another plugin,
	 * the name from the URL path (without query string) is used, if it has an allowed extension. As fallback the
	 * title with the extension of the mime type of this file is used.
	 *
	 * @return string
	 */
	public function get_local_file_name(): string {
		// get the title.
		$title = $this->get_title();

		// use the title, if it has an allowed extension.
		$file_type = wp_check_filetype( $title );
		if ( ! empty( $file_type['ext'] ) ) {
			return $title;
		}

		// get the name from the URL path, without the query string.
		$url_name = wp_basename( (string) wp_parse_url( $this->get_url( true ), PHP_URL_PATH ) );

		// use the name from the URL path, if it has an allowed extension.
		$file_type = wp_check_filetype( $url_name );
		if ( ! empty( $file_type['ext'] ) ) {
			$file_name = $url_name;
		} else {
			// use the title (or the name from the URL, if no title is set) with the extension of the mime type.
			$file_name = sanitize_file_name( '' !== trim( $title ) ? $title : $url_name );
			$extension = $this->get_file_extension();
			if ( '' !== $extension && '' !== $file_name ) {
				$file_name .= '.' . $extension;
			}
		}

		$instance = $this;
		/**
		 * Filter the file name to use, if this file is saved locally.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 * @param string $file_name The file name.
		 * @param File   $instance  The external file object.
		 */
		return apply_filters( 'efml_local_file_name', $file_name, $instance );
	}

	/**
	 * Switch hosting of this file to external.
	 *
	 * Only if used protocol supports this.
	 *
	 * @return bool
	 */
	public function switch_to_external(): bool {
		// get protocol object for this file.
		$protocol_handler_obj = $this->get_protocol_handler_obj();

		// bail if protocol handler could not be loaded.
		if ( ! $protocol_handler_obj ) {
			// log this event.
			Log::get_instance()->create( __( 'Protocol handler for URL could not be found.', 'external-files-in-media-library' ), $this->get_url( true ), 'error' );

			// do nothing more.
			return false;
		}

		// bail if protocol does not support external hosting.
		if ( ! $protocol_handler_obj->can_change_hosting() ) {
			// log this event.
			Log::get_instance()->create( __( 'Files from this service must remain saved locally.', 'external-files-in-media-library' ), $this->get_url( true ), 'error' );

			// do nothing more.
			return false;
		}

		// get the metadata.
		$meta_data = wp_get_attachment_metadata( $this->get_id() );

		// bail if metadata could not be loaded.
		if ( ! $meta_data ) {
			$meta_data = array();
		}

		// get sizes.
		$sizes = get_post_meta( $this->get_id(), '_wp_attachment_backup_sizes', true );

		// bail if sizes is not an array.
		if ( ! is_array( $sizes ) ) {
			$sizes = array();
		}

		// get attached file.
		$file = get_attached_file( $this->get_id() );

		// bail if file is not a string.
		if ( ! is_string( $file ) ) {
			// log this event.
			Log::get_instance()->create( __( 'Could not read file.', 'external-files-in-media-library' ), $this->get_url( true ), 'error' );

			// do nothing more.
			return false;
		}

		// get all files for this attachment and delete them local.
		wp_delete_attachment_files( $this->get_id(), $meta_data, $sizes, $file );

		// update attachment setting.
		update_post_meta( $this->get_id(), '_wp_attached_file', $this->get_url( true ) );

		// set setting to extern.
		$this->set_is_local_saved( false );

		// add to cache.
		$this->add_to_proxy();

		$instance = $this;
		/**
		 * Run tasks after we switch a file to local.
		 *
		 * @since 5.5.0 Available since 5.5.0.
		 * @param int $attachment_id The attachment ID.
		 * @param File $instance The file object.
		 */
		do_action( 'efml_switch_to_external_after', $this->get_id(), $instance );

		// return true if switch was successfully.
		return true;
	}

	/**
	 * Prevent check (for duplicate or local file).
	 *
	 * @param bool   $return_value The resulting value.
	 * @param string $url The used URL.
	 *
	 * @return bool
	 */
	public function prevent_checks( bool $return_value, string $url ): bool {
		// bail if URL is not our URL.
		if ( $url !== $this->get_url( true ) ) {
			return $return_value;
		}

		// return true to prevent the check.
		return true;
	}

	/**
	 * Delete this external file.
	 *
	 * @return void
	 */
	public function delete(): void {
		// delete thumbs.
		$this->delete_thumbs();

		// delete the file entry itself.
		wp_delete_attachment( $this->get_id(), true );
	}

	/**
	 * Delete thumbs of this file.
	 *
	 * @return void
	 */
	public function delete_thumbs(): void {
		// mark the file as changed, so the URLs of the proxy get a new version.
		Proxy::get_instance()->set_changed( $this->get_id() );

		// get WP Filesystem-handler.
		$wp_filesystem = Helper::get_wp_filesystem();

		// get the cache file: its sized images use its name with the size, e.g. "<md5>-150x150.jpg".
		// the size in the name is the requested size, which differs from the size in the meta data of scaled images.
		$path_info = pathinfo( $this->get_cache_file() );
		$directory = trailingslashit( $path_info['dirname'] ?? '' );

		// get the files in the cache directory.
		$files = $wp_filesystem->dirlist( $directory, false );

		// bail if no files could be loaded.
		if ( empty( $files ) ) {
			return;
		}

		// delete each sized image of this file.
		foreach ( array_keys( $files ) as $filename ) {
			// bail if this is not a sized image of this file.
			if ( 1 !== preg_match( '/^' . preg_quote( $path_info['filename'], '/' ) . '-\d+x\d+(\.|$)/', (string) $filename ) ) {
				continue;
			}

			// delete it.
			$wp_filesystem->delete( $directory . $filename );
		}
	}

	/**
	 * Return the file type object of this file.
	 *
	 * @return File_Types_Base
	 */
	public function get_file_type_obj(): File_Types_Base {
		return File_Types::get_instance()->get_type_object_by_mime_type( $this->get_mime_type(), $this );
	}

	/**
	 * Set the file meta-data.
	 *
	 * @return void
	 */
	public function set_metadata(): void {
		$this->get_file_type_obj()->set_metadata();
	}

	/**
	 * Return the protocol handler of this file.
	 *
	 * @return Protocol_Base|false
	 */
	public function get_protocol_handler_obj(): Protocol_Base|false {
		return Protocols::get_instance()->get_protocol_object_for_external_file( $this );
	}

	/**
	 * Return the import datetime.
	 *
	 * Hint: this is not the "WP_Post" date.
	 *
	 * @return string
	 */
	public function get_date(): string {
		// get date from post meta.
		$date = get_post_meta( $this->get_id(), 'eml_external_file_date', true );

		// bail if date is empty.
		if ( empty( $date ) ) {
			return '';
		}

		// return formatted date time.
		return Helper::get_format_date_time( gmdate( 'Y-m-d H:i:s', absint( $date ) ) );
	}

	/**
	 * Set the import datetime.
	 *
	 * @return void
	 */
	public function set_date(): void {
		update_post_meta( $this->get_id(), 'eml_external_file_date', time() );
	}

	/**
	 * Remove the import datetime.
	 *
	 * @return void
	 */
	public function remove_date(): void {
		delete_post_meta( $this->get_id(), 'eml_external_file_date' );
	}

	/**
	 * Return the thumbnail reset URL for this file.
	 *
	 * @return string
	 */
	public function get_thumbnail_reset_url(): string {
		return add_query_arg(
			array(
				'action' => 'eml_reset_thumbnails',
				'post'   => $this->get_id(),
				'nonce'  => wp_create_nonce( 'eml-reset-thumbnails' ),
			),
			get_admin_url() . 'admin.php'
		);
	}

	/**
	 * Return list of file data as debug info for this file.
	 *
	 * @return array<string,mixed>
	 */
	public function get_debug(): array {
		// get the protocol handler.
		$protocol_handler_obj  = $this->get_protocol_handler_obj();
		$protocol_handler_name = '';
		if ( $protocol_handler_obj instanceof Protocol_Base ) {
			$protocol_handler_name = $protocol_handler_obj->get_title();
		}

		// return the debug array of this file (without credentials in the URL, e.g. if the proxy is not used).
		return array(
			'url'         => Helper::mask_credentials_in_url( $this->get_url() ),
			'post_id'     => $this->get_id(),
			'title'       => $this->get_title(),
			'date'        => $this->get_date(),
			'filesize'    => $this->get_filesize(),
			'protocol'    => $protocol_handler_name,
			'file_type'   => $this->get_file_type_obj()->get_name(),
			'local_saved' => $this->get_file_type_obj()->is_local(),
			'proxied'     => $this->get_file_type_obj()->is_proxy_enabled(),
		);
	}

	/**
	 * Disable the check for unsafe URLs, if requests to private networks are allowed.
	 *
	 * Otherwise, WordPress checks each URL (also each redirect) directly before its request: addresses in private or
	 * reserved networks are rejected, addresses of this website are allowed.
	 *
	 * @since 6.2.0 Only if requests to private networks are allowed (see Helper::is_private_network_allowed()).
	 *
	 * @param array<string,mixed> $parsed_args List of args for URL request.
	 *
	 * @return array<string,mixed>
	 */
	public function disable_check_for_unsafe_urls( array $parsed_args ): array {
		// bail if requests to private networks are not allowed.
		if ( ! Helper::is_private_network_allowed() ) {
			return $parsed_args;
		}

		// disable the check.
		$parsed_args['reject_unsafe_urls'] = false;
		return $parsed_args;
	}

	/**
	 * Return the name of the used service.
	 *
	 * @return string
	 */
	public function get_service_name(): string {
		// get the service name.
		$service_name = get_post_meta( $this->get_id(), 'eml_service', true );

		// if service name is empty, try to detect it via protocol handler.
		if ( empty( $service_name ) ) {
			// get the protocol handler for this file.
			$protocol_handler_obj = $this->get_protocol_handler_obj();

			// bail if object could not be loaded.
			if ( ! $protocol_handler_obj instanceof Protocol_Base ) {
				return '';
			}

			// get its name.
			$service_name = $protocol_handler_obj->get_name();
		}

		// return the resulting service name.
		return $service_name;
	}

	/**
	 * Return the saved name of the used service, without detecting it via the protocol handler.
	 *
	 * Reads only the post meta, e.g. for lists of many files.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return string
	 */
	public function get_saved_service_name(): string {
		$service_name = get_post_meta( $this->get_id(), 'eml_service', true );
		return is_string( $service_name ) ? $service_name : '';
	}

	/**
	 * Set the name of the used service.
	 *
	 * @param string $service_name The service name.
	 *
	 * @return void
	 */
	public function set_service_name( string $service_name ): void {
		update_post_meta( $this->get_id(), 'eml_service', $service_name );
	}
}
