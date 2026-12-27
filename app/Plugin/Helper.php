<?php
/**
 * This file contains a helper object for this plugin.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients;
use WP_Error;
use WP_Filesystem_Base;
use WP_Filesystem_Direct;
use WP_Query;
use WP_User;

/**
 * Initialize the helper for this plugin.
 */
class Helper {
	/**
	 * Name of the option, which allows requests to private or reserved networks.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 */
	public const OPTION_PRIVATE_NETWORKS = 'efml_allow_private_networks';


	/**
	 * Return plugin dir of this plugin with trailing slash.
	 *
	 * @return string
	 */
	public static function get_plugin_dir(): string {
		return trailingslashit( plugin_dir_path( EFML_PLUGIN ) );
	}

	/**
	 * Return plugin URL of this plugin with trailing slash.
	 *
	 * @return string
	 */
	public static function get_plugin_url(): string {
		return trailingslashit( plugin_dir_url( EFML_PLUGIN ) );
	}

	/**
	 * Format a given datetime with WP-settings and functions.
	 *
	 * @param string $date  A date as string.
	 * @return string
	 */
	public static function get_format_date_time( string $date ): string {
		// get the date from gmt date.
		$dt = get_date_from_gmt( $date );

		// get the date format.
		$date_format = self::get_as_string( get_option( 'date_format' ) );

		// get the time format.
		$time_format = self::get_as_string( get_option( 'time_format' ) );

		// return the formatted datetime string.
		return date_i18n( $date_format . ' ' . $time_format, strtotime( $dt ) );
	}

	/**
	 * Return the URL of the configuration of this plugin.
	 *
	 * @return string
	 */
	public static function get_config_url(): string {
		return Settings::get_instance()->get_url();
	}

	/**
	 * Return the URL of the logs of this plugin.
	 *
	 * @param string $url The URL to filter for.
	 *
	 * @return string
	 */
	public static function get_log_url( string $url = '' ): string {
		// without credentials in the URL, as they must not be part of links (and are not saved in the log).
		return Settings::get_instance()->get_url( 'eml_logs', '', self::mask_credentials_in_url( $url ) );
	}

	/**
	 * Delete the given directory recursively.
	 *
	 * @param string $dir The path to delete recursively.
	 * @return void
	 */
	public static function delete_directory_recursively( string $dir ): void {
		// bail if given string is not a directory.
		if ( ! is_dir( $dir ) ) {
			return;
		}

		// get all subdirectories and files in this directory.
		$objects = scandir( $dir );

		// loop through them.
		foreach ( $objects as $object ) {
			// bail on "."-entries.
			if ( '.' === $object || '..' === $object ) {
				continue;
			}

			if ( is_dir( $dir . DIRECTORY_SEPARATOR . $object ) && ! is_link( $dir . '/' . $object ) ) {
				self::delete_directory_recursively( $dir . DIRECTORY_SEPARATOR . $object );
			} else {
				wp_delete_file( $dir . DIRECTORY_SEPARATOR . $object );
			}
		}

		// get WP Filesystem-handler.
		$wp_filesystem = self::get_wp_filesystem();
		$wp_filesystem->delete( $dir );
	}

	/**
	 * Create the given directory including all missing parent directories via WP_Filesystem.
	 *
	 * WP_Filesystem::mkdir() creates only the last directory of a path, e.g. it fails for "wp-content/cache/eml"
	 * if "wp-content/cache" does not exist.
	 *
	 * @param string $path The absolute path of the directory.
	 *
	 * @return bool True if the directory exists now.
	 */
	public static function create_directory( string $path ): bool {
		// get WP Filesystem-handler.
		$wp_filesystem = self::get_wp_filesystem();

		// get the path without slash at the end.
		$path = untrailingslashit( wp_normalize_path( $path ) );

		// bail if no path is given.
		if ( empty( $path ) ) {
			return false;
		}

		// bail if the directory does already exist.
		if ( $wp_filesystem->is_dir( $path ) ) {
			return true;
		}

		// create the parent directory first, if it does not exist.
		$parent = dirname( $path );
		if ( $parent !== $path && ! $wp_filesystem->is_dir( $parent ) && ! self::create_directory( $parent ) ) {
			return false;
		}

		// create the directory.
		return $wp_filesystem->mkdir( $path );
	}

	/**
	 * Return real content type from string.
	 *
	 * @param string $content_type The content type string.
	 *
	 * @return string
	 */
	public static function get_content_type_from_string( string $content_type ): string {
		// read the mime type without charset.
		preg_match_all( '/^(.*);(.*)$/m', $content_type, $matches );

		// get it.
		if ( ! empty( $matches[1] ) ) {
			$content_type = $matches[1][0];
		}

		// return it.
		return $content_type;
	}

	/**
	 * Return whether a given plugin is installed.
	 *
	 * This will not check if it is active.
	 *
	 * @param string $plugin_main_file The main plugin file to check for.
	 *
	 * @return bool
	 */
	public static function is_plugin_installed( string $plugin_main_file ): bool {
		return self::get_wp_filesystem()->exists( trailingslashit( WP_PLUGIN_DIR ) . $plugin_main_file );
	}

	/**
	 * Checks whether a given plugin is active.
	 *
	 * Used because WPs own function is_plugin_active() is not accessible everywhere.
	 *
	 * @param string $plugin Path to the plugin.
	 * @return bool
	 */
	public static function is_plugin_active( string $plugin ): bool {
		return in_array( $plugin, (array) get_option( 'active_plugins', array() ), true );
	}

	/**
	 * Get possible mime-types.
	 *
	 * These are the mime-types this plugin supports. Not the enabled mime-types!
	 *
	 * We do not use @get_allowed_mime_types() as there might be much more mime-types as our plugin
	 * could support.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function get_possible_mime_types(): array {
		$mime_types = array(
			'image/avif'      => array(
				'label' => __( 'AVIF', 'external-files-in-media-library' ),
				'ext'   => 'avif',
			),
			'image/gif'       => array(
				'label' => __( 'GIF', 'external-files-in-media-library' ),
				'ext'   => 'gif',
			),
			'image/jpeg'      => array(
				'label' => __( 'JPG/JPEG', 'external-files-in-media-library' ),
				'ext'   => 'jpg',
			),
			'image/png'       => array(
				'label' => __( 'PNG', 'external-files-in-media-library' ),
				'ext'   => 'png',
			),
			'image/svg+xml'   => array(
				'label' => __( 'SVG', 'external-files-in-media-library' ),
				'ext'   => 'svg',
			),
			'image/webp'      => array(
				'label' => __( 'WEBP', 'external-files-in-media-library' ),
				'ext'   => 'webp',
			),
			'application/pdf' => array(
				'label' => __( 'PDF', 'external-files-in-media-library' ),
				'ext'   => 'pdf',
			),
			'application/zip' => array(
				'label' => __( 'ZIP', 'external-files-in-media-library' ),
				'ext'   => 'zip',
			),
			'audio/mpeg'      => array(
				'label' => __( 'MP3', 'external-files-in-media-library' ),
				'ext'   => 'mp3',
			),
			'video/mp4'       => array(
				'label' => __( 'MP4 Video', 'external-files-in-media-library' ),
				'ext'   => 'mp4',
			),
		);

		// show deprecated warning for the old hook name.
		$mime_types = apply_filters_deprecated( 'eml_supported_mime_types', array( $mime_types ), '5.0.0', 'efml_supported_mime_types' );

		/**
		 * Filter the possible mime types this plugin could support. This is the list used for the setting in the backend.
		 *
		 * To add files of type "your/mime" with file extension ".yourmime" use this example:
		 *
		 * ```
		 * add_filter( 'efml_supported_mime_types', function( $list ) {
		 *  $list['your/mime'] = array(
		 *      'label' => 'Title of your mime',
		 *      'ext' => 'yourmime'
		 *  );
		 *  return $list;
		 * } );
		 * ```
		 *
		 * @since 1.0.0 Available since 1.0.0.
		 *
		 * @param array<string,array<string,string>> $mime_types List of supported mime types.
		 */
		return apply_filters( 'efml_supported_mime_types', $mime_types );
	}



	/**
	 * Return whether the hint with the given name is saved.
	 *
	 * Uses the autoloaded list of the hints of this plugin, which the transients library saves for its display:
	 * loading a hint as object needs an own query for each hint, if it is not saved.
	 *
	 * @param string $name The name of the hint.
	 *
	 * @return bool
	 */
	public static function is_hint_saved( string $name ): bool {
		$transients = get_option( 'etfw_transients', array() );
		return is_array( $transients ) && ! empty( $transients[ Transients::get_instance()->get_slug() ][ $name ] );
	}


	/**
	 * Return whether the hint with the given name is saved with the given message.
	 *
	 * Hints, which are checked in every request, are saved again only, if their message has changed (e.g. by a new
	 * nonce in a link): saving them needs several queries.
	 *
	 * @param string $name    The name of the hint.
	 * @param string $message The message of the hint.
	 *
	 * @return bool
	 */
	public static function is_hint_unchanged( string $name, string $message ): bool {
		// bail if it is not saved.
		if ( ! self::is_hint_saved( $name ) ) {
			return false;
		}

		// compare the messages.
		return Transients::get_instance()->get_transient_by_name( $name )->get_message() === $message;
	}
	/**
	 * Delete the hint with the given name, if it is saved.
	 *
	 * @param string $name The name of the hint.
	 *
	 * @return void
	 */
	public static function delete_hint( string $name ): void {
		// bail if it is not saved.
		if ( ! self::is_hint_saved( $name ) ) {
			return;
		}

		// delete it.
		Transients::get_instance()->get_transient_by_name( $name )->delete();

		// delete the marker for not dismissed hints (a dismissed hint keeps its marker, so it stays hidden).
		$key = self::get_dismiss_marker_name( $name );
		if ( empty( get_option( $key ) ) ) {
			delete_option( $key );
		}
	}

	/**
	 * Return the name of the option, in which the transients library saves the dismissal of the given hint.
	 *
	 * @param string $name The name of the hint.
	 *
	 * @return string
	 */
	private static function get_dismiss_marker_name( string $name ): string {
		return Transients::get_instance()->get_slug() . '-dismissed-' . md5( $name );
	}

	/**
	 * Save the dismissal of each saved hint, which is not dismissed, as autoloaded option with the value 0.
	 *
	 * The transients library reads the dismissal of each saved hint in every request (also in the frontend). A hint,
	 * which is not dismissed, has no option for it, so each one needs an own query. The value 0 means "not dismissed"
	 * for the library, a dismissal replaces it.
	 *
	 * @return void
	 */
	public static function save_missing_dismiss_markers(): void {
		// bail during the installation or uninstallation.
		if ( defined( 'EFML_DEINSTALLATION_RUNNING' ) || wp_installing() ) {
			return;
		}

		// get the saved hints of this plugin.
		$transients = get_option( 'etfw_transients', array() );
		$slug       = Transients::get_instance()->get_slug();
		if ( ! is_array( $transients ) || empty( $transients[ $slug ] ) || ! is_array( $transients[ $slug ] ) ) {
			return;
		}

		// save the missing markers.
		$autoloaded = wp_load_alloptions();
		foreach ( array_keys( $transients[ $slug ] ) as $name ) {
			$key = self::get_dismiss_marker_name( (string) $name );
			if ( array_key_exists( $key, $autoloaded ) ) {
				continue;
			}
			add_option( $key, 0, '', true );
		}
	}
	/**
	 * Return the value of an option of this plugin, which is read in every request, and make sure it is autoloaded.
	 *
	 * WordPress reads each option, which is not saved or not autoloaded, with an own query in every request. A missing
	 * option is saved with the given default value, a saved option, which is not autoloaded (e.g. saved so by an older
	 * version), is changed to autoloaded. Both happen only once.
	 *
	 * @param string $option        The name of the option.
	 * @param mixed  $default_value The default value.
	 *
	 * @return mixed
	 */
	public static function get_autoloaded_option( string $option, mixed $default_value ): mixed {
		// do not change anything during the installation or uninstallation.
		$is_changeable = ! defined( 'EFML_DEINSTALLATION_RUNNING' ) && ! wp_installing();

		// get the value with a marker for a missing option (also for settings, whose default value is set via filter).
		$missing = 'efml_missing_option';
		$value   = get_option( $option, $missing );

		// save the default value as autoloaded option, if it is missing.
		if ( $missing === $value ) {
			if ( $is_changeable ) {
				add_option( $option, $default_value, '', true );
			}
			return $default_value;
		}

		// change a saved option to autoloaded, if it is not.
		if ( $is_changeable && function_exists( 'wp_set_option_autoload' ) && ! array_key_exists( $option, wp_load_alloptions() ) ) {
			wp_set_option_autoload( $option, true );
		}

		// return the saved value.
		return $value;
	}
	/**
	 * Return the hint with the link to the setting of the allowed mime types, for messages about a not allowed mime
	 * type (e.g. in the log). It starts with a space to append it to the message.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @return string
	 */
	public static function get_allowed_mime_types_hint(): string {
		/* translators: %1$s will be replaced by the URL of the setting. */
		return ' ' . sprintf( __( 'You can allow it <a href="%1$s">in the settings</a>.', 'external-files-in-media-library' ), esc_url( Settings::get_instance()->get_setting_url( 'eml_allowed_mime_types', 'eml_general' ) ) );
	}

	/**
	 * Return the allowed mime types.
	 *
	 * @return array<string>
	 */
	public static function get_allowed_mime_types(): array {
		// get the list from settings.
		$mime_types = get_option( 'eml_allowed_mime_types', array() );

		// bail if setting is not an array.
		if ( ! is_array( $mime_types ) ) {
			return array();
		}

		// bail if list is empty.
		if ( empty( $mime_types ) ) {
			return array();
		}

		// show deprecated warning for the old hook name.
		$mime_types = apply_filters_deprecated( 'eml_get_mime_types', array( $mime_types ), '5.0.0', 'efml_get_mime_types' );

		/**
		 * Filter the list of possible mime types. This is the list used by the plugin during file-checks
		 * and is invisible or editable in the backend.
		 *
		 * To add files of type "your/mime" with file extension ".yourmime" use this example:
		 *
		 *  ```
		 *  add_filter( 'efml_get_mime_types', function( $mime_types ) {
		 *   $mime_types[] = 'your/mime';
		 *   return $mime_types;
		 *  } );
		 *  ```
		 *
		 * @since 2.0.0 Available since 2.0.0.
		 *
		 * @param array<string> $mime_types List of mime types.
		 */
		return apply_filters( 'efml_get_mime_types', $mime_types );
	}

	/**
	 * Return URL to documentation to add URLs.
	 *
	 * @return string
	 */
	public static function get_support_url_for_urls(): string {
		if ( Languages::get_instance()->is_german_language() ) {
			return 'https://github.com/threadi/external-files-in-media-library/blob/master/docs/quickstart_de.md';
		}
		return 'https://github.com/threadi/external-files-in-media-library/blob/master/docs/quickstart.md';
	}

	/**
	 * Return our review URL.
	 *
	 * @return string
	 */
	public static function get_plugin_review_url(): string {
		if ( Languages::get_instance()->is_german_language() ) {
			return 'https://de.wordpress.org/plugins/external-files-in-media-library/#reviews';
		}
		return 'https://wordpress.org/plugins/external-files-in-media-library/#reviews';
	}

	/**
	 * Return our support forum URL.
	 *
	 * @return string
	 */
	public static function get_plugin_support_url(): string {
		return 'https://wordpress.org/support/plugin/external-files-in-media-library/';
	}

	/**
	 * Return ID of the current WP-user.
	 *
	 * @return int
	 */
	public static function get_current_user_id(): int {
		$user_id = get_current_user_id();

		// bail if ID is given.
		if ( $user_id > 0 ) {
			return $user_id;
		}

		// get user from setting.
		$user_id = absint( get_option( 'eml_user_assign', 0 ) );

		// check if user exists.
		$user_obj = get_user_by( 'ID', $user_id );

		// Fallback: search for an administrator.
		if ( ! $user_obj instanceof WP_User ) {
			return Users::get_instance()->get_first_administrator_user();
		}

		// return resulting user ID.
		return $user_id;
	}

	/**
	 * Check if WP CLI has been called.
	 *
	 * @return bool
	 */
	public static function is_cli(): bool {
		return defined( 'WP_CLI' ) && WP_CLI;
	}

	/**
	 * Return URL where user can add files for media library.
	 *
	 * @return string
	 */
	public static function get_add_media_url(): string {
		return add_query_arg(
			array(
				'page' => 'efml_local_directories',
			),
			get_admin_url() . 'upload.php'
		);
	}

	/**
	 * Save the image of the given image editor in the given format, also if another plugin changes the output format
	 * of the image editor (e.g. to WebP via the hook "image_editor_output_format").
	 *
	 * The proxy finds the sizes of an image by the file extension of the image and delivers them with its mime type,
	 * so they must have its format.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param \WP_Image_Editor $editor    The image editor.
	 * @param string           $file      The absolute path of the file.
	 * @param string           $mime_type The mime type of the file.
	 *
	 * @return array<string,mixed>|WP_Error The data of the saved file or an error.
	 */
	public static function save_image_in_its_format( \WP_Image_Editor $editor, string $file, string $mime_type ): array|WP_Error {
		// remove the change of the format for this mime type.
		$keep_format = static function ( mixed $formats ) use ( $mime_type ): mixed {
			if ( is_array( $formats ) ) {
				unset( $formats[ $mime_type ] );
			}
			return $formats;
		};
		add_filter( 'image_editor_output_format', $keep_format, PHP_INT_MAX );

		try {
			// save the image.
			$result = $editor->save( $file, '' !== $mime_type ? $mime_type : null );
		} finally {
			remove_filter( 'image_editor_output_format', $keep_format, PHP_INT_MAX );
		}

		// return the result.
		return $result;
	}

	/**
	 * Generate a sizes' filename.
	 *
	 * @param string $filename The original filename.
	 * @param int    $width    The width to use.
	 * @param int    $height   The height to use.
	 * @param string $extension Optionally set extension.
	 *
	 * @return string
	 */
	public static function generate_sizes_filename( string $filename, int $width, int $height, string $extension = '' ): string {
		$file_path_info = pathinfo( $filename );

		// bail if path info is not an array.
		if ( ! is_array( $file_path_info ) ) { // @phpstan-ignore function.alreadyNarrowedType
			return $filename;
		}

		// if no extension could be extracted get one from the files mime type.
		if ( empty( $file_path_info['extension'] ) ) {
			$file_path_info['extension'] = $extension;
		}

		// return concat string for the filename.
		return $file_path_info['filename'] . '-' . $width . 'x' . $height . '.' . $file_path_info['extension'];
	}

	/**
	 * Return the mime types documentation URL.
	 *
	 * @return string
	 */
	public static function get_mimetypes_doc_url(): string {
		if ( Languages::get_instance()->is_german_language() ) {
			return 'https://github.com/threadi/external-files-in-media-library/blob/master/docs/MimeTypes_de.md';
		}
		return 'https://github.com/threadi/external-files-in-media-library/blob/master/docs/MimeTypes.md';
	}

	/**
	 * Return the abilities documentation URL.
	 *
	 * @return string
	 */
	public static function get_abilities_doc_url(): string {
		if ( Languages::get_instance()->is_german_language() ) {
			return 'https://github.com/threadi/external-files-in-media-library/blob/master/docs/abilities_de.md';
		}
		return 'https://github.com/threadi/external-files-in-media-library/blob/master/docs/abilities.md';
	}

	/**
	 * Return the URL of the documentation of the supported plugins.
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @return string
	 */
	public static function get_plugins_doc_url(): string {
		if ( Languages::get_instance()->is_german_language() ) {
			return 'https://github.com/threadi/external-files-in-media-library/blob/master/docs/plugins_de.md';
		}
		return 'https://github.com/threadi/external-files-in-media-library/blob/master/docs/plugins.md';
	}

	/**
	 * Return whether the given URL is located on the given domain or one of its subdomains.
	 *
	 * Only the host of the URL is checked, not the complete URL. So "https://example.com/?imgur.com" is not on "imgur.com".
	 *
	 * @param string $url The URL to check.
	 * @param string $domain The domain (e.g. "imgur.com").
	 *
	 * @return bool
	 */
	public static function is_url_on_domain( string $url, string $domain ): bool {
		// get the host of the URL.
		$host = wp_parse_url( $url, PHP_URL_HOST );

		// bail if no host could be found.
		if ( ! is_string( $host ) || empty( $host ) ) {
			return false;
		}

		// compare them case-insensitive.
		$host   = strtolower( $host );
		$domain = strtolower( $domain );

		// return whether the host is the domain or a subdomain of it.
		return $host === $domain || str_ends_with( $host, '.' . $domain );
	}

	/**
	 * Return the HTML code to show a URL: linked, if browsers could open it, otherwise only as text (e.g. local paths
	 * with "file://" or "sftp://", for which WordPress does not return any URL to link).
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param string $url   The URL.
	 * @param string $label The text to show (optional, the URL by default).
	 *
	 * @return string
	 */
	public static function get_url_html( string $url, string $label = '' ): string {
		// use the URL as label, if none is given.
		$label = '' !== $label ? $label : $url;

		// show only the text, if the URL could not be opened.
		if ( ! filter_var( $url, FILTER_VALIDATE_URL ) || '' === esc_url( $url ) ) {
			return '<span title="' . esc_attr( $url ) . '">' . esc_html( $label ) . '</span>';
		}

		// return the link.
		return '<a href="' . esc_url( $url ) . '" target="_blank" title="' . esc_attr( $url ) . '">' . esc_html( $label ) . self::get_a11n_window_hint() . '</a>';
	}

	/**
	 * Return a shortened URL with the domain and filename on base of given URL.
	 *
	 * @param string $url The given URL.
	 *
	 * @return string
	 */
	public static function shorten_url( string $url ): string {
		// get the parse URL.
		$parsed_url = wp_parse_url( $url );

		// bail if URL could not be parsed.
		if ( ! is_array( $parsed_url ) ) {
			return $url;
		}

		// collect the resulting URL.
		$shortened_url = '';

		// add protocol.
		if ( ! empty( $parsed_url['scheme'] ) ) {
			$shortened_url .= $parsed_url['scheme'] . '://';
		}

		// add the host.
		if ( ! empty( $parsed_url['host'] ) ) {
			$shortened_url .= $parsed_url['host'];
		}

		// add the filename.
		if ( ! empty( $parsed_url['path'] ) ) {
			// get the potential filename.
			$filename = '/' . basename( $parsed_url['path'] );

			// if filename is not exact the path add the filename to the URL.
			if ( $filename !== $parsed_url['path'] ) {
				$shortened_url .= '/../' . basename( $parsed_url['path'] );
			} else {
				$shortened_url .= $filename;
			}
		}

		// return thr shortened URL.
		return $shortened_url;
	}

	/**
	 * Return wikipedia link for GPRD.
	 *
	 * @return string
	 */
	public static function get_gprd_url(): string {
		if ( Languages::get_instance()->is_german_language() ) {
			return 'https://de.wikipedia.org/wiki/Datenschutz-Grundverordnung';
		}
		return 'https://en.wikipedia.org/wiki/General_Data_Protection_Regulation';
	}

	/**
	 * Return the media library URL.
	 *
	 * @return string
	 */
	public static function get_media_library_url(): string {
		return get_admin_url() . 'upload.php';
	}

	/**
	 * Return the plugin slug.
	 *
	 * @return string
	 */
	public static function get_plugin_slug(): string {
		return plugin_basename( EFML_PLUGIN );
	}

	/**
	 * Add new entry with its key on specific position in an array.
	 *
	 * @param array<int,mixed>|null $fields The array we want to change.
	 * @param int                   $position The position where the new array should be added.
	 * @param array<int,mixed>      $array_to_add The new array, which should be added.
	 *
	 * @return array<int,mixed>
	 */
	public static function add_array_in_array_on_position( array|null $fields, int $position, array $array_to_add ): array {
		if ( is_null( $fields ) ) {
			return array();
		}
		return array_slice( $fields, 0, $position, true ) + $array_to_add + array_slice( $fields, $position, null, true );
	}

	/**
	 * Return 404 site with a template.
	 *
	 * @return string
	 */
	public static function get_404_template(): string {
		global $wp_query;

		// bail if wp_query is not WP_Query.
		if ( ! $wp_query instanceof WP_Query ) {
			return '';
		}

		// set header.
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();

		// return the template.
		return get_404_template();
	}

	/**
	 * Download the given file from the given remote filesystem (FTP, FTPS or SFTP) into the given local file.
	 *
	 * The file is transferred in parts, so it is not loaded completely into memory (like with
	 * get_contents() of WordPress).
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @param WP_Filesystem_Base $filesystem The remote filesystem.
	 * @param string             $remote_file The path of the file on the remote filesystem.
	 * @param string             $local_file The absolute path of the local file.
	 *
	 * @return bool|null True if the file has been downloaded, false if the download failed, null if the filesystem
	 *                   does not support this (then the caller should use get_contents()).
	 */
	public static function download_from_remote_filesystem( WP_Filesystem_Base $filesystem, string $remote_file, string $local_file ): ?bool {
		$result = null;

		// use the native FTP connection.
		if ( $filesystem instanceof \WP_Filesystem_FTPext && $filesystem->link instanceof \FTP\Connection ) {
			$result = @ftp_get( $filesystem->link, $local_file, $remote_file, FTP_BINARY ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		// use the SFTP stream of the SSH2 connection.
		if ( $filesystem instanceof \WP_Filesystem_SSH2 ) {
			$result = @copy( $filesystem->sftp_path( $remote_file ), $local_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions
		}

		// use the FTP sockets connection.
		if ( $filesystem instanceof \WP_Filesystem_ftpsockets ) {
			$handle = fopen( $local_file, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( false === $handle ) {
				return false;
			}
			mbstring_binary_safe_encoding();
			$result = (bool) $filesystem->ftp->fget( $handle, $remote_file );
			reset_mbstring_encoding();
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}

		// bail if the filesystem is not supported.
		if ( is_null( $result ) ) {
			return null;
		}

		// remove the incomplete file, if the download failed.
		if ( ! $result && file_exists( $local_file ) ) {
			wp_delete_file( $local_file );
		}

		// return the result.
		return $result;
	}

	/**
	 * Return the WP Filesystem object.
	 *
	 * @param string $type The type to force.
	 *
	 * @return WP_Filesystem_Base
	 */
	public static function get_wp_filesystem( string $type = '' ): WP_Filesystem_Base {
		// get WP Filesystem-handler for local files if requested.
		if ( ! empty( $type ) && 'direct' === $type ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php'; // @phpstan-ignore requireOnce.fileNotFound
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php'; // @phpstan-ignore requireOnce.fileNotFound

			return new WP_Filesystem_Direct( false );
		}

		// get global WP Filesystem handler.
		require_once ABSPATH . '/wp-admin/includes/file.php'; // @phpstan-ignore requireOnce.fileNotFound
		\WP_Filesystem();
		global $wp_filesystem;

		// bail if "wp_filesystem" is not of "WP_Filesystem_Base".
		if ( ! $wp_filesystem instanceof WP_Filesystem_Base ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php'; // @phpstan-ignore requireOnce.fileNotFound
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php'; // @phpstan-ignore requireOnce.fileNotFound
			return new WP_Filesystem_Direct( false );
		}

		// return local object on any error.
		if ( $wp_filesystem->errors->has_errors() ) {
			// embed the local directory object.
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php'; // @phpstan-ignore requireOnce.fileNotFound
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php'; // @phpstan-ignore requireOnce.fileNotFound

			return new WP_Filesystem_Direct( false );
		}

		// return the requested filesystem object.
		return $wp_filesystem;
	}

	/**
	 * Return a value as string, if it is a string.
	 *
	 * @param mixed $value The value to check.
	 *
	 * @return string
	 */
	public static function get_as_string( mixed $value ): string {
		// bail if $value is not a string.
		if ( ! is_string( $value ) ) {
			return '';
		}

		// simply return the now checked string value.
		return $value;
	}

	/**
	 * Return whether the given table of this plugin exists for the actual website.
	 *
	 * On multisites the tables exist only for websites, where this plugin has been activated. But the hooks of
	 * this plugin also run after "switch_to_blog()" to other websites (e.g. during the export to them).
	 * Only existing tables are cached, so a table created later in the same request is detected.
	 *
	 * @param string $table     The name of the table without the prefix (e.g. "eml_logs").
	 * @param bool   $use_cache False to check the table also if it is known as existing (e.g. for tables of other
	 *                          plugins, which could be removed at any time).
	 *
	 * @return bool
	 */
	public static function is_table_available( string $table, bool $use_cache = true ): bool {
		global $wpdb;

		// the cache for existing tables.
		static $available = array();

		// get the full name of the table.
		$table_name = $wpdb->prefix . $table;

		// bail if the table is already known as existing.
		if ( $use_cache && isset( $available[ $table_name ] ) ) {
			return true;
		}

		// check the table.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// bail if the table does not exist.
		if ( $table_name !== $found ) {
			return false;
		}

		// remember it and return true.
		$available[ $table_name ] = true;
		return true;
	}

	/**
	 * Return a DB result list as array with unique datatype format.
	 *
	 * @param mixed $results The results from $wpdb->get_results().
	 *
	 * @return array<int,array<string>>
	 */
	public static function get_db_results( mixed $results ): array {
		// bail if results are not an array.
		if ( ! is_array( $results ) ) {
			return array();
		}

		// return the resulting array.
		return $results;
	}

	/**
	 * Return a DB single result as array with string as datatype.
	 *
	 * @param mixed $results The results from $wpdb->get_row().
	 *
	 * @return array<string,string>
	 */
	public static function get_db_result( mixed $results ): array {
		// bail if results are not an array.
		if ( ! is_array( $results ) ) {
			return array();
		}

		// return the resulting array.
		return $results;
	}

	/**
	 * Create JSON from given array.
	 *
	 * @param array<string|int,mixed>|WP_Error $source The source array.
	 * @param int                              $flag Flags to use for this JSON.
	 *
	 * @return string
	 */
	public static function get_json( array|WP_Error $source, int $flag = 0 ): string {
		// create JSON.
		$json = wp_json_encode( $source, $flag );

		// bail if creating the JSON failed.
		if ( ! $json ) {
			return '';
		}

		// return resulting JSON-string.
		return $json;
	}

	/**
	 * Get the name for a given interval in seconds.
	 *
	 * @param int $interval The interval in seconds.
	 *
	 * @return string
	 */
	public static function get_interval_by_time( int $interval ): string {
		foreach ( wp_get_schedules() as $name => $schedule ) {
			// bail if interval does not match.
			if ( $interval !== $schedule['interval'] ) {
				continue;
			}

			// return the name of this schedule.
			return (string) $name;
		}

		// return empty string if none has been found.
		return '';
	}

	/**
	 * Map the old interval name to the new.
	 *
	 * @param string $old_interval_name The old interval name.
	 *
	 * @return string
	 */
	public static function map_old_to_new_interval( string $old_interval_name ): string {
		// keep the intervals of this plugin and the disabled state (e.g. if the update runs again after an interruption).
		if ( str_starts_with( $old_interval_name, 'efml_' ) || str_starts_with( $old_interval_name, 'eml_disable' ) ) {
			return $old_interval_name;
		}

		$new_interval_name = 'efml_hourly';
		switch ( $old_interval_name ) {
			case 'daily':
				$new_interval_name = 'efml_24hourly';
				break;
			case 'twicedaily':
				$new_interval_name = 'efml_12hourly';
				break;
			case 'weekly':
				$new_interval_name = 'efml_weekly';
				break;
		}
		return $new_interval_name;
	}

	/**
	 * Return true if the current user has the given role.
	 *
	 * @param string $role The role to check.
	 * @return bool
	 */
	public static function has_current_user_role( string $role ): bool {
		// necessary to use logged in check.
		include_once ABSPATH . 'wp-includes/pluggable.php'; // @phpstan-ignore includeOnce.fileNotFound

		// bail if user is not logged in.
		if ( ! is_user_logged_in() ) {
			return false;
		}

		// get the user object.
		$user = wp_get_current_user();

		// bail if object could not be loaded.
		if ( ! $user instanceof WP_User ) { // @phpstan-ignore instanceof.alwaysTrue
			return false;
		}

		// return if role is in list of user-roles.
		return in_array( $role, $user->roles, true );
	}

	/**
	 * Return whether this WordPress runs in development mode (available since WordPress 6.3).
	 *
	 * @return bool
	 */
	public static function is_development_mode(): bool {
		return function_exists( 'wp_is_development_mode' ) && wp_is_development_mode( 'plugin' );
	}

	/**
	 * Return the plugin name.
	 *
	 * @return string
	 */
	public static function get_plugin_name(): string {
		// load the required file if the function is not available (frontend in WordPress < 6.8).
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugin_data = get_plugin_data( EFML_PLUGIN, false, false );
		if ( ! empty( $plugin_data['Name'] ) ) {
			return $plugin_data['Name'];
		}
		return '';
	}

	/**
	 * Return the absolute local filesystem-path (already trailed with slash) to the plugin.
	 *
	 * @return string
	 */
	public static function get_plugin_path(): string {
		return trailingslashit( plugin_dir_path( EFML_PLUGIN ) );
	}

	/**
	 * Return whether block support is available in this WordPress project.
	 *
	 * @return bool
	 */
	public static function is_block_support_enabled(): bool {
		return class_exists( 'WP_Block_Type_Registry' );
	}

	/**
	 * Register the styles of the shared components (logos of the services, cards) and return their handle.
	 *
	 * Use the handle as dependency of other styles or enqueue it.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return string
	 */
	public static function register_components_style(): string {
		// register them once.
		if ( ! wp_style_is( 'efml-components', 'registered' ) ) {
			wp_register_style(
				'efml-components',
				self::get_plugin_url() . 'admin/components.css',
				array(),
				self::get_file_version( self::get_plugin_dir() . 'admin/components.css' )
			);
		}

		// return the handle.
		return 'efml-components';
	}

	/**
	 * Return the allowed HTML for cards (see get_card()): the HTML of icons and the link of the card.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return array<string,array<string,bool>>
	 */
	public static function get_allowed_html_for_cards(): array {
		return array_merge(
			self::get_allowed_html_for_icons(),
			array(
				'a' => array(
					'href'   => true,
					'class'  => true,
					'target' => true,
					'rel'    => true,
				),
			)
		);
	}

	/**
	 * Return the HTML of a card for an object, e.g. an external source (see admin/components.css).
	 *
	 * Show several cards in an element with the class "efml-cards".
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @param string                                 $url         The URL the card links to.
	 * @param string                                 $icon        The HTML of its icon (e.g. from get_service_icon()).
	 * @param string                                 $label       Its label.
	 * @param string                                 $description Its description (text).
	 * @param array{target?: string, class?: string} $args Further settings: the target of the link and further classes.
	 *
	 * @return string
	 */
	public static function get_card( string $url, string $icon, string $label, string $description = '', array $args = array() ): string {
		// collect the attributes of the link.
		$attributes = ' href="' . esc_url( $url ) . '" class="efml-card' . ( ! empty( $args['class'] ) ? ' ' . esc_attr( $args['class'] ) : '' ) . '"';
		if ( ! empty( $args['target'] ) ) {
			$attributes .= ' target="' . esc_attr( $args['target'] ) . '" rel="noopener noreferrer"';
		}

		// return the card.
		return '<a' . $attributes . '>' . $icon . '<span class="efml-card-label">' . esc_html( $label ) . '</span>' . ( '' !== $description ? '<span class="efml-card-description">' . esc_html( $description ) . '</span>' : '' ) . '</a>';
	}

	/**
	 * Enqueue the styles of the shared components outside the pages of this plugin (e.g. in the media dialog) and let
	 * extensions add the styles with the logos of their services.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @return void
	 */
	public static function enqueue_components_style(): void {
		// enqueue our styles.
		wp_enqueue_style( self::register_components_style() );

		/**
		 * Enqueue the styles with the logos of the services of an extension, where this plugin shows them outside
		 * of its pages: in the media dialog of the editors and in its tab "From external source".
		 *
		 * The logos use the rule ".efml-<name of the service>:before" (or ".efml-<name> > *:before"), their size is
		 * set by this plugin. Use "efml-components" as dependency of the styles.
		 *
		 * @since 6.1.0 Available since 6.1.0.
		 */
		do_action( 'efml_enqueue_service_logos' );
	}

	/**
	 * Return the HTML of the logo of a service as icon (see admin/components.css).
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @param string $name The name of the service (or of the protocol).
	 *
	 * @return string
	 */
	public static function get_service_icon( string $name ): string {
		return '<span class="efml-service-icon efml-' . esc_attr( sanitize_html_class( $name ) ) . '" aria-hidden="true"></span>';
	}

	/**
	 * Return the version of the given file.
	 *
	 * With WP_DEBUG or plugin-debug enabled its @filemtime().
	 * Without this it is the plugin-version.
	 *
	 * @param string $filepath The absolute path to the requested file.
	 *
	 * @return string
	 */
	public static function get_file_version( string $filepath ): string {
		// check for WP_DEBUG.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			return (string) filemtime( $filepath );
		}

		$plugin_version = EFML_PLUGIN_VERSION;

		/**
		 * Filter the used file version (for JS- and CSS-files, which get enqueued).
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 *
		 * @param string $plugin_version The plugin-version.
		 * @param string $filepath The absolute path to the requested file.
		 */
		return apply_filters( 'efml_enqueued_file_version', $plugin_version, $filepath );
	}

	/**
	 * Return the plugin logo in an img Element.
	 *
	 * @return string
	 */
	public static function get_logo_img(): string {
		return '<img src="' . self::get_plugin_url() . 'gfx/logo.png" alt="">';
	}

	/**
	 * Return the list of all sites in the multisite.
	 *
	 * @param int $exclude_blog_id A blog ID to exclude.
	 *
	 * @return array<int,object>
	 */
	public static function get_blogs( int $exclude_blog_id = 0 ): array {
		// bail if this is not a multisite.
		if ( ! is_multisite() ) {
			return array();
		}

		// query for the list of blogs.
		global $wpdb;
		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'
	            SELECT blog_id
	            FROM ' . $wpdb->blogs . '
	            WHERE site_id = ' . $wpdb->siteid . "
	            AND spam = '0'
	            AND deleted = '0'
	            AND archived = '0'
	            AND blog_id != %d",
				$exclude_blog_id
			)
		);
	}

	/**
	 * Return list of possible mime types for settings.
	 *
	 * @return array<string,string>
	 */
	public static function get_possible_mime_types_for_settings(): array {
		// get possible mime types.
		$mime_types = array();
		foreach ( self::get_possible_mime_types() as $mime_type => $settings ) {
			$mime_types[ $mime_type ] = $settings['label'];
		}

		// return the resulting list of possible mime types for the settings.
		return $mime_types;
	}

	/**
	 * Generate URL from its components.
	 *
	 * This is essentially the opposite of built-in php function, parse_url().
	 *
	 * @source https://www.hashbangcode.com/snippets/reverse-parseurl-php-function
	 *
	 * @param array<string,mixed> $parsed_url The parts of the parse_url() array.
	 *
	 * @return string The reconstructed URL.
	 */
	public static function rebuild_url( array $parsed_url ): string {
		$parts = array(
			'credentials' => '',
			'port'        => '',
		);

		$parts['scheme'] = isset( $parsed_url['scheme'] ) ? $parsed_url['scheme'] . '://' : '';
		$parts['host']   = $parsed_url['host'] ?? '';

		if ( isset( $parsed_url['port'] ) ) {
			if ( ( 'http' === $parsed_url['scheme'] && '80' !== $parsed_url['port'] ) || ( 'https' === $parsed_url['scheme'] && '443' !== $parsed_url['port'] ) ) {
				$parts['port'] = ':' . $parsed_url['port'];
			}
		}

		$parts['username'] = $parsed_url['username'] ?? '';
		$parts['password'] = $parsed_url['password'] ?? '';
		if ( ! empty( $parts['username'] ) && ! empty( $parts['password'] ) ) {
			$parts['credentials'] = $parts['username'] . ':' . $parts['password'] . '@';
		}

		$parts['path']     = $parsed_url['path'] ?? '';
		$parts['query']    = isset( $parsed_url['query'] ) ? '?' . $parsed_url['query'] : '';
		$parts['fragment'] = isset( $parsed_url['fragment'] ) ? '#' . $parsed_url['fragment'] : '';

		return $parts['scheme'] .
				$parts['credentials'] .
				$parts['host'] .
				$parts['port'] .
				$parts['path'] .
				$parts['query'] .
				$parts['fragment'];
	}

	/**
	 * Return the a11n window hint.
	 *
	 * @return string
	 */
	public static function get_a11n_window_hint(): string {
		return '<span class="screen-reader-text"> ' . __( 'opens a new window', 'external-files-in-media-library' ) . '</span>';
	}

	/**
	 * Return whether the given local path (with or without "file://") is located in the base directory,
	 * which is allowed for local files. For not existing files the directory of the file is checked.
	 *
	 * This uses the same base directory as the import of local files: the document root of the hosting
	 * (or the parent directory of ABSPATH), changeable via the filter "efml_file_base".
	 *
	 * @param string $path The path to check.
	 *
	 * @return bool
	 */
	public static function is_local_path_allowed( string $path ): bool {
		// remove the protocol (also handles Windows paths like "file:///C:/…").
		$path = self::get_local_path_from_url( $path );

		// bail on empty path.
		if ( '' === $path ) {
			return false;
		}

		// get the real path. If the path itself does not exist (e.g., a file to create), use its directory.
		$real_path = realpath( $path );
		if ( ! $real_path ) {
			$real_path = realpath( dirname( $path ) );
		}

		// bail if no real path could be read.
		if ( ! $real_path ) {
			return false;
		}

		// get the hosting root.
		$base = null;
		if ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) ) {
			$base = sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) );
		} elseif ( defined( 'ABSPATH' ) ) {
			$base = dirname( ABSPATH );
		}

		/**
		 * Filter the allowed base directory for local files.
		 *
		 * @since 5.2.0 Available since 5.2.0.
		 * @param null|string $base The detected base directory.
		 */
		$base = apply_filters( 'efml_file_base', $base );

		// bail if no base could be read.
		if ( ! is_string( $base ) || '' === $base ) {
			return false;
		}

		// get the real path of the base.
		$base_real = realpath( $base );

		// bail if real path could not be read.
		if ( ! $base_real ) {
			return false;
		}

		// normalize both paths to forward slashes (on Windows realpath() returns backslashes).
		$real_path = untrailingslashit( wp_normalize_path( $real_path ) );
		$base_real = untrailingslashit( wp_normalize_path( $base_real ) );

		// return whether the path is the base or is located in it.
		return $real_path === $base_real || str_starts_with( $real_path, $base_real . '/' );
	}

	/**
	 * Remove the credentials from the given URL (e.g. "ftp://user:password@example.com/file.pdf" →
	 * "ftp://example.com/file.pdf"), e.g. for outputs of the REST API and the abilities.
	 *
	 * @since 6.2.0 Available since 6.2.0 (before only in the abilities).
	 *
	 * @param string $url The URL.
	 *
	 * @return string
	 */
	public static function mask_credentials_in_url( string $url ): string {
		// remove everything up to the last "@" before the path, the query or the fragment, as passwords could contain
		// an "@", too.
		return (string) preg_replace( '#^([a-z][a-z0-9+.\-]*://)[^/?\#\s]*@#i', '$1', $url );
	}

	/**
	 * Remove the credentials from all URLs in the given text (e.g. in the text of a log entry, which could contain
	 * URLs in HTML).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param string $text The text.
	 *
	 * @return string
	 */
	public static function mask_credentials_in_text( string $text ): string {
		// bail if the text could not contain a URL with credentials.
		if ( ! str_contains( $text, '://' ) || ! str_contains( $text, '@' ) ) {
			return $text;
		}

		// remove them from each URL: the credentials end before the path and never contain quotes or HTML.
		return (string) preg_replace( '#([a-z][a-z0-9+.\-]*://)[^/?\#\s"\'<>]*@#i', '$1', $text );
	}

	/**
	 * Return whether requests for files to private or reserved networks are allowed.
	 *
	 * Installations from before version 6.2.0 keep the behavior of their version (allowed), new installations
	 * have it disabled. Addresses of this website are always allowed by WordPress.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @return bool
	 */
	public static function is_private_network_allowed(): bool {
		$allowed = 1 === absint( get_option( self::OPTION_PRIVATE_NETWORKS, 1 ) );

		/**
		 * Filter whether requests for files to private or reserved networks are allowed.
		 *
		 * @since 6.2.0 Available since 6.2.0.
		 *
		 * @param bool $allowed True if they are allowed.
		 */
		return (bool) apply_filters( 'efml_allow_private_networks', $allowed );
	}

	/**
	 * Return the local file system path from a "file://" URL.
	 *
	 * Supports Unix paths ("file:///var/www/file.jpg" → "/var/www/file.jpg") and
	 * Windows paths ("file:///C:/inetpub/file.jpg" or "file://C:/inetpub/file.jpg" → "C:/inetpub/file.jpg").
	 * Strings without "file://" are returned unchanged (except the Windows-specific leading slash).
	 *
	 * @param string $url The URL or path.
	 *
	 * @return string
	 */
	public static function get_local_path_from_url( string $url ): string {
		// remove the protocol.
		if ( str_starts_with( strtolower( $url ), 'file://' ) ) {
			$url = substr( $url, 7 );

			// "file://localhost/path" is the same as "file:///path" (RFC 8089).
			if ( str_starts_with( strtolower( $url ), 'localhost/' ) ) {
				$url = substr( $url, 9 );
			}
		}

		// remove the leading slash before a Windows drive letter (e.g., "/C:/inetpub" → "C:/inetpub").
		if ( preg_match( '#^/[a-zA-Z]:[/\\\\]#', $url ) ) {
			$url = substr( $url, 1 );
		}

		// return the resulting path.
		return $url;
	}

	/**
	 * Return a "file://" URL for the given local file system path.
	 *
	 * The path is normalized to forward slashes, so the URL is identical on Unix
	 * ("/var/www/file.jpg" → "file:///var/www/file.jpg") and works on Windows
	 * ("C:\inetpub\file.jpg" → "file:///C:/inetpub/file.jpg").
	 *
	 * @param string $path The local path.
	 *
	 * @return string
	 */
	public static function get_file_url_from_path( string $path ): string {
		// normalize the path.
		$path = wp_normalize_path( $path );

		// return the URL with three slashes in every case.
		return 'file://' . ( str_starts_with( $path, '/' ) ? '' : '/' ) . $path;
	}

	/**
	 * Return the given text reduced to the few HTML-elements we use in log entries and result texts.
	 *
	 * This is intentionally stricter than wp_kses_post(): log entries can contain data from external
	 * servers (headers, error messages, file names) and must never contain attributes like "data-*"
	 * or event handlers ("class" is only allowed on "span" for the screen reader text).
	 *
	 * @param string $text The text to clean.
	 *
	 * @return string
	 */
	public static function kses_log( string $text ): string {
		return wp_kses(
			$text,
			array(
				'a'      => array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				),
				'br'     => array(),
				'code'   => array(),
				'em'     => array(),
				'i'      => array(),
				'b'      => array(),
				'strong' => array(),
				'p'      => array(),
				'span'   => array(
					'class' => true,
				),
			),
			array( 'http', 'https' )
		);
	}

	/**
	 * Return the URL with encoded chars, which are not allowed in URLs (e.g. umlauts or spaces).
	 *
	 * @param string $url The URL.
	 *
	 * @return string
	 */
	public static function encode_url( string $url ): string {
		return (string) preg_replace_callback(
			'/[^\x21-\x7E]/',
			static function ( array $matches ): string {
				return rawurlencode( $matches[0] );
			},
			$url
		);
	}

	/**
	 * Return the HTML code for an icon of the WordPress admin.
	 *
	 * Uses the SVG icon of WordPress (e.g. "core-admin/update", available since WordPress 7.2), if it is registered.
	 * Otherwise, the given Dashicon is used (e.g. in older WordPress versions).
	 *
	 * @param string $icon_name The name of the SVG icon (e.g. "core-admin/update").
	 * @param string $dashicon  The class of the Dashicon as fallback (e.g. "dashicons-update").
	 * @param string $label     The accessible label (optional, the icon is hidden for screen readers without it).
	 * @param int    $size      The size in pixel.
	 *
	 * @return string
	 */
	public static function get_icon( string $icon_name, string $dashicon, string $label = '', int $size = 20 ): string {
		// use the SVG icon, if it is registered.
		if ( function_exists( 'wp_get_icon' ) && class_exists( 'WP_Icons_Registry' ) && \WP_Icons_Registry::get_instance()->is_registered( $icon_name ) ) {
			$svg_size = (int) round( $size * 4 / 3 );
			$svg      = wp_get_icon(
				$icon_name,
				array(
					'size'  => $svg_size,
					'label' => $label,
				)
			);
			if ( '' !== $svg ) {
				return '<span class="efml-icon svg-icon"' . ( '' !== $label ? ' title="' . esc_attr( $label ) . '"' : '' ) . '>' . $svg . '</span>';
			}
		}

		// use the Dashicon otherwise.
		if ( '' !== $label ) {
			return '<span class="efml-icon dashicons ' . esc_attr( $dashicon ) . '" role="img" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '"></span>';
		}
		return '<span class="efml-icon dashicons ' . esc_attr( $dashicon ) . '" aria-hidden="true"></span>';
	}

	/**
	 * Return the allowed HTML for the output of icons via wp_kses() (see @get_icon()).
	 *
	 * @return array<string,array<string,bool>>
	 */
	public static function get_allowed_html_for_icons(): array {
		// the attributes for accessibility.
		$a11y = array(
			'role'        => true,
			'aria-label'  => true,
			'aria-hidden' => true,
			'focusable'   => true,
			'class'       => true,
		);

		// return the list.
		return array(
			'span'     => array_merge( $a11y, array( 'title' => true ) ),
			'svg'      => array_merge(
				$a11y,
				array(
					'xmlns'        => true,
					'viewbox'      => true,
					'width'        => true,
					'height'       => true,
					'fill'         => true,
					'stroke'       => true,
					'stroke-width' => true,
					'style'        => true,
				)
			),
			'g'        => array( 'fill' => true ),
			'path'     => array(
				'd'         => true,
				'fill'      => true,
				'fill-rule' => true,
				'clip-rule' => true,
			),
			'circle'   => array(
				'cx'   => true,
				'cy'   => true,
				'r'    => true,
				'fill' => true,
			),
			'rect'     => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
				'fill'   => true,
			),
			'polygon'  => array(
				'points' => true,
				'fill'   => true,
			),
			'title'    => array(),
			'polyline' => array(
				'points' => true,
				'fill'   => true,
			),
		);
	}

	/**
	 * Return whether all words of the given search are contained in the given texts (case-insensitive).
	 *
	 * @param string            $search The search.
	 * @param array<int,string> $texts  List of texts (e.g. a label and search terms).
	 *
	 * @return bool
	 */
	public static function is_search_matching( string $search, array $texts ): bool {
		// get the words of the search.
		$words = preg_split( '/\s+/', trim( $search ), -1, PREG_SPLIT_NO_EMPTY );

		// bail if no word is given.
		if ( empty( $words ) ) {
			return false;
		}

		// get the texts as one text.
		$haystack = implode( ' ', $texts );

		// check each word.
		foreach ( $words as $word ) {
			if ( false === mb_stripos( $haystack, $word ) ) {
				return false;
			}
		}

		// return true as all words are contained.
		return true;
	}

	/**
	 * Return the URL of a documentation of this plugin in the language of the actual user (German or English).
	 *
	 * @param string $name The name of the documentation file without extension (e.g. "constants" or "import/directories").
	 *
	 * @return string
	 */
	public static function get_documentation_url( string $name ): string {
		// get the suffix for the language of the user.
		$suffix = str_starts_with( get_user_locale(), 'de' ) ? '_de' : '';

		// return the URL.
		return 'https://github.com/threadi/external-files-in-media-library/blob/master/docs/' . $name . $suffix . '.md';
	}

	/**
	 * Return the mime types, which a plugin allows for its own upload (e.g. only images in a form).
	 *
	 * WordPress passes them as fourth parameter to the hook "wp_check_filetype_and_ext".
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param mixed $mimes The mime types of the upload.
	 *
	 * @return array<string,string> The list or an empty array, if the upload uses the list of WordPress.
	 */
	public static function get_mime_types_of_upload( mixed $mimes ): array {
		// bail if no own list is given.
		if ( ! is_array( $mimes ) || empty( $mimes ) ) {
			return array();
		}

		// bail if it contains the complete list of WordPress, as it is no restriction then.
		if ( empty( array_diff_assoc( get_allowed_mime_types(), $mimes ) ) ) {
			return array();
		}

		// return the own list.
		return $mimes;
	}

	/**
	 * Return the mime type of the given file extension from a list of mime types in the format of WordPress.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param string               $extension  The file extension (e.g. "xml").
	 * @param array<string,string> $mime_types The mime types with their extensions as key (e.g. "jpg|jpeg|jpe").
	 *
	 * @return string The mime type or an empty string, if the extension is not part of the list.
	 */
	public static function get_mime_type_of_extension( string $extension, array $mime_types ): string {
		foreach ( $mime_types as $extensions => $mime_type ) {
			if ( in_array( $extension, explode( '|', strtolower( (string) $extensions ) ), true ) ) {
				return (string) $mime_type;
			}
		}

		// return an empty string, as it is not part of the list.
		return '';
	}
}
