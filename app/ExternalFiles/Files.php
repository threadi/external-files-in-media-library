<?php
/**
 * This file contains the main controller-object to handle external files operations.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Directory_Listing_Base;
use easyDirectoryListingForWordPress\Directory_Listings;
use easyDirectoryListingForWordPress\Init;
use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\File_Types\Image;
use ExternalFilesInMediaLibrary\ExternalFiles\File_Types\Pdf;
use ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Request;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use ExternalFilesInMediaLibrary\Services\Service_Base;
use ExternalFilesInMediaLibrary\Services\Services;
use WP_Post;
use WP_Query;
use WP_Term;

/**
 * Controller for external files-tasks.
 */
class Files {
	/**
	 * Name of the post meta with the former titles (file names) of an exported file, e.g. before it has been edited or renamed.
	 *
	 * @var string
	 */
	public const FORMER_TITLES_META = 'efml_former_titles';

	/**
	 * The name for the ability category.
	 */
	public const ABILITY_CATEGORY = 'efml';

	/**
	 * The beginning of the name of the option, which locks the creation of sizes of an image by the proxy (with the
	 * attachment ID).
	 */
	public const SIZES_LOCK_OPTION = 'efml_proxy_sizes_lock_';

	/**
	 * Instance of actual object.
	 *
	 * @var Files|null
	 */
	private static ?Files $instance = null;

	/**
	 * The ID of the attachment, which is deleted at the moment.
	 *
	 * @var int
	 */
	private int $deleting_attachment_id = 0;

	/**
	 * Constructor, not used as this a Singleton object.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning of this object.
	 *
	 * @return void
	 */
	private function __clone() { }

	/**
	 * Return instance of this object as singleton.
	 *
	 * @return Files
	 */
	public static function get_instance(): Files {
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
		// initialize the import.
		Import::get_instance()->init();

		// initialize the synchronization.
		Synchronization::get_instance()->init();

		// initialize the import runs for directories with many files.
		Import_Runs::get_instance()->init();

		// initialize the migrations from other offload plugins.
		Migrations::get_instance()->init();

		// initialize the use of the metadata of files from their source (alternative text, caption, description).
		Source_Metadata::get_instance()->init();

		// initialize the replacement of local URLs of exported and migrated files in contents.
		Local_Urls::get_instance()->init();
		Url_Index::get_instance()->init();

		// initialize the search for files in contents and the replacement of their URLs during the output.
		Content_Index::get_instance()->init();
		Content_Scan::get_instance()->init();
		Content_Urls::get_instance()->init();
		Content_Css::get_instance()->init();
		Content_Files::get_instance()->init();

		// initialize the redirect of proxy URLs of files, which are no external files anymore.
		Former_Proxy_Urls::get_instance()->init();

		// initialize the restore of exported files.
		Restore::get_instance()->init();
		Local_Copies::get_instance()->init();
		Working_Copies::get_instance()->init();

		// initialize the sizes of exported images.
		Sizes::get_instance()->init();

		// initialize the handling of uploads with sizes created in the browser.
		Client_Uploads::get_instance()->init();

		// initialize the work with local files of exported images.
		Local_Work::get_instance()->init();

		// initialize the deletion of exported files everywhere.
		Deletion::get_instance()->init();

		// initialize the delayed export of uploads.
		Delayed_Uploads::get_instance()->init();

		// initialize the events, which process the waiting tasks of attachments (e.g. delayed exports).
		Attachment_Tasks::get_instance()->init();

		// remove the planned events of deleted files.
		\ExternalFilesInMediaLibrary\Plugin\Background_Events::get_instance()->init();

		// initialize the export support.
		Export::get_instance()->init();

		// initialize the functions in the media dialog.
		Media_Dialog::get_instance()->init();

		// initialize REST API support.
		Rest::get_instance()->init();

		// initialize the file types support.
		File_Types::get_instance()->init();

		// initialize the file handling extensions.
		Extensions::get_instance()->init();

		// misc.
		add_action( 'add_meta_boxes_attachment', array( $this, 'add_media_box' ), 20, 1 );

		// main handling of external files in media tasks.
		add_filter( 'attachment_link', array( $this, 'get_attachment_link' ), 10, 2 );
		add_filter( 'wp_get_attachment_url', array( $this, 'get_attachment_url' ), 10, 2 );
		add_filter( 'media_row_actions', array( $this, 'change_media_row_actions' ), 20, 2 );
		add_filter( 'get_attached_file', array( $this, 'get_attached_file' ), 10, 2 );
		add_filter( 'image_downsize', array( $this, 'image_downsize' ), 10, 3 );
		add_action( 'import_end', array( $this, 'import_end' ), 10, 0 );
		add_filter( 'redirect_canonical', array( $this, 'disable_attachment_page' ) );
		add_filter( 'template_redirect', array( $this, 'disable_attachment_page' ) );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'get_image_srcset' ), 10, 5 );
		add_filter( 'wp_import_post_meta', array( $this, 'set_import_marker_for_attachments' ), 10, 2 );
		add_filter( 'wp_get_attachment_metadata', array( $this, 'get_attachment_metadata' ), 10, 2 );
		add_filter( 'pre_delete_attachment', array( $this, 'mark_attachment_deletion' ), PHP_INT_MAX, 2 );
		add_action( 'delete_attachment', array( $this, 'unmark_attachment_deletion' ), 1, 0 );
		add_action( 'delete_attachment', array( $this, 'log_url_deletion' ), 10, 1 );
		add_action( 'delete_attachment', array( $this, 'delete_file_from_cache' ), 10, 1 );
		add_filter( 'wp_calculate_image_srcset_meta', array( $this, 'check_srcset_meta' ), 10, 4 );
		add_filter( 'media_meta', array( $this, 'show_media_info_in_modal' ), 10, 2 );
		add_filter( 'wp_get_attachment_image_src', array( $this, 'prevent_images' ), 10, 2 );
		add_filter( 'is_protected_meta', array( $this, 'protect_meta_keys' ), 10, 3 );

		// add ajax hooks.
		add_action( 'wp_ajax_eml_switch_hosting', array( $this, 'switch_hosting_via_ajax' ), 10, 0 );

		// use our own hooks.
		add_filter( 'efml_http_directory_regex', array( $this, 'use_link_regex' ), 10, 2 );
		add_filter( 'efml_help_tabs', array( $this, 'add_help' ), 20 );
		add_filter( 'efml_external_file_infos', array( $this, 'prevent_not_allowed_mime_type' ), 10, 2 );
		add_filter( 'efml_filter_options', array( $this, 'add_filter_options' ) );
		add_action( 'efml_filter_query', array( $this, 'use_filter_options' ) );
		add_filter( 'efml_table_column_file_source_dialog', array( $this, 'show_external_source' ), 10, 2 );
		add_filter( 'efml_table_column_source_title', array( $this, 'get_external_source_title' ), 10, 2 );
		add_action( 'efml_show_file_info', array( $this, 'show_external_source_info' ) );
		add_filter( 'efml_add_url', array( $this, 'add_urls_by_hook' ), 10, 3 );
		add_action( 'efml_show_file_info', array( $this, 'show_debug_info' ) );

		// add admin actions.
		add_action( 'admin_action_eml_reset_thumbnails', array( $this, 'reset_thumbnails_by_request' ) );

		// initialize the abilities for the Abilities API.
		Abilities::get_instance()->init();
	}

	/**
	 * Return the URL of an external file.
	 *
	 * @param string $url               The URL.
	 * @param int    $attachment_id     The attachment-ID.
	 *
	 * @return string
	 */
	public function get_attachment_url( string $url, int $attachment_id ): string {
		// get external file object by given attachment ID.
		$external_file_obj = $this->get_file( $attachment_id );

		// return the original URL if this URL-file is not valid or not available or is using a not allowed mime type.
		if ( false === $external_file_obj->is_valid() || false === $external_file_obj->is_available() || false === $external_file_obj->is_mime_type_allowed() ) {
			return $url;
		}

		// use local URL if the URL has been locally saved.
		if ( false !== $external_file_obj->is_locally_saved() ) {
			// get upload directory settings.
			$upload_dir = wp_get_upload_dir();

			// bail if any error occurred.
			if ( false !== $upload_dir['error'] ) {
				return $url;
			}

			// return our own attachment URL.
			return trailingslashit( $upload_dir['baseurl'] ) . $external_file_obj->get_attachment_url();
		}

		// return the extern URL.
		return $external_file_obj->get_url();
	}

	/**
	 * Disable attachment-page-links for external files, if this is enabled.
	 *
	 * @param string $url               The URL.
	 * @param ?int   $attachment_id     The attachment ID.
	 *
	 * @return string
	 */
	public function get_attachment_link( string $url, ?int $attachment_id ): string {
		// show deprecated warning for the old hook name.
		$false = apply_filters_deprecated( 'eml_attachment_link', array( false, $url, $attachment_id ), '5.0.0', 'efml_attachment_link' );

		/**
		 * Filter if attachment link should not be changed.
		 *
		 * @since 2.0.0 Available since 2.0.0.
		 *
		 * @param bool $false True if URL should not be changed.
		 * @param string $url The given URL.
		 * @param ?int $attachment_id The ID of the attachment.
		 */
		if ( false !== apply_filters( 'efml_attachment_link', $false, $url, $attachment_id ) ) {
			return $url;
		}

		// get the external file object.
		$external_file_obj = $this->get_file( absint( $attachment_id ) );

		// bail if file is not valid.
		if ( ! $external_file_obj->is_valid() ) {
			return $url;
		}

		// bail if attachment pages are not disabled.
		if ( 0 === absint( get_option( 'eml_disable_attachment_pages', 0 ) ) ) {
			return $url;
		}

		// return the external URL (in WP-admin not proxied).
		return $external_file_obj->get_url( is_admin() );
	}

	/**
	 * Return all external files in media library.
	 *
	 * @return array<int,File>
	 */
	public function get_files(): array {
		$query = array(
			'post_type'      => 'attachment',
			'post_status'    => array( 'inherit', 'trash' ),
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filter for additional data.
				array(
					'key'     => EFML_POST_META_URL,
					'compare' => 'EXISTS',
				),
			),
			'posts_per_page' => -1,
			'fields'         => 'ids',
		);

		/**
		 * Filter the query to load all external files.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param array<string,mixed> $query The query.
		 */
		$query = apply_filters( 'efml_files_query', $query );

		// run the query.
		$result = new WP_Query( $query );

		// bail on no results.
		if ( 0 === $result->post_count ) {
			return array();
		}

		// collect the results.
		$results = array();

		// loop through them.
		foreach ( $result->get_posts() as $attachment_id ) {
			// bail if attachment_id is not an ID.
			if ( ! is_int( $attachment_id ) ) {
				continue;
			}

			// get the object of the external file.
			$external_file_obj = $this->get_file( $attachment_id );

			// bail if object is not an external file.
			if ( ! $external_file_obj->is_valid() ) {
				continue;
			}

			// add the object to the list.
			$results[] = $external_file_obj;
		}

		// return the resulting list.
		return $results;
	}

	/**
	 * Log the deletion of external URLs in media library.
	 *
	 * @param int $attachment_id  The attachment_id which will be deleted.
	 *
	 * @return void
	 */
	public function log_url_deletion( int $attachment_id ): void {
		// get the external file object.
		$external_file_obj = $this->get_file( $attachment_id );

		// bail if it is not an external file.
		if ( ! $external_file_obj->is_valid() ) {
			return;
		}

		// show deprecated warning for the old hook name.
		do_action_deprecated( 'eml_file_delete', array( $external_file_obj ), '5.0.0', 'efml_file_delete' );

		/**
		 * Run additional tasks for URL deletion.
		 *
		 * @since 2.0.0 Available since 2.0.0.
		 * @param File $external_file_obj The object, which has been deleted.
		 */
		do_action( 'efml_file_delete', $external_file_obj );

		// log deletion.
		Log::get_instance()->create( __( 'URL has been deleted from media library.', 'external-files-in-media-library' ), $external_file_obj->get_url( true ), 'success', 1 );
	}

	/**
	 * Return external file object of single attachment by given ID without checking its validity.
	 *
	 * @param int $attachment_id    The attachment_id where we want to call the File-object.
	 *
	 * @return File
	 */
	public function get_file( int $attachment_id ): File {
		return new File( $attachment_id );
	}

	/**
	 * Return external file object by a given URL.
	 * Also checks for validity of the object.
	 *
	 * @param string $url The URL we use to search.
	 *
	 * @return false|File
	 */
	public function get_file_by_url( string $url ): false|File {
		// bail if URL is empty.
		if ( empty( $url ) ) {
			return false;
		}

		// find the attachment with the given URL (via the index of the database).
		$attachment_id = Url_Index::get_instance()->find( $url );

		// bail if none has been found.
		if ( 0 === $attachment_id ) {
			return false;
		}

		// get the external file object for the match.
		$external_file_obj = $this->get_file( $attachment_id );

		// bail if the external file object is not valid.
		if ( ! $external_file_obj->is_valid() ) {
			return false;
		}

		// return the object.
		return $external_file_obj;
	}

	/**
	 * Mark the post meta keys we use for external files as protected.
	 *
	 * Without this each user who is allowed to edit an attachment could set these fields
	 * (e.g., via custom fields or XML-RPC) and turn any attachment into an "external file"
	 * with any URL, which our proxy would then request.
	 *
	 * @param mixed $is_protected Whether the key is protected.
	 * @param mixed $meta_key The meta key.
	 * @param mixed $meta_type The type of object the meta is for.
	 *
	 * @return mixed
	 */
	public function protect_meta_keys( mixed $is_protected, mixed $meta_key, mixed $meta_type ): mixed {
		// bail if this is not for posts or the key is already protected.
		if ( $is_protected || 'post' !== $meta_type || ! is_string( $meta_key ) ) {
			return $is_protected;
		}

		// return whether the given key is one of our own meta keys.
		return in_array( $meta_key, $this->get_meta_keys(), true );
	}

	/**
	 * Return the post meta keys of this plugin, which are saved on attachments.
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @return array<int,string>
	 */
	public function get_meta_keys(): array {
		// define the list of our own meta keys.
		$meta_keys = array(
			EFML_POST_META_URL,
			EFML_POST_META_AVAILABILITY,
			EFML_POST_IMPORT_MARKER,
			'eml_external_file_date',
			'eml_fields',
			'eml_service',
			'eml_locally_saved',
			'eml_proxied',
			'eml_synced',
			'eml_synced_time',
			Sync_Preview::STATE_META,
			Synchronization::HASH_META,
			Extensions\Sync_Changed_Files::CHANGE_META,
			'eml_job_id',
			'eml_exported_file',
			'efml_export_sources',
			'efml_former_export_sources',
			'efml_export_filename',
			'efml_export_folders',
			'efml_private_file',
			Access_Rules::META,
			'efml_woocommerce_product',
			'efml_export_queued',
			'efml_export_failed',
			'efml_multisite_attachment_id',
			\ExternalFilesInMediaLibrary\Plugin\Network\Media_Library::META_CENTRAL_ID,
			\ExternalFilesInMediaLibrary\Plugin\Network\Media_Library::META_OVERRIDES,
			\ExternalFilesInMediaLibrary\Plugin\Network\Media_Library::META_ORIGIN_BLOG,
			\ExternalFilesInMediaLibrary\Plugin\Network\Media_Library::META_ORIGIN_ATTACHMENT,
			\ExternalFilesInMediaLibrary\Plugin\Network\Media_Library::META_VISIBILITY,
			\ExternalFilesInMediaLibrary\Services\Multisite::META_STAMP,
			\ExternalFilesInMediaLibrary\Plugin\Network\Media_Library::META_HASH,
			\ExternalFilesInMediaLibrary\Plugin\Network\Media_Library::META_BYTES,
			\ExternalFilesInMediaLibrary\Plugin\Network\Media_Library::META_LINKED,
			\ExternalFilesInMediaLibrary\Plugin\Network\Upload::META,
			\ExternalFilesInMediaLibrary\Plugin\Network\Unused::META_USAGE,
			\ExternalFilesInMediaLibrary\Plugin\Network\Unused::META_CHECKED,
			\ExternalFilesInMediaLibrary\Plugin\Network\Move::META_MOVED_FROM,
			'efml_dropbox_path',
			'efml_migration',
			'efml_migrated_file',
			Local_Urls::META,
			Local_Urls::SIZES_META,
			Sizes::META,
			Client_Uploads::META,
			self::FORMER_TITLES_META,
			Delayed_Uploads::META,
			Delayed_Uploads::BUSY_META,
			Delayed_Uploads::METADATA_META,
			Sizes::RETRY_META,
			Sizes::KEPT_ORIGINAL_META,
			Working_Copies::META,
			Proxy::VERSION_META,
			Proxy::DIRECTORY_META,
			\ExternalFilesInMediaLibrary\Services\Url_List_Base::META_IMPORTED_FROM,
			\ExternalFilesInMediaLibrary\ThirdParty\InstantImages::META_PROVIDER,
		);

		// the other post meta of the lists of URLs (e.g. their mapping of the fields) belong to the file of the list
		// itself, not to an external file: they are intentionally not part of this list, so they are kept, if the
		// file of a list is restored or switched to local.

		/**
		 * Filter the list of post meta keys of this plugin, which are protected against manual changes.
		 *
		 * @since 5.5.0 Available since 5.5.0.
		 * @param array<int,string> $meta_keys List of meta keys.
		 */
		$meta_keys = apply_filters( 'efml_protected_meta_keys', $meta_keys );

		// return the list.
		return $meta_keys;
	}

	/**
	 * Return external file object by its title.
	 * Also checks for validity of the object.
	 *
	 * If several files have this title, the one without an own directory in its URL of the proxy is returned.
	 *
	 * @param string $title         The title we use to search.
	 * @param int    $attachment_id The attachment ID from the directory in the URL of the proxy, 0 without directory.
	 *
	 * @return bool|File
	 */
	public function get_file_by_title( string $title, int $attachment_id = 0 ): bool|File {
		// bail if no title is given.
		if ( empty( $title ) ) {
			return false;
		}

		// return the file with the given ID, if it has this title.
		if ( $attachment_id > 0 ) {
			$external_file_obj = $this->get_file_for_proxy( $attachment_id );
			return $external_file_obj instanceof File && $external_file_obj->get_title() === $title ? $external_file_obj : false;
		}

		// query for attachments of this plugin with this title.
		$query  = array(
			'title'          => $title,
			'post_type'      => 'attachment',
			'post_status'    => array( 'inherit', 'trash' ),
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filter for additional data.
				array(
					'key'     => EFML_POST_META_URL,
					'compare' => 'EXISTS',
				),
			),
			'posts_per_page' => 2, // two are enough to know whether the title is unique.
			'no_found_rows'  => true,
			'fields'         => 'ids',
		);
		$result = new WP_Query( $query );

		// bail if no result is in the array.
		$posts = (array) $result->posts;
		if ( empty( $posts ) ) {
			return false;
		}

		// get the first entry or, if the title is not unique, the file which uses it in its URL without directory.
		$first         = reset( $posts );
		$attachment_id = $first instanceof WP_Post ? $first->ID : absint( $first );
		if ( count( $posts ) > 1 ) {
			$attachment_id = $this->get_first_file_with_name( $title );
		}

		// get the external file object for this attachment.
		$external_file_obj = $this->get_file( $attachment_id );

		// bail if external file object is not valid.
		if ( ! $external_file_obj->is_valid() ) {
			return false;
		}

		// return the object.
		return $external_file_obj;
	}

	/**
	 * Return the external file, which used the given title (file name) before (e.g. before it has been edited or renamed).
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @param string $title         The former title.
	 * @param int    $attachment_id The attachment ID from the directory in the URL of the proxy, 0 without directory.
	 *
	 * @return bool|File
	 */
	public function get_file_by_former_title( string $title, int $attachment_id = 0 ): bool|File {
		// bail if no title is given.
		if ( empty( $title ) ) {
			return false;
		}

		// return the file with the given ID, if it had this title.
		if ( $attachment_id > 0 ) {
			$external_file_obj = $this->get_file_for_proxy( $attachment_id );
			return $external_file_obj instanceof File && in_array( $title, (array) get_post_meta( $attachment_id, self::FORMER_TITLES_META, false ), true ) ? $external_file_obj : false;
		}

		// query for attachments with this former title.
		$query  = array(
			'post_type'      => 'attachment',
			'post_status'    => array( 'inherit', 'trash' ),
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filter for the former title.
				array(
					'key'   => self::FORMER_TITLES_META,
					'value' => $title,
				),
			),
			'posts_per_page' => 2,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		);
		$result = new WP_Query( $query );

		// get the IDs.
		$ids = array_map( 'absint', wp_list_pluck( array_map( 'get_post', (array) $result->posts ), 'ID' ) );

		// bail if no result is in the array.
		if ( empty( $ids ) ) {
			return false;
		}

		// get the external file object for this attachment or, if several files had this title, the first of them.
		$external_file_obj = $this->get_file( count( $ids ) > 1 ? $this->get_first_file_with_name( $title, true ) : $ids[0] );

		// return the object, if it is valid.
		return $external_file_obj->is_valid() ? $external_file_obj : false;
	}

	/**
	 * Return the external file with the given ID for a request to the proxy, or false if it does not exist.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return File|false
	 */
	private function get_file_for_proxy( int $attachment_id ): File|false {
		// bail if this is not an attachment with a usable status.
		$post = get_post( $attachment_id );
		if ( ! $post instanceof WP_Post || 'attachment' !== $post->post_type || ! in_array( $post->post_status, array( 'inherit', 'trash' ), true ) ) {
			return false;
		}

		// return the object, if it is an external file.
		$external_file_obj = $this->get_file( $attachment_id );
		return $external_file_obj->is_valid() ? $external_file_obj : false;
	}

	/**
	 * Return the ID of the file, which the URL of the proxy without directory delivers, if several files have the same
	 * name: files with exactly this name (also regarding upper and lower case) before others, files in trash at last,
	 * files without an own directory before others and the oldest of them.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param string $name   The name.
	 * @param bool   $former True to search in the former titles.
	 *
	 * @return int
	 */
	private function get_first_file_with_name( string $name, bool $former = false ): int {
		global $wpdb;

		// search in the former titles.
		if ( $former ) {
			return absint( $wpdb->get_var( $wpdb->prepare( 'SELECT p.`ID` FROM %i AS p INNER JOIN %i AS f ON f.`post_id` = p.`ID` AND f.`meta_key` = %s AND f.`meta_value` = %s INNER JOIN %i AS u ON u.`post_id` = p.`ID` AND u.`meta_key` = %s LEFT JOIN %i AS d ON d.`post_id` = p.`ID` AND d.`meta_key` = %s WHERE p.`post_type` = %s AND p.`post_status` IN ( %s, %s ) ORDER BY ( CAST( f.`meta_value` AS BINARY ) = %s ) DESC, ( p.`post_status` = %s ) ASC, ( d.`meta_id` IS NOT NULL ) ASC, p.`ID` ASC LIMIT 1', $wpdb->posts, $wpdb->postmeta, self::FORMER_TITLES_META, $name, $wpdb->postmeta, EFML_POST_META_URL, $wpdb->postmeta, Proxy::DIRECTORY_META, 'attachment', 'inherit', 'trash', $name, 'trash' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}

		// search in the titles.
		return absint( $wpdb->get_var( $wpdb->prepare( 'SELECT p.`ID` FROM %i AS p INNER JOIN %i AS u ON u.`post_id` = p.`ID` AND u.`meta_key` = %s LEFT JOIN %i AS d ON d.`post_id` = p.`ID` AND d.`meta_key` = %s WHERE p.`post_type` = %s AND p.`post_title` = %s AND p.`post_status` IN ( %s, %s ) ORDER BY ( CAST( p.`post_title` AS BINARY ) = %s ) DESC, ( p.`post_status` = %s ) ASC, ( d.`meta_id` IS NOT NULL ) ASC, p.`ID` ASC LIMIT 1', $wpdb->posts, $wpdb->postmeta, EFML_POST_META_URL, $wpdb->postmeta, Proxy::DIRECTORY_META, 'attachment', $name, 'inherit', 'trash', $name, 'trash' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * If file is deleted, delete also its proxy-cache, if set.
	 *
	 * @param int $attachment_id The ID of the attachment.
	 * @return void
	 */
	public function delete_file_from_cache( int $attachment_id ): void {
		// get the external file object.
		$external_file = $this->get_file( $attachment_id );

		// bail if it is not an external file.
		if ( ! $external_file->is_valid() ) {
			return;
		}

		// call cache file deletion.
		$external_file->delete_thumbs();
		$external_file->delete_cache();
	}

	/**
	 * Add meta box for external fields on media edit screen.
	 *
	 * @param WP_Post $post The requested post as object.
	 *
	 * @return void
	 */
	public function add_media_box( WP_Post $post ): void {
		// bail if user has not the capability.
		if ( ! current_user_can( EFML_CAP_NAME ) ) {
			return;
		}

		// get file by its ID.
		$external_file_obj = $this->get_file( $post->ID );

		// bail if this is not an external file.
		if ( ! $external_file_obj->is_valid() ) {
			return;
		}

		// add the box.
		add_meta_box( 'attachment_external_file', __( 'External file', 'external-files-in-media-library' ), array( $this, 'add_media_box_with_file_info' ), 'attachment', 'side', 'low' );
	}

	/**
	 * Create the content of the meta-box on media-edit-page.
	 *
	 * @param WP_Post $post The requested post as object.
	 *
	 * @return void
	 */
	public function add_media_box_with_file_info( WP_Post $post ): void {
		// get file by its ID.
		$external_file_obj = $this->get_file( $post->ID );

		// bail if this is not an external file.
		if ( ! $external_file_obj->is_valid() ) {
			return;
		}

		// get protocol handler for this URL.
		$protocol_handler = $external_file_obj->get_protocol_handler_obj();

		// bail if no protocol handler could be loaded.
		if ( ! $protocol_handler instanceof Protocol_Base ) {
			return;
		}

		// get URL for show depending on used protocol.
		$url_to_show = $protocol_handler->get_link();

		// get the unproxied file URL.
		$url = $external_file_obj->get_url( true );

		// output.
		?>
		<div class="misc-pub-external-file">
		<p>
			<?php echo esc_html__( 'External URL of this file:', 'external-files-in-media-library' ); ?><br>
			<?php
			if ( ! empty( esc_url( $url ) ) ) {
				?>
					<a href="<?php echo esc_url( $url ); ?>" title="<?php echo esc_attr( $url ); ?>" target="_blank"><?php echo esc_html( $url_to_show ); ?></a>
				<?php
			} else {
				echo '<code>' . esc_html( $url ) . '</code>';
			}

			// get the service of this file.
			$service_obj  = Services::get_instance()->get_service_by_name( $external_file_obj->get_service_name() );
			$platform_url = $service_obj instanceof Service_Base ? $service_obj->get_platform_url() : '';

			$instance = $this;
			/**
			 * Filter the URL of the platform, where the file is saved (e.g. the website of DropBox).
			 *
			 * @since 6.0.0 Available since 6.0.0.
			 * @param string $platform_url The URL (empty, if not available).
			 * @param File $external_file_obj The external file object.
			 * @param Files $instance The files object.
			 */
			$platform_url = (string) apply_filters( 'efml_file_platform_url', $platform_url, $external_file_obj, $instance );

			// show the link to the platform, if available.
			if ( '' !== $platform_url ) {
				/* translators: %1$s will be replaced by the name of the platform (e.g. DropBox). */
				$platform_title = sprintf( __( 'Go to %1$s', 'external-files-in-media-library' ), $service_obj instanceof Service_Base ? $service_obj->get_label() : $protocol_handler->get_title() );
				?>
				<br><a href="<?php echo esc_url( $platform_url ); ?>" target="_blank"><span class="dashicons dashicons-external"></span> <?php echo esc_html( $platform_title ); ?></a>
				<?php
			}
			?>
		</p>
		</div>
		<ul class="misc-pub-external-file">
			<?php
			$date = $external_file_obj->get_date();
			if ( ! empty( $date ) ) {
				?>
			<li>
				<span class="dashicons dashicons-clock"></span> <?php echo esc_html__( 'Imported at', 'external-files-in-media-library' ) . ' <code>' . esc_html( $date ); ?></code>
			</li>
				<?php
			}
			?>
		<li><span class="dashicons dashicons-yes-alt"></span>
		<?php
		if ( false !== $external_file_obj->is_locally_saved() ) {
			echo '<span class="eml-hosting-state">' . esc_html__( 'File is locally hosted.', 'external-files-in-media-library' ) . '</span>';
			if ( current_user_can( EFML_CAP_NAME ) && $protocol_handler->can_change_hosting() && $external_file_obj->get_file_type_obj()->is_proxy_enabled() ) {
				?>
					<a href="#" class="button dashicons dashicons-controls-repeat eml-change-host" title="<?php echo esc_attr__( 'Switch to extern', 'external-files-in-media-library' ); ?>">&nbsp;</a>
					<?php
			}
		} else {
			echo '<span class="eml-hosting-state">' . esc_html__( 'File is externally hosted.', 'external-files-in-media-library' ) . '</span>';
			if ( current_user_can( EFML_CAP_NAME ) && $protocol_handler->can_change_hosting() && $external_file_obj->get_file_type_obj()->is_proxy_enabled() ) {
				?>
					<a href="#" class="button dashicons dashicons-controls-repeat eml-change-host" title="<?php echo esc_attr__( 'Switch to local', 'external-files-in-media-library' ); ?>">&nbsp;</a>
					<?php
			}
		}
		?>
		</li>
		<?php
		if ( $external_file_obj->get_file_type_obj()->is_proxy_enabled() ) {
			?>
			<li>
				<?php
				if ( false !== $external_file_obj->is_cached() ) {
					echo '<span class="dashicons dashicons-yes-alt"></span> ' . esc_html__( 'File is delivered through proxied cache.', 'external-files-in-media-library' );
				} else {
					echo '<span class="dashicons dashicons-no-alt"></span> ' . esc_html__( 'File is not cached in proxy.', 'external-files-in-media-library' );
				}
				?>
			</li>
			<?php
		} else {
			?>
			<li>
				<?php
					echo '<span class="dashicons dashicons-no-alt"></span> ' . esc_html__( 'Proxy is disabled for this file type.', 'external-files-in-media-library' );
				?>
			</li>
			<?php
		}
		if ( $external_file_obj->has_credentials() ) {
			?>
			<li><span class="dashicons dashicons-lock"></span> <?php echo esc_html__( 'The external file is protected with login and password.', 'external-files-in-media-library' ); ?></li>
			<?php
		}
		if ( current_user_can( 'manage_options' ) ) {
			$this->show_log_link( $url );
		}
		if ( current_user_can( EFML_CAP_NAME ) && $external_file_obj->get_file_type_obj()->has_thumbs() ) {
			?>
			<li><span class="dashicons dashicons-images-alt"></span> <a href="<?php echo esc_url( $external_file_obj->get_thumbnail_reset_url() ); ?>"><?php echo esc_html__( 'Reset thumbnails', 'external-files-in-media-library' ); ?></a></li>
			<?php
		}
		?>
			<li><span class="dashicons dashicons-info"></span> <?php echo esc_html__( 'Mime type:', 'external-files-in-media-library' ); ?><br><code><?php echo esc_html( $external_file_obj->get_mime_type() ); ?></code></li>
			<?php

			// show deprecated warning for the old hook name.
			do_action_deprecated( 'eml_show_file_info', array( $external_file_obj ), '5.0.0', 'efml_show_file_info' );

			/**
			 * Add additional infos about this file.
			 *
			 * @since 4.0.0 Available since 4.0.0.
			 * @param File $external_file_obj The external file object.
			 */
			do_action( 'efml_show_file_info', $external_file_obj );
			?>
		</ul>
		<?php
	}

	/**
	 * Switch the hosting of a single file from "local to extern" or "extern to local".
	 *
	 * @return       void
	 */
	public function switch_hosting_via_ajax(): void {
		// check nonce.
		check_ajax_referer( 'eml-switch-hosting-nonce', 'nonce' );

		// bail if capability is not set.
		if ( ! current_user_can( EFML_CAP_NAME ) ) {
			return;
		}

		// create error-result.
		$result = array(
			'state'   => 'error',
			'message' => __( 'No ID given.', 'external-files-in-media-library' ),
		);

		// get ID.
		$attachment_id = absint( Request::get( INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT ) );

		// bail if ID is not given.
		if ( 0 === $attachment_id ) {
			wp_send_json( $result );
		}

		// bail if the user is not allowed to edit this file.
		if ( ! current_user_can( 'edit_post', $attachment_id ) ) {
			$result['message'] = __( 'You are not allowed to edit this file.', 'external-files-in-media-library' );
			wp_send_json( $result );
		}

		// get the file.
		$external_file_obj = $this->get_file( $attachment_id );

		// bail if this is not an external file.
		if ( ! $external_file_obj->is_valid() ) {
			$result = array(
				'state'   => 'error',
				'message' => __( 'Given file is not an external file.', 'external-files-in-media-library' ),
			);
			wp_send_json( $result );
		}

		// get the external URL.
		$url = $external_file_obj->get_url( true );

		/**
		 * Switch from local to external.
		 */
		if ( $external_file_obj->is_locally_saved() ) {
			// switch to external and show error if it runs in an error.
			if ( ! $external_file_obj->switch_to_external() ) {
				$result['message'] = __( 'Error during the switch to external hosting.', 'external-files-in-media-library' );
				wp_send_json( $result );
			}

			// create return message.
			$result = array(
				'state'   => 'success',
				'message' => __( 'File is now externally hosted.', 'external-files-in-media-library' ),
			);
		} else {
			/**
			 * Switch from external to local.
			 */

			// switch to local and show error if it runs in an error.
			if ( ! $external_file_obj->switch_to_local() ) {
				$result['message'] = __( 'Error during the switch to local hosting.', 'external-files-in-media-library' );
				wp_send_json( $result );
			}

			// create return message.
			$result = array(
				'state'   => 'success',
				'message' => __( 'File is locally hosted.', 'external-files-in-media-library' ),
			);
		}

		// log this event.
		/* translators: %1$s will be replaced by the file URL. */
		Log::get_instance()->create( __( 'File has been switched the hosting.', 'external-files-in-media-library' ), $url, 'success' );

		// send response as JSON.
		wp_send_json( $result );
	}

	/**
	 * Change media row actions for URL-files.
	 *
	 * @param array<string,string> $actions List of action.
	 * @param WP_Post              $post The Post.
	 *
	 * @return array<string,string>
	 */
	public function change_media_row_actions( array $actions, WP_Post $post ): array {
		// get the external file object.
		$external_file_obj = $this->get_file( $post->ID );

		// bail if this is not an external file.
		if ( ! $external_file_obj->is_valid() ) {
			return $actions;
		}

		// if file is not available, remove actions and show hint.
		if ( false === $external_file_obj->is_available() ) {
			// remove actions if file is not available.
			if ( ! empty( $actions['edit'] ) ) {
				unset( $actions['edit'] ); }
			if ( ! empty( $actions['copy'] ) ) {
				unset( $actions['copy'] ); }
			if ( ! empty( $actions['download'] ) ) {
				unset( $actions['download'] ); }

			// add a custom hint.
			$actions['eml-hint-availability'] = __( 'The external file is NOT available', 'external-files-in-media-library' );
		}

		// if file is using a not allowed mime type, remove action and show hint.
		if ( false === $external_file_obj->is_mime_type_allowed() ) {
			// remove actions if file mime type is not allowed.
			if ( ! empty( $actions['edit'] ) ) {
				unset( $actions['edit'] ); }
			if ( ! empty( $actions['copy'] ) ) {
				unset( $actions['copy'] ); }
			if ( ! empty( $actions['download'] ) ) {
				unset( $actions['download'] ); }

			// add a custom hint depending on capabilities.
			if ( current_user_can( 'manage_options' ) ) {
				$actions['eml-hint-mime'] = '<a href="' . esc_url( Settings::get_instance()->get_setting_url( 'eml_allowed_mime_types', 'eml_general' ) ) . '">' . __( 'Mime-type is not allowed', 'external-files-in-media-library' ) . '</a>';
			} else {
				$actions['eml-hint-mime'] = __( 'Mime-type is not allowed', 'external-files-in-media-library' );
			}
		}

		// return resulting list of actions.
		return $actions;
	}

	/**
	 * Mark the attachment, which will be deleted now, if no other filter prevents its deletion.
	 *
	 * @param WP_Post|false|null $delete Whether to go forward with the deletion (null) or not.
	 * @param WP_Post            $post The attachment.
	 *
	 * @return WP_Post|false|null
	 */
	public function mark_attachment_deletion( WP_Post|false|null $delete, WP_Post $post ): WP_Post|false|null {
		// bail if the deletion is prevented.
		if ( ! is_null( $delete ) ) {
			return $delete;
		}

		// mark this attachment.
		$this->deleting_attachment_id = $post->ID;

		// return the given value.
		return $delete;
	}

	/**
	 * Remove the marker for the deleted attachment, as WordPress has read its file path now.
	 *
	 * @return void
	 */
	public function unmark_attachment_deletion(): void {
		$this->deleting_attachment_id = 0;
	}

	/**
	 * Prevent output as external file if availability is not given.
	 *
	 * Hint: second parameter is mixed because some plugins (like Kadence Blocks Pro) use not-integer values there.
	 *
	 * @source https://developer.wordpress.org/reference/hooks/get_attached_file/
	 *
	 * @param false|string $file The file.
	 * @param mixed        $post_id The post-ID.
	 *
	 * @return false|string
	 */
	public function get_attached_file( false|string $file, mixed $post_id ): false|string {
		// convert a wrong parameter to the required format.
		if ( ! is_int( $post_id ) ) {
			$post_id = absint( $post_id );
		}

		// return the local file, while WordPress works with it (e.g. to create the sizes of an exported image again).
		if ( Local_Work::get_instance()->is_open( $post_id ) ) {
			return Local_Work::get_instance()->get_local_file( $post_id );
		}

		// return the local file of an exported image with local working copy (e.g. for image optimizers).
		$working_copy = Working_Copies::get_instance()->get_local_file( $post_id );
		if ( '' !== $working_copy ) {
			return $working_copy;
		}

		// return the local file of an upload, which has been exported in this request, as long as it exists.
		$new_file = New_Uploads::get_instance()->get_local_file( $post_id );
		if ( '' !== $new_file ) {
			return $new_file;
		}

		// get the external file object.
		$external_file_obj = $this->get_file( $post_id );

		// bail if this is not an external file.
		if ( ! $external_file_obj->is_valid() ) {
			return $file;
		}

		// return nothing to prevent output as file is not available and extern hosted OR is using a not allowed mime type.
		if ( false === $external_file_obj->is_mime_type_allowed() || ( false === $external_file_obj->is_available() && ! $external_file_obj->is_locally_saved() ) ) {
			return false;
		}

		// if file is extern hosted, remove the upload basedir-path before the URL.
		if ( is_string( $file ) && ! $external_file_obj->is_locally_saved() ) {
			$uploads = wp_get_upload_dir();
			$file    = str_replace( $uploads['basedir'] . '/', '', $file );
		}

		// return nothing during the deletion of an external hosted file with a URL as path (like ftp://).
		// otherwise WordPress checks the URL with is_dir() and is_file(), which results in anonymous
		// connections to the external server (e.g. failed FTP logins), although nothing has to be deleted there.
		if ( $this->deleting_attachment_id === $post_id && is_string( $file ) && wp_is_stream( $file ) && ! $external_file_obj->is_locally_saved() ) {
			return false;
		}

		// if the basename of the file does not contain a ".", use the file title in the backend.
		if ( is_admin() && ! strpos( basename( (string) $file ), '.' ) ) {
			$file = get_the_title( $post_id );
		}

		// return normal file-name.
		return $file;
	}

	/**
	 * Return the URL of the original of the given image, which is delivered without proxy, with the dimensions of the
	 * requested size: calculated from the dimensions of the original like WordPress calculates its sizes (cropped or
	 * proportional, never larger than the original).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param File              $external_file_obj The external file.
	 * @param array<int>|string $size              The requested size: its name or width and height.
	 *
	 * @return array{0: string, 1: int, 2: int, 3: bool}
	 */
	private function get_size_without_proxy( File $external_file_obj, array|string $size ): array {
		// get the URL and the dimensions of the original.
		$url      = $external_file_obj->get_url();
		$metadata = (array) wp_get_attachment_metadata( $external_file_obj->get_id() );
		$width    = absint( $metadata['width'] ?? 0 );
		$height   = absint( $metadata['height'] ?? 0 );

		// get the requested dimensions and whether the size is cropped.
		$crop = false;
		if ( is_array( $size ) ) {
			$max_width  = absint( $size[0] ?? 0 );
			$max_height = absint( $size[1] ?? 0 );
		} else {
			// get the registered sizes (from the settings, the theme and other plugins).
			$sizes = wp_get_registered_image_subsizes();

			// the original for "full" and unknown sizes.
			if ( ! isset( $sizes[ $size ] ) ) {
				return array( $url, $width, $height, false );
			}

			// get the dimensions of the size.
			$max_width  = absint( $sizes[ $size ]['width'] );
			$max_height = absint( $sizes[ $size ]['height'] );
			$crop       = $sizes[ $size ]['crop'];
		}

		// without dimensions of the original (e.g. for files of former versions) use the requested dimensions.
		if ( 0 === $width || 0 === $height ) {
			return array( $url, $max_width, $max_height, false );
		}

		// the original, if no dimensions are requested.
		if ( 0 === $max_width && 0 === $max_height ) {
			return array( $url, $width, $height, false );
		}

		// a cropped size (the original, if it is not larger).
		if ( ! empty( $crop ) ) {
			$dimensions = image_resize_dimensions( $width, $height, $max_width, $max_height, $crop );
			if ( ! is_array( $dimensions ) ) {
				return array( $url, $width, $height, false );
			}
			return array( $url, absint( $dimensions[4] ), absint( $dimensions[5] ), false );
		}

		// a proportional size.
		list( $new_width, $new_height ) = wp_constrain_dimensions( $width, $height, $max_width, $max_height );
		return array( $url, absint( $new_width ), absint( $new_height ), false );
	}

	/**
	 * Provide image downsizing for external images.
	 *
	 * @source https://developer.wordpress.org/reference/hooks/image_downsize/
	 *
	 * @param bool|array<int,mixed> $result        The resulting array with image-data.
	 * @param int|string            $attachment_id The attachment ID (also as string for compatibility with other plugins).
	 * @param array<int>|string     $size               The requested size.
	 *
	 * @return bool|array<int,mixed>
	 */
	public function image_downsize( array|bool $result, int|string $attachment_id, array|string $size ): bool|array {
		// get the external file object.
		$external_file_obj = $this->get_file( absint( $attachment_id ) );

		// bail if this is not an external file.
		if ( ! $external_file_obj->is_valid() ) {
			return $result;
		}

		// bail if file type has no thumb support.
		if ( ! $external_file_obj->get_file_type_obj()->has_thumbs() ) {
			return $result;
		}

		// use the exported size, if it exists (delivered according to the proxy setting of the file).
		$exported_size = Sizes::get_instance()->image_downsize( $external_file_obj, $size );
		if ( false !== $exported_size ) {
			return $exported_size;
		}

		// if file type has proxy not enabled and this file is not saved locally, return the original URL with the
		// dimensions of the requested size.
		if ( ! $external_file_obj->is_locally_saved() && ! $external_file_obj->get_file_type_obj()->is_proxy_enabled() ) {
			return $this->get_size_without_proxy( $external_file_obj, $size );
		}

		// bail if file is locally saved.
		if ( $external_file_obj->is_locally_saved() ) {
			return $result;
		}

		// get image data.
		$image_data = wp_get_attachment_metadata( absint( $attachment_id ) );
		if ( ! is_array( $image_data ) ) {
			$image_data = array();
		}
		if ( empty( $image_data['sizes'] ) ) {
			$image_data['sizes'] = array();
		}

		// get the dimensions of the original (from the cached file, if they are not in the metadata).
		$width  = absint( $image_data['width'] ?? 0 );
		$height = absint( $image_data['height'] ?? 0 );
		if ( ( 0 === $width || 0 === $height ) && file_exists( $external_file_obj->get_cache_file() ) ) {
			$original_size = wp_getimagesize( $external_file_obj->get_cache_file() );
			if ( is_array( $original_size ) ) {
				$width  = absint( $original_size[0] );
				$height = absint( $original_size[1] );
			}
		}

		// the original, with its dimensions constrained like WordPress does it for the requested size.
		list( $original_width, $original_height ) = image_constrain_size_for_editor( $width, $height, $size );
		$original                                 = array(
			$external_file_obj->get_url(),
			absint( $original_width ),
			absint( $original_height ),
			false,
		);

		// bail if the dimensions of the original are unknown.
		if ( 0 === $width || 0 === $height ) {
			return $original;
		}

		// get the size of the image, which WordPress would use for the request (like for local images): the original
		// is used for "full", unknown sizes and sizes, which are not smaller than the original.
		$requested = $this->get_intermediate_size( $width, $height, $size );
		if ( empty( $requested ) ) {
			return $original;
		}
		$new_width  = $requested['new_width'];
		$new_height = $requested['new_height'];

		// the key and the file names of the size use its dimensions.
		$size_key           = $new_width . 'x' . $new_height;
		$generated_filename = Helper::generate_sizes_filename( basename( $external_file_obj->get_cache_file() ), $new_width, $new_height, $external_file_obj->get_file_extension() );
		$public_filename    = Helper::generate_sizes_filename( $external_file_obj->get_title(), $new_width, $new_height, $external_file_obj->get_file_extension() );
		$public_url         = Proxy::get_instance()->get_file_url( absint( $attachment_id ), $public_filename );
		$cache_directory    = Proxy::get_instance()->get_cache_directory();

		// use the already existing size.
		if ( ! empty( $image_data['sizes'][ $size_key ] ) && Helper::get_wp_filesystem()->exists( $cache_directory . $generated_filename ) ) {
			// log the event.
			/* translators: %1$s will be replaced by the image sizes. */
			Log::get_instance()->create( sprintf( __( 'Loading the thumb from cache for %1$s', 'external-files-in-media-library' ), $size_key ), $external_file_obj->get_url( true ), 'info', 2 );

			// return it with its dimensions.
			return $this->get_size_result( $public_url, absint( $image_data['sizes'][ $size_key ]['width'] ), absint( $image_data['sizes'][ $size_key ]['height'] ), $size );
		}

		// use the original, while another request creates a size of this image (e.g. parallel requests of visitors),
		// so they do not overwrite their metadata.
		if ( ! $this->lock_sizes( absint( $attachment_id ) ) ) {
			return $original;
		}

		try {
			// get image editor as object.
			$image_editor = wp_get_image_editor( $external_file_obj->get_cache_file() );

			// on error return the original image.
			if ( is_wp_error( $image_editor ) ) {
				return $original;
			}

			// resize the image like WordPress does it for the size (cropped or proportional).
			if ( is_wp_error( $image_editor->resize( $requested['width'], $requested['height'], $requested['crop'] ) ) ) {
				return $original;
			}

			// save the resized image in the format of the original and get its data.
			$new_image_data = Helper::save_image_in_its_format( $image_editor, $cache_directory . $generated_filename, $external_file_obj->get_mime_type() );

			// bail if result is not an array.
			if ( ! is_array( $new_image_data ) ) {
				return $original;
			}

			// get the actual metadata, as another request could have changed them in the meantime.
			$image_data = wp_get_attachment_metadata( absint( $attachment_id ), true );
			if ( ! is_array( $image_data ) ) {
				$image_data = array();
			}

			// add the file entry, if it is missing: the URL, which this website uses for the file (not the URL on the
			// external source, as the metadata is part of public outputs).
			if ( ! isset( $image_data['file'] ) ) {
				$image_data['file'] = $external_file_obj->get_url();
			}

			// remove the path from the resized image data.
			unset( $new_image_data['path'] );

			// replace the filename in the resized image data with the public filename we use in our proxy.
			$new_image_data['file'] = $public_filename;

			// save the size in the metadata: without the hooks of the metadata, as this is only a size in the cache of
			// the proxy, which is created e.g. for a visitor, and no change of the file (otherwise e.g. the websites of
			// a network would remove their cache of the file).
			$image_data['sizes'][ $size_key ] = $new_image_data;
			update_post_meta( absint( $attachment_id ), '_wp_attachment_metadata', $image_data );
		} finally {
			$this->unlock_sizes( absint( $attachment_id ) );
		}

		// log the event.
		/* translators: %1$s will be replaced by the image sizes. */
		Log::get_instance()->create( sprintf( __( 'New thumbnails for size %1$s generated.', 'external-files-in-media-library' ), $size_key ), $external_file_obj->get_url( true ), 'info', 2 );

		// return the size with its dimensions.
		return $this->get_size_result( $public_url, absint( $new_image_data['width'] ), absint( $new_image_data['height'] ), $size );
	}

	/**
	 * Return the result of image_downsize() for a size of an image like WordPress returns it for local images: its
	 * dimensions constrained for the requested size (e.g. 60 x 60 in the list of the media library) and marked as
	 * intermediate size, so e.g. the media library uses it.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param string            $url    The URL of the size.
	 * @param int               $width  The width of the size.
	 * @param int               $height The height of the size.
	 * @param array<int>|string $size   The requested size.
	 *
	 * @return array{0: string, 1: int, 2: int, 3: bool}
	 */
	private function get_size_result( string $url, int $width, int $height, array|string $size ): array {
		list( $width, $height ) = image_constrain_size_for_editor( $width, $height, $size );
		return array( $url, absint( $width ), absint( $height ), true );
	}

	/**
	 * Return the sizes, which WordPress creates for an image with the given dimensions: the registered sizes (from
	 * the settings, the theme and other plugins), which are smaller than the image.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param int $width  The width of the image.
	 * @param int $height The height of the image.
	 *
	 * @return array<string,array{width: int, height: int, crop: bool|array{string, string}, new_width: int, new_height: int}>
	 */
	private function get_sizes_of_image( int $width, int $height ): array {
		$list = array();
		foreach ( wp_get_registered_image_subsizes() as $name => $size_data ) {
			// get the dimensions of the size for this image.
			$requested = $this->get_requested_dimensions( (string) $name );
			if ( empty( $requested ) ) {
				continue;
			}
			$dimensions = image_resize_dimensions( $width, $height, $requested['width'], $requested['height'], $requested['crop'] );

			// bail if the size would not be smaller than the image (WordPress creates no file for it).
			if ( ! is_array( $dimensions ) ) {
				continue;
			}

			// add it.
			$list[ (string) $name ] = array_merge(
				$requested,
				array(
					'new_width'  => absint( $dimensions[4] ),
					'new_height' => absint( $dimensions[5] ),
				)
			);
		}
		return $list;
	}

	/**
	 * Return the size of an image with the given dimensions, which WordPress would use for the requested size (see
	 * image_get_intermediate_size()), an empty array for the original.
	 *
	 * A name returns its size. Width and height return the smallest size, which is at least as large and has their
	 * aspect ratio (e.g. the cropped thumbnail for 60 x 60), otherwise the thumbnail, if it is large enough.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param int               $width  The width of the image.
	 * @param int               $height The height of the image.
	 * @param array<int>|string $size   The requested size.
	 *
	 * @return array{width: int, height: int, crop: bool|array{string, string}, new_width: int, new_height: int}|array{}
	 */
	private function get_intermediate_size( int $width, int $height, array|string $size ): array {
		// get the sizes of the image.
		$sizes = $this->get_sizes_of_image( $width, $height );

		// a size with its name.
		if ( is_string( $size ) ) {
			return $sizes[ $size ] ?? array();
		}

		// get the requested width and height.
		$max_width  = absint( $size[0] ?? 0 );
		$max_height = absint( $size[1] ?? 0 );

		// collect the sizes, which could be used, with their area as key.
		$candidates = array();
		foreach ( $sizes as $size_data ) {
			// use a size with exactly these dimensions.
			if ( $size_data['new_width'] === $max_width && $size_data['new_height'] === $max_height ) {
				$candidates = array( $size_data['new_width'] * $size_data['new_height'] => $size_data );
				break;
			}

			// bail if the size is smaller.
			if ( $size_data['new_width'] < $max_width || $size_data['new_height'] < $max_height ) {
				continue;
			}

			// use it, if it has the same aspect ratio as the request (or as the image, if only one side is requested).
			$same_ratio = 0 === $max_width || 0 === $max_height ? wp_image_matches_ratio( $size_data['new_width'], $size_data['new_height'], $width, $height ) : wp_image_matches_ratio( $size_data['new_width'], $size_data['new_height'], $max_width, $max_height );
			if ( $same_ratio && ! isset( $candidates[ $size_data['new_width'] * $size_data['new_height'] ] ) ) {
				$candidates[ $size_data['new_width'] * $size_data['new_height'] ] = $size_data;
			}
		}

		// return the smallest one.
		if ( ! empty( $candidates ) ) {
			ksort( $candidates );
			return (array) reset( $candidates );
		}

		// otherwise use the thumbnail, if it is large enough.
		if ( isset( $sizes['thumbnail'] ) && $sizes['thumbnail']['new_width'] >= $max_width && $sizes['thumbnail']['new_width'] >= $max_height ) {
			return $sizes['thumbnail'];
		}

		// use the original.
		return array();
	}

	/**
	 * Return the requested dimensions of the given size and whether it is cropped, an empty array for the original
	 * (the size "full", unknown sizes or sizes without dimensions).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param array<int>|string $size The requested size: its name or width and height.
	 *
	 * @return array{width: int, height: int, crop: bool|array{string, string}}|array{}
	 */
	private function get_requested_dimensions( array|string $size ): array {
		// a size with its dimensions: proportional.
		if ( is_array( $size ) ) {
			$width  = absint( $size[0] ?? 0 );
			$height = absint( $size[1] ?? 0 );
			$crop   = false;
		} else {
			// get the registered sizes (from the settings, the theme and other plugins).
			$sizes = wp_get_registered_image_subsizes();

			// bail for "full" and unknown sizes.
			if ( ! isset( $sizes[ $size ] ) ) {
				return array();
			}

			// get the dimensions of the size.
			$width  = absint( $sizes[ $size ]['width'] );
			$height = absint( $sizes[ $size ]['height'] );
			$crop   = $sizes[ $size ]['crop'];
		}

		// bail without dimensions.
		if ( 0 === $width && 0 === $height ) {
			return array();
		}

		// return the dimensions.
		return array(
			'width'  => $width,
			'height' => $height,
			'crop'   => $crop,
		);
	}

	/**
	 * Lock the creation of sizes of the given image for this request (the lock expires after one minute, e.g. after a
	 * timeout of its request).
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return bool True if this request may create sizes.
	 */
	private function lock_sizes( int $attachment_id ): bool {
		global $wpdb;

		// get the name of the option.
		$option = self::SIZES_LOCK_OPTION . $attachment_id;

		// add the lock: this fails, if the option exists already.
		$suppress = $wpdb->suppress_errors();
		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->options,
			array(
				'option_name'  => $option,
				'option_value' => (string) time(),
				'autoload'     => 'off',
			)
		);
		$wpdb->suppress_errors( $suppress );
		if ( 1 === $inserted ) {
			return true;
		}

		// bail if the existing lock is valid.
		$locked_at = absint( $wpdb->get_var( $wpdb->prepare( 'SELECT `option_value` FROM %i WHERE `option_name` = %s', array( $wpdb->options, $option ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( time() - $locked_at < MINUTE_IN_SECONDS ) {
			return false;
		}

		// take over the expired lock, if no other request has taken it over in the meantime.
		return 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET `option_value` = %s WHERE `option_name` = %s AND `option_value` = %s', array( $wpdb->options, (string) time(), $option, (string) $locked_at ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Remove the lock of the creation of sizes of the given image.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return void
	 */
	private function unlock_sizes( int $attachment_id ): void {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::SIZES_LOCK_OPTION . $attachment_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Set URL of all imported external files and remove the import-marker.
	 *
	 * @return void
	 */
	public function import_end(): void {
		add_filter(
			'efml_files_query',
			function ( array $query ) {
				// extend the query to only get files we imported.
				$query['meta_query'][] = array(
					'key'   => EFML_POST_IMPORT_MARKER,
					'value' => 1,
				);

				// return the resulting query.
				return $query;
			}
		);

		// loop through all imported external files and update their wp_attached_file-setting.
		foreach ( $this->get_files() as $external_file ) {
			update_post_meta( $external_file->get_id(), '_wp_attached_file', $external_file->get_url() );
			delete_post_meta( $external_file->get_id(), EFML_POST_IMPORT_MARKER );
		}
	}

	/**
	 * Disable attachment-pages for external files.
	 *
	 * @source https://developer.wordpress.org/reference/hooks/redirect_canonical/
	 *
	 * @param string $redirect_url The redirect URL to use.
	 *
	 * @return string
	 */
	public function disable_attachment_page( string $redirect_url ): string {
		// bail if this is not an attachment page.
		if ( false === is_attachment() ) {
			return $redirect_url;
		}

		// bail if setting is disabled.
		if ( 1 !== absint( get_option( 'eml_disable_attachment_pages', 0 ) ) ) {
			return $redirect_url;
		}

		// get actual ID.
		$post_id = get_the_ID();

		// bail if no post ID is given.
		if ( ! is_int( $post_id ) ) {
			return $redirect_url;
		}

		// get the external files.
		$external_file_obj = $this->get_file( $post_id );

		// bail if this is not an external file.
		if ( ! $external_file_obj->is_valid() ) {
			return $redirect_url;
		}

		// return 404 page.
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		return $redirect_url;
	}

	/**
	 * Change the URL in srcset-attribute for each attachment.
	 *
	 * @source https://developer.wordpress.org/reference/hooks/wp_calculate_image_srcset/
	 *
	 * @param mixed  $sources Array with srcset-data if the image (other plugins could return other types here).
	 * @param mixed  $size_array Array with sizes for images.
	 * @param string $image_src The src of the image.
	 * @param mixed  $image_meta The image meta-data.
	 * @param int    $attachment_id The attachment-ID.
	 *
	 * @return mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function get_image_srcset( mixed $sources, mixed $size_array, string $image_src, mixed $image_meta, int $attachment_id ): mixed {
		// bail if the given value is not an array (core and other plugins could use false here).
		if ( ! is_array( $sources ) ) {
			return $sources;
		}

		// get the external file object.
		$external_file_obj = $this->get_file( $attachment_id );

		// bail if this is not an external file.
		if ( ! $external_file_obj->is_valid() ) {
			return $sources;
		}

		// bail with empty array if this file type supports thumbs and is external hosted.
		if (
			false === $external_file_obj->is_locally_saved()
			&& $external_file_obj->get_file_type_obj()->has_thumbs()
		) {
			// use the exported sizes of the image, if they exist.
			$exported_sources = Sizes::get_instance()->get_srcset( $sources, $attachment_id );
			if ( false !== $exported_sources ) {
				return $exported_sources;
			}

			// return empty array as we cannot optimize external images.
			return array();
		}

		// return resulting array.
		return $sources;
	}

	/**
	 * Force permalink-URL for file-attribute in meta-data for external URL-files
	 * to change the link-target if attachment-pages are disabled via "attachment_link"-hook.
	 *
	 * Hint:
	 * The second parameter should be int, but some plugins use string here. We check the format later.
	 *
	 * @source https://developer.wordpress.org/reference/hooks/wp_get_attachment_metadata/
	 *
	 * @param mixed      $data The image-data (other plugins could return other types than an array here).
	 * @param int|string $attachment_id The attachment-ID (also as string for compatibility with other plugins).
	 *
	 * @return mixed
	 */
	public function get_attachment_metadata( mixed $data, int|string $attachment_id ): mixed {
		// bail if the given value is not an array (core and other plugins could use false here).
		if ( ! is_array( $data ) ) {
			return $data;
		}

		// use the URL of this website instead of the URL on the external source (e.g. for metadata, which has not
		// been changed by the update to 6.2.0 yet).
		$data = $this->replace_external_url_in_metadata( $data, absint( $attachment_id ) );

		// bail if attachment pages are not disabled.
		if ( 0 === absint( get_option( 'eml_disable_attachment_pages', 0 ) ) ) {
			return $data;
		}

		// get the external file object.
		$external_file_obj = $this->get_file( absint( $attachment_id ) );

		// bail if this is not an external file.
		if ( ! $external_file_obj->is_valid() ) {
			return $data;
		}

		// set permalink as file.
		$data['file'] = (string) get_permalink( absint( $attachment_id ) );

		// return resulting data array.
		return $data;
	}

	/**
	 * Replace the URL of the external source in the entry "file" of the metadata of an external file by the URL,
	 * which this website uses for it (e.g. the URL of the proxy).
	 *
	 * Versions before 6.2.0 saved the URL on the external source there. The metadata is part of public outputs (e.g.
	 * "media_details" in the REST API), where this URL must not appear while the proxy is used for the file. Other
	 * values (e.g. the relative path of a local or an exported file) are not changed.
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 *
	 * @param array<string,mixed> $metadata      The metadata.
	 * @param int                 $attachment_id The attachment ID.
	 *
	 * @return array<string,mixed>
	 */
	public function replace_external_url_in_metadata( array $metadata, int $attachment_id ): array {
		// bail if the entry is not a URL (checked first, as it needs no query).
		if ( empty( $metadata['file'] ) || ! is_string( $metadata['file'] ) || ! str_contains( $metadata['file'], '://' ) ) {
			return $metadata;
		}

		// bail if it is not the URL of this external file on its external source.
		if ( get_post_meta( $attachment_id, EFML_POST_META_URL, true ) !== $metadata['file'] ) {
			return $metadata;
		}

		// get the external file object.
		$external_file_obj = $this->get_file( $attachment_id );

		// bail if this is not an external file.
		if ( ! $external_file_obj->is_valid() ) {
			return $metadata;
		}

		// use the URL of this website for this file.
		$metadata['file'] = $external_file_obj->get_url();

		// return the resulting metadata.
		return $metadata;
	}

	/**
	 * Set the import-marker for all attachments.
	 *
	 * @param array<int,array<string,mixed>> $post_meta The attachment-meta.
	 * @param int                            $post_id The attachment-ID.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function set_import_marker_for_attachments( array $post_meta, int $post_id ): array {
		// bail if this is not an attachment.
		if ( 'attachment' !== get_post_type( $post_id ) ) {
			return $post_meta;
		}

		// update the meta query.
		$post_meta[] = array(
			'key'   => 'eml_imported',
			'value' => 1,
		);

		// return resulting meta query.
		return $post_meta;
	}

	/**
	 * Reset thumbnails if single file by request.
	 *
	 * Hint: the thumbs are generated by WordPress itself. We must not run this here, we just delete existing thumbs.
	 *
	 * @return void
	 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
	 */
	public function reset_thumbnails_by_request(): void {
		// check referer.
		check_admin_referer( 'eml-reset-thumbnails', 'nonce' );

		// check capability.
		if ( ! current_user_can( EFML_CAP_NAME ) ) {
			return;
		}

		// get the file ID.
		$post_id = absint( Request::get( INPUT_GET, 'post', FILTER_SANITIZE_NUMBER_INT ) );

		// bail if post ID is not given or the user is not allowed to edit this file.
		if ( 0 === $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_safe_redirect( wp_get_referer() );
			exit;
		}

		// get the external file object.
		$external_file_obj = $this->get_file( $post_id );

		// bail if this is not an external file.
		if ( ! $external_file_obj->is_valid() ) {
			wp_safe_redirect( wp_get_referer() );
			exit;
		}

		// delete the thumbs of this file.
		$external_file_obj->delete_thumbs();

		// redirect user.
		wp_safe_redirect( wp_get_referer() );
		exit;
	}

	/**
	 * Parse the content by HTML-links to get their href-values.
	 *
	 * @param array<int,array<string>> $matches The matches.
	 * @param string                   $content The content to parse.
	 *
	 * @return array<int,array<string>>
	 */
	public function use_link_regex( array $matches, string $content ): array {
		// parse all links in the given content to get their URLs.
		if ( 0 < preg_match_all( "<a href=\x22(.+?)\x22>", $content, $my_matches ) ) {
			return $my_matches;
		}

		// return empty results.
		return $matches;
	}

	/**
	 * Add help for the settings of this plugin.
	 *
	 * @param array<array<string,string>> $help_list List of help tabs.
	 *
	 * @return array<array<string,string>>
	 */
	public function add_help( array $help_list ): array {
		$content  = '<h1>' . __( 'Add external files', 'external-files-in-media-library' ) . '</h1>';
		$content .= '<p>' . __( 'The plugin allows you to integrate external files into your media library. These are then handled in the same way as other files that you upload here. You can integrate them into your website as you are used to.', 'external-files-in-media-library' ) . '</p>';
		$content .= '<h3>' . __( 'How to use', 'external-files-in-media-library' ) . '</h3>';
		/* translators: %1$s will be replaced by a URL. */
		$content .= '<ol><li>' . sprintf( __( 'Go to Media > <a href="%1$s">Add Media File</a>.', 'external-files-in-media-library' ), esc_url( add_query_arg( array(), get_admin_url() . 'media-new.php' ) ) ) . '</li>';
		$content .= '<li>' . __( 'Click on the button "Add external files".', 'external-files-in-media-library' ) . '</li>';
		$content .= '<li>' . __( 'Paste the URLs you want to add in the field in the new dialog.', 'external-files-in-media-library' ) . '</li>';
		$content .= '<li>' . __( 'Optionally add credentials below the field.', 'external-files-in-media-library' ) . '</li>';
		$content .= '<li>' . __( 'Click on "Add URLs".', 'external-files-in-media-library' ) . '</li>';
		$content .= '<li>' . __( 'Wait until you get an answer.', 'external-files-in-media-library' ) . '</li>';
		$content .= '<li>' . __( 'Take a look at your added external files in the media library.', 'external-files-in-media-library' ) . '</li>';
		$content .= '</ol>';

		// add help for the settings of this plugin.
		$help_list[] = array(
			'id'      => 'eml-upload',
			'title'   => __( 'Add external files', 'external-files-in-media-library' ),
			'content' => $content,
		);

		// return list of help.
		return $help_list;
	}

	/**
	 * Check the srcset metadata for external files. Remove 'file' entry if file could not have thumbs
	 * as this results in possible warnings via @media.php.
	 *
	 * @param mixed  $image_meta The meta data (core uses false here if no meta data exist).
	 * @param mixed  $size_array The size array.
	 * @param string $image_src The src.
	 * @param int    $attachment_id The attachment ID.
	 *
	 * @return mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function check_srcset_meta( mixed $image_meta, mixed $size_array, string $image_src, int $attachment_id ): mixed {
		// bail if the given value is not an array (core uses false here if no meta data exist).
		if ( ! is_array( $image_meta ) ) {
			return $image_meta;
		}

		// get external file object.
		$external_file_obj = $this->get_file( $attachment_id );

		// bail if this is not an external file.
		if ( ! $external_file_obj->is_valid() ) {
			return $image_meta;
		}

		// bail if given file could have thumbs: add its exported sizes, if they exist.
		if ( $external_file_obj->get_file_type_obj()->has_thumbs() ) {
			return Sizes::get_instance()->add_sizes_to_srcset_meta( $image_meta, $image_src, $external_file_obj );
		}

		// remove the file-setting from array.
		unset( $image_meta['file'] );

		// return resulting meta.
		return $image_meta;
	}

	/**
	 * Prevent usage of not allowed mime types.
	 *
	 * @param array<string,mixed> $results The result for URL info detection, should include 'mime-type'.
	 * @param string              $url The used URL.
	 *
	 * @return array<string,mixed>
	 */
	public function prevent_not_allowed_mime_type( array $results, string $url ): array {
		// bail if no mime type is present.
		if ( ! isset( $results['mime-type'] ) ) {
			return array();
		}

		// bail if mime-type is set, but empty.
		if ( empty( $results['mime-type'] ) ) {
			// log this event.
			Log::get_instance()->create( __( 'Mime-type of this file could not be detected. File will not be used for media library.', 'external-files-in-media-library' ), $url, 'error', 0, Import::get_instance()->get_identifier() );

			// return empty array to not import this file.
			return array();
		}

		// show deprecated warning for the old hook name.
		$true = apply_filters_deprecated( 'eml_files_check_content_type', array( true, $url ), '5.0.0', 'efml_files_check_content_type' );

		/**
		 * Filter whether we check the given mime type.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param bool $true The return value.
		 * @param string $url The URL.
		 */
		if ( apply_filters( 'efml_files_check_content_type', $true, $url ) && ! in_array( $results['mime-type'], Helper::get_allowed_mime_types(), true ) ) {
			// log this event.
			Log::get_instance()->create( __( 'Mime-type of this file is not allowed. Used mime type:', 'external-files-in-media-library' ) . ' <code>' . esc_html( (string) $results['mime-type'] ) . '</code>.' . Helper::get_allowed_mime_types_hint(), $url, 'error', 0, Import::get_instance()->get_identifier() );

			// return empty array to not import this file.
			return array();
		}

		// return the results of this file.
		return $results;
	}

	/**
	 * Extend info about the external file in the attachment modal.
	 *
	 * @param string  $html The HTML to output.
	 * @param WP_Post $post The "WP_Post" object of the requested attachment.
	 *
	 * @return string
	 */
	public function show_media_info_in_modal( string $html, WP_Post $post ): string {
		global $pagenow;

		// bail if actual page is not "admin-ajax.php".
		if ( 'admin-ajax.php' !== $pagenow ) {
			return $html;
		}

		// get the external file object of this post.
		$external_file_obj = $this->get_file( $post->ID );

		// bail if this is not an external file.
		if ( ! $external_file_obj->is_valid() ) {
			return $html;
		}

		// add infos about the external file.
		$html .= '<div class="efml-attachment-url"><strong>' . __( 'External file from:', 'external-files-in-media-library' ) . '</strong> <span title="' . esc_attr( $external_file_obj->get_url( true ) ) . '">' . esc_html( Helper::shorten_url( $external_file_obj->get_url( true ) ) ) . '</span></div>';

		// get the protocol handler.
		$protocol_handler = $external_file_obj->get_protocol_handler_obj();

		// if it is known, show its title.
		if ( $protocol_handler instanceof Protocol_Base ) {
			$html .= '<div class="efml-attachment-source"><strong>' . __( 'External file source:', 'external-files-in-media-library' ) . '</strong> ' . $protocol_handler->get_title() . '</div>';
		}

		// return the resulting string.
		return $html;
	}

	/**
	 * Add filter options for media library listing.
	 *
	 * @param array<int|string,string> $options The options.
	 *
	 * @return array<int|string,string>
	 */
	public function add_filter_options( array $options ): array {
		// get all external sources.
		$terms = Directory_Listing::get_instance()->get_external_sources();

		// add them to the options list.
		foreach ( $terms as $term ) {
			$options[ (string) $term->term_id ] = $term->name;
		}

		return $options;
	}

	/**
	 * Use the filter options.
	 *
	 * @param WP_Query $query The "WP_Query" object.
	 *
	 * @return void
	 */
	public function use_filter_options( WP_Query $query ): void {
		// get filter value (from the list view or the grid view of the media library).
		$filter = Tables::get_instance()->get_requested_filter( $query );

		// bail if filter is not set or not the ID of an external source.
		if ( is_null( $filter ) || ! is_numeric( $filter ) ) {
			return;
		}

		// get the term of the given URL.
		$term = get_term_by( 'term_id', $filter, Taxonomy::get_instance()->get_name() );

		// bail if no term could be found.
		if ( ! $term instanceof WP_Term ) {
			return;
		}

		// extend the filter.
		$query->set(
			'tax_query', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filter for term.
			array(
				array(
					'taxonomy' => Taxonomy::get_instance()->get_name(),
					'field'    => 'term_id',
					'terms'    => $term->term_id,
				),
			)
		);
	}

	/**
	 * Show sync info in info dialog for single file.
	 *
	 * @param array<string,mixed> $dialog The dialog.
	 * @param File                $external_file_obj The file object.
	 *
	 * @return array<string,mixed>
	 */
	public function show_external_source( array $dialog, File $external_file_obj ): array {
		// get sync marker.
		$sync_marker = absint( get_post_meta( $external_file_obj->get_id(), 'eml_synced_time', true ) );

		// bail if marker ist not set.
		if ( 0 === $sync_marker ) {
			return $dialog;
		}

		// get the assigned archive term.
		$term = $this->get_term_by_attachment_id( $external_file_obj->get_id() );

		// bail if term could not be loaded.
		if ( ! $term instanceof WP_Term ) {
			return $dialog;
		}

		// add infos in the dialog.
		$dialog['texts'][] = '<p><strong>' . esc_html__( 'External source:', 'external-files-in-media-library' ) . '</strong> ' . esc_html( $term->name ) . '</p>';

		// return resulting dialog.
		return $dialog;
	}

	/**
	 * Return a term for a given synced attachment ID.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return WP_Term|false
	 */
	public function get_term_by_attachment_id( int $attachment_id ): WP_Term|false {
		// get sync marker.
		$sync_marker = absint( get_post_meta( $attachment_id, 'eml_synced_time', true ) );

		// bail if marker ist not set.
		if ( 0 === $sync_marker ) {
			return false;
		}

		// get the assigned archive term.
		$terms = wp_get_object_terms( $attachment_id, Taxonomy::get_instance()->get_name() );

		// bail if result is not an array.
		if ( ! is_array( $terms ) ) {
			return false;
		}

		// bail if none has been found.
		if ( empty( $terms ) ) {
			return false;
		}

		// get first result.
		$term = $terms[0];

		// bail if term could not be loaded.
		if ( ! $term instanceof WP_Term ) { // @phpstan-ignore instanceof.alwaysTrue
			return false;
		}

		// return the term.
		return $term;
	}

	/**
	 * Return the title for a synced file.
	 *
	 * @param string $title The title.
	 * @param int    $attachment_id The attachment ID.
	 *
	 * @return string
	 */
	public function get_external_source_title( string $title, int $attachment_id ): string {
		// get synced term bei attachment ID.
		$term = $this->get_term_by_attachment_id( $attachment_id );

		// bail if no term could be loaded.
		if ( ! $term instanceof WP_Term ) {
			return $title;
		}

		// get the type name.
		$type = get_term_meta( $term->term_id, 'type', true );

		// get the listing object by this name.
		$listing_obj = Directory_Listings::get_instance()->get_directory_listing_object_by_name( $type );

		// bail if listing object could not be loaded.
		if ( ! $listing_obj instanceof Directory_Listing_Base ) {
			return $title;
		}

		// return the listing object label.
		return '<span class="efml-icon efml-' . esc_attr( $listing_obj->get_name() ) . '" title="' . esc_attr( $listing_obj->get_title() ) . '"><span></span></span>';
	}

	/**
	 * Show sync info (external source) for files, which has been synced.
	 *
	 * @param File $external_file_obj The external file object.
	 *
	 * @return void
	 */
	public function show_external_source_info( File $external_file_obj ): void {
		// get the assigned archive term.
		$term = $this->get_term_by_attachment_id( $external_file_obj->get_id() );

		// bail if term could not be loaded.
		if ( ! $term instanceof WP_Term ) {
			return;
		}

		// get the title.
		$title = $term->name;
		if ( wp_http_validate_url( $title ) ) {
			$title = Helper::shorten_url( $term->name );
		}

		// show info about sync time.
		?>
		<li><span class="dashicons dashicons-clock"></span> <?php echo esc_html__( 'Synchronized from:', 'external-files-in-media-library' ); ?><br><a href="<?php echo esc_url( Directory_Listing::get_instance()->get_url() ); ?>"><?php echo esc_html( $title ); ?></a></li>
		<?php
	}

	/**
	 * Show debug information if the project is running in debug mode.
	 *
	 * @param File $external_file_obj The external file object.
	 *
	 * @return void
	 */
	public function show_debug_info( File $external_file_obj ): void {
		// bail if debug mode is disabled.
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}

		// get the service name.
		$service_name = $external_file_obj->get_service_name();

		// get the service object for this name.
		$service_obj = Services::get_instance()->get_service_by_name( $service_name );

		// bail if service could not be found.
		if ( ! $service_obj instanceof Service_Base ) {
			// try to load it as protocol.
			$protocol_obj = $external_file_obj->get_protocol_handler_obj();

			// bail if protocol handler could not be loaded.
			if ( ! $protocol_obj instanceof Protocol_Base ) {
				return;
			}

			// get the title.
			$title = $protocol_obj->get_title();
		} else {
			// get the title.
			$title = $service_obj->get_label();
		}

		// show the used service.
		?>
		<li><span class="dashicons dashicons-admin-tools"></span> <?php echo esc_html__( 'Used service:', 'external-files-in-media-library' ); ?> <em><?php echo esc_html( $title ); ?></em></li>
		<?php
	}

	/**
	 * Add URLs by using our hook.
	 *
	 * Example:
	 * apply_filters( 'efml_add_url', 0, 'https://example.com/sample.pdf', 'login', 'password' );
	 *
	 * @param int    $attachment_id The resulting attachment ID.
	 * @param string $url           The URL to add.
	 * @param string $login         The login to access the URL (optional).
	 * @param string $password      The password to access the URL (optional).
	 *
	 * @return int
	 */
	public function add_urls_by_hook( int $attachment_id, string $url, string $login = '', string $password = '' ): int {
		// bail if attachment ID is set.
		if ( $attachment_id > 0 ) {
			return $attachment_id;
		}

		// get the external file object for the added URL.
		$external_file_obj = $this->get_file_by_url( $url );

		// bail if external file object could be loaded and is valid = file exist.
		if ( $external_file_obj instanceof File && $external_file_obj->is_valid() ) {
			return $external_file_obj->get_id();
		}

		// get the import-object.
		$import_obj = Import::get_instance();

		// create the fields-array, we assume it is an HTTP- or FTP-connection.
		$fields = array(
			'login'    => array(
				'value' => $login,
			),
			'password' => array(
				'value' => $password,
			),
		);

		// add the credentials.
		$import_obj->set_fields( $fields );

		// run the import: this hook is used by code, which checks the permission itself, so the protocols do not
		// check the capability of their service (as before version 6.2.0).
		$import_obj->set_permission_checked_by_caller( true );
		try {
			$import_obj->add_url( $url );
		} finally {
			$import_obj->set_permission_checked_by_caller( false );
		}

		// get the external file object for the added URL.
		$external_file_obj = $this->get_file_by_url( $url );

		// bail if external file object could not be loaded or is not valid.
		if ( ! $external_file_obj instanceof File || ! $external_file_obj->is_valid() ) {
			return 0;
		}

		// return the attachment ID of the external file.
		return $external_file_obj->get_id();
	}

	/**
	 * Prevent usage of external images for non-image files (except PDFs).
	 *
	 * Hint:
	 * The hook "wp_get_attachment_image_src" requires the parameter #2 ($attachment_id) to be an int.
	 * But plugins like WooCommerce gives here strings. So we use "mixed" and check the value further.
	 *
	 * @param array<int,mixed>|false $image The given image to return for the preview.
	 * @param mixed                  $attachment_id The used attachment ID.
	 *
	 * @return array<int,mixed>|false
	 */
	public function prevent_images( array|false $image, mixed $attachment_id ): array|false {
		// bail if image is not an array.
		if ( ! is_array( $image ) ) {
			return $image;
		}

		// convert attachment to an int.
		$attachment_id = absint( $attachment_id );

		// get external file object.
		$external_file_obj = $this->get_file( $attachment_id );

		// bail if this is not an external file.
		if ( ! $external_file_obj->is_valid() ) {
			return $image;
		}

		// bail if file is hostet local.
		if ( $external_file_obj->is_locally_saved() ) {
			return $image;
		}

		// bail if file is an image or PDF.
		if ( $external_file_obj->get_file_type_obj() instanceof Image || $external_file_obj->get_file_type_obj() instanceof Pdf ) {
			return $image;
		}

		// return false to prevent any preview from external images.
		return false;
	}

	/**
	 * Forward the ability-request to add a URL.
	 *
	 * @deprecated 5.5.0 Use the ability "external-files-in-media-library/add" instead.
	 *
	 * @param array<string,mixed> $input The input from ability.
	 *
	 * @return int The attachment ID or 0 if the URL could not be added.
	 */
	public function add_urls_by_ability( array $input ): int {
		// bail if capability is missing.
		if ( ! current_user_can( EFML_CAP_NAME ) ) {
			return 0;
		}

		// add the URL.
		$result = Abilities::get_instance()->add_url( $input );

		// return 0 on any error.
		return is_wp_error( $result ) ? 0 : $result;
	}

	/**
	 * Forward the ability-request to delete a single URL from media library.
	 *
	 * @deprecated 5.5.0 Use the ability "external-files-in-media-library/delete" instead.
	 *
	 * @param array<string,mixed> $input The input from ability.
	 *
	 * @return bool
	 */
	public function delete_url_by_ability( array $input ): bool {
		// bail if capability is missing.
		if ( ! current_user_can( EFML_CAP_NAME ) ) {
			return false;
		}

		// return whether the URL has been deleted.
		return true === Abilities::get_instance()->delete_url( $input );
	}

	/**
	 * Show the link to the log entries of a file, if the log contains entries of it.
	 *
	 * Without the debug mode only errors are logged, so the link is shown only if there are errors for this file.
	 *
	 * @param string $url The URL of the file.
	 *
	 * @return void
	 */
	private function show_log_link( string $url ): void {
		// get the log object.
		$log_obj = Log::get_instance();

		// count the errors of this file.
		$args   = array(
			'url'      => $url,
			'url_like' => true,
			'state'    => 'error',
		);
		$errors = $log_obj->get_entry_count( $args );

		// show the errors, if there are some.
		if ( $errors > 0 ) {
			?>
			<li><span class="dashicons dashicons-warning"></span> <a href="<?php echo esc_url( add_query_arg( array( 'errors' => 1 ), Helper::get_log_url( $url ) ) ); ?>">
			<?php
			/* translators: %1$d will be replaced by a number. */
			echo esc_html( sprintf( _n( '%1$d error in the log', '%1$d errors in the log', $errors, 'external-files-in-media-library' ), $errors ) );
			?>
			</a></li>
			<?php
		}

		// bail if the debug mode is disabled.
		if ( ! $log_obj->is_debug() ) {
			return;
		}

		// count all entries of this file.
		unset( $args['state'] );
		$count = $log_obj->get_entry_count( $args );

		// bail if there are no other entries.
		if ( $count <= $errors ) {
			return;
		}

		// show the link to all entries.
		?>
		<li><span class="dashicons dashicons-list-view"></span> <a href="<?php echo esc_url( Helper::get_log_url( $url ) ); ?>">
		<?php
		/* translators: %1$d will be replaced by a number. */
		echo esc_html( sprintf( _n( 'Show %1$d log entry', 'Show %1$d log entries', $count, 'external-files-in-media-library' ), $count ) );
		?>
		</a></li>
		<?php
	}
}
