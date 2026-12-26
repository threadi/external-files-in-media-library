<?php
/**
 * File to handle support for the plugin "Elementor".
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ThirdParty\PageBuilder;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use Elementor\Element_Base;
use Elementor\Widget_Video;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Urls;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use WP_Post;

/**
 * Object to handle support for this plugin.
 */
class Elementor extends Page_Builder_Base {

	/**
	 * Instance of actual object.
	 *
	 * @var ?Elementor
	 */
	private static ?Elementor $instance = null;

	/**
	 * Constructor, not used as this a Singleton object.
	 */
	private function __construct() {
	}

	/**
	 * Prevent cloning of this object.
	 *
	 * @return void
	 */
	private function __clone() {
	}

	/**
	 * Return instance of this object as singleton.
	 *
	 * @return Elementor
	 */
	public static function get_instance(): Elementor {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Return the plugin files of the supported plugin.
	 *
	 * @return array<int,string>
	 */
	public function get_plugin_files(): array {
		return array( 'elementor/elementor.php' );
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'elementor/frontend/widget/before_render', array( $this, 'add_youtube_video' ) );

		// replace the URLs of external files in pages.
		if ( $this->is_active() ) {
			add_action( 'wp_before_include_template', array( $this, 'enable_output_buffer' ), 1 );
		}
	}

	/**
	 * Switch from local hostet video to YouTube video in output in the frontend.
	 *
	 * @param Element_Base $element The basic Elementor widget object.
	 *
	 * @return void
	 */
	public function add_youtube_video( Element_Base $element ): void {
		// bail if this is not the video widget.
		if ( ! $element instanceof Widget_Video ) {
			return;
		}

		// get the settings.
		$settings = $element->get_settings();

		// bail if settings is not an array.
		if ( ! is_array( $settings ) ) {
			return;
		}

		// bail if hostet URL is not set.
		if ( empty( $settings['hosted_url'] ) ) {
			return;
		}

		// bail if not ID is given.
		if ( empty( $settings['hosted_url']['id'] ) ) { // @phpstan-ignore offsetAccess.nonOffsetAccessible
			return;
		}

		// get the attachment ID.
		$attachment_id = absint( $settings['hosted_url']['id'] );

		// get the external file object.
		$external_file_obj = Files::get_instance()->get_file( $attachment_id );

		// bail if external file obj could not be loaded.
		if ( ! $external_file_obj->is_valid() ) {
			return;
		}

		// remove the local hosted marker.
		$element->set_settings( 'video_type', 'youtube' );
		$element->delete_setting( 'hosted_url' );
		$element->delete_setting( '__dynamic__' );

		// set the YouTube URL.
		$element->set_settings( 'youtube_url', $external_file_obj->get_url( true ) );
	}

	/**
	 * Return the names of the URL parameters, with which this page builder shows its editor in the frontend.
	 *
	 * @return array<int,string>
	 */
	public function get_editor_parameters(): array {
		return array( 'elementor-preview' );
	}

	/**
	 * Return the label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return 'Elementor';
	}

	/**
	 * Return the keys of the post meta with the contents of this page builder.
	 *
	 * @return array<int,string>
	 */
	public function get_meta_keys(): array {
		return array( '_elementor_data', '_elementor_page_settings' );
	}

	/**
	 * Return the own post types of this page builder, e.g. for templates.
	 *
	 * @return array<int,string>
	 */
	public function get_post_types(): array {
		return array( 'e-landing-page', 'elementor_library' );
	}

	/**
	 * Return whether the given post is edited with this page builder.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return bool
	 */
	public function is_used_by( WP_Post $post ): bool {
		return 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ) || 'elementor_library' === $post->post_type;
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
				'post'   => $post->ID,
				'action' => 'elementor',
			),
			admin_url( 'post.php' )
		);
	}

	/**
	 * Enable the output buffer of WordPress for the page, if the URLs of external files must be replaced in it.
	 *
	 * Elementor disables it. This runs directly before the template is loaded: WordPress has already decided before how
	 * to load the styles of blocks, so nothing else changes.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @return void
	 */
	public function enable_output_buffer(): void {
		if ( Content_Urls::get_instance()->is_used() ) {
			add_filter( 'wp_should_output_buffer_template_for_enhancement', '__return_true', 100 );
		}
	}
}

// keep the name of this class before version 7.0.0 for other plugins.
if ( ! class_exists( 'ExternalFilesInMediaLibrary\ThirdParty\Elementor', false ) ) {
	class_alias( Elementor::class, 'ExternalFilesInMediaLibrary\ThirdParty\Elementor' );
}
