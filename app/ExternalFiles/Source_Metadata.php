<?php
/**
 * File to handle the metadata of files from their source: alternative text, caption and description.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use WP_Post;

/**
 * Object to use the alternative text, the caption and the description, which the source of a file has (e.g. another
 * WordPress website or the IPTC data of an image), for the file in the media library.
 *
 * Protocols and services add them to the data of a file during its import with the key "efml_source_metadata". They
 * are used during the import and each synchronization:
 * - Empty values and values, which are unchanged since the last import, follow the source.
 * - Values, which have been changed in the media library, are kept.
 * - The title is not changed, as it is the file name, which the proxy uses in its URL.
 *
 * The values of the last import are saved with the ID of the attachment. Copies of the attachment with its post meta
 * (e.g. its translations of Polylang or WPML) therefore keep their own values.
 *
 * @since 6.2.0 Available since 6.2.0.
 */
class Source_Metadata {
	/**
	 * The key in the data of a file during its import.
	 */
	public const FILE_DATA_KEY = 'efml_source_metadata';

	/**
	 * The post meta with the values of the last import.
	 */
	public const META = '_efml_source_metadata';

	/**
	 * The fields with their columns of the post (the alternative text is a post meta).
	 */
	private const FIELDS = array(
		'alt'         => '',
		'caption'     => 'post_excerpt',
		'description' => 'post_content',
	);

	/**
	 * Instance of actual object.
	 *
	 * @var ?Source_Metadata
	 */
	private static ?Source_Metadata $instance = null;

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
	 * @return Source_Metadata
	 */
	public static function get_instance(): Source_Metadata {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		// use the values after each import and synchronization of a file (before other plugins copy the file, e.g.
		// Polylang for its languages).
		add_action( 'efml_after_file_save', array( $this, 'apply_from_file_data' ), 5, 2 );
	}

	/**
	 * Use the values of the source, which the data of the imported file contains.
	 *
	 * @param File                $external_file_obj The external file.
	 * @param array<string,mixed> $file_data         The data of the file.
	 *
	 * @return void
	 */
	public function apply_from_file_data( File $external_file_obj, array $file_data = array() ): void {
		// bail if the data contains no values of the source.
		if ( empty( $file_data[ self::FILE_DATA_KEY ] ) || ! is_array( $file_data[ self::FILE_DATA_KEY ] ) ) {
			return;
		}

		// use them.
		$this->apply( $external_file_obj->get_id(), $file_data[ self::FILE_DATA_KEY ] );
	}

	/**
	 * Return the values of the given attachment.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return array<string,string> The values, an empty array if the attachment does not exist.
	 */
	public function get_values( int $attachment_id ): array {
		// get the post.
		$post = get_post( $attachment_id );

		// bail if it does not exist.
		if ( ! $post instanceof WP_Post ) {
			return array();
		}

		// return the values.
		return array(
			'alt'         => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'caption'     => $post->post_excerpt,
			'description' => $post->post_content,
		);
	}

	/**
	 * Use the given values of the source for the given attachment: empty values and values, which are unchanged since
	 * the last import, are replaced, values changed in the media library are kept.
	 *
	 * @param int                 $attachment_id The attachment ID.
	 * @param array<string,mixed> $values        The values of the source (only the given fields are used).
	 *
	 * @return void
	 */
	public function apply( int $attachment_id, array $values ): void {
		$this->save( $attachment_id, $values, false );
	}

	/**
	 * Use the given values of the source for the given attachment, also instead of existing values. Only for files,
	 * which have just been added to the media library.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int                 $attachment_id The attachment ID.
	 * @param array<string,mixed> $values        The values of the source (only the given fields are used).
	 *
	 * @return void
	 */
	public function replace( int $attachment_id, array $values ): void {
		$this->save( $attachment_id, $values, true );
	}

	/**
	 * Save the given values of the source for the given attachment.
	 *
	 * @param int                 $attachment_id The attachment ID.
	 * @param array<string,mixed> $values        The values of the source (only the given fields are used).
	 * @param bool                $replace       True to replace also values, which have been changed in the media library.
	 *
	 * @return void
	 */
	private function save( int $attachment_id, array $values, bool $replace ): void {
		// get the sanitized values of the source.
		$values = $this->sanitize( $values );

		// bail without values.
		if ( empty( $values ) ) {
			return;
		}

		// get the values of the last import.
		$saved = get_post_meta( $attachment_id, self::META, true );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		// bail if they belong to another attachment: this is a copy of it (e.g. a translation), which keeps its values.
		if ( ! empty( $saved ) && absint( $saved['id'] ?? 0 ) !== $attachment_id ) {
			return;
		}
		$last = isset( $saved['values'] ) && is_array( $saved['values'] ) ? $saved['values'] : array();

		// get the actual values.
		$actual = $this->get_values( $attachment_id );

		// bail if the attachment does not exist.
		if ( empty( $actual ) ) {
			return;
		}

		// collect the values, which are replaced.
		$post_array = array();
		$alt        = null;
		foreach ( $values as $field => $value ) {
			// bail if the value is already used.
			if ( $value === $actual[ $field ] ) {
				continue;
			}

			// bail if the value has been changed in the media library.
			if ( ! $replace && '' !== $actual[ $field ] && ( ! isset( $last[ $field ] ) || $last[ $field ] !== $actual[ $field ] ) ) {
				continue;
			}

			// replace it.
			if ( 'alt' === $field ) {
				$alt = $value;
				continue;
			}
			$post_array[ self::FIELDS[ $field ] ] = $value;
		}

		// update the post.
		if ( ! empty( $post_array ) ) {
			$post_array['ID'] = $attachment_id;
			wp_update_post( wp_slash( $post_array ) );
		}

		// update the alternative text.
		if ( '' === $alt ) {
			delete_post_meta( $attachment_id, '_wp_attachment_image_alt' );
		} elseif ( is_string( $alt ) ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $alt ) );
		}

		// save the values of this import.
		update_post_meta(
			$attachment_id,
			self::META,
			wp_slash(
				array(
					'id'     => $attachment_id,
					'values' => array_merge( $last, $values ),
				)
			)
		);
	}

	/**
	 * Return the known fields of the given values, sanitized like WordPress saves them.
	 *
	 * @param array<string,mixed> $values The values.
	 *
	 * @return array<string,string>
	 */
	private function sanitize( array $values ): array {
		$sanitized = array();
		foreach ( array_keys( self::FIELDS ) as $field ) {
			// bail if the field is not given.
			if ( ! isset( $values[ $field ] ) || ! is_scalar( $values[ $field ] ) ) {
				continue;
			}

			// sanitize it: the alternative text is plain text, caption and description could contain HTML.
			$value               = trim( (string) $values[ $field ] );
			$sanitized[ $field ] = 'alt' === $field ? sanitize_text_field( $value ) : wp_kses_post( $value );
		}
		return $sanitized;
	}

	/**
	 * Remove the data during the uninstallation.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		delete_post_meta_by_key( self::META );
	}
}
