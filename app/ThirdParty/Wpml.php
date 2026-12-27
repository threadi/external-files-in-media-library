<?php
/**
 * File to handle support for the plugin "WPML".
 *
 * @source https://wpml.org/
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ThirdParty;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Proxy;
use ExternalFilesInMediaLibrary\ExternalFiles\Source_Metadata;
use ExternalFilesInMediaLibrary\ExternalFiles\Url_Index;

/**
 * Object to handle support for this plugin.
 *
 * WPML copies each new attachment for the other languages, while WordPress adds it (action "add_attachment"), with
 * the post meta "_wp_attachment_metadata", "_wp_attached_file" and "_wp_attachment_image_alt" only. The data of the
 * external file is saved afterward, so its translations would not be external files: their address would be the URL
 * of the external file in the directory of the uploads (e.g. "/wp-content/uploads/https://example.com/file.jpg").
 *
 * This integration gives the translations the data of the external file, after it has been saved (also after each
 * synchronization), and deletes them with it. Their texts (title, caption, description, alternative text) are
 * translations: they are only set, if they are empty, and never replaced.
 *
 * @since 6.2.0 Available since 6.2.0.
 */
class Wpml extends ThirdParty_Base implements ThirdParty {
	/**
	 * The post meta, which marks a translation as copy of an external file, with the ID of this file.
	 */
	public const META_COPY_OF = 'efml_wpml_copy_of';

	/**
	 * The post meta of an external file, which its translations get.
	 *
	 * Not the markers of synchronizations (the translations are not part of them) and of exports (the deletion of a
	 * translation must not delete the exported file or its local files).
	 */
	private const META_KEYS = array(
		EFML_POST_META_URL,
		EFML_POST_META_AVAILABILITY,
		EFML_POST_IMPORT_MARKER,
		'eml_external_file_date',
		'eml_fields',
		'eml_service',
		'eml_locally_saved',
		'eml_proxied',
		'efml_private_file',
		'efml_dropbox_path',
		Proxy::VERSION_META,
		Source_Metadata::META,
		'_wp_attached_file',
		'_wp_attachment_metadata',
	);

	/**
	 * Marker for the deletion of translations, so their deletion does not delete further files.
	 *
	 * @var bool
	 */
	private bool $deleting = false;

	/**
	 * Instance of actual object.
	 *
	 * @var ?Wpml
	 */
	private static ?Wpml $instance = null;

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
	 * @return Wpml
	 */
	public static function get_instance(): Wpml {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Return the plugin files of the supported plugin.
	 *
	 * @return array<int,string>
	 */
	public function get_plugin_files(): array {
		return array( 'sitepress-multilingual-cms/sitepress.php' );
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		// bail if WPML is not active.
		if ( ! $this->is_supported_plugin_active() ) {
			return;
		}

		// give the translations the data of the external file, after it has been saved (after the values of its
		// source, see Source_Metadata).
		add_action( 'efml_after_file_save', array( $this, 'update_translations' ), 20 );

		// give translations, which WPML adds later (e.g. for a new language), the data of the external file.
		add_action( 'wpml_media_create_duplicate_attachment', array( $this, 'update_duplicate' ), 10, 2 );

		// delete the translations with the external file.
		add_action( 'delete_attachment', array( $this, 'delete_translations' ), 20 );

		// protect the marker of the copies like the other post meta of this plugin.
		add_filter( 'efml_protected_meta_keys', array( $this, 'add_meta_key' ) );
	}

	/**
	 * Add the marker of the copies to the post meta of this plugin.
	 *
	 * @param array<int,string> $meta_keys List of meta keys.
	 *
	 * @return array<int,string>
	 */
	public function add_meta_key( array $meta_keys ): array {
		$meta_keys[] = self::META_COPY_OF;
		return $meta_keys;
	}

	/**
	 * Give the translations of the given external file its data.
	 *
	 * @param File $external_file_obj The external file.
	 *
	 * @return void
	 */
	public function update_translations( File $external_file_obj ): void {
		// bail if the file is not valid.
		if ( ! $external_file_obj->is_valid() ) {
			return;
		}

		// update each translation.
		foreach ( $this->get_translations( $external_file_obj->get_id() ) as $translation_id ) {
			$this->update_translation( $external_file_obj, $translation_id );
		}
	}

	/**
	 * Give a translation, which WPML has added, the data of the external file.
	 *
	 * @param mixed $attachment_id The ID of the original attachment.
	 * @param mixed $duplicate_id  The ID of the translation.
	 *
	 * @return void
	 */
	public function update_duplicate( mixed $attachment_id, mixed $duplicate_id ): void {
		// bail if the IDs are not valid.
		if ( ! is_numeric( $attachment_id ) || ! is_numeric( $duplicate_id ) ) {
			return;
		}

		// get the external file.
		$external_file_obj = Files::get_instance()->get_file( absint( $attachment_id ) );

		// bail if it is not an external file (e.g. during its import, as its data is saved afterward).
		if ( ! $external_file_obj->is_valid() ) {
			return;
		}

		// update the translation.
		$this->update_translation( $external_file_obj, absint( $duplicate_id ) );
	}

	/**
	 * Delete the translations of the given external file, which are copies of it.
	 *
	 * @param int $attachment_id The ID of the deleted attachment.
	 *
	 * @return void
	 */
	public function delete_translations( int $attachment_id ): void {
		// bail during the deletion of translations, the uninstallation or the reset of this plugin.
		if ( $this->deleting || defined( 'EFML_DEINSTALLATION_RUNNING' ) ) {
			return;
		}

		// collect the translations, which are copies of this file.
		$copies = array();
		foreach ( $this->get_translations( $attachment_id ) as $translation_id ) {
			if ( absint( get_post_meta( $translation_id, self::META_COPY_OF, true ) ) === $attachment_id && $this->is_same_file( $attachment_id, $translation_id ) ) {
				$copies[] = $translation_id;
			}
		}

		// bail without copies.
		if ( empty( $copies ) ) {
			return;
		}

		// delete them.
		$this->deleting = true;
		try {
			foreach ( $copies as $copy_id ) {
				wp_delete_attachment( $copy_id, true );
			}
		} finally {
			$this->deleting = false;
		}
	}

	/**
	 * Return the IDs of the translations of the given attachment (without itself) via the API of WPML.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return array<int,int>
	 */
	private function get_translations( int $attachment_id ): array {
		// get the group of the translations.
		$trid = apply_filters( 'wpml_element_trid', null, $attachment_id, 'post_attachment' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook of WPML.

		// bail if the attachment has no translations.
		if ( empty( $trid ) ) {
			return array();
		}

		// get the translations.
		$translations = apply_filters( 'wpml_get_element_translations', null, $trid, 'post_attachment' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook of WPML.

		// collect their IDs.
		$ids = array();
		foreach ( is_array( $translations ) ? $translations : array() as $translation ) {
			$translation_id = is_object( $translation ) && isset( $translation->element_id ) ? absint( $translation->element_id ) : 0;
			if ( $translation_id > 0 && $translation_id !== $attachment_id ) {
				$ids[] = $translation_id;
			}
		}

		// return the list.
		return $ids;
	}

	/**
	 * Return whether the translation uses the file of the given attachment.
	 *
	 * @param int $attachment_id  The attachment ID.
	 * @param int $translation_id The ID of the translation.
	 *
	 * @return bool
	 */
	private function is_same_file( int $attachment_id, int $translation_id ): bool {
		return (string) get_post_meta( $translation_id, '_wp_attached_file', true ) === (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
	}

	/**
	 * Give the translation the data of the given external file.
	 *
	 * @param File $external_file_obj The external file.
	 * @param int  $translation_id    The ID of the translation.
	 *
	 * @return void
	 */
	private function update_translation( File $external_file_obj, int $translation_id ): void {
		$attachment_id = $external_file_obj->get_id();

		// bail if the translation does not exist.
		$translation = get_post( $translation_id );
		if ( ! $translation instanceof \WP_Post || 'attachment' !== $translation->post_type ) {
			return;
		}

		// bail if the translation has an own file (e.g. replaced in the media translation of WPML): it is no copy
		// (anymore). WPML copies the file of the original, which is the URL of the external file.
		$is_copy = absint( get_post_meta( $translation_id, self::META_COPY_OF, true ) ) === $attachment_id;
		if ( ! $this->is_same_file( $attachment_id, $translation_id ) ) {
			delete_post_meta( $translation_id, self::META_COPY_OF );
			return;
		}

		// bail if the translation is another external file.
		if ( ! $is_copy && '' !== (string) get_post_meta( $translation_id, EFML_POST_META_URL, true ) ) {
			return;
		}

		// bail if the external file does not exist.
		$post = get_post( $attachment_id );
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		// use the MIME type of the external file (WPML copies the attachment, before the import has set it) and its
		// texts, if the translation has none yet (like WPML does it for changes): the title is the file name, as the
		// proxy uses it in the URL of the file.
		$post_array = array();
		if ( $translation->post_mime_type !== $post->post_mime_type ) {
			$post_array['post_mime_type'] = $post->post_mime_type;
		}
		foreach ( array( 'post_title', 'post_excerpt', 'post_content' ) as $field ) {
			if ( '' === $translation->$field && '' !== $post->$field ) {
				$post_array[ $field ] = $post->$field;
			}
		}
		if ( ! empty( $post_array ) ) {
			$post_array['ID'] = $translation_id;
			wp_update_post( wp_slash( $post_array ) );
		}
		if ( ! $is_copy ) {
			$alt = (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
			if ( '' !== $alt && '' === (string) get_post_meta( $translation_id, '_wp_attachment_image_alt', true ) ) {
				update_post_meta( $translation_id, '_wp_attachment_image_alt', wp_slash( $alt ) );
			}
		}

		// copy the data of the external file.
		foreach ( self::META_KEYS as $meta_key ) {
			$value = get_post_meta( $attachment_id, $meta_key, true );
			if ( '' === $value || false === $value ) {
				delete_post_meta( $translation_id, $meta_key );
				continue;
			}
			update_post_meta( $translation_id, $meta_key, wp_slash( $value ) );
		}

		// mark it as copy.
		update_post_meta( $translation_id, self::META_COPY_OF, $attachment_id );

		// remove it from the index of the URLs: the URL leads to the external file itself (e.g. for synchronizations).
		delete_post_meta( $translation_id, Url_Index::get_instance()->get_key( $external_file_obj->get_url( true ) ) );

		// forget the cached data of the translation.
		clean_post_cache( $translation_id );
	}
}
