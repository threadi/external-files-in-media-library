<?php
/**
 * File to handle support for the page builder "Bricks".
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ThirdParty\PageBuilder;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use WP_Post;

/**
 * Object to handle support for this page builder.
 *
 * @since 7.0.0 Available since 7.0.0.
 */
class Bricks extends Page_Builder_Base {
	/**
	 * Instance of actual object.
	 *
	 * @var ?Bricks
	 */
	private static ?Bricks $instance = null;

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
	 * @return Bricks
	 */
	public static function get_instance(): Bricks {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Return the names of the URL parameters, with which this page builder shows its editor in the frontend.
	 *
	 * @return array<int,string>
	 */
	public function get_editor_parameters(): array {
		return array( 'bricks', 'bricks_preview' );
	}

	/**
	 * Return the label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Bricks';
	}

	/**
	 * Return the names of the themes, which contain this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_theme_names(): array {
		return array( 'Bricks' );
	}

	/**
	 * Return the keys of the post meta with the contents of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_meta_keys(): array {
		return array( '_bricks_page_content_2', '_bricks_page_header_2', '_bricks_page_footer_2', '_bricks_page_settings' );
	}

	/**
	 * Return the own post types of this page builder, e.g. for templates.
	 *
	 * @return array<int,string>
	 */
	public function get_post_types(): array {
		return array( 'bricks_template' );
	}

	/**
	 * Return the names of the options with global data of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_option_names(): array {
		return array( 'bricks_components', 'bricks_global_classes', 'bricks_global_elements', 'bricks_global_settings', 'bricks_theme_styles' );
	}

	/**
	 * Return whether the given post is edited with this page builder.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return bool
	 */
	public function is_used_by( WP_Post $post ): bool {
		return ! empty( get_post_meta( $post->ID, '_bricks_page_content_2', true ) ) || ! empty( get_post_meta( $post->ID, '_bricks_page_header_2', true ) ) || ! empty( get_post_meta( $post->ID, '_bricks_page_footer_2', true ) );
	}

	/**
	 * Return the URL to edit the given post with this page builder.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return string
	 */
	public function get_builder_url( WP_Post $post ): string {
		return $this->get_permalink_with( $post, array( 'bricks' => 'run' ) );
	}
}
