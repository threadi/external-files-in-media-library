<?php
/**
 * This file contains an object, which handles the admin tasks of this plugin.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Admin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Forms;
use ExternalFilesInMediaLibrary\ExternalFiles\Tables;
use ExternalFilesInMediaLibrary\Plugin\CapabilitySets;
use ExternalFilesInMediaLibrary\Plugin\Dashboard;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Intro;
use ExternalFilesInMediaLibrary\Plugin\Languages;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Configurations;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use WP_Error;
use WP_Screen;
use ExternalFilesInMediaLibrary\Plugin\Request;

/**
 * Initialize the admin tasks for this plugin.
 */
class Admin {

	/**
	 * Instance of actual object.
	 *
	 * @var ?Admin
	 */
	private static ?Admin $instance = null;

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
	 * @return Admin
	 */
	public static function get_instance(): Admin {
		if ( is_null( self::$instance ) ) {
			self::$instance = new static();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		// initialize the backend forms for external files.
		Forms::get_instance()->init();

		// initialize the table extensions.
		Tables::get_instance()->init();

		// initialize the files object.
		Files::get_instance()->init();

		// initialize the help system.
		Help_System::get_instance()->init();

		// initialize the directory listing support.
		Directory_Listing::get_instance()->init();

		// initialize the intro.
		Intro::get_instance()->init();

		// initialize the additional plugins support.
		Plugins::get_instance()->init();

		// initialize the capability sets.
		CapabilitySets::get_instance()->init();

		// initialize the modes.
		Configurations::get_instance()->init();

		// initialize the site health object.
		Site_Health::get_instance()->init();

		// initialize the widget in the dashboard.
		Dashboard::get_instance()->init();

		// add admin hooks.
		add_action( 'admin_enqueue_scripts', array( $this, 'add_dialog_scripts_where_needed' ) );
		add_action( 'admin_init', array( $this, 'trigger_mime_warning' ) );
		add_action( 'admin_init', array( $this, 'check_php' ) );
		add_action( 'admin_init', array( $this, 'check_gprd' ) );
		add_action( 'admin_init', array( $this, 'check_fs_method' ) );
		add_filter( 'admin_body_class', array( $this, 'add_hide_review_hint' ) );
		add_action( 'admin_action_eml_empty_log', array( $this, 'empty_log' ) );
		add_action( 'admin_action_eml_log_delete_entry', array( $this, 'delete_log_entry' ) );
		add_action( 'admin_action_efml_log_export_csv', array( $this, 'export_log_csv' ) );
		add_action( 'admin_action_efml_hide_welcome', array( $this, 'hide_welcome_by_request' ) );
		add_filter( 'transient_eml_welcome', array( $this, 'refresh_welcome_nonce' ) );
		add_action( 'init', array( $this, 'configure_transients' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'add_styles_and_js_admin' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'add_scripts_for_hints' ) );
		add_action( 'admin_notices', array( $this, 'add_scripts_for_hints' ), 1 );
		add_action( 'admin_init', array( $this, 'get_settings_errors' ), 20 );

		// misc.
		add_filter( 'plugin_action_links_' . plugin_basename( EFML_PLUGIN ), array( $this, 'add_setting_link' ) );
		add_filter( 'plugin_row_meta', array( $this, 'add_row_meta_links' ), 10, 2 );
		add_filter( 'admin_footer_text', array( $this, 'show_plugin_hint_in_footer' ) );
		add_action( 'efml_directory_listing_added', array( $this, 'mark_directory_listing_as_used' ) );
		add_action( 'delete_' . Taxonomy::get_instance()->get_name(), array( $this, 'check_if_directory_listing_is_used' ) );
		add_action( 'admin_action_efml_download_key', array( $this, 'export_installation_key' ) );
		// log the errors of the crypt library: its hook is named by the slug of the crypt object, which is derived
		// from the directory of the plugin (e.g. different for a renamed directory or outside the plugin directory).
		add_action( dirname( plugin_basename( EFML_PLUGIN ) ) . '_crypt_error', array( $this, 'save_crypt_error' ), 10, 3 );

		// register our own importer in the backend.
		add_action( 'admin_init', array( $this, 'add_importer' ) );
		add_action( 'load-importer-efml-importer', array( $this, 'forward_importer_to_settings' ) );
	}

	/**
	 * Checks on each admin-initialization.
	 *
	 * @return void
	 */
	public function trigger_mime_warning(): void {
		// bail if mime types are allowed.
		if ( ! empty( Helper::get_allowed_mime_types() ) ) {
			return;
		}

		// trigger warning as no mime types are allowed.
		$transients_obj = Transients::get_instance();
		$transient_obj  = $transients_obj->add();
		$transient_obj->set_dismissible_days( 14 );
		$transient_obj->set_name( 'eml_missing_mime_types' );
		/* translators: %1$s will be replaced by the URL for the plugin configuration. */
		$transient_obj->set_message( sprintf( __( '<strong>External files could not be used as no mime-types are allowed.</strong> Go to <a href="%1$s">Settings</a> to choose mime-types you want to use.', 'external-files-in-media-library' ), esc_url( Settings::get_instance()->get_setting_url( 'eml_allowed_mime_types', 'eml_general' ) ) ) );
		$transient_obj->set_type( 'error' );
		$transient_obj->save();
	}

	/**
	 * Return the hooks of the pages in the backend, which show the forms, lists and settings of this plugin.
	 *
	 * @return array<int,string>
	 */
	public function get_plugin_page_hooks(): array {
		return array( 'plugins_page_efml_service_plugins', 'upload.php', 'media-new.php', 'edit-tags.php', 'post.php', 'settings_page_eml_settings', 'options-general.php', 'media_page_efml_local_directories', 'term.php', 'profile.php', 'site-health.php' );
	}

	/**
	 * Return whether the given hook is one of a page in the backend, which shows the forms, lists and settings of
	 * this plugin.
	 *
	 * @param string $hook The hook of the page.
	 *
	 * @return bool
	 */
	public function is_plugin_page( string $hook ): bool {
		// the list and the edit page of terms are only used for the external sources of this plugin.
		if ( in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) ) {
			return $this->is_external_sources_page();
		}

		return in_array( $hook, $this->get_plugin_page_hooks(), true );
	}

	/**
	 * Return whether the actual page shows the list or the edit page of the external sources.
	 *
	 * The hooks "edit-tags.php" and "term.php" are used for all taxonomies (e.g. categories of posts).
	 *
	 * @return bool
	 */
	public function is_external_sources_page(): bool {
		// get the actual screen.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		// bail if no screen is set.
		if ( ! $screen instanceof WP_Screen ) {
			return false;
		}

		// return whether it shows the taxonomy of the external sources.
		return in_array( $screen->base, array( 'edit-tags', 'term' ), true ) && Taxonomy::get_instance()->get_name() === $screen->taxonomy;
	}

	/**
	 * Return the hints of this plugin, which are shown to the actual user on the actual page.
	 *
	 * @return array<int|string,mixed>
	 */
	private function get_visible_hints(): array {
		// bail if the user does not see the hints.
		if ( ! current_user_can( $this->get_capability_for_hints() ) ) {
			return array();
		}

		// return the hints with a text, which are not dismissed.
		return Transients::get_instance()->get_transients( true );
	}

	/**
	 * Return whether a visible hint of this plugin uses a dialog (e.g. the migration of Exmage).
	 *
	 * @return bool
	 */
	private function has_visible_hint_with_dialog(): bool {
		foreach ( $this->get_visible_hints() as $transient_obj ) {
			if ( is_object( $transient_obj ) && method_exists( $transient_obj, 'get_message' ) && str_contains( (string) $transient_obj->get_message(), 'easy-dialog-for-wordpress' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Add the scripts and styles for the dialogs on the pages of this plugin.
	 *
	 * Other places add them via add_dialog_scripts(), if they use a dialog: e.g. hints of this plugin and the dialog
	 * before the deactivation in the list of plugins.
	 *
	 * @param string $hook The hook of the actual page.
	 *
	 * @return void
	 */
	public function add_dialog_scripts_where_needed( string $hook ): void {
		// bail if this is not a page of this plugin.
		if ( ! $this->is_plugin_page( $hook ) ) {
			return;
		}

		// add them.
		$this->add_dialog_scripts();
	}

	/**
	 * Add the scripts and styles for the hints of this plugin, if hints are shown on the actual page.
	 *
	 * Runs before the output of the page and again before the output of the hints, if a hint has been added in
	 * between. Scripts and styles, which are added then, are output in the footer.
	 *
	 * @return void
	 */
	public function add_scripts_for_hints(): void {
		// bail if no hints are shown.
		if ( empty( $this->get_visible_hints() ) ) {
			return;
		}

		// add the scripts of the library for the hints (e.g. to dismiss them).
		Transients::get_instance()->add_scripts();

		// add our styles for the hints.
		$this->add_public_styles();

		// add the scripts for dialogs, if a hint uses one.
		if ( $this->has_visible_hint_with_dialog() ) {
			$this->add_dialog_scripts();
		}
	}

	/**
	 * Add Easy Dialog for WP scripts in wp-admin.
	 *
	 * Could also be used during the output of the page: the scripts and styles are then added in the footer.
	 *
	 * @return void
	 */
	public function add_dialog_scripts(): void {
		// bail if they are added already.
		if ( wp_script_is( 'easy-dialog-for-wordpress', 'enqueued' ) ) {
			return;
		}

		// define paths: adjust if necessary.
		$path = trailingslashit( plugin_dir_path( EFML_PLUGIN ) ) . 'vendor/threadi/easy-dialog-for-wordpress/';
		$url  = trailingslashit( plugin_dir_url( EFML_PLUGIN ) ) . 'vendor/threadi/easy-dialog-for-wordpress/';

		// get WP_Filesystem.
		$wp_filesystem = Helper::get_wp_filesystem();

		// bail if path does not exist.
		if ( ! $wp_filesystem->exists( $path ) ) {
			return;
		}

		// embed the dialog-components JS-script.
		$script_asset_path = $path . 'build/index.asset.php';

		// bail if file does not exist.
		if ( ! $wp_filesystem->exists( $script_asset_path ) ) {
			return;
		}

		$script_asset = require $script_asset_path;
		wp_enqueue_script(
			'easy-dialog-for-wordpress',
			$url . 'build/index.js',
			$script_asset['dependencies'],
			$script_asset['version'],
			true
		);

		// embed the dialog-components CSS-script.
		$admin_css      = $url . 'build/style-index.css';
		$admin_css_path = $path . 'build/style-index.css';
		wp_enqueue_style(
			'easy-dialog-for-wordpress',
			$admin_css,
			array( 'wp-components' ),
			Helper::get_file_version( $admin_css_path )
		);
	}

	/**
	 * Check if website is using PHP 8.2 or older and warn about it.
	 *
	 * @return void
	 */
	public function check_php(): void {
		// bail if PHP >= 8.3 is used.
		if ( PHP_VERSION_ID >= 80300 ) {
			Helper::delete_hint( 'eml_php_hint' );
			return;
		}

		// bail if WordPress is in developer mode.
		if ( Helper::is_development_mode() ) {
			Helper::delete_hint( 'eml_php_hint' );
			return;
		}

		// create the message.
		$message = '<strong>' . __( 'Your website is using an old PHP-version!', 'external-files-in-media-library' ) . '</strong><br>' . __( 'Future versions of <i>External Files in Media Library</i> will no longer be compatible with PHP 8.2 or older. These versions <a href="https://www.php.net/supported-versions.php" target="_blank">have been outdated</a> since December 2026. To continue using the new features of the plugins, update your PHP version please.', 'external-files-in-media-library' ) . '<br>' . __( 'Talk to your hosting support team about this.', 'external-files-in-media-library' );

		// bail if the hint is saved with this message.
		if ( Helper::is_hint_unchanged( 'eml_php_hint', $message ) ) {
			return;
		}

		// show hint for old PHP-version.
		$transient_obj = Transients::get_instance()->add();
		$transient_obj->set_type( 'error' );
		$transient_obj->set_name( 'eml_php_hint' );
		$transient_obj->set_dismissible_days( 90 );
		$transient_obj->set_message( $message );
		$transient_obj->save();
	}

	/**
	 * Add a link to settings and adding files in plugin list.
	 *
	 * @param array<string> $links List of links.
	 *
	 * @return array<string>
	 */
	public function add_setting_link( array $links ): array {
		// add the link to settings.
		$links[] = "<a href='" . esc_url( Helper::get_config_url() ) . "'>" . __( 'Settings', 'external-files-in-media-library' ) . '</a>';

		// add the link to add media.
		$links[] = "<a href='" . esc_url( Helper::get_add_media_url() ) . "' style='font-weight: bold'>" . __( 'Add external files', 'external-files-in-media-library' ) . '</a>';

		// return resulting list of links.
		return $links;
	}

	/**
	 * Add links in plugin lists row meta.
	 *
	 * @param array<string> $links List of links.
	 * @param string        $file The requested plugin file name.
	 *
	 * @return array<string>
	 */
	public function add_row_meta_links( array $links, string $file ): array {
		// bail if this is not our plugin.
		if ( Helper::get_plugin_slug() !== $file ) {
			return $links;
		}

		// add our custom links.
		$row_meta = array(
			'support' => '<a href="' . esc_url( Helper::get_plugin_support_url() ) . '" target="_blank" title="' . esc_attr__( 'Support Forum', 'external-files-in-media-library' ) . '">' . esc_html__( 'Support Forum', 'external-files-in-media-library' ) . '</a>',
			'review'  => '<a href="' . esc_url( Helper::get_plugin_review_url() ) . '" target="_blank" title="' . esc_attr__( 'Add your review', 'external-files-in-media-library' ) . '" class="efml-review"><span class="dashicons dashicons-star-filled"></span><span class="dashicons dashicons-star-filled"></span><span class="dashicons dashicons-star-filled"></span><span class="dashicons dashicons-star-filled"></span><span class="dashicons dashicons-star-filled"></span></a>',
		);

		// show deprecated warning for the old hook name.
		$row_meta = apply_filters_deprecated( 'eml_plugin_row_meta', array( $row_meta ), '5.0.0', 'efml_plugin_row_meta' );

		/**
		 * Filter the links in row meta of our plugin in plugin list.
		 *
		 * @since 3.1.0 Available since 3.1.0.
		 * @param array $row_meta List of links.
		 */
		$row_meta = apply_filters( 'efml_plugin_row_meta', $row_meta );

		// return the resulting list of links.
		return array_merge( $links, $row_meta );
	}

	/**
	 * Empty the log per request.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function empty_log(): void {
		// check the nonce.
		check_admin_referer( 'eml-empty-log', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( Settings::get_instance()->get_settings_obj()->get_capability() ) ) {
			return;
		}

		// empty the table.
		Log::get_instance()->truncate_log();

		// show ok message.
		$transients_obj = Transients::get_instance();
		$transient_obj  = $transients_obj->add();
		$transient_obj->set_name( 'eml_log_emptied' );
		$transient_obj->set_message( '<strong>' . __( 'The log has been deleted.', 'external-files-in-media-library' ) . '</strong>' );
		$transient_obj->set_type( 'success' );
		$transient_obj->save();

		// redirect user.
		wp_safe_redirect( wp_get_referer() );
		exit;
	}

	/**
	 * Download the entries of the log, which match the filters of the request, as CSV-file.
	 *
	 * Requires the same capability as the log in the settings (where the button is shown) and a valid nonce of the
	 * actual user, so the download could not be triggered by a link from elsewhere.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function export_log_csv(): void {
		// check the nonce.
		check_admin_referer( 'efml-log-export-csv', 'nonce' );

		// bail if user has not the capability to see the log.
		if ( ! $this->can_see_log() ) {
			wp_die( esc_html__( 'You are not allowed to download the log.', 'external-files-in-media-library' ), '', array( 'response' => 403 ) );
		}

		// open the output.
		$handle = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $handle ) {
			wp_die( esc_html__( 'The log could not be downloaded.', 'external-files-in-media-library' ) );
		}

		// send the header for the download.
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="external-files-log-' . gmdate( 'Y-m-d-His' ) . '.csv"' );

		// write the entries of the filters of the request.
		Log::get_instance()->write_csv( $handle, Log::get_instance()->get_filter_args_from_request() );

		// close the output and stop.
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Return whether the actual user could see the log: it is part of the settings, so the capability of the
	 * settings is required (it is not given to anybody, if the settings are disabled).
	 *
	 * @return bool
	 */
	public function can_see_log(): bool {
		return current_user_can( Settings::get_instance()->get_settings_obj()->get_capability() );
	}

	/**
	 * Delete single log entry.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function delete_log_entry(): void {
		// check the nonce.
		check_admin_referer( 'eml-log-delete-entry', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( Settings::get_instance()->get_settings_obj()->get_capability() ) ) {
			return;
		}

		// get the ID from request.
		$id = absint( Request::get( INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT ) );

		// empty the table.
		Log::get_instance()->delete_log( $id );

		// show ok message.
		$transients_obj = Transients::get_instance();
		$transient_obj  = $transients_obj->add();
		$transient_obj->set_name( 'eml_log_entry_deleted' );
		$transient_obj->set_message( '<strong>' . __( 'The log entry has been deleted.', 'external-files-in-media-library' ) . '</strong>' );
		$transient_obj->set_type( 'success' );
		$transient_obj->save();

		// redirect user.
		wp_safe_redirect( wp_get_referer() );
		exit;
	}

	/**
	 * Check if website is using a language, which _might_ be underlying the GPRD in germany.
	 *
	 * Show a warning hint if it is the case.
	 *
	 * @return void
	 */
	public function check_gprd(): void {
		// bail if setting to hide this hint is enabled.
		if ( 1 === absint( get_option( 'eml_disable_gprd_warning' ) ) ) {
			Helper::delete_hint( 'eml_gprd_hint' );
			return;
		}

		// bail if language is not german.
		if ( ! Languages::get_instance()->is_german_language() ) {
			Helper::delete_hint( 'eml_gprd_hint' );
			return;
		}

		// bail if WordPress is in developer mode.
		if ( Helper::is_development_mode() ) {
			Helper::delete_hint( 'eml_gprd_hint' );
			return;
		}

		// concat the message.
		/* translators: %1$s will be replaced by a URL. */
		$message  = '<strong>' . sprintf( __( 'Your website seems to be subject to the European Union rules of the <a href="%1$s" target="_blank">GPRD%2$s</a>!', 'external-files-in-media-library' ), esc_url( Helper::get_gprd_url() ), Helper::get_a11n_window_hint() ) . '</strong><br><br>';
		$message .= __( 'Please note that according to these rules, the usage of external, directly loaded files (such as images or videos) in a website requires active information to the visitor before these files are loaded. We recommend that you use the proxy mode offered when using <i>External Files in Media Library</i>. This means that the files are not loaded directly from an external source but are cached locally. If you have any further questions about these rules, please contact your legal advisor.', 'external-files-in-media-library' ) . '<br><br>';
		/* translators: %1$s will be replaced by a URL. */
		$message .= sprintf( __( 'This detection is based on the language you use in WordPress. If you are not affected by the GPRD-rules, we apologize for this information. You can hide it at any time <a href="%1$s">by clicking on this link</a>.', 'external-files-in-media-library' ), esc_url( Settings::get_instance()->disable_gprd_hint_url() ) );

		// bail if the hint is saved with this message.
		if ( Helper::is_hint_unchanged( 'eml_gprd_hint', $message ) ) {
			return;
		}

		// show hint for GPRD.
		$transient_obj = Transients::get_instance()->add();
		$transient_obj->set_type( 'error' );
		$transient_obj->set_name( 'eml_gprd_hint' );
		$transient_obj->set_dismissible_days( 180 );
		$transient_obj->set_message( $message );
		$transient_obj->set_hide_on(
			array(
				get_admin_url() . 'update.php',
			)
		);
		$transient_obj->save();
	}

	/**
	 * Check if constant "FS_METHOD" is set and if yes, it its configuration is complete.
	 *
	 * E.g., for the value ftpext we need also the constant "FS_CHMOD_FILE" to prevent errors.
	 *
	 * @return void
	 */
	public function check_fs_method(): void {
		// bail if "FS_METHOD" is not set.
		if ( ! defined( 'FS_METHOD' ) ) {
			return;
		}

		// if it has the value "ftpext" we also need "FS_CHMOD_FILE".
		if ( ! defined( 'FS_CHMOD_FILE' ) && 'ftpext' === get_filesystem_method() ) {
			// show warning.
			$transient_obj = Transients::get_instance()->add();
			$transient_obj->set_type( 'error' );
			$transient_obj->set_name( 'eml_fs_method_faulty' );
			$transient_obj->set_message( '<strong>' . __( 'Your website is using an incorrect file system setting!', 'external-files-in-media-library' ) . '</strong><br><br>' . __( 'The constant <em>FS_METHOD</em> is set to <em>ftpext</em>. At the same time, the constant <em>FS_CHMOD_FILE</em> is missing. This means that you will not be able to save files to your media library with the plugin <i>External Files in Media Library</i>.<br><br>Correct this by editing the file <em>wp-config.php</em> of your WordPress project. If you have any questions, please contact your web administrator, or your hosts support team.', 'external-files-in-media-library' ) );
			$transient_obj->save();
			return;
		}

		// if value is not "direct" show hint.
		if ( 'direct' !== get_filesystem_method() ) {
			// show hint.
			$transient_obj = Transients::get_instance()->add();
			$transient_obj->set_dismissible_days( 30 );
			$transient_obj->set_type( 'hint' );
			$transient_obj->set_name( 'eml_fs_method_faulty' );
			$transient_obj->set_message( '<strong>' . __( 'Your website is running in possible faulty file system mode!', 'external-files-in-media-library' ) . '</strong><br><br>' . __( 'The constant <em>FS_METHOD</em> is set. This could lead to unexpected behaviors during the usage of the plugin <i>External Files in Media Library</i>.<br><br>Remove this mode by editing the file <em>wp-config.php</em> of your WordPress project. If you have any questions, please contact your web administrator, or your hosts support team.', 'external-files-in-media-library' ) );
			$transient_obj->save();
		}
	}

	/**
	 * Add a custom importer for files under Tools > Import.
	 *
	 * @return void
	 */
	public function add_importer(): void {
		// bail if user has not the capability for it.
		if ( ! current_user_can( EFML_CAP_NAME ) ) {
			return;
		}

		register_importer(
			'efml-importer',
			__( 'External files in Media Library', 'external-files-in-media-library' ),
			__( 'Import of external files in your media library.', 'external-files-in-media-library' ),
			'__return_true'
		);
	}

	/**
	 * Forward user to settings-page.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function forward_importer_to_settings(): void {
		wp_safe_redirect( Helper::get_add_media_url() );
		exit;
	}

	/**
	 * Show hint in footer in backend on listing and single view of positions there.
	 *
	 * @param string $content The actual footer content.
	 *
	 * @return string
	 */
	public function show_plugin_hint_in_footer( string $content ): string {
		global $pagenow;

		// get requested page.
		$page = Request::get( INPUT_GET, 'page', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// show specific text on media pages.
		if ( 'efml_local_directories' !== $page && 'eml_settings' !== $page && in_array( $pagenow, array( 'media-new.php', 'upload.php' ), true ) ) {
			// show hint for our plugin.
			/* translators: %1$s will be replaced by the plugin name. */
			return $content . ' ' . sprintf( __( 'This page has been expanded by the plugin %1$s.', 'external-files-in-media-library' ), '<em>' . Helper::get_plugin_name() . '</em>' );
		}

		// show hint in multisite on our service plugin page.
		if ( 'efml_service_plugins' === $page && is_multisite() ) {
			/* translators: %1$s will be replaced by the plugin name. */
			return $content . ' ' . sprintf( __( 'This page is provided by the plugin %1$s.', 'external-files-in-media-library' ), '<em>' . Helper::get_plugin_name() . '</em>' );
		}

		// get requested taxonomy.
		$post_type = Request::get( INPUT_GET, 'taxonomy', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// bail if this is not the listing or our page.
		if ( 'efml_local_directories' !== $page && 'eml_settings' !== $page && Taxonomy::get_instance()->get_name() !== $post_type ) {
			return $content;
		}

		// show hint for our plugin.
		/* translators: %1$s will be replaced by the plugin name. */
		return $content . ' ' . sprintf( __( 'This page is provided by the plugin %1$s.', 'external-files-in-media-library' ), '<em>' . Helper::get_plugin_name() . '</em>' );
	}

	/**
	 * Return the capability, which a user needs to see the hints of this plugin.
	 *
	 * @return string
	 */
	public function get_capability_for_hints(): string {
		return 'manage_options';
	}

	/**
	 * Set base configuration for each transient.
	 *
	 * @return void
	 */
	public function configure_transients(): void {
		$transients_obj = Transients::get_instance();
		$transients_obj->set_slug( 'efml' );
		$transients_obj->set_url( Helper::get_plugin_url() . 'app/Dependencies/easyTransientsForWordPress/' );
		$transients_obj->set_path( Helper::get_plugin_path() . 'app/Dependencies/easyTransientsForWordPress/' );
		$transients_obj->set_capability( $this->get_capability_for_hints() );
		$transients_obj->set_template( 'grouped.php' );
		$transients_obj->set_display_method( 'grouped' );
		$transients_obj->set_vendor_path( Helper::get_plugin_path() . 'vendor/' );
		$transients_obj->set_translations(
			array(
				/* translators: %1$d will be replaced by the days this message will be hidden. */
				'hide_message' => __( 'Hide this message for %1$d days.', 'external-files-in-media-library' ),
				'dismiss'      => __( 'Dismiss', 'external-files-in-media-library' ),
			)
		);
		$transients_obj->init();

		// add the scripts of the library only, if hints are shown (see add_scripts_for_hints()).
		remove_action( 'admin_enqueue_scripts', array( $transients_obj, 'add_scripts' ) );

		// save the markers for not dismissed hints, which the library reads in every request.
		Helper::save_missing_dismiss_markers();
	}

	/**
	 * Set a valid nonce in the links of the welcome message.
	 *
	 * The message is saved during the activation of the plugin. A nonce created at this time would only be valid for the
	 * session of the user, who activated the plugin, and only for one day.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param mixed $entry The saved entry.
	 *
	 * @return mixed
	 */
	public function refresh_welcome_nonce( mixed $entry ): mixed {
		// bail if the entry contains no message or no user is logged in.
		if ( ! is_array( $entry ) || ! isset( $entry['message'] ) || ! is_string( $entry['message'] ) || ! is_user_logged_in() ) {
			return $entry;
		}

		// replace the nonce in each link.
		$entry['message'] = (string) preg_replace( '/([?&;]nonce=)[a-z0-9]+/i', '${1}' . wp_create_nonce( 'efml-hide-welcome' ), $entry['message'] );

		// return the resulting entry.
		return $entry;
	}

	/**
	 * Hide welcome hint by request and forward user to target.
	 *
	 * @return void
	 */
	public function hide_welcome_by_request(): void {
		// check nonce.
		check_admin_referer( 'efml-hide-welcome', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( Settings::get_instance()->get_settings_obj()->get_capability() ) ) {
			return;
		}

		// dismiss the welcome hint.
		Transients::get_instance()->get_transient_by_name( 'eml_welcome' )->add_dismiss( 365 );
		Helper::delete_hint( 'eml_welcome' );

		// get URL from request.
		$url = Request::get( INPUT_GET, 'forward', FILTER_SANITIZE_URL );
		if ( is_null( $url ) ) {
			$url = wp_get_referer();
		}

		// redirect the user.
		wp_safe_redirect( (string) $url );
		exit;
	}

	/**
	 * Enabled to play a sound if import finishes.
	 *
	 * @param string $classes List of classes as string.
	 *
	 * @return string
	 */
	public function add_hide_review_hint( string $classes ): string {
		// bail if setting is not enabled.
		if ( 1 !== absint( get_option( 'eml_hide_begging_for_review' ) ) ) {
			return $classes;
		}

		// add the class.
		$classes .= ' efml-hide-review-hint';

		// return resulting list of classes.
		return $classes;
	}

	/**
	 * Mark directory listing as used.
	 *
	 * This is a small cache to prevent database requests for directory listing terms.
	 *
	 * @return void
	 */
	public function mark_directory_listing_as_used(): void {
		update_option( 'efml_directory_listing_used', time() );
	}

	/**
	 * Check if directory listing is used if a term has been deleted.
	 *
	 * @return void
	 */
	public function check_if_directory_listing_is_used(): void {
		// get the terms.
		$terms = Directory_Listing::get_instance()->get_external_sources();

		// bail if terms does exist.
		if ( ! empty( $terms ) ) {
			return;
		}

		// reset the marker.
		update_option( 'efml_directory_listing_used', 0 );
	}

	/**
	 * Add the styles for the pages of this plugin, the list of plugins and its hints in the backend.
	 *
	 * @param string $hook The hook of the actual page.
	 *
	 * @return void
	 */
	public function add_styles_and_js_admin( string $hook = '' ): void {
		// bail if this is not a page of this plugin or the list of plugins (links of this plugin).
		if ( ! $this->is_plugin_page( $hook ) && 'plugins.php' !== $hook ) {
			return;
		}

		// add the styles.
		$this->add_public_styles();
	}

	/**
	 * Add the styles for the links and hints of this plugin, which are also shown outside its pages.
	 *
	 * @return void
	 */
	private function add_public_styles(): void {
		wp_enqueue_style(
			'eml-public-admin',
			Helper::get_plugin_url() . 'admin/public.css',
			array(),
			Helper::get_file_version( Helper::get_plugin_dir() . 'admin/public.css' ),
		);
	}

	/**
	 * Return the installation key to download as a JSON file.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function export_installation_key(): void {
		// check nonce.
		check_admin_referer( 'efml-download-key', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( Settings::get_instance()->get_settings_obj()->get_capability() ) ) {
			return;
		}

		// create the array with the hash key.
		$content = array();
		if ( defined( 'EDLFW_HASH' ) ) {
			$content[] = EDLFW_HASH;
		}

		if ( defined( 'EDLFW_SODIUM_HASH' ) ) {
			$content[] = EDLFW_SODIUM_HASH;
		}

		// return the JSON file for the download.
		header( 'Content-disposition: attachment; filename=' . gmdate( 'YmdHi' ) . '_efml_installation_key.json' );
		header( 'Content-type: application/json' );
		echo wp_json_encode( $content );
		exit;
	}

	/**
	 * Process any settings error.
	 *
	 * @return void
	 */
	public function get_settings_errors(): void {
		// get the settings object.
		$settings_obj = Settings::get_instance()->get_settings_obj();

		// bail if we have no errors.
		if ( ! method_exists( $settings_obj, 'has_errors' ) || $settings_obj->has_errors() ) { // @phpstan-ignore function.alreadyNarrowedType
			return;
		}

		// get the errors.
		$errors = $settings_obj->get_errors();

		// bail if errors are not set.
		if ( ! $errors instanceof WP_Error ) {
			return;
		}

		// log these errors.
		foreach ( $errors->errors as $key => $errors ) {
			_doing_it_wrong( '\easySettingsForWordPress\Settings::add_settings()', '<em>' . esc_html( (string) $key ) . '</em>: ' . esc_html( implode( ' ', $errors ) ), '1.0.0' );
		}
	}

	/**
	 * Save any error from the crypt library.
	 *
	 * @param string              $code    The error code.
	 * @param string              $message The message.
	 * @param array<string,mixed> $data    The data.
	 *
	 * @return void
	 */
	public function save_crypt_error( string $code, string $message, array $data ): void {
		// collect the data for the log entry.
		$log_entry = array(
			__( 'Error Code', 'external-files-in-media-library' ) => '<code>' . $code . '</code>',
			__( 'Message', 'external-files-in-media-library' ) => '<code>' . $message . '</code>',
			__( 'Data', 'external-files-in-media-library' )    => '<code>' . Helper::get_json( $data ) . '</code>',
		);

		// name the affected value, if the context is known.
		if ( ! empty( $data['context'] ) && is_string( $data['context'] ) ) {
			$log_entry[ __( 'Affected value', 'external-files-in-media-library' ) ] = '<code>' . esc_html( $data['context'] ) . '</code>';
		}

		// log the data.
		Log::get_instance()->create(
			'<strong>' . __( 'Error in encryption:', 'external-files-in-media-library' ) . '</strong><br>' . wp_kses_post(
				implode(
					'<br>',
					array_map(
						static fn( $key, $value ) => "$key: $value",
						array_keys( $log_entry ),
						$log_entry
					)
				)
			),
			'error',
			'system'
		);
	}
}
