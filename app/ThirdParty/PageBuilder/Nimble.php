<?php
/**
 * File to handle support for the page builder "Nimble Page Builder".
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
class Nimble extends Page_Builder_Base {
	/**
	 * Instance of actual object.
	 *
	 * @var ?Nimble
	 */
	private static ?Nimble $instance = null;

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
	 * @return Nimble
	 */
	public static function get_instance(): Nimble {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Return the label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Nimble Page Builder';
	}

	/**
	 * Return the plugin files of the supported plugin.
	 *
	 * @return array<int,string>
	 */
	public function get_plugin_files(): array {
		return array( 'nimble-builder/nimble-builder.php' );
	}

	/**
	 * Return the own post types of this page builder, e.g. for templates.
	 *
	 * @return array<int,string>
	 */
	public function get_post_types(): array {
		return array( 'nimble_post_type' );
	}

	/**
	 * Return whether the given post is edited with this page builder.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return bool
	 */
	public function is_used_by( WP_Post $post ): bool {
		return 'nimble_post_type' === $post->post_type;
	}

	/**
	 * Return the ID of the post, which shows the given post: Nimble saves the sections of a page in an own post, whose name ends
	 * with the ID of the page (e.g. "nimble___skp__post_page_39").
	 *
	 * @param WP_Post $post The post with the contents.
	 *
	 * @return int
	 */
	public function get_related_post_id( WP_Post $post ): int {
		return 1 === preg_match( '#skp__post_[a-z0-9_-]+_(\d+)$#', $post->post_title . ' ' . $post->post_name, $matches ) ? absint( $matches[1] ) : $post->ID;
	}
}
