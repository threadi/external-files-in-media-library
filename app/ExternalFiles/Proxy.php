<?php
/**
 * This file contains the proxy tasks.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Schedules\Check_Files;
use WP_Post;

/**
 * Object, which handles all proxy tasks.
 */
class Proxy {
	/**
	 * Marker if cache directory has been checked.
	 *
	 * @var bool
	 */
	private bool $cache_directory_checked = false;

	/**
	 * Instance of actual object.
	 *
	 * @var ?Proxy
	 */
	private static ?Proxy $instance = null;

	/**
	 * The slug for the query-var the proxy is using.
	 *
	 * @var string
	 */
	private string $slug = 'emlproxy';

	/**
	 * Name of the parameter for the version of a file in the URLs of the proxy.
	 */
	public const VERSION_PARAM = 'ver';

	/**
	 * Name of the post meta for the time of the last change of the files of an attachment.
	 */
	public const VERSION_META = 'efml_proxy_version';

	/**
	 * Name of the post meta, which marks files with an own directory in their URL of the proxy (e.g.
	 * "/emlproxy/4711/image.jpg"), as another file uses the same name.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 */
	public const DIRECTORY_META = 'efml_proxy_directory';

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
	 * @return Proxy
	 */
	public static function get_instance(): Proxy {
		if ( is_null( self::$instance ) ) {
			self::$instance = new static();
		}

		return self::$instance;
	}

	/**
	 * Initialize the proxy.
	 *
	 * @return void
	 */
	public function init(): void {
		// misc.
		add_action( 'wp_ajax_eml_reset_proxy', array( $this, 'reset_via_ajax' ) );
		add_filter( 'efml_file_prevent_proxied_url', array( $this, 'prevent_proxied_url' ), 10, 2 );

		// add the version of the file to the URLs of the proxy, which WordPress generates for the output.
		add_filter( 'wp_get_attachment_image_src', array( $this, 'add_version_to_image_src' ), PHP_INT_MAX, 2 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'add_version_to_srcset' ), PHP_INT_MAX, 5 );

		// use an own directory in the URL for files, whose name is already used by another file.
		add_action( 'added_post_meta', array( $this, 'check_name_on_meta_change' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'check_name_on_meta_change' ), 10, 3 );
		add_action( 'attachment_updated', array( $this, 'check_name_on_title_change' ), 10, 3 );
		add_filter( 'wp_content_img_tag', array( $this, 'add_directory_to_content_image' ), 5, 3 );

		// refresh the rewrite rules if a proxy setting has been changed.
		add_action( 'added_option', array( $this, 'refresh_on_proxy_setting_change' ), 10, 1 );
		add_action( 'updated_option', array( $this, 'refresh_on_proxy_setting_change' ), 10, 1 );

		/**
		 * Main init on each request.
		 *
		 * The proxy is always registered, as files, which could not be loaded by the browser (e.g. via FTP),
		 * are delivered via the proxy independent of the proxy settings (see File::is_proxy_required()).
		 */
		add_action( 'init', array( $this, 'wp_init' ), 10, 0 );

		/**
		 * Whitelist parameter for query-vars.
		 */
		add_filter( 'query_vars', array( $this, 'set_query_vars' ), 10, 1 );

		/**
		 * Run proxy to show called file.
		 */
		add_filter( 'template_include', array( $this, 'run' ), 10, 1 );

		/**
		 * Prevent the redirect of proxy URLs to their variant with trailing slash.
		 */
		add_filter( 'redirect_canonical', array( $this, 'prevent_canonical_redirect' ), PHP_INT_MAX, 1 );

		/**
		 * Answer HEAD requests for proxy URLs with the headers of the file.
		 */
		add_filter( 'exit_on_http_head', array( $this, 'allow_head_requests' ), 10, 1 );

		// bail if no proxy is enabled.
		if ( ! $this->is_any_proxy_enabled() ) {
			return;
		}

		// misc.
		add_filter( 'efml_table_column_file_source_dialog', array( $this, 'show_cache_state_in_info_dialog' ), 10, 2 );
		add_filter( 'efml_site_health_endpoints', array( $this, 'add_site_health_endpoint' ) );
	}

	/**
	 * Add rewrite rule for proxy.
	 *
	 * @return void
	 */
	public function wp_init(): void {
		add_rewrite_rule( $this->get_slug() . '/((?:[0-9]+/)?[a-zA-Z0-9-_.]+)?$', 'index.php?' . $this->get_slug() . '=$matches[1]', 'top' );
	}

	/**
	 * Whitelist the proxy-slug parameter in query-vars.
	 *
	 * @param array<string> $query_vars The query-vars of the actual request.
	 *
	 * @return array<string>
	 */
	public function set_query_vars( array $query_vars ): array {
		$query_vars[] = $this->get_slug();
		return $query_vars;
	}

	/**
	 * Run proxy to show the called file.
	 *
	 * Check if the given file is an external file. Only if it is valid, proxy this file.
	 * Otherwise, do nothing.
	 *
	 * @param string $template The template.
	 *
	 * @return string
	 */
	public function run( string $template ): string {
		// bail if this is not our proxy-slug.
		if ( ! $this->is_proxy_request() ) {
			return $template;
		}

		// get the query-value.
		$title = get_query_var( $this->get_slug() );

		// bail if the value is not a usable string (e.g. an array via "?emlproxy[]=x" or an overlong value).
		// This request can be sent by anyone, so we do not log it.
		if ( ! is_string( $title ) || strlen( $title ) > 1024 ) {
			return $this->get_not_found_template( $template );
		}

		// log this event.
		/* translators: %1$s will be replaced by the detected filename. */
		Log::get_instance()->create( sprintf( __( 'Proxy tries to load the filename %1$s.', 'external-files-in-media-library' ), '<code>' . esc_html( $title ) . '</code>' ), '', 'info', 2 );

		// get the attachment ID, if the file has an own directory (e.g. "4711/image.jpg").
		$request       = $this->parse_request( $title );
		$title         = $request['name'];
		$attachment_id = $request['id'];

		// first check if this is a locally saved file, which has its own names in the proxy (see Protected_Files).
		$dimensions     = array();
		$protected_file = Protected_Files::get_instance()->get_requested_file( $title, $attachment_id );

		// redirect to its public URL, if it is not protected anymore (e.g. as contents still contain its proxy URL).
		if ( ! empty( $protected_file ) && ! Protected_Files::get_instance()->is_stored( $protected_file['id'] ) && 'trash' !== get_post_status( $protected_file['id'] ) ) {
			Protected_Files::get_instance()->redirect_to_public_file( $protected_file['id'], $protected_file['name'] );
		}

		// otherwise try to get the file object with the complete requested name.
		$external_file_obj = ! empty( $protected_file ) ? Files::get_instance()->get_file( $protected_file['id'] ) : Files::get_instance()->get_file_by_title( $title, $attachment_id );

		// if no file has been found, check if a sized image has been requested, e.g. "example-150x150.jpg".
		if ( ! $external_file_obj instanceof File && 1 === preg_match( '/^(.+)-(\d+)x(\d+)\.([A-Za-z0-9]+)$/', $title, $matches ) ) {
			$dimensions        = array(
				absint( $matches[2] ),
				absint( $matches[3] ),
			);
			$external_file_obj = Files::get_instance()->get_file_by_title( $matches[1] . '.' . $matches[4], $attachment_id );

			// use the requested name, if it is not a size (e.g. "example-1920x1080.jpg" as name of the file itself).
			if ( ! $external_file_obj instanceof File ) {
				$external_file_obj = Files::get_instance()->get_file_by_former_title( $matches[1] . '.' . $matches[4], $attachment_id );
			}
			if ( $external_file_obj instanceof File ) {
				$title = $matches[1] . '.' . $matches[4];
			}
		}

		// use the file, which had this name before (e.g. before it has been edited or renamed).
		if ( ! $external_file_obj instanceof File ) {
			$external_file_obj = Files::get_instance()->get_file_by_former_title( $title, $attachment_id );
			if ( $external_file_obj instanceof File ) {
				$dimensions = array();
			}
		}

		// bail if no file object could be loaded, or the loaded object is not valid.
		if ( ! $external_file_obj || ! ( $external_file_obj instanceof File && $external_file_obj->is_valid() ) ) {
			// redirect to the actual URL of the file, if it has been an external file before (e.g. before its real
			// import or the restore of an exported file), as contents still contain its proxy URL.
			Former_Proxy_Urls::get_instance()->redirect( $title, $attachment_id );

			// log this event only in debug mode, as this request can be sent by anyone with any value.
			/* translators: %1$s will be replaced by the detected filename. */
			Log::get_instance()->create( sprintf( __( 'Proxy could not load the filename %1$s as external file.', 'external-files-in-media-library' ), '<code>' . esc_html( $title ) . '</code>' ), '', 'error', 2 );

			// fallback to 404.
			return $this->get_not_found_template( $template );
		}

		// bail if the file is in trash, as it should not be delivered anymore.
		if ( 'trash' === get_post_status( $external_file_obj->get_id() ) ) {
			// log this event only in debug mode, as this request can be sent by anyone with any value.
			/* translators: %1$s will be replaced by the detected filename. */
			Log::get_instance()->create( sprintf( __( 'Proxy will not deliver the filename %1$s as it is in trash.', 'external-files-in-media-library' ), '<code>' . esc_html( $title ) . '</code>' ), '', 'info', 2 );

			// fallback to 404.
			return $this->get_not_found_template( $template );
		}

		$true = true;
		/**
		 * Filter whether the proxy may deliver the given file.
		 *
		 * E.g. used to prevent the direct delivery of protected downloads of WooCommerce products.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 * @param bool $true True if the file could be delivered.
		 * @param File $external_file_obj The external file object.
		 */
		if ( ! apply_filters( 'efml_proxy_allow_delivery', $true, $external_file_obj ) ) {
			// log this event only in debug mode, as this request can be sent by anyone.
			/* translators: %1$s will be replaced by the detected filename. */
			Log::get_instance()->create( sprintf( __( 'Proxy will not deliver the filename %1$s as its delivery is not allowed.', 'external-files-in-media-library' ), '<code>' . esc_html( $title ) . '</code>' ), '', 'info', 2 );

			// fallback to 404.
			return $this->get_not_found_template( $template );
		}

		// deliver it from the protected directory (this ends the request, if the file exists).
		if ( ! empty( $protected_file ) ) {
			Protected_Files::get_instance()->deliver( $external_file_obj, $protected_file['name'] );
			return $this->get_not_found_template( $template );
		}

		// redirect to a signed URL, if this is a private file, which should not be delivered from the cache.
		$redirect_url = Private_Files::get_instance()->get_redirect_url( $external_file_obj, $dimensions );
		if ( '' !== $redirect_url ) {
			Private_Files::get_instance()->redirect( $redirect_url, $external_file_obj );
		}

		/**
		 * Run additional tasks before proxy tries to load a cached external file.
		 */
		do_action( 'efml_proxy_before', $external_file_obj );

		// deliver a variant of the image in another format (e.g. AVIF or WebP), if the browser supports it.
		Variants::get_instance()->deliver( $external_file_obj, $dimensions );

		// load an exported size of an image into the cache, so it is not created from the original image.
		$size_cached = ! empty( $dimensions ) && Sizes::get_instance()->cache_size( $external_file_obj, $dimensions );

		// deliver an exported size with its own format, if it differs from the image (e.g. WebP sizes of a JPEG).
		if ( $size_cached ) {
			$size = Sizes::get_instance()->find_by_dimensions( $external_file_obj->get_id(), $dimensions );
			if ( ! empty( $size['mime-type'] ) && $size['mime-type'] !== $external_file_obj->get_mime_type() && str_starts_with( (string) $size['mime-type'], 'image/' ) ) {
				Variants::get_instance()->output( $external_file_obj->get_cache_file( array( (int) $dimensions[0], (int) $dimensions[1] ) ), (string) $size['mime-type'], (string) ( $size['file'] ?? '' ), $external_file_obj );
			}
		}

		// if original file is not cached, do it now.
		if ( ! $size_cached && ! $external_file_obj->is_cached() ) {
			// log this event.
			Log::get_instance()->create( __( 'The proxy creates a cache for the file.', 'external-files-in-media-library' ), $external_file_obj->get_url( true ), 'info', 2 );

			// add it to cache.
			$external_file_obj->add_to_proxy();
		}

		// create a requested size from the original image, if it is not cached (e.g. as its exported size could not
		// be loaded from the external source).
		if ( ! empty( $dimensions ) && ! $size_cached ) {
			Sizes::get_instance()->create_size_from_original( $external_file_obj, $dimensions );
		}

		// remove the filter.
		remove_filter( 'efml_http_header_args', array( $external_file_obj, 'disable_check_for_unsafe_urls' ) );

		// get cached file path.
		$cached_file_path = $external_file_obj->get_cache_file( $dimensions );

		// get WP_Filesystem.
		$wp_filesystem = Helper::get_wp_filesystem();

		// bail if file does not exist.
		if ( ! $wp_filesystem->exists( $cached_file_path ) ) {
			// log this event.
			/* translators: %1$s will be replaced by the detected filename. */
			Log::get_instance()->create( sprintf( __( 'The requested file %1$s for the proxy does not exist.', 'external-files-in-media-library' ), '<code>' . esc_html( $cached_file_path ) . '</code>' ), $external_file_obj->get_url( true ), 'error' );

			// fallback to 404.
			return $this->get_not_found_template( $template );
		}

		// get the object of this file type.
		$file_type_obj = File_Types::get_instance()->get_type_object_by_mime_type( $external_file_obj->get_mime_type(), $external_file_obj );
		$file_type_obj->set_dimensions( $dimensions );

		// log this event.
		Log::get_instance()->create( __( 'Proxy will now output the cached filed.', 'external-files-in-media-library' ), $external_file_obj->get_url( true ), 'info', 2 );

		// output the proxied file.
		$file_type_obj->get_proxied_file();

		// fallback to 404.
		return $template;
	}

	/**
	 * Return the template for a file, which could not be delivered by the proxy: the 404 template of the theme with
	 * the HTTP status 404 (before, the template of the front page was used with the HTTP status 200).
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @param string $template The template WordPress has chosen for the request.
	 *
	 * @return string
	 */
	private function get_not_found_template( string $template ): string {
		global $wp_query;

		// mark the request as not found.
		if ( $wp_query instanceof \WP_Query ) {
			$wp_query->set_404();
		}
		status_header( 404 );
		nocache_headers();

		// use the 404 template of the theme, if it has one.
		$template_404 = get_404_template();
		return '' !== $template_404 ? $template_404 : $template;
	}

	/**
	 * Return whether the actual request is a request for the proxy.
	 *
	 * @return bool
	 */
	public function is_proxy_request(): bool {
		return ! empty( get_query_var( $this->get_slug() ) );
	}

	/**
	 * Prevent the canonical redirect for proxy URLs.
	 *
	 * Without this, WordPress redirects each proxy URL with 301 to its variant with trailing slash
	 * (e.g. "/emlproxy/example.pdf/"), if the permalinks end with a slash. This costs one more request
	 * per file and results in URLs with unusual endings.
	 *
	 * @param mixed $redirect_url The URL WordPress would redirect to, false if no redirect is planned.
	 *
	 * @return mixed
	 */
	public function prevent_canonical_redirect( mixed $redirect_url ): mixed {
		// bail if this is not a request for the proxy.
		if ( ! $this->is_proxy_request() ) {
			return $redirect_url;
		}

		// prevent the redirect.
		return false;
	}

	/**
	 * Send the headers for the caching of a file delivered by the proxy and answer conditional requests.
	 *
	 * Public files requested with their version (see add_version()) could be cached by browsers and CDNs for one day
	 * at most (and not longer than the cache of the proxy for their file type): their URL changes with every change
	 * of the file. Public files requested without version (e.g. URLs saved in the content) and private files are
	 * checked on every use. The ETag and Last-Modified are taken from the file in the cache of the proxy: if the
	 * browser has the actual file already, the request is answered with "304 Not Modified" and ends without the
	 * content.
	 *
	 * @param string $file              The absolute path to the file in the cache of the proxy.
	 * @param File   $external_file_obj The external file object.
	 *
	 * @return void
	 */
	public function send_cache_headers( string $file, File $external_file_obj ): void {
		// bail if headers are sent already or the file does not exist.
		if ( headers_sent() || ! file_exists( $file ) ) {
			return;
		}

		// get the values for the validation of the cache.
		$modified = absint( filemtime( $file ) );
		$etag     = '"' . dechex( $modified ) . '-' . dechex( absint( wp_filesize( $file ) ) ) . '"';

		// remove the headers of WordPress, which prevent the caching (e.g. for logged-in users).
		header_remove( 'Expires' );
		header_remove( 'Pragma' );
		header_remove( 'Last-Modified' );

		// send the headers.
		header( 'Cache-Control: ' . $this->get_cache_control( $external_file_obj, $this->is_versioned_request() ) );
		header( 'ETag: ' . $etag );
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $modified ) . ' GMT' );

		// bail if the browser has the actual file already.
		if ( $this->is_not_modified( $etag, $modified ) ) {
			status_header( 304 );
			exit;
		}
	}

	/**
	 * Return the value of the header "Cache-Control" for the given file delivered by the proxy.
	 *
	 * @param File $external_file_obj The external file object.
	 * @param bool $versioned         Whether the file has been requested with its version (since 6.0.0).
	 *
	 * @return string
	 */
	public function get_cache_control( File $external_file_obj, bool $versioned = true ): string {
		// private files and files, which not everyone could load, could only be cached by the browser of the visitor, which
		// checks them on every use.
		if ( $external_file_obj->is_private() || Access_Rules::get_instance()->is_restricted( $external_file_obj->get_id() ) ) {
			$cache_control = 'private, no-cache';
		} elseif ( ! $versioned ) {
			// files requested without version could be cached, but are checked on every use, as their URL does not
			// change, if the file is changed (e.g. by an image optimizer).
			$cache_control = 'public, no-cache';
		} else {
			// get the maximum age: one day, but not longer than the cache of the proxy for this file type.
			$max_age = DAY_IN_SECONDS;
			$hours   = absint( get_option( 'eml_' . strtolower( $external_file_obj->get_file_type_obj()->get_name() ) . '_proxy_max_age', 0 ) );
			if ( $hours > 0 ) {
				$max_age = min( $max_age, $hours * HOUR_IN_SECONDS );
			}
			$cache_control = 'public, max-age=' . $max_age;
		}

		/**
		 * Filter the value of the header "Cache-Control" for a file delivered by the proxy.
		 *
		 * Use e.g. "private, no-cache" for files, which are only delivered to some users.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 * @param string $cache_control The value of the header.
		 * @param File   $external_file_obj The external file object.
		 */
		return (string) apply_filters( 'efml_proxy_cache_control', $cache_control, $external_file_obj );
	}

	/**
	 * Return whether the actual request of the proxy contains the version of the file.
	 *
	 * @return bool
	 */
	public function is_versioned_request(): bool {
		return isset( $_GET[ self::VERSION_PARAM ] ) && is_string( $_GET[ self::VERSION_PARAM ] ) && '' !== $_GET[ self::VERSION_PARAM ]; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Return the URL of the proxy for the given name of a file (its title or the name of one of its sizes).
	 *
	 * Files, whose name is also used by another file, have an own directory, so the name itself stays unchanged.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int    $attachment_id The attachment ID.
	 * @param string $name          The name.
	 * @param bool   $directory     True to use the directory in any case.
	 *
	 * @return string
	 */
	public function get_file_url( int $attachment_id, string $name, bool $directory = false ): string {
		// add the directory.
		if ( $directory || $this->has_directory( $attachment_id ) ) {
			$name = $attachment_id . '/' . $name;
		}

		// return the URL for simple or pretty permalinks.
		return trailingslashit( get_home_url() ) . ( empty( get_option( 'permalink_structure', '' ) ) ? '?' . $this->get_slug() . '=' : $this->get_slug() . '/' ) . $name;
	}

	/**
	 * Return whether the given file has an own directory in its URL of the proxy.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return bool
	 */
	public function has_directory( int $attachment_id ): bool {
		return $attachment_id > 0 && 1 === absint( get_post_meta( $attachment_id, self::DIRECTORY_META, true ) );
	}

	/**
	 * Return the attachment ID (0 without directory) and the name of a request to the proxy, e.g. for
	 * "4711/image.jpg" or "image.jpg".
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param string $request The requested value.
	 *
	 * @return array{id: int, name: string}
	 */
	public function parse_request( string $request ): array {
		if ( 1 === preg_match( '#^([0-9]+)/(.+)$#', $request, $matches ) && absint( $matches[1] ) > 0 ) {
			return array(
				'id'   => absint( $matches[1] ),
				'name' => $matches[2],
			);
		}
		return array(
			'id'   => 0,
			'name' => $request,
		);
	}

	/**
	 * Check the name of a file, if its external URL has been set or changed.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param mixed $meta_id  The ID of the meta entry (not used).
	 * @param mixed $post_id  The post ID.
	 * @param mixed $meta_key The meta key.
	 *
	 * @return void
	 */
	public function check_name_on_meta_change( mixed $meta_id, mixed $post_id, mixed $meta_key ): void {
		if ( EFML_POST_META_URL === $meta_key && is_numeric( $post_id ) ) {
			$this->check_name( absint( $post_id ) );
		}
	}

	/**
	 * Check the name of a file, if its title has been changed.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param mixed $post_id     The post ID.
	 * @param mixed $post_after  The changed post.
	 * @param mixed $post_before The post before its change.
	 *
	 * @return void
	 */
	public function check_name_on_title_change( mixed $post_id, mixed $post_after, mixed $post_before ): void {
		// bail if this is not an attachment or its title is unchanged.
		if ( ! is_numeric( $post_id ) || ! $post_after instanceof WP_Post || ! $post_before instanceof WP_Post || 'attachment' !== $post_after->post_type || $post_after->post_title === $post_before->post_title ) {
			return;
		}

		// check the name.
		$this->check_name( absint( $post_id ) );
	}

	/**
	 * Use an own directory in the URL of the given file, if another file has the same name.
	 *
	 * The directory is never removed as long as the file is an external file, so its URL stays the same, even if the
	 * other file is deleted. Files with the same external URL (e.g. translations) could share their URL.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return void
	 */
	public function check_name( int $attachment_id ): void {
		global $wpdb;

		// bail if the file has a directory already.
		if ( $this->has_directory( $attachment_id ) ) {
			return;
		}

		// get the title and the external URL.
		$title = (string) get_post_field( 'post_title', $attachment_id, 'raw' );
		$url   = get_post_meta( $attachment_id, EFML_POST_META_URL, true );

		// bail if this is not an external file with a name.
		if ( '' === $title || ! is_string( $url ) || '' === $url || 'attachment' !== get_post_type( $attachment_id ) ) {
			return;
		}

		// search for another file with exactly this name, also in trash as it could be restored.
		$other_id = absint( $wpdb->get_var( $wpdb->prepare( 'SELECT p.`ID` FROM %i AS p INNER JOIN %i AS u ON u.`post_id` = p.`ID` AND u.`meta_key` = %s WHERE p.`post_type` = %s AND p.`post_title` = %s AND CAST( p.`post_title` AS BINARY ) = %s AND p.`ID` <> %d AND u.`meta_value` <> %s LIMIT 1', $wpdb->posts, $wpdb->postmeta, EFML_POST_META_URL, 'attachment', $title, $title, $attachment_id, $url ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		// bail if the name is unique.
		if ( 0 === $other_id ) {
			return;
		}

		// use the directory.
		$this->add_directory( $attachment_id );
	}

	/**
	 * Use an own directory in the URL of the given file.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return void
	 */
	public function add_directory( int $attachment_id ): void {
		// get the external file object and its actual URL.
		$external_file_obj = Files::get_instance()->get_file( $attachment_id );
		$old_url           = $external_file_obj->get_url();

		// save the marker.
		update_post_meta( $attachment_id, self::DIRECTORY_META, 1 );

		// use the new URL also in the metadata, if they contain the URL of the proxy.
		$metadata = get_post_meta( $attachment_id, '_wp_attachment_metadata', true );
		if ( is_array( $metadata ) && ! empty( $metadata['file'] ) && $metadata['file'] === $old_url && $external_file_obj->get_url() !== $old_url ) {
			$metadata['file'] = $external_file_obj->get_url();
			update_post_meta( $attachment_id, '_wp_attachment_metadata', wp_slash( $metadata ) );
		}
	}

	/**
	 * Use the actual URL of the proxy for images in contents, which have been inserted before the file got its own
	 * directory. Otherwise, they would show the other file with the same name.
	 *
	 * This is only possible for images with the attachment ID in their class (e.g. "wp-image-4711"). The contents
	 * themselves are not changed.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param mixed $filtered_image The HTML of the image.
	 * @param mixed $context        The context (not used).
	 * @param mixed $attachment_id  The attachment ID.
	 *
	 * @return mixed
	 */
	public function add_directory_to_content_image( mixed $filtered_image, mixed $context, mixed $attachment_id ): mixed {
		// bail if the image does not use the proxy or its file has no directory.
		$attachment_id = absint( $attachment_id );
		if ( ! is_string( $filtered_image ) || ! str_contains( $filtered_image, $this->get_slug() ) || ! $this->has_directory( $attachment_id ) ) {
			return $filtered_image;
		}

		// get the names of the file: its title and its former titles.
		$names = array_merge( array( Files::get_instance()->get_file( $attachment_id )->get_title() ), array_filter( (array) get_post_meta( $attachment_id, Files::FORMER_TITLES_META, false ), 'is_string' ) );

		// add the directory to the URLs with one of these names, also for sizes.
		$home = preg_quote( (string) preg_replace( '#^https?:#', '', trailingslashit( get_home_url() ) ), '#' );
		return (string) preg_replace_callback(
			'#(' . $home . '(?:' . $this->get_slug() . '/|\?' . $this->get_slug() . '=))([a-zA-Z0-9\-_.]+)(?![a-zA-Z0-9\-_./])#',
			static function ( array $matches ) use ( $names, $attachment_id ): string {
				if ( ! in_array( $matches[2], $names, true ) && ! in_array( (string) preg_replace( '/-\d+x\d+(\.[A-Za-z0-9]+)$/', '$1', $matches[2] ), $names, true ) ) {
					return $matches[0];
				}
				return $matches[1] . $attachment_id . '/' . $matches[2];
			},
			$filtered_image
		);
	}

	/**
	 * Return the version of the files of the given attachment for the URLs of the proxy: the time of their last
	 * change or, if they have not been changed since then, the time of their import or export.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return int
	 */
	public function get_version( int $attachment_id ): int {
		// get the time of the last change.
		$version = absint( get_post_meta( $attachment_id, self::VERSION_META, true ) );

		// use the time of the import or export, if the files have not been changed since then.
		if ( 0 === $version ) {
			$version = absint( get_post_meta( $attachment_id, 'eml_external_file_date', true ) );
		}

		/**
		 * Filter the version of the files of an attachment, which is added to the URLs of the proxy.
		 *
		 * Return 0 to use the URLs without version: browsers check the file then on every use.
		 *
		 * @since 6.0.0 Available since 6.0.0.
		 * @param int $version       The version.
		 * @param int $attachment_id The attachment ID.
		 */
		return absint( apply_filters( 'efml_proxy_file_version', $version, $attachment_id ) );
	}

	/**
	 * Mark the files of the given attachment as changed, so their URLs of the proxy get a new version.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return void
	 */
	public function set_changed( int $attachment_id ): void {
		// bail if no ID is given or the attachment does not exist (anymore).
		if ( $attachment_id <= 0 || ! get_post( $attachment_id ) instanceof \WP_Post ) {
			return;
		}

		// save the time, at least one more than before, so the version changes also within one second.
		update_post_meta( $attachment_id, self::VERSION_META, max( time(), absint( get_post_meta( $attachment_id, self::VERSION_META, true ) ) + 1 ) );
	}

	/**
	 * Add the version of the files of the given attachment to the given URL, if it is a URL of the proxy.
	 *
	 * @param string $url           The URL.
	 * @param int    $attachment_id The attachment ID.
	 *
	 * @return string
	 */
	public function add_version( string $url, int $attachment_id ): string {
		// bail if this is not a URL of the proxy or it has a version already.
		if ( ! $this->is_proxy_url( $url ) || str_contains( $url, self::VERSION_PARAM . '=' ) ) {
			return $url;
		}

		// get the version.
		$version = $this->get_version( $attachment_id );

		// bail if it is unknown.
		if ( 0 === $version ) {
			return $url;
		}

		// return the URL with version.
		return add_query_arg( self::VERSION_PARAM, $version, $url );
	}

	/**
	 * Return whether the given URL is a URL of the proxy.
	 *
	 * @param string $url The URL.
	 *
	 * @return bool
	 */
	private function is_proxy_url( string $url ): bool {
		// get the URL of the website without scheme, as WordPress could use another scheme for the output.
		$home = (string) preg_replace( '#^https?:#', '', trailingslashit( get_home_url() ) );
		$url  = (string) preg_replace( '#^https?:#', '', $url );

		// return whether the URL is a URL of the proxy with pretty or simple permalinks.
		return str_starts_with( $url, $home . $this->get_slug() . '/' ) || str_starts_with( $url, $home . '?' . $this->get_slug() . '=' );
	}

	/**
	 * Add the version of the file to the URL of the proxy of an image, e.g. for featured images.
	 *
	 * @param mixed $image         The image data (URL, width, height, whether it is resized) or false.
	 * @param mixed $attachment_id The attachment ID.
	 *
	 * @return mixed
	 */
	public function add_version_to_image_src( mixed $image, mixed $attachment_id ): mixed {
		// bail if this is not a usable image.
		if ( ! is_array( $image ) || empty( $image[0] ) || ! is_string( $image[0] ) ) {
			return $image;
		}

		// add the version.
		$image[0] = $this->add_version( $image[0], absint( $attachment_id ) );

		// return the image data.
		return $image;
	}

	/**
	 * Add the version of the file to the URLs of the proxy in the "srcset" of an image.
	 *
	 * @param mixed  $sources       The sources.
	 * @param mixed  $size_array    The requested size.
	 * @param string $image_src     The URL of the image.
	 * @param mixed  $image_meta    The metadata of the image.
	 * @param int    $attachment_id The attachment ID.
	 *
	 * @return mixed
	 */
	public function add_version_to_srcset( mixed $sources, mixed $size_array, string $image_src, mixed $image_meta, int $attachment_id ): mixed {
		// bail if the sources are not usable.
		if ( ! is_array( $sources ) ) {
			return $sources;
		}

		// add the version to each source.
		foreach ( $sources as $key => $source ) {
			if ( is_array( $source ) && ! empty( $source['url'] ) && is_string( $source['url'] ) ) {
				$sources[ $key ]['url'] = $this->add_version( $source['url'], $attachment_id );
			}
		}

		// return the sources.
		return $sources;
	}

	/**
	 * Return whether the browser has the actual file already, according to its conditional headers.
	 *
	 * @param string $etag     The ETag of the file.
	 * @param int    $modified The time of the last modification of the file.
	 *
	 * @return bool
	 */
	private function is_not_modified( string $etag, int $modified ): bool {
		// only GET and HEAD requests could be answered with 304.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return false;
		}

		// check the ETag, if the browser sends one (it takes precedence over the date).
		$if_none_match = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : '';
		if ( '' !== $if_none_match ) {
			if ( '*' === trim( $if_none_match ) ) {
				return true;
			}
			foreach ( explode( ',', $if_none_match ) as $value ) {
				// compare weakly, e.g. if a CDN or compression marked the ETag as weak.
				if ( preg_replace( '#^W/#', '', trim( $value ) ) === $etag ) {
					return true;
				}
			}
			return false;
		}

		// check the date.
		$if_modified_since = isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ) : '';
		if ( '' === $if_modified_since ) {
			return false;
		}
		$since = strtotime( $if_modified_since );
		return false !== $since && $modified <= $since;
	}

	/**
	 * Allow HEAD requests for proxy URLs.
	 *
	 * WordPress ends HEAD requests before "template_include" is used. Then the proxy could not run and the
	 * response would be an empty HTML document without the headers of the file. This affects e.g. link checkers
	 * and CDNs. The proxy only sends the headers on HEAD requests, not the content of the file.
	 *
	 * @param mixed $do_exit Whether WordPress should end the HEAD request.
	 *
	 * @return mixed
	 */
	public function allow_head_requests( mixed $do_exit ): mixed {
		// bail if this is not a request for the proxy.
		if ( ! $this->is_proxy_request() ) {
			return $do_exit;
		}

		// let the proxy handle this request.
		return false;
	}

	/**
	 * Set to refresh the rewrite rules on next request.
	 *
	 * @return void
	 */
	public function set_refresh(): void {
		$transient_obj = Transients::get_instance()->add();
		$transient_obj->set_action( array( 'ExternalFilesInMediaLibrary\ExternalFiles\Proxy', 'do_refresh' ) );
		$transient_obj->set_name( 'eml_refresh_rewrite_rules' );
		$transient_obj->save();
	}

	/**
	 * Update slugs on request.
	 *
	 * @return void
	 * @noinspection PhpUnused
	 */
	public static function do_refresh(): void {
		// register our rewrite rule, as it is missing if the plugin has been activated in this request after "init".
		self::get_instance()->wp_init();

		// flush the permalinks.
		flush_rewrite_rules();

		// delete marker.
		Helper::delete_hint( 'eml_refresh_rewrite_rules' );
	}

	/**
	 * Refresh the rewrite rules on the next request, if one of the proxy settings has been changed.
	 *
	 * Otherwise, the rewrite rule of the proxy could be missing if the rules have been flushed while it was
	 * not registered, which results in 404 for all proxied files until the permalinks are saved again.
	 *
	 * @param string $option The name of the changed option.
	 *
	 * @return void
	 */
	public function refresh_on_proxy_setting_change( string $option ): void {
		// bail if this could not be one of our proxy settings.
		if ( ! str_starts_with( $option, 'eml_' ) ) {
			return;
		}

		// collect the proxy settings of all file types (e.g. "eml_images_proxy" and "eml_images_mode").
		$proxy_settings = array();
		foreach ( File_Types::get_instance()->get_file_types_as_objects() as $file_type_obj ) {
			$name             = strtolower( $file_type_obj->get_name() );
			$proxy_settings[] = 'eml_' . $name . '_proxy';
			$proxy_settings[] = 'eml_' . $name . '_mode';
		}

		// bail if this is not one of our proxy settings.
		if ( ! in_array( $option, $proxy_settings, true ) ) {
			return;
		}

		// bail if the refresh is already planned.
		if ( Transients::get_instance()->get_transient_by_name( 'eml_refresh_rewrite_rules' )->is_set() ) {
			return;
		}

		// plan the refresh.
		$this->set_refresh();
	}

	/**
	 * Return the slug this proxy is using for URLs.
	 *
	 * @return string
	 */
	public function get_slug(): string {
		$slug = $this->slug;

		// show deprecated warning for the old hook name.
		$slug = apply_filters_deprecated( 'eml_proxy_slug', array( $slug ), '5.0.0', 'efml_proxy_slug' );

		/**
		 * Filter the slug for the proxy-URL.
		 *
		 * @since 1.0.0 Available since 1.0.0.
		 *
		 * @param string $slug The slug.
		 */
		return apply_filters( 'efml_proxy_slug', $slug );
	}

	/**
	 * Return the cache-directory for proxied external files.
	 * Handles also the existence of the directory.
	 *
	 * @return string
	 */
	public function get_cache_directory(): string {
		// get setting for the proxy path.
		$path_part = get_option( 'eml_proxy_path', 'cache/eml/' );

		// create string with the path for the directory.
		$path = trailingslashit( WP_CONTENT_DIR ) . $path_part;

		// show deprecated warning for the old hook name.
		$path = apply_filters_deprecated( 'eml_proxy_path', array( $path ), '5.0.0', 'efml_proxy_path' );

		/**
		 * Filter the cache directory.
		 *
		 * @since 2.0.0 Available since 2.0.0.
		 * @param string $path The absolute path to the directory.
		 */
		$path = apply_filters( 'efml_proxy_path', $path );

		// create it if necessary.
		$this->create_cache_directory( $path );

		// return path.
		return $path;
	}

	/**
	 * Create cache directory.
	 *
	 * @param string $path The path to the cache directory.
	 * @return void
	 */
	private function create_cache_directory( string $path ): void {
		// check only once per request.
		if ( $this->cache_directory_checked ) {
			return;
		}
		$this->cache_directory_checked = true;

		// get the WP_Filesystem handler.
		$wp_filesystem = Helper::get_wp_filesystem();

		// create the directory if it does not exist yet, also its parent directories (e.g. "cache" in wp-content).
		if ( ! $wp_filesystem->exists( $path ) && ! Helper::create_directory( $path ) ) {
			/* translators: %1$s will be replaced by the path. */
			Log::get_instance()->create( sprintf( __( 'Proxy could not create cache directory %1$s.', 'external-files-in-media-library' ), $path ), '', 'error' );

			// do nothing more.
			return;
		}

		// run securing the cache directory.
		$this->secure_cache_directory( $path );
	}

	/**
	 * Delete the cache directory.
	 *
	 * @return void
	 */
	public function delete_cache_directory(): void {
		Helper::delete_directory_recursively( $this->get_cache_directory() );

		// check the directory again on the next use, so it will be created again.
		$this->cache_directory_checked = false;
	}

	/**
	 * Reset the proxy via AJAX request.
	 *
	 * @return void
	 */
	public function reset_via_ajax(): void {
		// check referer.
		check_ajax_referer( 'eml-reset-proxy-nonce', 'nonce' );

		// check capability.
		if ( ! current_user_can( EFML_CAP_NAME ) ) {
			wp_send_json( array() );
		}

		// reset by deleting the directory.
		$this->delete_cache_directory();

		// create answer dialog.
		$dialog = array(
			'detail' => array(
				'className' => 'efml',
				'title'     => __( 'Proxy has been reset', 'external-files-in-media-library' ),
				'texts'     => array(
					'<p>' . __( 'The proxy has been reset.', 'external-files-in-media-library' ) . '</p>',
				),
				'buttons'   => array(
					array(
						'action'  => 'closeDialog();',
						'variant' => 'primary',
						'text'    => __( 'OK', 'external-files-in-media-library' ),
					),
				),
			),
		);

		// log this event.
		Log::get_instance()->create( __( 'The proxy cache has been reset via AJAX.', 'external-files-in-media-library' ), '', 'info', 2 );

		// response with the dialog.
		wp_send_json( $dialog );
	}

	/**
	 * Return true if any proxy for any file is enabled.
	 *
	 * @return bool
	 */
	public function is_any_proxy_enabled(): bool {
		// check each supported file type.
		foreach ( File_Types::get_instance()->get_file_types() as $file_type ) {
			// bail if object does not exist.
			if ( ! class_exists( $file_type ) ) {
				continue;
			}

			// get the object.
			$file_type_obj = new $file_type( false );

			// bail if object is not a file type base object.
			if ( ! $file_type_obj instanceof File_Types_Base ) {
				continue;
			}

			// bail if proxy for this file type is not enabled.
			if ( ! $file_type_obj->is_proxy_enabled() ) {
				continue;
			}

			// return true if proxy is enabled.
			return true;
		}

		// return false if no proxy is enabled.
		return false;
	}

	/**
	 * Return whether proxy is enabled for single external file depending on its file type settings.
	 *
	 * @param bool $result               The result.
	 * @param File $external_file_object The file object.
	 *
	 * @return bool
	 */
	public function prevent_proxied_url( bool $result, File $external_file_object ): bool {
		// bail if result is already false.
		if ( ! $result ) {
			return false;
		}

		// return the result of proxy setting on file-type of this file.
		return $external_file_object->get_file_type_obj()->is_proxy_enabled();
	}

	/**
	 * Add info about proxy cache usage in info dialog for single external file.
	 *
	 * @param array<string,mixed> $dialog The dialog.
	 * @param File                $external_file The external file object.
	 *
	 * @return array<string,mixed>
	 */
	public function show_cache_state_in_info_dialog( array $dialog, File $external_file ): array {
		$dialog['texts'][] = '<p><strong>' . __( 'Proxied', 'external-files-in-media-library' ) . ':</strong> ' . ( $external_file->is_cached() ? __( 'will be used.', 'external-files-in-media-library' ) : __( 'will not be used.', 'external-files-in-media-library' ) ) . '</p>';
		return $dialog;
	}

	/**
	 * Secure the cache directory.
	 *
	 * We add files there depending on the used web-server.
	 *
	 * @param string $path The path to the directory.
	 *
	 * @return void
	 */
	public function secure_cache_directory( string $path ): void {
		// get WP Filesystem-handler.
		$wp_filesystem = Helper::get_wp_filesystem();

		// get file system permissions as int.
		$mode = 0644;
		/**
		 * Filter the filesystem permissions.
		 *
		 * @since 5.2.0 Available since 5.2.0.
		 * @param int $mode The mode as int, e.g., 0644.
		 */
		$mode = apply_filters( 'efml_fs_chmod', $mode );

		// add "index.php" to prevent directoryListing on each webserver.
		if ( ! $wp_filesystem->exists( $path . 'index.php' ) ) {
			// create the default content for this file.
			$index_php = '.';

			/**
			 * Change content of index.php to prevent access of cache file directory.
			 *
			 * @since 5.2.0 Available since 5.2.0.
			 * @param string $index_php The content of the file.
			 */
			$index_php = apply_filters( 'efml_cache_file_index_php', $index_php );

			// save the file.
			$wp_filesystem->put_contents( $path . 'index.php', $index_php, $mode );
		}

		// create a .htaccess with the required entries also if Apache is not used (could be nginx with .htaccess-support).
		if ( ! $wp_filesystem->exists( $path . '.htaccess' ) ) {
			// create the default content for this file.
			$htaccess = 'Require all denied';

			/**
			 * Change content of .htaccess to prevent access of cache files.
			 *
			 * @since 5.2.0 Available since 5.2.0.
			 * @param string $htaccess The content of the file.
			 */
			$htaccess = apply_filters( 'efml_cache_file_htaccess', $htaccess );

			// save the file.
			$wp_filesystem->put_contents( $path . '.htaccess', $htaccess, $mode );
		}

		// add "web.config" to prevent all requests for IIS webserver.
		if ( ! $wp_filesystem->exists( $path . 'web.config' ) ) {
			// create the default content for this file.
			$web_config = "<configuration>\n<system.webServer>\n<authorization>\n<deny users=\"*\" />\n</authorization>\n</system.webServer>\n</configuration>\n";

			/**
			 * Change content of web.config to prevent access of cache files.
			 *
			 * @since 5.2.0 Available since 5.2.0.
			 * @param string $htaccess The content of the file.
			 */
			$web_config = apply_filters( 'efml_cache_file_web_config', $web_config );

			// save the file.
			$wp_filesystem->put_contents( $path . 'web.config', $web_config, $mode );
		}

		// add the probe file used to check the public availability of this directory.
		if ( ! $wp_filesystem->exists( $path . $this->get_probe_file_name() ) ) {
			$wp_filesystem->put_contents( $path . $this->get_probe_file_name(), wp_generate_password( 32, false ), $mode );
		}
	}

	/**
	 * Add a custom endpoint for site health.
	 *
	 * @param array<int,array<string,mixed>> $endpoints List of endpoints.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function add_site_health_endpoint( array $endpoints ): array {
		// add the endpoint.
		$endpoints[] = array(
			'label'     => Helper::get_plugin_name() . ' ' . __( 'Proxy', 'external-files-in-media-library' ),
			'namespace' => 'efml/v1',
			'route'     => '/proxy/',
			'callback'  => array( $this, 'check_proxy' ),
			'args'      => array(),
		);

		// return the resulting list of endpoints.
		return $endpoints;
	}

	/**
	 * Return result after checking cronjob-states.
	 *
	 * @return array<string,mixed>
	 * @noinspection PhpUnused
	 */
	public function check_proxy(): array {
		// define default results.
		$result = array(
			'label'       => __( 'Proxy cache directory is protected', 'external-files-in-media-library' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'External Files in Media Library', 'external-files-in-media-library' ),
				'color' => 'gray',
			),
			'description' => __( 'We check the protection of the proxy cache directory.<br><strong>All ok with the directory!</strong>', 'external-files-in-media-library' ),
			'actions'     => '',
			'test'        => 'efml_test_proxy',
		);

		// get the state of the cache directory.
		$is_public = $this->is_cache_directory_public();

		// show a hint if the check could not be run.
		if ( is_null( $is_public ) ) {
			$result['label']       = __( 'Protection of the proxy cache directory could not be checked', 'external-files-in-media-library' );
			$result['status']      = 'recommended';
			$result['description'] = '<p>' . __( 'We tried to request a test file from the proxy cache directory of <em>External Files in Media Library</em>, but the request did not reach your site. This often happens if loopback requests are blocked, which is common on local or firewalled installations.', 'external-files-in-media-library' ) . '</p><p>' . __( 'This is not an error by itself. It only means we cannot tell you whether cached files are reachable from the outside.', 'external-files-in-media-library' ) . '</p>';

			// return this result.
			return $result;
		}

		// return the good result if the directory is protected.
		if ( ! $is_public ) {
			return $result;
		}

		// the directory is public - explain the consequence and how to fix it.
		$result['label']  = __( 'Proxy cache directory is publicly reachable', 'external-files-in-media-library' );
		$result['status'] = 'recommended';

		$result['description']  = '<p>' . __( 'Files cached by the proxy of <em>External Files in Media Library</em> can be requested directly through your web server, bypassing the proxy. Your web server appears to ignore the <code>.htaccess</code> file we placed in the cache directory, which is normal for nginx and Caddy.', 'external-files-in-media-library' ) . '</p>';
		$result['description'] .= '<p>' . __( 'Anyone who learns a cache URL can keep using it.', 'external-files-in-media-library' ) . '</p>';
		/* translators: %1$s will be replaced by the path of the cache directory. */
		$result['description'] .= '<p>' . sprintf( __( 'To close this gap, deny access to <code>%1$s</code> in your web server configuration. For nginx, add the following inside your server block and reload the configuration:', 'external-files-in-media-library' ), esc_html( $this->get_cache_url() ) ) . '</p>';
		$result['description'] .= '<code>location ^~ ' . esc_html( (string) wp_parse_url( $this->get_cache_url(), PHP_URL_PATH ) ) . " {\n    deny all;\n}</code>";
		$result['description'] .= '<p>' . __( 'If you cannot change the server configuration, ask your hosting provider to add this rule for you.', 'external-files-in-media-library' ) . '</p>';

		/* translators: %1$s will be replaced by a URL. */
		$result['actions'] = '<p><a href="' . esc_url( Helper::get_plugin_support_url() ) . '" target="_blank">' . __( 'Ask for help in our support forum', 'external-files-in-media-library' ) . '</a></p>';

		// return the result.
		return $result;
	}

	/**
	 * Return the public URL of the cache directory.
	 *
	 * @return string Empty string if the directory is not inside the content directory.
	 */
	public function get_cache_url(): string {
		// get the absolute paths, normalized for a reliable comparison.
		$cache_path   = wp_normalize_path( $this->get_cache_directory() );
		$content_path = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );

		// bail if the cache directory is outside the content directory - it has no public URL then.
		if ( ! str_starts_with( $cache_path, $content_path ) ) {
			return '';
		}

		// replace the path part with the matching URL.
		return trailingslashit( content_url() ) . substr( $cache_path, strlen( $content_path ) );
	}

	/**
	 * Return the name of the file used to check the public availability of the cache directory.
	 *
	 * @return string
	 */
	private function get_probe_file_name(): string {
		return 'efml-probe.txt';
	}

	/**
	 * Return whether the cache directory is publicly reachable via HTTP.
	 *
	 * @return bool|null True if reachable, false if blocked, null if it could not be checked.
	 */
	public function is_cache_directory_public(): ?bool {
		return $this->is_directory_public( $this->get_cache_directory(), $this->get_cache_url() );
	}

	/**
	 * Return whether files in the given directory, which has been secured by us, are publicly reachable.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param string $directory The absolute path of the directory with trailing slash.
	 * @param string $url       The URL of the directory with trailing slash.
	 *
	 * @return bool|null True if they are reachable, false if not, null if the check could not be run.
	 */
	public function is_directory_public( string $directory, string $url ): ?bool {
		// bail if no public URL could be determined.
		if ( '' === $url ) {
			return null;
		}

		// get the probe file.
		$probe_file = $directory . $this->get_probe_file_name();

		// bail if the probe file does not exist.
		if ( ! file_exists( $probe_file ) ) {
			return null;
		}

		// get its content, which is the token we expect in the response.
		$wp_filesystem = Helper::get_wp_filesystem();
		$token         = trim( (string) $wp_filesystem->get_contents( $probe_file ) );

		// bail if the token could not be read.
		if ( '' === $token ) {
			return null;
		}

		// request the probe file.
		$response = wp_remote_get(
			$url . $this->get_probe_file_name(),
			array(
				'timeout'   => 5,
				// the request goes to this website: like WordPress for its own requests to itself (e.g. WP-Cron and the
				// Site Health), the certificate is checked, if the hook "https_local_ssl_verify" of WordPress enables it.
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook of WordPress.
			)
		);

		// bail if the request itself failed - we cannot tell anything then.
		if ( is_wp_error( $response ) ) {
			return null;
		}

		// bail if the response is not a 200.
		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return false;
		}

		// compare the body with the token to rule out soft-404s and caching layers.
		return trim( wp_remote_retrieve_body( $response ) ) === $token;
	}
}
