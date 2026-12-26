<?php
/**
 * File to handle support for the page builder "Divi".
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
class Divi extends Page_Builder_Base {
	/**
	 * Instance of actual object.
	 *
	 * @var ?Divi
	 */
	private static ?Divi $instance = null;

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
	 * @return Divi
	 */
	public static function get_instance(): Divi {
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
		return array( 'et_bfb', 'et_block_layout_preview', 'et_fb', 'et_pb_preview' );
	}

	/**
	 * Return the label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Divi';
	}

	/**
	 * Return the plugin files of the supported plugin.
	 *
	 * @return array<int,string>
	 */
	public function get_plugin_files(): array {
		return array( 'divi-builder/divi-builder.php' );
	}

	/**
	 * Return the names of the themes, which contain this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_theme_names(): array {
		return array( 'Divi', 'Extra' );
	}

	/**
	 * Return the keys of the post meta with the contents of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_meta_keys(): array {
		return array( '_et_pb_custom_css' );
	}

	/**
	 * Return the own post types of this page builder, e.g. for templates.
	 *
	 * @return array<int,string>
	 */
	public function get_post_types(): array {
		return array( 'et_body_layout', 'et_footer_layout', 'et_header_layout', 'et_pb_layout' );
	}

	/**
	 * Return the names of the options with global data of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_option_names(): array {
		return array( 'et_divi', 'et_divi_builder_global_presets_d5', 'builder_global_presets_d5' );
	}

	/**
	 * Return whether the given post is edited with this page builder.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return bool
	 */
	public function is_used_by( WP_Post $post ): bool {
		return 'on' === get_post_meta( $post->ID, '_et_pb_use_builder', true ) || str_contains( $post->post_content, '<!-- wp:divi/' ) || str_contains( $post->post_content, '[et_pb_section' );
	}

	/**
	 * Return the URL to edit the given post with this page builder.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return string
	 */
	public function get_builder_url( WP_Post $post ): string {
		return $this->get_permalink_with(
			$post,
			array(
				'et_fb'     => '1',
				'PageSpeed' => 'Off',
			)
		);
	}
}
