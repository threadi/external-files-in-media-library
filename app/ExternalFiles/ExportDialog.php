<?php
/**
 * File to handle the dialog, which configures the export for a single external source.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Init;
use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Request;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use ExternalFilesInMediaLibrary\Services\Service_Base;
use WP_Term;

/**
 * Object to handle the dialog, which configures the export for a single external source
 */
class ExportDialog {
	/**
	 * Instance of actual object.
	 *
	 * @var ?ExportDialog
	 */
	private static ?ExportDialog $instance = null;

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
	 * @return ExportDialog
	 */
	public static function get_instance(): ExportDialog {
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
		add_action( 'wp_ajax_efml_get_export_config_dialog', array( $this, 'get_dialog' ) );
		add_action( 'wp_ajax_efml_save_export_config', array( $this, 'save_via_ajax' ) );
	}

	/**
	 * Return list of enabled extensions from settings.
	 *
	 * @return array<int,string>
	 */
	public function get_enabled_extensions(): array {
		// get the value of the setting.
		$setting = get_option( 'eml_export_extensions', array() );

		// if it is not an array, return an empty one.
		if ( ! is_array( $setting ) ) {
			return array();
		}

		// return the setting.
		return $setting;
	}

	/**
	 * Return list of names of the default extensions for the export dialog.
	 *
	 * @return array<int,string>
	 */
	public function get_default_extensions(): array {
		$list = array();

		/**
		 * Filter the list of default extensions.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param array<int,string> $list List of names of the default extensions.
		 */
		return apply_filters( 'efml_export_dialog_extensions_default', $list );
	}

	/**
	 * Return the export configuration dialog for a given source term.
	 *
	 * @return void
	 */
	public function get_dialog(): void {
		// check nonce.
		check_ajax_referer( 'efml-export-config-nonce', 'nonce' );

		// create the dialog for failures.
		$dialog = array(
			'className' => 'efml',
			'title'     => __( 'Configuration could not be loaded', 'external-files-in-media-library' ),
			'texts'     => array(
				'<p><strong>' . __( 'The export configuration for this target could not be loaded.', 'external-files-in-media-library' ) . '</strong></p>',
				'<p>' . __( 'Check the permissions in the plugin settings.', 'external-files-in-media-library' ) . '</p>',
			),
			'buttons'   => array(
				array(
					'action'  => 'closeDialog();',
					'variant' => 'primary',
					'text'    => __( 'OK', 'external-files-in-media-library' ),
				),
			),
		);

		// bail if capability is not set (the user must be allowed to manage external sources and to use the export).
		if ( ! current_user_can( Init::get_instance()->get_capabilities()['manage_terms'] ) || ! current_user_can( 'efml_cap_tools_export' ) ) {
			wp_send_json( array( 'detail' => $dialog ) );
		}

		// get term ID from request.
		$term_id = absint( Request::get( INPUT_POST, 'term_id', FILTER_SANITIZE_NUMBER_INT ) );

		// bail if no term ID is given.
		if ( 0 === $term_id ) {
			$dialog['texts'][] = '<p>' . __( 'No target specified.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( array( 'detail' => $dialog ) );
		}

		// get the term.
		$term = get_term_by( 'term_id', $term_id, Taxonomy::get_instance()->get_name() );

		// bail if no term could be found or the actual user is not allowed to use this external source.
		if ( ! $term instanceof WP_Term || ! Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term_id ) ) {
			$dialog['texts'][] = '<p>' . __( 'No target specified.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( array( 'detail' => $dialog ) );
		}

		// get the listings object.
		$listing_obj = Export::get_instance()->get_service_object_by_type( (string) get_term_meta( $term_id, 'type', true ) );

		// bail if no object could be found.
		if ( ! $listing_obj instanceof Service_Base ) {
			$dialog['texts'][] = '<p><strong>' . __( 'Export to this external source is not supported.', 'external-files-in-media-library' ) . '</strong></p>';
			wp_send_json( array( 'detail' => $dialog ) );
		}

		// bail if no object could be found.
		if ( ! $listing_obj->get_export_object() instanceof Export_Base ) {
			/* translators: %1$s will be replaced by a title. */
			$dialog['texts'][] = '<p><strong>' . sprintf( __( 'Export to %1$s is not supported.', 'external-files-in-media-library' ), $listing_obj->get_label() ) . '</strong></p>';
			wp_send_json( array( 'detail' => $dialog ) );
		}

		// get actual state.
		$enabled = absint( get_term_meta( $term_id, 'efml_export', true ) );

		// get URL.
		$url = get_term_meta( $term_id, 'efml_export_url', true );

		// Create the form:
		// -> first the state.
		$form = '<div><label for="enable">' . __( 'Enable:', 'external-files-in-media-library' ) . '</label><input type="checkbox" name="enable" id="enable" value="1"' . ( $enabled > 0 ? ' checked="checked"' : '' ) . '></div>';

		// -> marker for main export source, if user has the capability for it.
		if ( current_user_can( 'efml_cap_tools_export' ) ) { // @phpstan-ignore if.alwaysTrue
			/* translators: %1$s will be replaced by a URL. */
			$description = sprintf( __( 'Manage this setting <a href="%1$s">here</a>.', 'external-files-in-media-library' ), Settings::get_instance()->get_url( 'eml_export' ) );
			$form       .= '<div><label for="main_export">' . __( 'Main export:', 'external-files-in-media-library' ) . '</label><input type="checkbox" name="main_export" id="main_export" value="1"' . ( absint( get_option( 'eml_export_main_source' ) ) === $term_id ? ' checked="checked"' : '' ) . '> ' . $description . '</div>';
		}

		// -> then the URL, if required.
		if ( $listing_obj->get_export_object()->is_url_required() ) {
			$form .= '<div><label for="url">' . __( 'URL:', 'external-files-in-media-library' ) . '</label><input type="url" placeholder="https://example.com" name="url" id="url" value="' . esc_url( $url ) . '">' . __( 'This must be the URL where files uploaded to this external source are available.', 'external-files-in-media-library' ) . '</div>';
		}

		// -> the option to prevent direct access at the source (saved as private files), if supported by the service.
		if ( $listing_obj->get_export_object()->supports_private_files() ) {
			$private = absint( get_term_meta( $term_id, 'efml_export_private', true ) );
			$form   .= '<div><label for="private">' . __( 'Prevent direct access at the source:', 'external-files-in-media-library' ) . '</label><input type="checkbox" name="private" id="private" value="1"' . ( $private > 0 ? ' checked="checked"' : '' ) . '> ' . __( 'Files could not be loaded directly from this external source, only via the URL of your website. Your website decides who may load them there, e.g. WooCommerce for downloads of products. Without such rules everyone who knows the URL could load them. Your website delivers them from its cache, if the proxy is enabled for the file type, or via a redirect to a link with limited validity. Applies to newly exported files.', 'external-files-in-media-library' ) . '</div>';
		}

		// -> the term ID.
		$form .= '<input type="hidden" name="term_id" value="' . $term_id . '">';

		// create the dialog for sync config.
		$dialog = array(
			'className' => 'efml efml-export-config',
			/* translators: %1$s will be replaced by a name. */
			'title'     => sprintf( __( 'Export settings for %1$s', 'external-files-in-media-library' ), $term->name ),
			'texts'     => array(
				'<p><strong>' . __( 'Configure this external source as the destination for files newly added to the media library.', 'external-files-in-media-library' ) . '</strong> ' . __( 'This allows you to use this external directory to store all your files.', 'external-files-in-media-library' ) . '</p>',
				$form,
			),
			'buttons'   => array(
				array(
					'action'  => 'efml_export_save_config(' . $term_id . ');',
					'variant' => 'primary',
					'text'    => __( 'Save', 'external-files-in-media-library' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'secondary',
					'text'    => __( 'Cancel', 'external-files-in-media-library' ),
				),
			),
		);

		/**
		 * Filter the dialog to configure an export.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param array<string,mixed> $dialog The dialog.
		 * @param int $term_id The term ID.
		 */
		$dialog = apply_filters( 'efml_export_config_dialog', $dialog, $term_id );

		// send the dialog.
		wp_send_json( array( 'detail' => $dialog ) );
	}

	/**
	 * Save the export settings.
	 *
	 * @return void
	 */
	public function save_via_ajax(): void {
		// check nonce.
		check_ajax_referer( 'efml-export-save-config-nonce', 'nonce' );

		// create the dialog for any failures.
		$dialog = array(
			'className' => 'efml',
			'title'     => __( 'Configuration could not be saved', 'external-files-in-media-library' ),
			'texts'     => array(
				'<p><strong>' . __( 'The export configuration for this target could not be saved.', 'external-files-in-media-library' ) . '</strong></p>',
			),
			'buttons'   => array(
				array(
					'action'  => 'closeDialog();',
					'variant' => 'primary',
					'text'    => __( 'OK', 'external-files-in-media-library' ),
				),
			),
		);

		// bail if capability is not set (the user must be allowed to manage external sources and to use the export).
		if ( ! current_user_can( Init::get_instance()->get_capabilities()['manage_terms'] ) || ! current_user_can( 'efml_cap_tools_export' ) ) {
			$dialog['texts'][] = '<p>' . __( 'Check the permissions in the plugin settings.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( array( 'detail' => $dialog ) );
		}

		// get term ID from request.
		$term_id = absint( Request::get( INPUT_POST, 'term_id', FILTER_SANITIZE_NUMBER_INT ) );

		// bail if no term ID is given or the actual user is not allowed to use this external source.
		if ( 0 === $term_id || ! Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term_id ) ) {
			$dialog['texts'][] = '<p>' . __( 'No target specified.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( array( 'detail' => $dialog ) );
		}

		// get the listings object.
		$listing_obj = Export::get_instance()->get_service_object_by_type( (string) get_term_meta( $term_id, 'type', true ) );

		// bail if no object could be found.
		if ( ! $listing_obj instanceof Service_Base ) {
			$dialog['texts'][] = '<p><strong>' . __( 'Export to this external source is not supported.', 'external-files-in-media-library' ) . '</strong></p>';
			wp_send_json( array( 'detail' => $dialog ) );
		}

		// bail if no object could be found.
		if ( ! $listing_obj->get_export_object() instanceof Export_Base ) {
			/* translators: %1$s will be replaced by a title. */
			$dialog['texts'][] = '<p><strong>' . sprintf( __( 'Export to %1$s is not supported.', 'external-files-in-media-library' ), $listing_obj->get_label() ) . '</strong></p>';
			wp_send_json( array( 'detail' => $dialog ) );
		}

		// get the URL, if required.
		if ( $listing_obj->get_export_object()->is_url_required() ) {
			$url = Request::get( INPUT_POST, 'url', FILTER_SANITIZE_URL );

			// check the URL.
			$error = $this->check_url( is_string( $url ) ? $url : '' );

			// bail if the URL could not be used.
			if ( '' !== $error ) {
				$dialog['texts'][] = '<p>' . $error . '</p>';
				wp_send_json( array( 'detail' => $dialog ) );
			}

			// save URL.
			update_term_meta( $term_id, 'efml_export_url', $url );
		}

		// save the option to save files privately, if supported by the service.
		if ( $listing_obj->get_export_object()->supports_private_files() ) {
			$private = absint( Request::get( INPUT_POST, 'private', FILTER_SANITIZE_NUMBER_INT ) );
			if ( 1 === $private ) {
				update_term_meta( $term_id, 'efml_export_private', 1 );
			} else {
				delete_term_meta( $term_id, 'efml_export_private' );
			}
		}

		// get the state.
		$enabled = absint( Request::get( INPUT_POST, 'enable', FILTER_SANITIZE_NUMBER_INT ) );

		// enable the export state for this term.
		Export::get_instance()->set_state_for_term( $term_id, $enabled );

		// get the "main_export" marker.
		$main_export = absint( Request::get( INPUT_POST, 'main_export', FILTER_SANITIZE_NUMBER_INT ) );

		// if this export is enabled, and the main export is set, set this export as main export.
		if ( 1 === $enabled && 1 === $main_export ) {
			update_option( 'eml_export_main_source', $term_id );
		}

		/**
		 * Run additional tasks after saving an export dialog.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param int $term_id The used term ID.
		 */
		do_action( 'efml_export_save_config', $term_id );

		// create the dialog.
		$dialog = array(
			'className' => 'efml efml-export-config',
			'title'     => __( 'Configuration saved', 'external-files-in-media-library' ),
			'texts'     => array(
				'<p><strong>' . __( 'The configuration has been saved successfully.', 'external-files-in-media-library' ) . '</strong></p>',
			),
			'buttons'   => array(
				array(
					'action'  => 'location.reload();',
					'variant' => 'primary',
					'text'    => __( 'OK', 'external-files-in-media-library' ),
				),
			),
		);

		// show hint if enabled.
		if ( $enabled ) {
			$dialog['texts'][] = '<p>' . __( 'As soon as you upload new files to your media library, they will be stored in this external storage.', 'external-files-in-media-library' ) . '</p>';
		}

		/**
		 * Filter the dialog after saving an updated export configuration.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param array $dialog The dialog.
		 * @param int $term_id The term ID.
		 */
		$dialog = apply_filters( 'efml_export_save_config_dialog', $dialog, $term_id );

		// send the dialog.
		wp_send_json( array( 'detail' => $dialog ) );
	}

	/**
	 * Check the given URL for exported files and return an error text, if it could not be used.
	 *
	 * Returns an empty string, if the URL could be used.
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @param string $url The URL.
	 *
	 * @return string
	 */
	public function check_url( string $url ): string {
		// bail if URL is not given.
		if ( empty( $url ) ) {
			return __( 'No URL specified.', 'external-files-in-media-library' );
		}

		// bail if given URL is not valid.
		if ( ! wp_http_validate_url( $url ) ) {
			return __( 'Given URL cannot be used.', 'external-files-in-media-library' );
		}

		// send a test request to this URL.
		$response = wp_safe_remote_head( $url );

		// bail on any error.
		if ( is_wp_error( $response ) ) {
			// log this event.
			Log::get_instance()->create( __( 'Given URL could not be reached! Error:', 'external-files-in-media-library' ) . '<em>' . wp_json_encode( $response ) . '</em>', $url, 'error' );

			// return the error.
			return __( 'Given URL could not be reached!', 'external-files-in-media-library' );
		}

		// get the HTTP status for this URL.
		$response_code = wp_remote_retrieve_response_code( $response );

		// check the HTTP status, should be 200, 403 or 404.
		$result = in_array( $response_code, array( 200, 403, 404 ), true );

		/**
		 * Filter the possible HTTP states for export URLs during export configuration.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 *
		 * @param bool   $result The check result.
		 * @param string $url    The given URL.
		 */
		if ( ! apply_filters( 'efml_export_configuration_url_state', $result, $url ) ) {
			// log this event.
			Log::get_instance()->create( __( 'Given URL is returning a not allowed HTTP state:', 'external-files-in-media-library' ) . ' <code>' . $response_code . '</code>', $url, 'info' );

			// return the error.
			return __( 'Given URL is returning a not allowed HTTP state!', 'external-files-in-media-library' );
		}

		// the URL could be used.
		return '';
	}
}
