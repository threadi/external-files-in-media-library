<?php
/**
 * File to handle Image files.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles\File_Types;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\ExternalFiles\File_Types_Base;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocols\Http;
use ExternalFilesInMediaLibrary\ExternalFiles\Source_Metadata;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;

/**
 * Object to handle images.
 */
class Image extends File_Types_Base {
	/**
	 * Name of the file type.
	 *
	 * @var string
	 */
	protected string $name = 'Images';

	/**
	 * Define mime types this object is used for.
	 *
	 * @var array|string[]
	 */
	protected array $mime_types = array(
		'image/avif',
		'image/jpeg',
		'image/jpg',
		'image/png',
		'image/gif',
		'image/webp',
	);

	/**
	 * Return the file type title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Images', 'external-files-in-media-library' );
	}

	/**
	 * Output of proxied file.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function get_proxied_file(): void {
		// bail if no file is set.
		if ( ! $this->get_file() ) {
			exit;
		}

		// get the file object.
		$external_file_obj = $this->get_file();

		// get the cached file.
		$cached_file = $external_file_obj->get_delivery_file( $this->get_dimensions() );

		// send optimized headers for proxy.
		$this->send_proxy_headers( $cached_file );
		// output the file in chunks, so it is not loaded completely into memory.
		$this->output_file( $cached_file );
		exit;
	}

	/**
	 * Set metadata for the file if it is hosted extern: with proxy also its sizes, without proxy its dimensions.
	 *
	 * @return void
	 */
	public function set_metadata(): void {
		// bail if no file is set.
		if ( ! $this->get_file() ) {
			return;
		}

		// get the file object.
		$external_file_obj = $this->get_file();

		// bail if file should be saved locally (then WP will handle this for us).
		if ( $external_file_obj->is_locally_saved() ) {
			return;
		}

		// without proxy only the dimensions and the metadata of the original are saved (the sizes are calculated).
		if ( ! $this->is_proxy_enabled() ) {
			$image_meta = $this->get_metadata_without_proxy( $external_file_obj );

			// bail if the dimensions could not be detected.
			if ( empty( $image_meta ) ) {
				return;
			}

			// save them.
			$this->save_metadata( $external_file_obj, $image_meta );
			return;
		}

		// get the protocol handler for this file.
		$protocol_handler = $external_file_obj->get_protocol_handler_obj();

		// bail if no handler found.
		if ( ! $protocol_handler ) {
			return;
		}

		// get WP Filesystem-handler.
		$wp_filesystem = Helper::get_wp_filesystem();

		// get the temporary file: the one of the import, if it exists, otherwise it is loaded now.
		$import_file = $external_file_obj->get_temp_file();
		$tmp_file    = '' !== $import_file ? $import_file : $protocol_handler->get_temp_file( $external_file_obj->get_url( true ), $wp_filesystem );

		// bail if no tmp file returned.
		if ( ! is_string( $tmp_file ) ) {
			return;
		}

		// create the image meta data.
		$image_meta = wp_create_image_subsizes( $tmp_file, $external_file_obj->get_id() );

		// delete the files, which WordPress has created beside the temporary file (the sizes and a scaled image),
		// and the temporary file, if it has been loaded here: the proxy creates the sizes itself.
		$this->delete_files_beside( $tmp_file, $image_meta );
		if ( '' === $import_file ) {
			wp_delete_file( $tmp_file );
		}

		// set the URL, which this website uses for the file, as file (not the URL on the external source, as the
		// metadata is part of public outputs, e.g. "media_details" in the REST API).
		$image_meta['file'] = $external_file_obj->get_url();

		// change file name for each size, if given.
		if ( ! empty( $image_meta['sizes'] ) ) {
			foreach ( $image_meta['sizes'] as $size_name => $size_data ) {
				$image_meta['sizes'][ $size_name ]['file'] = Helper::generate_sizes_filename( $external_file_obj->get_title(), $size_data['width'], $size_data['height'], $external_file_obj->get_file_extension() );
			}
		}

		// save the resulting image-data.
		$this->save_metadata( $external_file_obj, $image_meta );
	}

	/**
	 * Delete the files, which WordPress has created beside the given temporary image: its sizes and its scaled image.
	 *
	 * @param string              $tmp_file   The temporary image.
	 * @param array<string,mixed> $image_meta The metadata, which WordPress has created for it.
	 *
	 * @return void
	 */
	private function delete_files_beside( string $tmp_file, array $image_meta ): void {
		// get the directory of the temporary file.
		$directory = trailingslashit( dirname( $tmp_file ) );

		// the files of the sizes.
		foreach ( (array) ( $image_meta['sizes'] ?? array() ) as $size_data ) {
			if ( is_array( $size_data ) && ! empty( $size_data['file'] ) && is_string( $size_data['file'] ) ) {
				wp_delete_file( $directory . wp_basename( $size_data['file'] ) );
			}
		}

		// the scaled image of large images.
		if ( ! empty( $image_meta['original_image'] ) && ! empty( $image_meta['file'] ) && is_string( $image_meta['file'] ) && wp_basename( $image_meta['file'] ) !== wp_basename( $tmp_file ) ) {
			wp_delete_file( $directory . wp_basename( $image_meta['file'] ) );
		}
	}

	/**
	 * Save the metadata of the given image and run the tasks for them.
	 *
	 * @param \ExternalFilesInMediaLibrary\ExternalFiles\File $external_file_obj The external file.
	 * @param array<string,mixed>                             $image_meta        The metadata.
	 *
	 * @return void
	 */
	private function save_metadata( \ExternalFilesInMediaLibrary\ExternalFiles\File $external_file_obj, array $image_meta ): void {
		// save the resulting image-data.
		wp_update_attachment_metadata( $external_file_obj->get_id(), $image_meta );

		// use the caption of the image metadata like WordPress does it for uploads (not changed in the media library).
		// the title is not used, as it is the file name, which the proxy uses in its URL.
		if ( isset( $image_meta['image_meta']['caption'] ) && is_string( $image_meta['image_meta']['caption'] ) && '' !== trim( $image_meta['image_meta']['caption'] ) ) {
			Source_Metadata::get_instance()->apply( $external_file_obj->get_id(), array( 'caption' => $image_meta['image_meta']['caption'] ) );
		}

		// show deprecated hint for the old hook.
		do_action_deprecated( 'eml_image_meta_data', array( $external_file_obj, $image_meta ), '5.0.0', 'efml_image_meta_data' );

		/**
		 * Run additional tasks to add custom meta data on external hostet files.
		 *
		 * @since 3.1.0 Available since 3.1.0.
		 * @param \ExternalFilesInMediaLibrary\ExternalFiles\File $external_file_obj The external files object.
		 * @param array $image_meta The image meta data.
		 */
		do_action( 'efml_image_meta_data', $external_file_obj, $image_meta );
	}

	/**
	 * Return the metadata of the given image, which is delivered without proxy: its dimensions and its image metadata
	 * (like EXIF and IPTC, which are normally at the start of the file).
	 *
	 * The content is taken from the temporary file of the import, if it exists (e.g. after the download from an FTP
	 * server). Otherwise, only the start of the file is loaded via HTTP, which contains the dimensions.
	 *
	 * @param \ExternalFilesInMediaLibrary\ExternalFiles\File $external_file_obj The external file.
	 *
	 * @return array<string,mixed> The metadata, an empty array if the dimensions could not be detected.
	 */
	private function get_metadata_without_proxy( \ExternalFilesInMediaLibrary\ExternalFiles\File $external_file_obj ): array {
		// use the temporary file of the import, if it exists.
		$tmp_file = $external_file_obj->get_temp_file();
		$complete = '' !== $tmp_file;

		// otherwise get the dimensions from the start of the file.
		if ( ! $complete ) {
			$tmp_file = $this->get_start_of_file( $external_file_obj );
		}

		// bail if no file is available.
		if ( '' === $tmp_file ) {
			return array();
		}

		// get the dimensions.
		$size = wp_getimagesize( $tmp_file );

		// get the image metadata (EXIF and IPTC): also from the start of the file, which contains them normally, without
		// the warnings about the missing rest of the file.
		$image_meta = false;
		if ( is_array( $size ) && function_exists( 'wp_read_image_metadata' ) ) {
			set_error_handler( '__return_true' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			try {
				$image_meta = wp_read_image_metadata( $tmp_file );
			} finally {
				restore_error_handler();
			}
		}

		// delete the file, which has been loaded here.
		if ( ! $complete ) {
			wp_delete_file( $tmp_file );
		}

		// bail if the dimensions could not be detected.
		if ( ! is_array( $size ) || empty( $size[0] ) || empty( $size[1] ) ) {
			Log::get_instance()->create( __( 'The dimensions of the image could not be detected.', 'external-files-in-media-library' ), $external_file_obj->get_url( true ), 'info', 1 );
			return array();
		}

		// add the dimensions to the existing metadata (e.g. with the file size).
		$metadata = wp_get_attachment_metadata( $external_file_obj->get_id(), true );
		if ( ! is_array( $metadata ) ) {
			$metadata = array();
		}
		$metadata['width']      = absint( $size[0] );
		$metadata['height']     = absint( $size[1] );
		$metadata['file']       = $external_file_obj->get_url();
		$metadata['image_meta'] = is_array( $image_meta ) ? $image_meta : array();
		if ( ! isset( $metadata['sizes'] ) ) {
			$metadata['sizes'] = array();
		}

		// return the metadata.
		return $metadata;
	}

	/**
	 * Load the start of the given image via HTTP and return it as temporary file, which the caller must delete.
	 *
	 * The dimensions are normally in the first bytes. Images with large metadata before them (e.g. embedded previews
	 * or color profiles) need a larger part.
	 *
	 * @param \ExternalFilesInMediaLibrary\ExternalFiles\File $external_file_obj The external file.
	 *
	 * @return string
	 */
	private function get_start_of_file( \ExternalFilesInMediaLibrary\ExternalFiles\File $external_file_obj ): string {
		// get the protocol handler.
		$protocol_handler = $external_file_obj->get_protocol_handler_obj();

		// bail if the file is not loaded via HTTP.
		if ( ! $protocol_handler instanceof Http ) {
			return '';
		}

		// try the start of the file with increasing length.
		foreach ( array( 65536, 1048576 ) as $length ) {
			// load the part.
			$tmp_file = $protocol_handler->get_start_of_file( $external_file_obj->get_url( true ), $length );

			// bail if it could not be loaded.
			if ( '' === $tmp_file ) {
				return '';
			}

			// return it, if it contains the dimensions or the file is not larger.
			if ( is_array( wp_getimagesize( $tmp_file ) ) || (int) wp_filesize( $tmp_file ) < $length ) {
				return $tmp_file;
			}

			// delete it to try a larger part.
			wp_delete_file( $tmp_file );
		}

		// return nothing if the dimensions are not in the start of the file.
		return '';
	}

	/**
	 * Return whether this file should be saved locally.
	 *
	 * @return bool
	 */
	public function is_local(): bool {
		return 'local' === get_option( 'eml_images_mode' );
	}

	/**
	 * Return whether this file should be proxied.
	 *
	 * @return bool
	 */
	public function is_proxy_enabled(): bool {
		// get the global setting (the proxy is always used for files, which require it).
		$enabled = $this->is_proxy_required_for_file() || ( 'external' === get_option( 'eml_images_mode' ) && 1 === absint( get_option( 'eml_images_proxy' ) ) );

		/**
		 * Filter whether the proxy is used for an image.
		 *
		 * The external file object is given if the check is for a specific file, otherwise it is false.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 * @param bool                                                 $enabled           True if the proxy is enabled.
		 * @param \ExternalFilesInMediaLibrary\ExternalFiles\File|false $external_file_obj The external file object or false.
		 */
		return (bool) apply_filters( 'efml_image_proxy_enabled', $enabled, $this->get_file() );
	}

	/**
	 * Return true if cache age has been reached its expiration.
	 *
	 * @return bool
	 */
	public function is_cache_expired(): bool {
		// bail if no file is set.
		if ( ! $this->get_file() ) {
			return false;
		}

		// bail if no proxy age is set.
		if ( absint( get_option( 'eml_images_proxy_max_age' ) ) <= 0 ) {
			return false;
		}

		// compare cache file date with max proxy age.
		return filemtime( $this->get_file()->get_cache_file() ) < ( time() - absint( get_option( 'eml_images_proxy_max_age' ) ) * 60 * 60 );
	}

	/**
	 * Return whether this file type has thumbs.
	 *
	 * @return bool
	 */
	public function has_thumbs(): bool {
		return true;
	}
}
