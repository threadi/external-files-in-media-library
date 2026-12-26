<?php
/**
 * File to handle support for the plugin "Brizy".
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ThirdParty\PageBuilder;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Request;
use WP_Post;

/**
 * Object to handle support for this plugin.
 */
class Brizy extends Page_Builder_Base {
	/**
	 * Instance of actual object.
	 *
	 * @var ?Brizy
	 */
	private static ?Brizy $instance = null;

	/**
	 * List of temp files created during this request, indexed by attachment ID.
	 *
	 * @var array<int,string>
	 */
	private array $tmp_files = array();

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
	 * @return Brizy
	 */
	public static function get_instance(): Brizy {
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
		return array( 'brizy/brizy.php' );
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		// bail if Brizy is not installed.
		if ( ! Helper::is_plugin_active( 'brizy/brizy.php' ) ) {
			return;
		}

		// use our own hooks.
		add_filter( 'wp_get_attachment_image_src', array( $this, 'change_image_src' ), 10, 2 );
	}

	/**
	 * Change the image src if it is used during the request from Brizy to generate the images.
	 *
	 * Example: https://localhost/?brizy_media=wp-abcded.jpg&brizy_crop=original
	 *
	 * @param mixed $image The image data (core uses false here if no image is available).
	 * @param mixed $attachment_id The attachment ID.
	 *
	 * @return mixed
	 */
	public function change_image_src( mixed $image, mixed $attachment_id ): mixed {
		// bail if no image data are given (core uses false here if no image is available).
		if ( ! is_array( $image ) ) {
			return $image;
		}

		// bail if parameter brizy_media is not set in request.
		$brizy_media = Request::get( INPUT_GET, 'brizy_media', FILTER_SANITIZE_FULL_SPECIAL_CHARS );
		if ( is_null( $brizy_media ) ) {
			return $image;
		}

		// get the external files object for the given attachment.
		$external_files_obj = Files::get_instance()->get_file( absint( $attachment_id ) );

		// bail if image is not an external file.
		if ( ! $external_files_obj->is_valid() ) {
			return $image;
		}

		// get its protocol handler.
		$protocol_handler = $external_files_obj->get_protocol_handler_obj();

		// bail if protocol handler could not be loaded.
		if ( ! $protocol_handler instanceof Protocol_Base ) {
			return $image;
		}

		// set the fields (for logins in external systems).
		$protocol_handler->set_fields( $external_files_obj->get_fields() );

		// use the already loaded temp file for this attachment, if it has been requested before in this request.
		$attachment_id = absint( $attachment_id );
		if ( isset( $this->tmp_files[ $attachment_id ] ) ) {
			$image[0] = $this->tmp_files[ $attachment_id ];
			return $image;
		}

		// get the temp directory as Brizy need the file local.
		$tmp_file = $protocol_handler->get_temp_file( $external_files_obj->get_url( true ), Helper::get_wp_filesystem() );

		// bail if not tmp file could be loaded.
		if ( ! $tmp_file ) {
			return $image;
		}

		// remember the temp file and remove all of them at the end of this request.
		if ( empty( $this->tmp_files ) ) {
			add_action( 'shutdown', array( $this, 'delete_tmp_files' ) );
		}
		$this->tmp_files[ $attachment_id ] = (string) $tmp_file;

		// add the tmp file to the image data.
		$image[0] = (string) $tmp_file;

		// return the resulting image data.
		return $image;
	}

	/**
	 * Delete the temp files we created during this request.
	 *
	 * @return void
	 */
	public function delete_tmp_files(): void {
		foreach ( $this->tmp_files as $tmp_file ) {
			wp_delete_file( $tmp_file );
		}
		$this->tmp_files = array();
	}

	/**
	 * Return the names of the URL parameters, with which this page builder shows its editor in the frontend.
	 *
	 * @return array<int,string>
	 */
	public function get_editor_parameters(): array {
		return array( 'brizy-edit', 'brizy-edit-iframe', 'is-editor-iframe' );
	}

	/**
	 * Return the label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Brizy';
	}

	/**
	 * Return the keys of the post meta with the contents of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_meta_keys(): array {
		return array( 'brizy', 'brizy-compiled-sections' );
	}

	/**
	 * Return the own post types of this page builder, e.g. for templates.
	 *
	 * @return array<int,string>
	 */
	public function get_post_types(): array {
		return array( 'brizy-global-block', 'brizy-layout', 'brizy-saved-block', 'brizy_templates', 'editor-popup', 'editor-story', 'editor-template' );
	}

	/**
	 * Return whether the given post is edited with this page builder.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return bool
	 */
	public function is_used_by( WP_Post $post ): bool {
		return ! empty( get_post_meta( $post->ID, 'brizy_enabled', true ) );
	}

	/**
	 * Return the given value of this page builder as readable text, if it is encoded.
	 *
	 * @param string $value The value, as it is saved in the database.
	 * @param string $key   The key of the post meta, the name of the option or "post_content".
	 *
	 * @return string
	 */
	public function decode( string $value, string $key ): string {
		// Brizy saves its data as base64 inside of a serialized array or JSON.
		return (string) preg_replace_callback(
			'#[A-Za-z0-9+/]{40,}={0,2}#',
			static function ( array $matches ): string {
				$decoded = base64_decode( $matches[0], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
				return is_string( $decoded ) && 1 === preg_match( '//u', $decoded ) ? $decoded : $matches[0];
			},
			$value
		);
	}
}

// keep the name of this class before version 7.0.0 for other plugins.
if ( ! class_exists( 'ExternalFilesInMediaLibrary\ThirdParty\Brizy', false ) ) {
	class_alias( Brizy::class, 'ExternalFilesInMediaLibrary\ThirdParty\Brizy' );
}
