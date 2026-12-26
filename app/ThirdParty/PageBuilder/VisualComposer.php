<?php
/**
 * File to handle support for the page builder "Visual Composer".
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ThirdParty\PageBuilder;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

/**
 * Object to handle support for this page builder.
 *
 * @since 7.0.0 Available since 7.0.0.
 */
class VisualComposer extends Page_Builder_Base {
	/**
	 * Instance of actual object.
	 *
	 * @var ?VisualComposer
	 */
	private static ?VisualComposer $instance = null;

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
	 * @return VisualComposer
	 */
	public static function get_instance(): VisualComposer {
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
		return array( 'vcv-action', 'vcv-editable' );
	}

	/**
	 * Return the label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Visual Composer';
	}

	/**
	 * Return the plugin files of the supported plugin.
	 *
	 * @return array<int,string>
	 */
	public function get_plugin_files(): array {
		return array( 'visualcomposer/plugin-wordpress.php' );
	}

	/**
	 * Return the keys of the post meta with the contents of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_meta_keys(): array {
		return array( 'vcv-pageContent' );
	}

	/**
	 * Return the own post types of this page builder, e.g. for templates.
	 *
	 * @return array<int,string>
	 */
	public function get_post_types(): array {
		return array( 'vcv_footers', 'vcv_headers', 'vcv_sidebars', 'vcv_templates' );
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
		return 'vcv-pageContent' === $key ? rawurldecode( $value ) : $value;
	}
}
