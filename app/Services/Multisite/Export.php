<?php
/**
 * File to handle export tasks for multisite.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Services\Multisite;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\ExternalFiles\Export_Base;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocols;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Network\Media_Library;
use ExternalFilesInMediaLibrary\Plugin\Network\Propagation;
use ExternalFilesInMediaLibrary\Services\Multisite;
use WP_Post;

/**
 * Object for export files to local hosting.
 */
class Export extends Export_Base {
	/**
	 * Instance of actual object.
	 *
	 * @var Export|null
	 */
	private static ?Export $instance = null;

	/**
	 * Constructor, not used as this a Singleton object.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning of this object.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Return instance of this object as singleton.
	 *
	 * @return Export
	 */
	public static function get_instance(): Export {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Export a file to this service. Returns the external URL if it was successfully and false if not.
	 *
	 * @param int                 $attachment_id The attachment ID.
	 * @param string              $target The target.
	 * @param array<string,mixed> $credentials The credentials.
	 * @return string|bool
	 */
	public function export_file( int $attachment_id, string $target, array $credentials ): string|bool {
		// get the file path.
		$file_path = get_attached_file( $attachment_id );

		// bail if file path could not be loaded.
		if ( ! is_string( $file_path ) ) {
			// log this event.
			Log::get_instance()->create( __( 'Could not load file path for given attachment ID.', 'external-files-in-media-library' ), $target, 'error' );

			// do nothing more.
			return false;
		}

		// get the fields.
		$fields = $credentials['fields'];

		// bail if fields are empty.
		if ( empty( $fields ) ) {
			return false;
		}

		// get WP_Filesystem.
		$wp_filesystem = Helper::get_wp_filesystem();

		// get the attachment post object.
		$attachment_post_obj = get_post( $attachment_id );

		// bail if post could not be loaded.
		if ( ! $attachment_post_obj instanceof WP_Post ) {
			return false;
		}

		// get the file size.
		$file_path = (string) get_attached_file( $attachment_id );
		$filesize  = absint( $wp_filesystem->size( $file_path ) );

		// get its URL.
		$url = (string) wp_get_attachment_url( $attachment_id );

		// get the protocol handler for this URL.
		$protocol_handler = Protocols::get_instance()->get_protocol_object_for_url( $url );

		// bail if protocol handler could not be loaded.
		if ( ! $protocol_handler instanceof Protocol_Base ) {
			return false;
		}

		// bail if no blog is set or the actual user is not allowed to access this blog.
		// This is checked before any temporary file is created.
		$requested_blog_id = isset( $fields['website']['value'] ) ? absint( $fields['website']['value'] ) : 0;
		if ( ! Multisite::get_instance()->is_blog_allowed( $requested_blog_id ) ) {
			// log this event.
			Log::get_instance()->create( __( 'The actual user is not allowed to access the media library of the requested website.', 'external-files-in-media-library' ), $target, 'error' );

			// do nothing more.
			return false;
		}

		// use an existing file of the central media library with the same content instead of adding the file again.
		$linked_url = $this->link_duplicate( $attachment_id, $file_path, $requested_blog_id );
		if ( ! empty( $linked_url ) ) {
			return $linked_url;
		}

		// get the tmp file: a copy of the local file, as it is on this server (no HTTP request to this website), or
		// via its URL, if the local file does not exist.
		$tmp_file = false;
		if ( is_file( $file_path ) ) {
			$tmp_file = wp_tempnam( wp_basename( $file_path ) );
			if ( ! copy( $file_path, $tmp_file ) ) {
				wp_delete_file( $tmp_file );
				$tmp_file = false;
			}
		}
		if ( ! is_string( $tmp_file ) ) {
			$tmp_file = $protocol_handler->get_temp_file( $url, $wp_filesystem );
		}

		// bail if tmp file could not be saved.
		if ( ! is_string( $tmp_file ) ) {
			return false;
		}

		// get the blog ID from the configuration.
		$blog_id = absint( $fields['website']['value'] );

		// bail if blog ID is not set.
		if ( 0 === $blog_id ) {
			return false;
		}

		// embed the files of WordPress for media_handle_sideload(): they are only loaded in the backend, not in REST,
		// cron or WP CLI requests.
		require_once ABSPATH . 'wp-admin/includes/image.php'; // @phpstan-ignore requireOnce.fileNotFound
		require_once ABSPATH . 'wp-admin/includes/file.php'; // @phpstan-ignore requireOnce.fileNotFound
		require_once ABSPATH . 'wp-admin/includes/media.php'; // @phpstan-ignore requireOnce.fileNotFound

		// get the website, from which the file is exported.
		$origin_blog_id = get_current_blog_id();

		// switch to the given blog.
		switch_to_blog( $blog_id );

		// get the upload directory settings.
		$upload_dir = wp_get_upload_dir();

		// prepare import of the file via WP-own functions.
		$file_array = array(
			'name'     => basename( $url ),
			'type'     => $attachment_post_obj->post_mime_type,
			'tmp_name' => $tmp_file,
			'error'    => '0',
			'size'     => (string) $filesize,
			'url'      => $url,
		);

		// create post array.
		$post_array = array(
			'post_author' => Helper::get_current_user_id(),
		);

		// save the origin of the new file, if it is exported to the central media library.
		Media_Library::get_instance()->set_pending_origin( $origin_blog_id, $attachment_id );

		// save the temporary file in media library and get its attachment ID. An error must not prevent the switch
		// back to our own blog below.
		try {
			$new_attachment_id = media_handle_sideload( $file_array, 0, null, $post_array );
		} catch ( \Throwable $e ) {
			$new_attachment_id = new \WP_Error( 'efml_multisite_export_sideload', $e->getMessage() );
			if ( file_exists( $tmp_file ) ) {
				wp_delete_file( $tmp_file );
			}
		} finally {
			Media_Library::get_instance()->reset_pending_origin();
		}

		// get the file URL if no error occurred: the address of the file, as the websites use it, if it has been
		// exported to an external source already.
		if ( is_int( $new_attachment_id ) && Files::get_instance()->get_file( $new_attachment_id )->is_valid() ) {
			$target = Multisite::get_instance()->get_file_url( $blog_id, $new_attachment_id );
		} elseif ( is_int( $new_attachment_id ) ) {
			// not via wp_get_attachment_url(): it returns the address in the actual website for files of the main
			// website (WordPress uses the constant WP_CONTENT_URL of the actual request).
			$target = Multisite::get_instance()->get_file_url( $blog_id, $new_attachment_id );

			// get meta-data from uploaded file.
			$meta_data = wp_get_attachment_metadata( $new_attachment_id );
			if ( ! is_array( $meta_data ) ) {
				$meta_data = array();
			}

			// get the local path as relative path.
			$local_path = str_replace( trailingslashit( $upload_dir['baseurl'] ), '', $target );

			// set our local relative path on metadata.
			$meta_data['file'] = $local_path;

			// copy the relevant settings of the new uploaded file to the original file.
			wp_update_attachment_metadata( $new_attachment_id, $meta_data );
		}

		// switch back to our own blog.
		restore_current_blog();

		// bail on error.
		if ( is_wp_error( $new_attachment_id ) ) {
			// log this event.
			Log::get_instance()->create( __( 'Inserting file in a multisite website resulted in error:', 'external-files-in-media-library' ) . ' <code>' . wp_json_encode( $new_attachment_id ) . '</code>', $target, 'error' );

			// do nothing more.
			return false;
		}

		// save the external attachment ID on our local entry.
		update_post_meta( $attachment_id, 'efml_multisite_attachment_id', $new_attachment_id );

		/* translators: %1$s will be replaced by a website title. */
		Log::get_instance()->create( sprintf( __( 'Successful exported file to %1$s.', 'external-files-in-media-library' ), '<em>' . get_blogaddress_by_id( $blog_id ) . '</em>' ), $target, 'info', 2 );

		// return the file URL.
		return $target;
	}

	/**
	 * Link the given upload to an existing file of the central media library with the same content.
	 *
	 * Returns the URL of the existing file or an empty string, if none exists.
	 *
	 * @param int    $attachment_id The attachment ID of the upload in the actual website.
	 * @param string $file_path     The path of the upload.
	 * @param int    $blog_id       The website with the central media library.
	 *
	 * @return string
	 */
	private function link_duplicate( int $attachment_id, string $file_path, int $blog_id ): string {
		// bail if the target is not the central media library of the actual website.
		if ( Media_Library::get_instance()->get_central_site_id() !== $blog_id ) {
			return '';
		}

		// get the website, from which the file is exported.
		$origin_blog_id = get_current_blog_id();

		// search the file in the central media library.
		switch_to_blog( $blog_id );
		$central_id = Media_Library::get_instance()->find_duplicate( $file_path, $origin_blog_id );
		$target     = '';
		if ( $central_id > 0 ) {
			// use the address of the file, as the websites use it (also if it has been exported to an external source).
			// Not via wp_get_attachment_url(): it returns the address in the actual website for files of the main
			// website (WordPress uses the constant WP_CONTENT_URL of the actual request).
			$target = Media_Library::get_instance()->get_file_url( $central_id );
		}
		restore_current_blog();

		// bail if none has been found.
		if ( empty( $target ) ) {
			return '';
		}

		// save the reference on the upload: it is not an own upload of this website.
		update_post_meta( $attachment_id, 'efml_multisite_attachment_id', $central_id );
		update_post_meta( $attachment_id, Media_Library::META_LINKED, 1 );
		update_post_meta( $attachment_id, Media_Library::META_CENTRAL_ID, $central_id );

		/* translators: %1$s will be replaced by a website title. */
		Log::get_instance()->create( sprintf( __( 'Used an existing file with the same content in %1$s.', 'external-files-in-media-library' ), '<em>' . get_blogaddress_by_id( $blog_id ) . '</em>' ), $target, 'info', 2 );

		// return the URL of the existing file.
		return $target;
	}

	/**
	 * Delete an exported file.
	 *
	 * @param string              $url           The URL to delete.
	 * @param array<string,mixed> $credentials   The credentials to use.
	 * @param int                 $attachment_id The attachment ID.
	 *
	 * @return bool
	 */
	public function delete_exported_file( string $url, array $credentials, int $attachment_id ): bool {
		// get the fields.
		$fields = $credentials['fields'];

		// bail if fields are empty.
		if ( empty( $fields ) ) {
			return false;
		}

		// get the blog ID from the configuration.
		$blog_id = absint( $fields['website']['value'] );

		// bail if blog ID is not set.
		if ( 0 === $blog_id ) {
			// log this event.
			Log::get_instance()->create( __( 'Blog ID for a file to delete in multisite could not be loaded.', 'external-files-in-media-library' ), $url, 'error' );

			// do nothing more.
			return false;
		}

		// get the external attachment ID.
		$external_attachment_id = absint( get_post_meta( $attachment_id, 'efml_multisite_attachment_id', true ) );

		// bail if external attachment ID could not be loaded.
		if ( 0 === $external_attachment_id ) {
			// log this event.
			Log::get_instance()->create( __( 'External attachment ID for a file to delete in multisite could not be loaded.', 'external-files-in-media-library' ), $url, 'error' );

			// do nothing more.
			return false;
		}

		// do not delete the file in the central media library, if the file is deleted, as the central file has been
		// deleted or could not be used anymore by this website.
		if ( Propagation::get_instance()->is_running() ) {
			return true;
		}

		// do not delete the file in the central media library, if the upload has been linked to it: it existed before.
		if ( Media_Library::get_instance()->is_linked( $attachment_id ) ) {
			return true;
		}

		// bail if the actual user is not allowed to access this blog.
		if ( ! Multisite::get_instance()->is_blog_allowed( $blog_id ) ) {
			// log this event.
			Log::get_instance()->create( __( 'The actual user is not allowed to access the media library of the requested website.', 'external-files-in-media-library' ), $url, 'error' );

			// do nothing more.
			return false;
		}

		// switch to this blog.
		switch_to_blog( $blog_id );

		// delete the entry.
		wp_delete_attachment( $external_attachment_id, true );

		// switch back to our own blog.
		restore_current_blog();

		// log this event.
		Log::get_instance()->create( __( 'File has been deleted from other website in multisite.', 'external-files-in-media-library' ), $url, 'info', 2 );

		// return true as file could be deleted in export target.
		return true;
	}

	/**
	 * Return whether this export requires a specific URL.
	 *
	 * If this is false, the external plattform must create this URL.
	 *
	 * @return bool
	 */
	public function is_url_required(): bool {
		return true;
	}
}
