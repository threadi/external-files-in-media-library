<?php
/**
 * File to show the files, which are used in contents, as DataView.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Admin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\ExternalFiles\Content_Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Index;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Scan;
use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\ThirdParty\ThirdPartySupport;

/**
 * Object to show the files, which are used in contents, as DataView (WordPress 7.0 or newer).
 *
 * It is a view of the page Media > "Add External Files" without an own entry in the menu.
 *
 * @since 7.0.0 Available since 7.0.0.
 */
class Content_DataView {
	/**
	 * The handle of the script and the style.
	 */
	private const HANDLE = 'efml-content-files';

	/**
	 * The parameter in the URL, which shows this view.
	 */
	public const PARAMETER = 'efml_content_files';

	/**
	 * The name of the settings of the view in the preferences, which WordPress saves for each user.
	 */
	private const PREFERENCES_NAME = 'content_files_view';

	/**
	 * Instance of actual object.
	 *
	 * @var ?Content_DataView
	 */
	private static ?Content_DataView $instance = null;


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
	 * @return Content_DataView
	 */
	public static function get_instance(): Content_DataView {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Return whether the DataView is usable: it needs the components of WordPress 7.0 and our built script.
	 *
	 * @return bool
	 */
	public function is_usable(): bool {
		return version_compare( get_bloginfo( 'version' ), '7.0', '>=' ) && file_exists( $this->get_asset_path() );
	}

	/**
	 * Return whether the DataView is usable for the actual user.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return Content_Files::get_instance()->is_allowed() && $this->is_usable();
	}

	/**
	 * Return whether this view is requested.
	 *
	 * @return bool
	 */
	public function is_requested(): bool {
		return isset( $_GET[ self::PARAMETER ] ) && $this->is_available(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Return the URL of this view.
	 *
	 * @return string
	 */
	public function get_url(): string {
		return add_query_arg( array( self::PARAMETER => 1 ), Directory_Listing::get_instance()->get_view_directory_url( false ) );
	}

	/**
	 * Return the path of the file with the dependencies and the version of the script.
	 *
	 * @return string
	 */
	private function get_asset_path(): string {
		return Helper::get_plugin_path() . 'js/content-files/content-files.asset.php';
	}

	/**
	 * Add the script and the styles.
	 *
	 * @return void
	 */
	public function add_scripts(): void {
		$asset = require $this->get_asset_path();
		wp_enqueue_script(
			self::HANDLE,
			Helper::get_plugin_url() . 'js/content-files/content-files.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
		wp_enqueue_style(
			self::HANDLE,
			Helper::get_plugin_url() . 'js/content-files/content-files.css',
			array( 'wp-components' ),
			$asset['version']
		);
		wp_style_add_data( self::HANDLE, 'rtl', 'replace' );

		// add the configuration.
		wp_add_inline_script( self::HANDLE, 'window.efmlContentFiles = ' . Helper::get_json( $this->get_configuration(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );

		// add the translations of the texts of DataViews, see Services_DataView.
		$translations = load_script_textdomain( 'wp-media-utils' );
		if ( is_string( $translations ) && '' !== $translations ) {
			wp_add_inline_script( self::HANDLE, '( function( translations ) { wp.i18n.setLocaleData( translations.locale_data.messages ); } )( ' . $translations . ' );', 'before' );
		}
	}

	/**
	 * Show the page.
	 *
	 * @return void
	 */
	public function render(): void {
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php echo esc_html__( 'Files in your contents', 'external-files-in-media-library' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( Directory_Listing::get_instance()->get_view_directory_url( false ) ); ?>"><?php echo esc_html__( 'Add External Files', 'external-files-in-media-library' ); ?></a>
			<hr class="wp-header-end">
			<div id="efml-content-files"></div>
		</div>
		<?php
	}

	/**
	 * Return the configuration for the script.
	 *
	 * @return array<string,mixed>
	 */
	public function get_configuration(): array {
		// get the names of the used editors and post types for the filters.
		$page_builders = ThirdPartySupport::get_instance()->get_page_builders();
		$builders      = array();
		foreach ( Content_Index::get_instance()->get_used_builders() as $name ) {
			$builders[ $name ] = isset( $page_builders[ $name ] ) ? $page_builders[ $name ]->get_label() : $name;
		}
		$post_types = array();
		foreach ( Content_Index::get_instance()->get_used_post_types() as $name ) {
			$object              = get_post_type_object( $name );
			$post_types[ $name ] = is_null( $object ) ? $name : (string) $object->labels->name;
		}

		// return the configuration.
		$files = Content_Files::get_instance();
		return array(
			'preferences' => array( Services_DataView::PREFERENCES_SCOPE, self::PREFERENCES_NAME ),
			'scan'        => $files->get_scan_state(),
			'hasResult'   => Content_Scan::get_instance()->has_result(),
			'external'    => array( Content_Index::CASE_EXTERNAL, Content_Index::CASE_KNOWN ),
			'cases'       => $this->get_elements( $files->get_case_labels() ),
			'statuses'    => $this->get_elements( $files->get_status_labels() ),
			'builders'    => $this->get_elements( $builders ),
			'postTypes'   => $this->get_elements( $post_types ),
			'actions'     => $this->get_elements( $files->get_action_labels() ),
			'exportHint'  => Export::get_instance()->is_enabled() ? '' : __( 'Files of your media library could be offloaded here, if you enable the export for an external source.', 'external-files-in-media-library' ),
			'texts'       => array(
				'again'         => __( 'Search again', 'external-files-in-media-library' ),
				'builder'       => __( 'Editor', 'external-files-in-media-library' ),
				'cancel'        => __( 'Cancel', 'external-files-in-media-library' ),
				'case'          => __( 'Location', 'external-files-in-media-library' ),
				'empty'         => __( 'No files found. Change the filters to see e.g. the files of your media library.', 'external-files-in-media-library' ),
				'error'         => __( 'The request failed. Please try again.', 'external-files-in-media-library' ),
				'file'          => __( 'File', 'external-files-in-media-library' ),
				/* translators: %1$d will be replaced by a number. */
				'hidden'        => __( '%1$d further contents, which you could not edit', 'external-files-in-media-library' ),
				'import_button' => __( 'Add to media library', 'external-files-in-media-library' ),
				'import_text'   => __( 'The files are added to your media library and delivered via your website from now on. Your contents are not changed: only the URLs in the output are replaced.', 'external-files-in-media-library' ),
				'import_legal'  => __( 'Your website then delivers copies of these files. Make sure that you are allowed to use them.', 'external-files-in-media-library' ),
				'intro'         => __( 'Find files, which are embedded in your contents by their URL and are therefore loaded directly from other servers. Decide for each file, whether it should be delivered via your media library.', 'external-files-in-media-library' ),
				'intro_search'  => __( 'The search reads your posts, pages, templates, widgets and the data of page builders. It does not change anything and runs in the background.', 'external-files-in-media-library' ),
				'load_preview'  => __( 'Load preview', 'external-files-in-media-library' ),
				'load_title'    => __( 'Load preview from the other server', 'external-files-in-media-library' ),
				/* translators: %1$s will be replaced by date and time. */
				'last'          => __( 'Last search: %1$s. Changed contents are checked automatically.', 'external-files-in-media-library' ),
				'more'          => __( 'Show all', 'external-files-in-media-library' ),
				'post_type'     => __( 'Content type', 'external-files-in-media-library' ),
				'preview'       => __( 'Preview', 'external-files-in-media-library' ),
				/* translators: %1$d and %2$d will be replaced by numbers. */
				'progress'      => __( '%1$d of %2$d files processed', 'external-files-in-media-library' ),
				'running'       => __( 'Searching in your contents …', 'external-files-in-media-library' ),
				/* translators: %1$d and %2$d will be replaced by numbers. */
				'scanned'       => __( '%1$d of %2$d contents checked', 'external-files-in-media-library' ),
				'search'        => __( 'Search URLs', 'external-files-in-media-library' ),
				'start'         => __( 'Search in contents', 'external-files-in-media-library' ),
				'status'        => __( 'Status', 'external-files-in-media-library' ),
				'success'       => __( 'Done.', 'external-files-in-media-library' ),
				'used_in'       => __( 'Used in', 'external-files-in-media-library' ),
			),
		);
	}

	/**
	 * Return a list of labels in the format of DataViews.
	 *
	 * @param array<string,string> $labels The labels with their names.
	 *
	 * @return array<int,array{value:string,label:string}>
	 */
	private function get_elements( array $labels ): array {
		$elements = array();
		foreach ( $labels as $value => $label ) {
			$elements[] = array(
				'value' => (string) $value,
				'label' => $label,
			);
		}
		return $elements;
	}
}
