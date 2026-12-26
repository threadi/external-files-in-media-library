<?php
/**
 * File to handle support for the page builder "Zion Builder".
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ThirdParty\PageBuilder;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\ExternalFiles\Content_Urls;
use WP_Post;

/**
 * Object to handle support for this page builder.
 *
 * @since 7.0.0 Available since 7.0.0.
 */
class ZionBuilder extends Page_Builder_Base {
	/**
	 * Instance of actual object.
	 *
	 * @var ?ZionBuilder
	 */
	private static ?ZionBuilder $instance = null;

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
	 * @return ZionBuilder
	 */
	public static function get_instance(): ZionBuilder {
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
		// bail if it is not active.
		if ( ! $this->is_active() ) {
			return;
		}

		// Zion Builder outputs its pages itself without the output buffer of WordPress.
		add_filter( 'zionbuilder/renderer/page_content', array( $this, 'replace_urls' ), 100 );
	}

	/**
	 * Replace the URLs of external files in the page.
	 *
	 * @param mixed $html The HTML of the page.
	 *
	 * @return mixed
	 */
	public function replace_urls( mixed $html ): mixed {
		return is_string( $html ) ? Content_Urls::get_instance()->replace_in_page( $html ) : $html;
	}

	/**
	 * Return the names of the URL parameters, with which this page builder shows its editor in the frontend.
	 *
	 * @return array<int,string>
	 */
	public function get_editor_parameters(): array {
		return array( 'zionbuilder-barebone-preview', 'zionbuilder-preview' );
	}

	/**
	 * Return the label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Zion Builder';
	}

	/**
	 * Return the plugin files of the supported plugin.
	 *
	 * @return array<int,string>
	 */
	public function get_plugin_files(): array {
		return array( 'zionbuilder/zionbuilder.php' );
	}

	/**
	 * Return the keys of the post meta with the contents of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_meta_keys(): array {
		return array( '_zionbuilder_page_elements' );
	}

	/**
	 * Return the own post types of this page builder, e.g. for templates.
	 *
	 * @return array<int,string>
	 */
	public function get_post_types(): array {
		return array( 'zion_template' );
	}

	/**
	 * Return the names of the options with global data of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_option_names(): array {
		return array( '_zionbuilder_css_classes' );
	}

	/**
	 * Return whether the given post is edited with this page builder.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return bool
	 */
	public function is_used_by( WP_Post $post ): bool {
		return ! empty( get_post_meta( $post->ID, '_zionbuilder_page_elements', true ) );
	}

	/**
	 * Return the URL to edit the given post with this page builder.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return string
	 */
	public function get_builder_url( WP_Post $post ): string {
		return add_query_arg(
			array(
				'post_id' => $post->ID,
				'action'  => 'zion_builder_active',
			),
			admin_url( 'post.php' )
		);
	}
}
