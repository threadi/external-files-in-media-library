<?php
/**
 * File to handle support for the page builder "WPBakery Page Builder".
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
class WpBakery extends Page_Builder_Base {
	/**
	 * Instance of actual object.
	 *
	 * @var ?WpBakery
	 */
	private static ?WpBakery $instance = null;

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
	 * @return WpBakery
	 */
	public static function get_instance(): WpBakery {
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
		return array( 'vc_action', 'vc_editable' );
	}

	/**
	 * Return the label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'WPBakery Page Builder';
	}

	/**
	 * Return the plugin files of the supported plugin.
	 *
	 * @return array<int,string>
	 */
	public function get_plugin_files(): array {
		return array( 'js_composer/js_composer.php', 'js_composer_salient/js_composer.php' );
	}

	/**
	 * Return the keys of the post meta with the contents of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_meta_keys(): array {
		return array( '_wpb_post_custom_css', '_wpb_shortcodes_custom_css' );
	}

	/**
	 * Return the own post types of this page builder, e.g. for templates.
	 *
	 * @return array<int,string>
	 */
	public function get_post_types(): array {
		return array( 'nectar_sections', 'salient_g_sections', 'vc_grid_item' );
	}

	/**
	 * Return whether the given post is edited with this page builder.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return bool
	 */
	public function is_used_by( WP_Post $post ): bool {
		return 'true' === get_post_meta( $post->ID, '_wpb_vc_js_status', true ) || str_contains( $post->post_content, '[vc_row' );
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
		// remove the parameter, which WPBakery adds to the URLs of background images: they are the same files.
		$value = (string) preg_replace( '#(\.[a-z0-9]{2,5})\?id=\d+(?=[)"\'\s]|&(?:quot|apos|\#0?3[49]|\#x2[27]);)#i', '$1', $value );

		// bail if no code with own HTML is used, which is saved as base64 of URL-encoded text.
		if ( 'post_content' !== $key || ! str_contains( $value, '[vc_raw_' ) ) {
			return $value;
		}

		// return the content with the decoded code.
		return (string) preg_replace_callback(
			'#(\[vc_raw_(?:html|js)[^\]]*\])([A-Za-z0-9+/=\s]+)(?=\[/vc_raw_)#',
			static fn( array $matches ) => $matches[1] . rawurldecode( (string) base64_decode( $matches[2], true ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			$value
		);
	}
}
