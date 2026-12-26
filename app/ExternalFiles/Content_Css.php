<?php
/**
 * File to replace the URLs of external files in CSS files, which page builders have created.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Helper;

/**
 * Object to replace the URLs of external files in CSS files.
 *
 * Many page builders save background images in own CSS files. If such a file contains a URL, which has to be replaced, a
 * changed copy of it is used in the page. The original file is never changed.
 *
 * The name of the copy depends on the path, the time and the size of the original file and on the version of the URLs. So
 * each change results in a new copy.
 *
 * @since 7.0.0 Available since 7.0.0.
 */
class Content_Css {
	/**
	 * Name of the directory in the uploads directory.
	 */
	public const DIRECTORY = 'efml-css';

	/**
	 * Name of the cron hook to delete old copies.
	 */
	public const CRON_HOOK = 'efml_clean_content_css';

	/**
	 * Max. size of CSS files, which are changed.
	 */
	private const MAX_SIZE = 5 * MB_IN_BYTES;

	/**
	 * Instance of actual object.
	 *
	 * @var ?Content_Css
	 */
	private static ?Content_Css $instance = null;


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
	 * @return Content_Css
	 */
	public static function get_instance(): Content_Css {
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
		add_action( self::CRON_HOOK, array( $this, 'clean' ) );
	}

	/**
	 * Use changed copies of CSS files in the given HTML, if they contain URLs, which have to be replaced.
	 *
	 * @param string $html The HTML of the page.
	 *
	 * @return string
	 */
	public function replace( string $html ): string {
		return (string) ( preg_replace_callback(
			'#<link\s[^>]*?(?<=\s)href=(["\'])([^"\'>]+?\.css(?:[?\#][^"\'>]*)?)\1[^>]*>#i',
			function ( array $matches ): string {
				// bail if the browser compares the content of the file.
				if ( false !== stripos( $matches[0], 'integrity=' ) ) {
					return $matches[0];
				}
				$url = $this->get_url_of_copy( html_entity_decode( $matches[2], ENT_QUOTES, 'UTF-8' ) );
				return '' !== $url ? str_replace( $matches[2], esc_url( $url ), $matches[0] ) : $matches[0];
			},
			$html
		) ?? $html );
	}

	/**
	 * Return the URL of the changed copy of the given CSS file.
	 *
	 * @param string $url The URL of the CSS file.
	 *
	 * @return string An empty string, if the file does not need a copy.
	 */
	private function get_url_of_copy( string $url ): string {
		// get the path of the file.
		$url  = $this->get_absolute_url( (string) preg_replace( '#[?\#].*$#', '', $url ) );
		$path = $this->get_path( $url );
		if ( '' === $path ) {
			return '';
		}

		// get the name of the copy.
		$size = (int) filesize( $path );
		$name = md5( implode( '|', array( $url, (string) filemtime( $path ), (string) $size, (string) Content_Index::get_instance()->get_state()['version'], EFML_PLUGIN_VERSION ) ) );

		// use the existing copy or the marker, that none is necessary.
		$directory = $this->get_directory();
		$file      = $directory . $name . '.css';
		foreach ( array( $file, $directory . $name . '.none' ) as $existing ) {
			if ( file_exists( $existing ) ) {
				// keep files in use, see clean().
				if ( filemtime( $existing ) < time() - WEEK_IN_SECONDS ) {
					touch( $existing ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch
				}
				return $existing === $file ? $this->get_directory_url() . $name . '.css' : '';
			}
		}

		// bail if the file is too large.
		if ( $size > self::MAX_SIZE ) {
			return '';
		}

		// get the changed content.
		$css     = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$new_css = Content_Urls::get_instance()->replace( $css );

		// remember that nothing has to be changed.
		if ( $new_css === $css ) {
			$this->save( $name . '.none', '' );
			return '';
		}

		// save the copy. The original file is used, if this is not possible.
		return $this->save( $name . '.css', $this->get_with_absolute_urls( $new_css, $url ) ) ? $this->get_directory_url() . $name . '.css' : '';
	}

	/**
	 * Change the relative URLs in a CSS to absolute URLs, as the copy is saved in another directory.
	 *
	 * @param string $css The CSS.
	 * @param string $url The URL of its original file.
	 *
	 * @return string
	 */
	public function get_with_absolute_urls( string $css, string $url ): string {
		$base = trailingslashit( dirname( $url ) );

		// change "url( file )" and "@import 'file'".
		$css = (string) ( preg_replace( '~\burl\(\s*+(["\']?+)(?![a-z][a-z0-9+.-]*:|/|#|["\')])~i', 'url($1' . $base, $css ) ?? $css );
		return (string) ( preg_replace( '~@import\s*+(["\'])(?![a-z][a-z0-9+.-]*:|/)~i', '@import $1' . $base, $css ) ?? $css );
	}

	/**
	 * Return the given URL with protocol and host.
	 *
	 * @param string $url The URL.
	 *
	 * @return string
	 */
	private function get_absolute_url( string $url ): string {
		if ( str_starts_with( $url, '//' ) ) {
			return ( is_ssl() ? 'https:' : 'http:' ) . $url;
		}
		if ( str_starts_with( $url, '/' ) && 1 === preg_match( '#^https?://[^/]+#i', home_url(), $matches ) ) {
			return $matches[0] . $url;
		}
		return $url;
	}

	/**
	 * Return the path of a CSS file, which could have been created by a page builder: in the uploads directory or
	 * somewhere else in the content directory, but not in a plugin or theme.
	 *
	 * @param string $url The absolute URL.
	 *
	 * @return string An empty string, if it is another file.
	 */
	private function get_path( string $url ): string {
		// compare the URLs without their protocol.
		$url     = rawurldecode( (string) preg_replace( '#^https?:#i', '', $url ) );
		$uploads = wp_get_upload_dir();
		foreach (
			array(
				$uploads['basedir'] => $uploads['baseurl'],
				WP_CONTENT_DIR      => content_url(),
			) as $base_dir => $base_url
		) {
			$base_url = trailingslashit( (string) preg_replace( '#^https?:#i', '', $base_url ) );
			if ( ! str_starts_with( $url, $base_url ) ) {
				continue;
			}

			// bail if this is a file of a plugin or theme, one of our copies or not a valid path.
			$file = substr( $url, strlen( $base_url ) );
			if ( 0 !== validate_file( $file ) || ! str_ends_with( strtolower( $file ), '.css' ) || 1 === preg_match( '#^(plugins|themes|mu-plugins|' . self::DIRECTORY . ')/#', $file ) ) {
				return '';
			}

			// return the path, if the file exists.
			$path = trailingslashit( $base_dir ) . $file;
			return is_file( $path ) && is_readable( $path ) ? $path : '';
		}
		return '';
	}

	/**
	 * Return the absolute path of the directory for the copies, with slash at its end.
	 *
	 * @return string
	 */
	public function get_directory(): string {
		return trailingslashit( wp_get_upload_dir()['basedir'] ) . self::DIRECTORY . '/';
	}

	/**
	 * Return the URL of the directory for the copies, with slash at its end.
	 *
	 * @return string
	 */
	private function get_directory_url(): string {
		return set_url_scheme( trailingslashit( wp_get_upload_dir()['baseurl'] ) . self::DIRECTORY . '/' );
	}

	/**
	 * Save a file in our directory: first with another name, so a parallel request never uses an incomplete file.
	 *
	 * @param string $name    The file name.
	 * @param string $content The content.
	 *
	 * @return bool
	 */
	private function save( string $name, string $content ): bool {
		$directory = $this->get_directory();

		// bail if the directory could not be created.
		if ( ! wp_mkdir_p( $directory ) || ! wp_is_writable( $directory ) ) {
			return false;
		}

		// delete old files in the background from now on.
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::CRON_HOOK );
		}

		// write the file. WP_Filesystem could need access data in the frontend, so it is not usable here.
		$temporary = $directory . $name . '.' . wp_generate_password( 8, false ) . '.tmp';
		if ( strlen( $content ) !== file_put_contents( $temporary, $content ) || ! rename( $temporary, $directory . $name ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			wp_delete_file( $temporary );
			return false;
		}

		// use the usual permissions for files.
		chmod( $directory . $name, defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		return true;
	}

	/**
	 * Delete copies, which have not been used for 30 days. Page caches could use them longer than the page itself.
	 *
	 * @return void
	 */
	public function clean(): void {
		// bail if there are no copies.
		$directory = $this->get_directory();
		if ( ! is_dir( $directory ) ) {
			return;
		}

		// check each file.
		foreach ( (array) scandir( $directory ) as $file ) {
			if ( is_string( $file ) && 1 === preg_match( '#\.(css|none|tmp)$#', $file ) && filemtime( $directory . $file ) < time() - MONTH_IN_SECONDS ) {
				wp_delete_file( $directory . $file );
			}
		}
	}

	/**
	 * Delete all copies and the schedule.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		Helper::delete_directory_recursively( untrailingslashit( $this->get_directory() ) );
	}
}
