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
use ExternalFilesInMediaLibrary\Plugin\Helper;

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
		$cached_file = $external_file_obj->get_cache_file( $this->get_dimensions() );

		// send optimized headers for proxy.
		$this->send_proxy_headers( $cached_file );
		// output the file in chunks, so it is not loaded completely into memory.
		$this->output_file( $cached_file );
		exit;
	}

	/**
	 * Set metadata for the file if it is hosted extern and with proxy.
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

		// bail if proxy is not enabled for images.
		if ( ! $this->is_proxy_enabled() ) {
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

		// get the temporary file.
		$tmp_file = $protocol_handler->get_temp_file( $external_file_obj->get_url( true ), $wp_filesystem );

		// bail if no tmp file returned.
		if ( ! is_string( $tmp_file ) ) {
			return;
		}

		// create the image meta data.
		$image_meta = wp_create_image_subsizes( $tmp_file, $external_file_obj->get_id() );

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
		wp_update_attachment_metadata( $external_file_obj->get_id(), $image_meta );

		// if caption is set in image meta, use it.
		if ( ! empty( trim( $image_meta['image_meta']['caption'] ) ) ) {
			$query = array(
				'ID'           => $external_file_obj->get_id(),
				'post_excerpt' => $image_meta['image_meta']['caption'],
			);
			wp_update_post( $query );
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
