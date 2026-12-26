<?php
/**
 * File to handle support for the page builder "Beaver Builder".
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
class BeaverBuilder extends Page_Builder_Base {
	/**
	 * Instance of actual object.
	 *
	 * @var ?BeaverBuilder
	 */
	private static ?BeaverBuilder $instance = null;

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
	 * @return BeaverBuilder
	 */
	public static function get_instance(): BeaverBuilder {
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
		return array( 'fl_builder', 'fl_builder_preview', 'fl_builder_ui', 'fl_builder_ui_iframe' );
	}

	/**
	 * Return the label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Beaver Builder';
	}

	/**
	 * Return the plugin files of the supported plugin.
	 *
	 * @return array<int,string>
	 */
	public function get_plugin_files(): array {
		return array( 'beaver-builder-lite-version/fl-builder.php', 'bb-plugin/fl-builder.php' );
	}

	/**
	 * Return the keys of the post meta with the contents of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_meta_keys(): array {
		return array( '_fl_builder_data' );
	}

	/**
	 * Return the own post types of this page builder, e.g. for templates.
	 *
	 * @return array<int,string>
	 */
	public function get_post_types(): array {
		return array( 'fl-builder-template', 'fl-theme-layout' );
	}

	/**
	 * Return the names of the options with global data of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_option_names(): array {
		return array( '_fl_builder_styles', 'fl_site_css' );
	}

	/**
	 * Return whether the given post is edited with this page builder.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return bool
	 */
	public function is_used_by( WP_Post $post ): bool {
		return ! empty( get_post_meta( $post->ID, '_fl_builder_enabled', true ) );
	}

	/**
	 * Return the URL to edit the given post with this page builder.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return string
	 */
	public function get_builder_url( WP_Post $post ): string {
		return $this->get_permalink_with( $post, array( 'fl_builder' => '' ) );
	}
}
