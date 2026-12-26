<?php
/**
 * File to handle support for the page builder "Enfold Layout Builder".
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
class Enfold extends Page_Builder_Base {
	/**
	 * Instance of actual object.
	 *
	 * @var ?Enfold
	 */
	private static ?Enfold $instance = null;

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
	 * @return Enfold
	 */
	public static function get_instance(): Enfold {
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
		return array( 'avia_alb_parser' );
	}

	/**
	 * Return the label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Enfold Layout Builder';
	}

	/**
	 * Return the names of the themes, which contain this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_theme_names(): array {
		return array( 'Enfold' );
	}

	/**
	 * Return the keys of the post meta with the contents of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_meta_keys(): array {
		return array( '_aviaLayoutBuilderCleanData' );
	}

	/**
	 * Return the own post types of this page builder, e.g. for templates.
	 *
	 * @return array<int,string>
	 */
	public function get_post_types(): array {
		return array( 'alb_custom_layout', 'alb_elements' );
	}

	/**
	 * Return the names of the options with global data of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_option_names(): array {
		return array( 'avia_options_enfold' );
	}

	/**
	 * Return whether the given post is edited with this page builder.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return bool
	 */
	public function is_used_by( WP_Post $post ): bool {
		return 'active' === get_post_meta( $post->ID, '_aviaLayoutBuilder_active', true );
	}
}
