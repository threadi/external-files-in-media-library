<?php
/**
 * This file controls the option to install a plugin from an external source via media library.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles\Extensions;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easySettingsForWordPress\Fields\Checkbox;
use easySettingsForWordPress\Section;
use ExternalFilesInMediaLibrary\ExternalFiles\Extension_Base;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocol_Base;
use ExternalFilesInMediaLibrary\Plugin\Admin\Upgrader_Skin;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Request;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use WP_Post;
use WP_Upgrader;
use ZipArchive;

/**
 * Object to install a plugin from an external source via media library.
 */
class Plugin_Installation extends Extension_Base {
	/**
	 * The internal extension name.
	 *
	 * @var string
	 */
	protected string $name = 'plugin_installation';

	/**
	 * The extension types.
	 *
	 * @var array<int,string>
	 */
	protected array $extension_types = array( 'advanced' );

	/**
	 * Instance of actual object.
	 *
	 * @var Plugin_Installation|null
	 */
	private static ?Plugin_Installation $instance = null;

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
	 * @return Plugin_Installation
	 */
	public static function get_instance(): Plugin_Installation {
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
		// use hooks.
		add_action( 'init', array( $this, 'add_settings' ), 20 );
		add_filter( 'media_row_actions', array( $this, 'change_media_row_actions' ), 20, 2 );

		// add actions.
		add_action( 'admin_action_efml_install_plugin', array( $this, 'install_plugin_by_request' ) );
	}

	/**
	 * Return the object title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Plugin Installation', 'external-files-in-media-library' );
	}

	/**
	 * Add our custom settings for this plugin.
	 *
	 * @return void
	 */
	public function add_settings(): void {
		// get the settings object.
		$settings_obj = Settings::get_instance()->get_settings_obj();

		// get the files section in the advanced tab.
		$advanced_section = Settings::get_instance()->get_advanced_section( 'eml_advanced_files', 'settings_section_advanced_files' );

		// bail if section could not be loaded.
		if ( ! $advanced_section instanceof Section ) {
			return;
		}

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_plugin_installation' );
		$setting->set_section( $advanced_section );
		$setting->set_default( 0 );
		$field = new Checkbox( $settings_obj );
		$field->set_title( __( 'Allow installation of plugin from external sources', 'external-files-in-media-library' ) );
		$field->set_description( __( 'If enabled any user with the capability for it will be able to install WordPress plugins from external sources. These plugins must just be saved as ZIP.', 'external-files-in-media-library' ) );
		$setting->set_field( $field );
	}

	/**
	 * Change media row actions for URL-files: add export option for local files.
	 *
	 * @param array<string,string> $actions List of action.
	 * @param WP_Post              $post The Post.
	 *
	 * @return array<string,string>
	 */
	public function change_media_row_actions( array $actions, WP_Post $post ): array {
		// bail if cap is missing.
		if ( ! current_user_can( 'install_plugins' ) ) {
			return $actions;
		}

		// bail if the installation of plugins is not enabled.
		if ( 1 !== absint( get_option( 'eml_plugin_installation' ) ) ) {
			return $actions;
		}

		// bail if file is NOT an external file.
		if ( 0 === absint( get_post_meta( $post->ID, 'eml_exported_file', true ) ) ) {
			return $actions;
		}

		// bail if mime type is not a ZIP.
		if ( 'application/zip' !== get_post_mime_type( $post->ID ) ) {
			return $actions;
		}

		// create URL to export this file.
		$url = add_query_arg(
			array(
				'action' => 'efml_install_plugin',
				'post'   => $post->ID,
				'nonce'  => wp_create_nonce( 'efml-install-plugin' ),
			),
			get_admin_url() . 'admin.php'
		);

		// create the dialog.
		$dialog = array(
			'className' => 'efml',
			'title'     => __( 'Install WordPress plugin', 'external-files-in-media-library' ),
			'texts'     => array(
				'<p><strong>' . __( 'Are you sure you want to install this ZIP as WordPress plugin?', 'external-files-in-media-library' ) . '</strong></p>',
				'<p>' . __( 'It will only be installed. You can activate it after the installation yourself.', 'external-files-in-media-library' ) . '</p>',
			),
			'buttons'   => array(
				array(
					'action'  => 'location.href="' . $url . '";',
					'variant' => 'primary',
					'text'    => __( 'Yes', 'external-files-in-media-library' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'primary',
					'text'    => __( 'No', 'external-files-in-media-library' ),
				),
			),
		);

		// add the option.
		$actions['eml-install-plugin'] = '<a href="' . esc_url( $url ) . '" class="easy-dialog-for-wordpress" data-dialog="' . esc_attr( Helper::get_json( $dialog ) ) . '">' . __( 'Install plugin', 'external-files-in-media-library' ) . '</a>';

		// return the resulting list of actions.
		return $actions;
	}

	/**
	 * Install the plugin by request.
	 *
	 * @return void
	 */
	public function install_plugin_by_request(): void {
		// check nonce.
		check_admin_referer( 'efml-install-plugin', 'nonce' );

		// bail if cap is missing.
		if ( ! current_user_can( 'install_plugins' ) ) {
			$this->redirect_back();
		}

		// bail if the installation of plugins is not enabled.
		if ( 1 !== absint( get_option( 'eml_plugin_installation' ) ) ) {
			$this->redirect_back();
		}

		// get the attachment ID from request.
		$attachment_id = absint( Request::get( INPUT_GET, 'post', FILTER_SANITIZE_NUMBER_INT ) );

		// bail if no attachment ID is given.
		if ( 0 === $attachment_id ) {
			$this->redirect_back();
		}

		// bail if file is NOT an external file.
		if ( 0 === absint( get_post_meta( $attachment_id, 'eml_exported_file', true ) ) ) {
			$this->redirect_back();
		}

		// get the external file object for this file.
		$external_file_obj = Files::get_instance()->get_file( $attachment_id );

		// get the protocol handler of this file.
		$protocol_handler_obj = $external_file_obj->get_protocol_handler_obj();

		// bail if protocol handler could not be loaded.
		if ( ! $protocol_handler_obj instanceof Protocol_Base ) {
			$this->redirect_back();
		}

		// get the file for local installation.
		$file = $protocol_handler_obj->get_temp_file( $external_file_obj->get_url( true ), Helper::get_wp_filesystem() );

		// bail if file could not be loaded.
		if ( ! is_string( $file ) ) {
			$this->redirect_back();
		}

		// get the slug of the plugin in this ZIP.
		$slug = $this->get_slug_from_zip( $file );

		// bail if slug could not be loaded or is not usable as a single directory name.
		// This prevents the usage of the plugin directory itself (or any path in it) as target.
		if ( empty( $slug ) || in_array( $slug, array( '.', '..' ), true ) || 1 !== preg_match( '/^[A-Za-z0-9._-]+$/', $slug ) ) {
			$this->delete_temp_file( $file );
			$this->redirect_back();
		}

		// bail if this plugin is already installed.
		if ( Helper::is_plugin_installed( $slug ) ) {
			$this->delete_temp_file( $file );
			$this->redirect_back();
		}

		// unpack this package in the plugin directory. We never clear the destination here,
		// as the target must not exist at this point.
		include_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		$upgrader = new WP_Upgrader( new Upgrader_Skin() );
		$upgrader->init();
		$install_result = $upgrader->run(
			array(
				'package'                     => $file,
				'destination'                 => WP_PLUGIN_DIR . '/' . $slug,
				'clear_destination'           => false,
				'abort_if_destination_exists' => true,
			)
		);

		// remove the temporary file.
		$this->delete_temp_file( $file );

		// bail if the unpacking was not successfully.
		if ( is_wp_error( $install_result ) || false === $install_result ) {
			$this->redirect_back();
		}

		// forward user to the plugin list and filter for the slug.
		$url = add_query_arg(
			array(
				's'             => $slug,
				'plugin_status' => 'all',
			),
			get_admin_url() . 'plugins.php'
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Return the slug of the plugin in the given ZIP: the directory with the readme.txt, which is nearest to the root.
	 *
	 * The list of files of our ZIP service could not be used for this, as it contains only files, which could be imported
	 * in the media library (this is not the case for .txt files).
	 *
	 * @param string $file The absolute path of the local ZIP file.
	 *
	 * @return string The slug or an empty string, if there is no readme.txt.
	 */
	private function get_slug_from_zip( string $file ): string {
		// bail if ZIP files are not supported or if this is none.
		if ( ! class_exists( 'ZipArchive' ) ) {
			return '';
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $file, ZipArchive::RDONLY ) ) {
			return '';
		}

		// check the files.
		$slug       = '';
		$depth      = PHP_INT_MAX;
		$file_count = $zip->count();
		for ( $i = 0; $i < $file_count; $i++ ) {
			$name = (string) $zip->getNameIndex( $i );

			// bail if this is not the readme.txt.
			if ( 'readme.txt' !== basename( $name ) ) {
				continue;
			}

			// use the readme.txt which is nearest to the root of the ZIP.
			$directory       = dirname( $name );
			$directory_depth = substr_count( $directory, '/' );
			if ( $directory_depth < $depth ) {
				$slug  = $directory;
				$depth = $directory_depth;
			}
		}
		$zip->close();

		// return the slug.
		return $slug;
	}

	/**
	 * Delete the given temporary file, but only if it is really located in the temp directory.
	 *
	 * @param string $file The absolute path.
	 *
	 * @return void
	 */
	private function delete_temp_file( string $file ): void {
		if ( str_starts_with( wp_normalize_path( $file ), wp_normalize_path( get_temp_dir() ) ) ) {
			wp_delete_file( $file );
		}
	}

	/**
	 * Redirect the user back to the page he came from and end the request.
	 *
	 * @return never
	 */
	private function redirect_back(): never {
		// get the referer and use the media library as fallback.
		$referer = wp_get_referer();
		if ( ! is_string( $referer ) || empty( $referer ) ) {
			$referer = get_admin_url() . 'upload.php';
		}

		// redirect the user and stop here.
		wp_safe_redirect( $referer );
		exit;
	}
}
