<?php
/**
 * File to handle support for the page builder "Live Composer".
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
class LiveComposer extends Page_Builder_Base {
	/**
	 * Instance of actual object.
	 *
	 * @var ?LiveComposer
	 */
	private static ?LiveComposer $instance = null;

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
	 * @return LiveComposer
	 */
	public static function get_instance(): LiveComposer {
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
		return array( 'dslc' );
	}

	/**
	 * Return the label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Live Composer';
	}

	/**
	 * Return the plugin files of the supported plugin.
	 *
	 * @return array<int,string>
	 */
	public function get_plugin_files(): array {
		return array( 'live-composer-page-builder/ds-live-composer.php' );
	}

	/**
	 * Return the keys of the post meta with the contents of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_meta_keys(): array {
		return array( 'dslc_code' );
	}

	/**
	 * Return the own post types of this page builder, e.g. for templates.
	 *
	 * @return array<int,string>
	 */
	public function get_post_types(): array {
		return array( 'dslc_hf', 'dslc_templates', 'dslc_template_parts' );
	}
}
