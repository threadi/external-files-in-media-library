<?php
/**
 * File to handle support for the page builder "Breakdance".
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
class Breakdance extends Page_Builder_Base {
	/**
	 * Instance of actual object.
	 *
	 * @var ?Breakdance
	 */
	private static ?Breakdance $instance = null;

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
	 * @return Breakdance
	 */
	public static function get_instance(): Breakdance {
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
		return array( 'breakdance', 'breakdance_iframe' );
	}

	/**
	 * Return the label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Breakdance';
	}

	/**
	 * Return the plugin files of the supported plugin.
	 *
	 * @return array<int,string>
	 */
	public function get_plugin_files(): array {
		return array( 'breakdance/plugin.php' );
	}

	/**
	 * Return the keys of the post meta with the contents of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_meta_keys(): array {
		return array( '_breakdance_data' );
	}

	/**
	 * Return the own post types of this page builder, e.g. for templates.
	 *
	 * @return array<int,string>
	 */
	public function get_post_types(): array {
		return array( 'breakdance_block', 'breakdance_footer', 'breakdance_header', 'breakdance_part', 'breakdance_popup', 'breakdance_template' );
	}

	/**
	 * Return the names of the options with global data of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_option_names(): array {
		return array( 'breakdance_global_settings_json_string', 'breakdance_breakdance_classes_json_string' );
	}
}
