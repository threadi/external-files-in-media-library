<?php
/**
 * File to save locally hosted external files with access rules in a protected directory.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use WP_REST_Response;

/**
 * Object to save locally hosted external files with access rules in a protected directory.
 *
 * The web server delivers files in the uploads directory without WordPress. So nobody could check the access to them.
 * Therefore, locally saved external files are moved to a protected directory, if not everyone is allowed to load them,
 * and moved back, if they are public again. The proxy delivers them from there.
 *
 * The directory is located in the uploads directory, so all functions of WordPress could work with the files. Web servers
 * are prevented from delivering its files in several ways, as not each of them respects each way:
 * - the files .htaccess and web.config (Apache and IIS),
 * - the dot at the beginning of its name (many configurations for nginx deny this),
 * - a random part in its name, which is never visible to visitors.
 *
 * Whether a file is saved there is detected by its path, so there is no further marker which could be outdated.
 *
 * @since 6.3.0 Available since 6.3.0.
 */
class Protected_Files {
	/**
	 * The beginning of the name of the protected directory.
	 */
	private const DIRECTORY_PREFIX = '.efml-protected-';

	/**
	 * The name of the option with the name of the protected directory.
	 */
	private const DIRECTORY_OPTION = 'efml_protected_directory';

	/**
	 * The name of the option with the ID of the last checked file, as long as all files are checked.
	 */
	private const PROGRESS_OPTION = 'efml_protected_files_progress';

	/**
	 * The name of the event to check the remaining files.
	 */
	public const CRON_HOOK = 'efml_check_protected_files';

	/**
	 * The max. time to move files at the end of a request in seconds.
	 */
	private const TIME_LIMIT = 5;

	/**
	 * The attachment IDs to check at the end of this request.
	 *
	 * @var array<int,int>
	 */
	private array $pending = array();

	/**
	 * Whether all files should be checked at the end of this request.
	 *
	 * @var bool
	 */
	private bool $check_all = false;

	/**
	 * Instance of actual object.
	 *
	 * @var ?Protected_Files
	 */
	private static ?Protected_Files $instance = null;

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
	 * @return Protected_Files
	 */
	public static function get_instance(): Protected_Files {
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
		// use the URLs of the proxy (after the other functions of this plugin).
		add_filter( 'wp_get_attachment_url', array( $this, 'get_attachment_url' ), 20, 2 );
		add_filter( 'wp_get_original_image_url', array( $this, 'get_original_image_url' ), 20, 2 );
		add_filter( 'image_downsize', array( $this, 'image_downsize' ), 20, 3 );
		add_filter( 'wp_calculate_image_srcset_meta', array( $this, 'change_srcset_meta' ), 20, 4 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'get_image_srcset' ), 20, 5 );
		add_filter( 'rest_prepare_attachment', array( $this, 'hide_directory_in_rest' ), 20 );

		// check a file, if it or its rule has been changed (e.g. after its import).
		add_action( 'added_post_meta', array( $this, 'check_on_meta_change' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'check_on_meta_change' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'check_on_meta_change' ), 10, 3 );
		add_action( 'set_object_terms', array( $this, 'check_on_term_change' ), 10, 4 );
		add_action( 'deleted_term_relationships', array( $this, 'check_on_term_removal' ), 10, 3 );

		// check all files, if the rule of the website has been changed.
		foreach ( array( '', '_roles', '_users' ) as $option ) {
			add_action( 'add_option_' . Access_Rules::OPTION . $option, array( $this, 'check_all' ), 10, 0 );
			add_action( 'update_option_' . Access_Rules::OPTION . $option, array( $this, 'check_all' ), 10, 0 );
		}

		// run the checks.
		add_action( 'shutdown', array( $this, 'run_checks' ), 5, 0 );
		add_action( self::CRON_HOOK, array( $this, 'run' ), 10, 0 );

		// check the protection of the directory.
		add_filter( 'efml_site_health_endpoints', array( $this, 'add_site_health_endpoint' ) );
	}

	/**
	 * Return the absolute path of the uploads directory with trailing slash.
	 *
	 * @return string
	 */
	private function get_base_directory(): string {
		return trailingslashit( wp_get_upload_dir()['basedir'] );
	}

	/**
	 * Return the name of the protected directory.
	 *
	 * @param bool $create True to create a name, if it does not exist.
	 *
	 * @return string
	 */
	private function get_directory_name( bool $create = false ): string {
		// get the saved name.
		$name = get_option( self::DIRECTORY_OPTION, '' );
		if ( is_string( $name ) && 1 === preg_match( '/^' . preg_quote( self::DIRECTORY_PREFIX, '/' ) . '[a-z0-9]+$/', $name ) ) {
			return $name;
		}

		// use an existing directory, if the name has been lost (e.g. after resetting the plugin).
		$directories = glob( $this->get_base_directory() . self::DIRECTORY_PREFIX . '*', GLOB_ONLYDIR );
		if ( ! empty( $directories ) ) {
			$name = basename( $directories[0] );
		} elseif ( $create ) {
			$name = self::DIRECTORY_PREFIX . strtolower( wp_generate_password( 32, false ) );
		} else {
			return '';
		}

		// save and return the name.
		update_option( self::DIRECTORY_OPTION, $name, true );
		return $name;
	}

	/**
	 * Return whether the given path relative to the uploads directory is located in the protected directory.
	 *
	 * @param string $file The path.
	 *
	 * @return bool
	 */
	private function is_protected_path( string $file ): bool {
		return str_starts_with( $file, self::DIRECTORY_PREFIX ) && str_contains( $file, '/' );
	}

	/**
	 * Return the given path without the protected directory.
	 *
	 * @param string $file The path relative to the uploads directory.
	 *
	 * @return string
	 */
	private function get_unprotected_path( string $file ): string {
		return $this->is_protected_path( $file ) ? substr( $file, strpos( $file, '/' ) + 1 ) : $file;
	}

	/**
	 * Return the path of the file of an attachment relative to the uploads directory.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return string
	 */
	private function get_path( int $attachment_id ): string {
		$file = get_post_meta( $attachment_id, '_wp_attached_file', true );
		return is_string( $file ) ? $file : '';
	}

	/**
	 * Return whether the file of an attachment is saved in the protected directory.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return bool
	 */
	public function is_stored( int $attachment_id ): bool {
		return $this->is_protected_path( $this->get_path( $attachment_id ) );
	}

	/**
	 * Return whether the file of an attachment must be saved in the protected directory.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return bool
	 */
	private function should_be_stored( int $attachment_id ): bool {
		$external_file_obj = Files::get_instance()->get_file( $attachment_id );
		return $external_file_obj->is_valid() && $external_file_obj->is_locally_saved() && Access_Rules::get_instance()->is_restricted( $attachment_id );
	}

	/**
	 * Check a file at the end of this request.
	 *
	 * @param mixed $meta_ids  The ID(s) of the meta data (not used).
	 * @param mixed $object_id The ID of the post.
	 * @param mixed $meta_key  The key of the meta data.
	 *
	 * @return void
	 */
	public function check_on_meta_change( mixed $meta_ids, mixed $object_id, mixed $meta_key ): void {
		if ( in_array( $meta_key, array( '_wp_attached_file', 'eml_locally_saved', EFML_POST_META_URL, Access_Rules::META ), true ) && is_numeric( $object_id ) ) {
			$this->pending[ absint( $object_id ) ] = absint( $object_id );
		}
	}

	/**
	 * Check a file, if its external source has been changed.
	 *
	 * @param mixed $object_id The ID of the object.
	 * @param mixed $terms     The terms (not used).
	 * @param mixed $tt_ids    The IDs of the terms (not used).
	 * @param mixed $taxonomy  The taxonomy.
	 *
	 * @return void
	 */
	public function check_on_term_change( mixed $object_id, mixed $terms, mixed $tt_ids, mixed $taxonomy ): void {
		if ( Taxonomy::get_instance()->get_name() === $taxonomy && is_numeric( $object_id ) ) {
			$this->pending[ absint( $object_id ) ] = absint( $object_id );
		}
	}

	/**
	 * Check a file, if its external source has been removed.
	 *
	 * @param mixed $object_id The ID of the object.
	 * @param mixed $tt_ids    The IDs of the terms.
	 * @param mixed $taxonomy  The taxonomy.
	 *
	 * @return void
	 */
	public function check_on_term_removal( mixed $object_id, mixed $tt_ids, mixed $taxonomy ): void {
		$this->check_on_term_change( $object_id, array(), $tt_ids, $taxonomy );
	}

	/**
	 * Check all files at the end of this request.
	 *
	 * @return void
	 */
	public function check_all(): void {
		$this->check_all = true;
	}

	/**
	 * Run the collected checks at the end of the request.
	 *
	 * @return void
	 */
	public function run_checks(): void {
		// check the changed files.
		$deadline      = microtime( true ) + self::TIME_LIMIT;
		$pending       = $this->pending;
		$this->pending = array();
		foreach ( $this->check_all ? array() : $pending as $attachment_id ) {
			// check the remaining files later with all others.
			if ( microtime( true ) > $deadline ) {
				$this->check_all = true;
				break;
			}
			$this->check( $attachment_id );
		}

		// bail if not all files should be checked.
		if ( ! $this->check_all ) {
			return;
		}

		// check all files.
		$this->check_all = false;
		update_option( self::PROGRESS_OPTION, 0, false );
		$this->run();
	}

	/**
	 * Check all locally saved external files in blocks. If the time is over, the remaining files are checked via WP-Cron.
	 *
	 * @return void
	 */
	public function run(): void {
		// bail if nothing has to be checked.
		$last_id = get_option( self::PROGRESS_OPTION, false );
		if ( false === $last_id ) {
			return;
		}
		$last_id = absint( $last_id );

		// plan the next run first, so it is also continued after an abort.
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::CRON_HOOK );
		}

		// check the files.
		$deadline = microtime( true ) + ( wp_doing_cron() ? 20 : self::TIME_LIMIT );
		do {
			$attachment_ids = $this->get_attachment_ids( $last_id );
			foreach ( $attachment_ids as $attachment_id ) {
				$this->check( $attachment_id );
				$last_id = $attachment_id;
				if ( microtime( true ) > $deadline ) {
					update_option( self::PROGRESS_OPTION, $last_id, false );
					return;
				}
			}
		} while ( ! empty( $attachment_ids ) );

		// all files have been checked.
		delete_option( self::PROGRESS_OPTION );
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Return the next locally saved external files and files in the protected directory.
	 *
	 * @param int  $last_id     The ID of the last file.
	 * @param bool $only_stored True to get only files in the protected directory.
	 *
	 * @return array<int,int>
	 */
	private function get_attachment_ids( int $last_id, bool $only_stored = false ): array {
		global $wpdb;
		return array_map( 'absint', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT `post_id` FROM %i WHERE `post_id` > %d AND ( ( `meta_key` = '_wp_attached_file' AND `meta_value` LIKE %s ) OR ( 0 = %d AND `meta_key` = 'eml_locally_saved' AND `meta_value` = '1' ) ) ORDER BY `post_id` LIMIT 50", $wpdb->postmeta, $last_id, $wpdb->esc_like( self::DIRECTORY_PREFIX ) . '%', $only_stored ? 1 : 0 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
	}

	/**
	 * Return all attachments, which use the same file (e.g. translations).
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return array<int,int>
	 */
	private function get_attachments_of_same_file( int $attachment_id ): array {
		global $wpdb;
		$attachment_ids = array_map( 'absint', $wpdb->get_col( $wpdb->prepare( "SELECT `post_id` FROM %i WHERE `meta_key` = '_wp_attached_file' AND `meta_value` = %s", $wpdb->postmeta, $this->get_path( $attachment_id ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		return array_values( array_unique( array_merge( array( $attachment_id ), $attachment_ids ) ) );
	}

	/**
	 * Move the file of an attachment to the directory, which matches its rule.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return void
	 */
	public function check( int $attachment_id ): void {
		// bail if this is not an attachment anymore.
		if ( 'attachment' !== get_post_type( $attachment_id ) ) {
			return;
		}

		// bail if nothing has to be changed.
		$should_be_stored = $this->should_be_stored( $attachment_id );
		if ( $this->is_stored( $attachment_id ) === $should_be_stored ) {
			return;
		}

		// get all attachments with this file.
		$attachment_ids = $this->get_attachments_of_same_file( $attachment_id );

		// move it back, if it should be public.
		if ( ! $should_be_stored ) {
			$this->move( $attachment_ids, false );
			return;
		}

		// bail if another attachment needs it as public file.
		foreach ( $attachment_ids as $other_id ) {
			if ( ! $this->should_be_stored( $other_id ) ) {
				/* translators: %1$d will be replaced by an ID. */
				Log::get_instance()->create( sprintf( __( 'The file could not be protected, as it is also used by the public file with the ID %1$d in the media library.', 'external-files-in-media-library' ), $other_id ), Files::get_instance()->get_file( $attachment_id )->get_url( true ), 'error' );
				return;
			}
		}

		// move it.
		$this->move( $attachment_ids, true );
	}

	/**
	 * Return the names of all files of an attachment: the file itself, its original image, its sizes and their variants.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return array<int,string>
	 */
	private function get_file_names( int $attachment_id ): array {
		// get the data.
		$metadata = get_post_meta( $attachment_id, '_wp_attachment_metadata', true );
		$metadata = is_array( $metadata ) ? $metadata : array();
		$backups  = get_post_meta( $attachment_id, '_wp_attachment_backup_sizes', true );

		// collect all entries, which have files.
		$entries = array_merge(
			array(
				array( 'file' => $this->get_path( $attachment_id ) ),
				array( 'file' => $metadata['original_image'] ?? '' ),
				array( 'sources' => $metadata['sources'] ?? array() ),
			),
			isset( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ? array_values( $metadata['sizes'] ) : array(),
			is_array( $backups ) ? array_values( $backups ) : array()
		);

		// get the names from each of them, also from their variants in other formats.
		$names = array();
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			foreach ( array_merge( array( $entry ), isset( $entry['sources'] ) && is_array( $entry['sources'] ) ? array_values( $entry['sources'] ) : array() ) as $source ) {
				if ( is_array( $source ) && ! empty( $source['file'] ) && is_string( $source['file'] ) ) {
					$names[] = wp_basename( $source['file'] );
				}
			}
		}

		// add variants, which image optimizers save next to each file.
		foreach ( $names as $name ) {
			$names[] = $name . '.webp';
			$names[] = $name . '.avif';
		}

		/**
		 * Filter the names of the files of an attachment, which are moved to the protected directory.
		 *
		 * Add names here, if a plugin creates further files next to the file. Names of missing files are ignored.
		 *
		 * @since 6.3.0 Available since 6.3.0.
		 * @param array<int,string> $names         The names of the files without path.
		 * @param int               $attachment_id The attachment ID.
		 */
		$names = apply_filters( 'efml_protected_file_names', $names, $attachment_id );

		// return the list.
		return array_values( array_unique( array_filter( array_map( 'wp_basename', $names ) ) ) );
	}

	/**
	 * Move the file of the given attachments to the protected directory or back.
	 *
	 * @param array<int,int> $attachment_ids The IDs of all attachments with this file.
	 * @param bool           $store          True to move it to the protected directory, false to move it back.
	 *
	 * @return bool
	 */
	private function move( array $attachment_ids, bool $store ): bool {
		global $wpdb;

		// get the actual path of the file.
		$attachment_id = $attachment_ids[0];
		$old_file      = $this->get_path( $attachment_id );
		$base          = $this->get_base_directory();
		$url           = Files::get_instance()->get_file( $attachment_id )->get_url( true );

		// bail if this is not a file in the uploads directory.
		if ( '' === $old_file || wp_is_stream( $old_file ) || str_contains( $old_file, '..' ) || path_is_absolute( $old_file ) || ! file_exists( $base . $old_file ) ) {
			Log::get_instance()->create( __( 'The file could not be moved to or from the protected directory, as it was not found in the uploads directory.', 'external-files-in-media-library' ), $url, 'error' );
			return false;
		}

		// bail if another request moves this file already.
		$lock = 'efml_move_' . $wpdb->prefix . $attachment_id;
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return false;
		}

		// collect the existing files.
		$old_directory = trailingslashit( dirname( $old_file ) );
		$old_directory = './' === $old_directory ? '' : $old_directory;
		$names         = array();
		foreach ( $attachment_ids as $id ) {
			$names = array_merge( $names, $this->get_file_names( $id ) );
		}
		$names = array_filter( array_unique( $names ), static fn( string $name ): bool => is_file( $base . $old_directory . $name ) );

		// get the new directory. Do not overwrite files, which have been added there in the meantime.
		$new_directory = $store ? $this->get_directory_name( true ) . '/' . $old_directory : $this->get_unprotected_path( $old_directory );
		foreach ( $names as $name ) {
			if ( file_exists( $base . $new_directory . $name ) ) {
				$new_directory .= 'efml-' . $attachment_id . '-' . strtolower( wp_generate_password( 6, false ) ) . '/';
				break;
			}
		}

		// create it.
		$success = wp_mkdir_p( $base . $new_directory );
		if ( $success && $store ) {
			Proxy::get_instance()->secure_cache_directory( $base . $this->get_directory_name() . '/' );
		}

		// move the files.
		$moved = array();
		foreach ( $success ? $names : array() as $name ) {
			if ( ! rename( $base . $old_directory . $name, $base . $new_directory . $name ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- must be done in one step.
				$success = false;
				break;
			}
			$moved[] = $name;
		}

		// move them back on any error.
		if ( ! $success ) {
			foreach ( $moved as $name ) {
				rename( $base . $new_directory . $name, $base . $old_directory . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
			Log::get_instance()->create( __( 'The file could not be moved to or from the protected directory. Please check the permissions of the uploads directory.', 'external-files-in-media-library' ), $url, 'error' );
		}

		// save the new path.
		foreach ( $success ? $attachment_ids : array() as $id ) {
			$this->set_path( $id, $new_directory . wp_basename( $old_file ), $store );
		}

		// release the lock.
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// log this event.
		if ( $success ) {
			Log::get_instance()->create( $store ? __( 'The file has been moved to the protected directory.', 'external-files-in-media-library' ) : __( 'The file has been moved from the protected directory to the uploads directory.', 'external-files-in-media-library' ), $url, 'info', 2 );
		}

		// return the result.
		return $success;
	}

	/**
	 * Save the new path of a moved file.
	 *
	 * @param int    $attachment_id The attachment ID.
	 * @param string $file          The path relative to the uploads directory.
	 * @param bool   $store         True, if it has been moved to the protected directory.
	 *
	 * @return void
	 */
	private function set_path( int $attachment_id, string $file, bool $store ): void {
		$local_urls_obj = Local_Urls::get_instance();

		// remember the former path, so its URLs in contents are replaced during the output.
		if ( $store ) {
			$former_paths = $local_urls_obj->get_local_paths( $attachment_id );
			if ( empty( $former_paths ) ) {
				$local_urls_obj->save_local_paths( $attachment_id );
			} else {
				$local_urls_obj->add_local_path( $attachment_id, $this->get_path( $attachment_id ) );
			}
		} elseif ( ! Files::get_instance()->get_file( $attachment_id )->is_exported() ) {
			delete_post_meta( $attachment_id, Local_Urls::META );
			delete_post_meta( $attachment_id, Local_Urls::SIZES_META );
		}

		// save the new path. Do not use the functions of WordPress, as other plugins would process the image again.
		update_post_meta( $attachment_id, '_wp_attached_file', wp_slash( $file ) );
		$metadata = get_post_meta( $attachment_id, '_wp_attachment_metadata', true );
		if ( is_array( $metadata ) && ! empty( $metadata['file'] ) ) {
			$metadata['file'] = $file;
			update_post_meta( $attachment_id, '_wp_attachment_metadata', wp_slash( $metadata ) );
		}

		// the browsers must load it again.
		Proxy::get_instance()->set_changed( $attachment_id );
		clean_attachment_cache( $attachment_id );
	}

	/**
	 * Return the names of the files of an attachment with the names, which the proxy uses for them.
	 *
	 * The proxy uses the title (the name of the file on its external source) instead of the local name, as WordPress
	 * changes the local one, e.g. to "image-scaled.jpg" for large images or "image-1.jpg" for a used name. The original
	 * of a scaled image is available as "image-original.jpg".
	 *
	 * @param int    $attachment_id The attachment ID.
	 * @param string $title         The title to use, empty for the actual one.
	 *
	 * @return array<string,string>
	 */
	private function get_proxy_names( int $attachment_id, string $title = '' ): array {
		// get the parts of the local name, without the additions of WordPress for scaled and rotated images.
		$main      = wp_basename( $this->get_path( $attachment_id ) );
		$extension = pathinfo( $main, PATHINFO_EXTENSION );
		$base      = (string) preg_replace( '/-(scaled|rotated)$/', '', pathinfo( $main, PATHINFO_FILENAME ) );

		// use the title, if it is a file name of the same type.
		$title      = '' !== $title ? $title : Files::get_instance()->get_file( $attachment_id )->get_title();
		$proxy_name = $base . '.' . $extension;
		if ( 1 === preg_match( '/^[a-zA-Z0-9\-_][a-zA-Z0-9\-_.]*$/', $title ) && strtolower( pathinfo( $title, PATHINFO_EXTENSION ) ) === strtolower( $extension ) ) {
			$proxy_name = $title;
		}
		$proxy_base = pathinfo( $proxy_name, PATHINFO_FILENAME );

		// get the name of the original image, if WordPress uses another file.
		$metadata = get_post_meta( $attachment_id, '_wp_attachment_metadata', true );
		$original = is_array( $metadata ) && ! empty( $metadata['original_image'] ) && is_string( $metadata['original_image'] ) ? wp_basename( $metadata['original_image'] ) : '';

		// create the list, starting with the main file.
		$list = array();
		foreach ( array_unique( array_merge( array( $main ), $this->get_file_names( $attachment_id ) ) ) as $name ) {
			$new_name = $name;
			if ( str_starts_with( $name, $main ) ) {
				$new_name = $proxy_name . substr( $name, strlen( $main ) );
			} elseif ( '' !== $original && str_starts_with( $name, $original ) ) {
				$new_name = $proxy_base . '-original.' . pathinfo( $original, PATHINFO_EXTENSION ) . substr( $name, strlen( $original ) );
			} elseif ( str_starts_with( $name, $base . '-' ) || str_starts_with( $name, $base . '.' ) ) {
				$new_name = $proxy_base . substr( $name, strlen( $base ) );
			}

			// use the local name, if the new one is already used.
			$new_name      = $this->sanitize_name( $new_name );
			$list[ $name ] = in_array( $new_name, $list, true ) ? $this->sanitize_name( $name ) : $new_name;
		}

		// return the list.
		return $list;
	}

	/**
	 * Return the given name with only the characters, which the proxy supports.
	 *
	 * @param string $name The name of the file.
	 *
	 * @return string
	 */
	private function sanitize_name( string $name ): string {
		return (string) preg_replace( '/[^a-zA-Z0-9\-_.]/', '-', remove_accents( wp_basename( $name ) ) );
	}

	/**
	 * Return the name, which the proxy uses for a file.
	 *
	 * @param int    $attachment_id The attachment ID.
	 * @param string $name          The local name of the file.
	 *
	 * @return string
	 */
	private function get_proxy_name( int $attachment_id, string $name ): string {
		return $this->get_proxy_names( $attachment_id )[ wp_basename( $name ) ] ?? $this->sanitize_name( $name );
	}

	/**
	 * Return the URL of a file in the protected directory.
	 *
	 * It always contains the ID as directory, as several files could have the same name.
	 *
	 * @param int    $attachment_id The attachment ID.
	 * @param string $name          The local name of the file (e.g. of a size), empty for the main file.
	 *
	 * @return string
	 */
	public function get_url( int $attachment_id, string $name = '' ): string {
		return Proxy::get_instance()->get_file_url( $attachment_id, $this->get_proxy_name( $attachment_id, '' !== $name ? $name : $this->get_path( $attachment_id ) ), true );
	}

	/**
	 * Return the URL of the given file of an attachment, or of its main file, if the given one is unknown.
	 *
	 * @param int    $attachment_id The attachment ID.
	 * @param string $file          The path or name of the file.
	 *
	 * @return string
	 */
	public function get_url_of_known_file( int $attachment_id, string $file ): string {
		$name = wp_basename( $file );
		return $this->get_url( $attachment_id, in_array( $name, $this->get_file_names( $attachment_id ), true ) ? $name : '' );
	}

	/**
	 * Return the attachment ID and the local name of the file for a name requested via the proxy.
	 *
	 * @param string $proxy_name    The requested name.
	 * @param int    $attachment_id The attachment ID from the directory in the URL of the proxy.
	 *
	 * @return array{id: int, name: string}|array{}
	 */
	public function get_requested_file( string $proxy_name, int $attachment_id ): array {
		// bail if this is not a local file: the proxy delivers files from external sources itself.
		if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
			return array();
		}
		if ( ! $this->is_stored( $attachment_id ) ) {
			$external_file_obj = Files::get_instance()->get_file( $attachment_id );
			if ( $external_file_obj->is_valid() && ! $external_file_obj->is_locally_saved() ) {
				return array();
			}
		}

		// collect the names of the files: only known names are used, so no other file could be requested. Also support
		// former titles and the local names, e.g. after the title has been changed.
		$names = array( $this->get_proxy_names( $attachment_id ) );
		foreach ( (array) get_post_meta( $attachment_id, Files::FORMER_TITLES_META, false ) as $former_title ) {
			if ( is_string( $former_title ) && '' !== $former_title ) {
				$names[] = $this->get_proxy_names( $attachment_id, $former_title );
			}
		}
		$local_names = array_keys( $names[0] );
		$names[]     = array_combine( $local_names, array_map( array( $this, 'sanitize_name' ), $local_names ) );

		// search for the file.
		foreach ( $names as $list ) {
			$name = array_search( $proxy_name, $list, true );
			if ( false !== $name ) {
				return array(
					'id'   => $attachment_id,
					'name' => (string) $name,
				);
			}
		}

		// return nothing, if the file is unknown.
		return array();
	}

	/**
	 * Return the absolute path of a file of an attachment.
	 *
	 * @param int    $attachment_id The attachment ID.
	 * @param string $name          The name of the file, empty for the main file.
	 *
	 * @return string
	 */
	public function get_absolute_path( int $attachment_id, string $name = '' ): string {
		$file = $this->get_path( $attachment_id );
		return $this->get_base_directory() . ( '' === $name ? $file : trailingslashit( dirname( $file ) ) . wp_basename( $name ) );
	}

	/**
	 * Redirect to the public URL of a file, which has been in the protected directory before.
	 *
	 * @param int    $attachment_id The attachment ID.
	 * @param string $name          The name of the file.
	 *
	 * @return void
	 */
	public function redirect_to_public_file( int $attachment_id, string $name ): void {
		// get the URL.
		$url = (string) wp_get_attachment_url( $attachment_id );

		// use the URL of the size.
		if ( str_starts_with( $url, trailingslashit( wp_get_upload_dir()['baseurl'] ) ) ) {
			$url = trailingslashit( dirname( $url ) ) . rawurlencode( $name );
		}

		// bail if there is no URL.
		if ( '' === $url ) {
			return;
		}

		// redirect temporarily, as the file could be protected again.
		nocache_headers();
		wp_redirect( $url, 302, 'External Files in Media Library' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Deliver a file from the protected directory. The permissions must be checked before.
	 *
	 * @param File   $external_file_obj The external file object.
	 * @param string $name              The name of the file.
	 *
	 * @return void
	 */
	public function deliver( File $external_file_obj, string $name ): void {
		// get the path.
		$path = $this->get_absolute_path( $external_file_obj->get_id(), $name );

		// bail if it does not exist.
		if ( ! is_file( $path ) ) {
			Log::get_instance()->create( __( 'The file was not found in the protected directory.', 'external-files-in-media-library' ), $external_file_obj->get_url( true ), 'error' );
			return;
		}

		// get its type.
		$mime_type = wp_check_filetype( $name )['type'];

		// deliver images, also sizes in other formats and preview images of documents.
		if ( is_string( $mime_type ) && str_starts_with( $mime_type, 'image/' ) ) {
			Variants::get_instance()->output( $path, $mime_type, $name, $external_file_obj );
		}

		// deliver all other files via their type, e.g. to support ranges for videos.
		$external_file_obj->set_delivery_file( $path );
		File_Types::get_instance()->get_type_object_by_mime_type( $external_file_obj->get_mime_type(), $external_file_obj )->get_proxied_file();
	}

	/**
	 * Return the URL of the proxy for a file in the protected directory.
	 *
	 * @param mixed $url           The URL.
	 * @param mixed $attachment_id The attachment ID.
	 *
	 * @return mixed
	 */
	public function get_attachment_url( mixed $url, mixed $attachment_id ): mixed {
		return $this->is_stored( absint( $attachment_id ) ) ? $this->get_url( absint( $attachment_id ) ) : $url;
	}

	/**
	 * Return the URL of the proxy for the original image of a scaled image in the protected directory.
	 *
	 * @param mixed $url           The URL.
	 * @param mixed $attachment_id The attachment ID.
	 *
	 * @return mixed
	 */
	public function get_original_image_url( mixed $url, mixed $attachment_id ): mixed {
		// bail if this file is not in the protected directory.
		$attachment_id = absint( $attachment_id );
		if ( ! $this->is_stored( $attachment_id ) ) {
			return $url;
		}

		// return the URL of the original image.
		$metadata = get_post_meta( $attachment_id, '_wp_attachment_metadata', true );
		return $this->get_url( $attachment_id, is_array( $metadata ) && ! empty( $metadata['original_image'] ) && is_string( $metadata['original_image'] ) ? $metadata['original_image'] : '' );
	}

	/**
	 * Return the URL and the dimensions of a size of an image in the protected directory.
	 *
	 * @param mixed $result        The result.
	 * @param mixed $attachment_id The attachment ID.
	 * @param mixed $size          The requested size.
	 *
	 * @return mixed
	 */
	public function image_downsize( mixed $result, mixed $attachment_id, mixed $size ): mixed {
		// bail if this file is not in the protected directory.
		$attachment_id = absint( $attachment_id );
		if ( ! $this->is_stored( $attachment_id ) || ( ! is_array( $size ) && ! is_string( $size ) ) ) {
			return $result;
		}

		// use the size, if it exists.
		$size_data = image_get_intermediate_size( $attachment_id, $size );
		if ( is_array( $size_data ) && ! empty( $size_data['file'] ) ) {
			list( $width, $height ) = image_constrain_size_for_editor( absint( $size_data['width'] ), absint( $size_data['height'] ), $size );
			return array( $this->get_url( $attachment_id, $size_data['file'] ), $width, $height, true );
		}

		// bail if this is not an image (e.g. a document without preview image).
		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return $result;
		}

		// otherwise use the image itself.
		$metadata               = wp_get_attachment_metadata( $attachment_id );
		list( $width, $height ) = image_constrain_size_for_editor( absint( $metadata['width'] ?? 0 ), absint( $metadata['height'] ?? 0 ), $size );
		return array( $this->get_url( $attachment_id ), $width, $height, false );
	}

	/**
	 * Use the names of the proxy in the metadata, which WordPress uses to get the sizes of an image in the protected
	 * directory: it only returns sizes, if one of them is the shown image.
	 *
	 * @param mixed  $image_meta    The metadata of the image.
	 * @param mixed  $size_array    The requested dimensions (not used).
	 * @param string $image_src     The URL of the image (not used).
	 * @param int    $attachment_id The attachment ID.
	 *
	 * @return mixed
	 */
	public function change_srcset_meta( mixed $image_meta, mixed $size_array, string $image_src, int $attachment_id ): mixed {
		// bail if this file is not in the protected directory.
		if ( ! is_array( $image_meta ) || empty( $image_meta['file'] ) || ! $this->is_stored( $attachment_id ) ) {
			return $image_meta;
		}

		// change the names.
		$image_meta['file'] = $this->get_proxy_name( $attachment_id, (string) $image_meta['file'] );
		foreach ( isset( $image_meta['sizes'] ) && is_array( $image_meta['sizes'] ) ? $image_meta['sizes'] : array() as $size_name => $size ) {
			if ( is_array( $size ) && ! empty( $size['file'] ) ) {
				$image_meta['sizes'][ $size_name ]['file'] = $this->get_proxy_name( $attachment_id, (string) $size['file'] );
			}
		}

		// return the changed metadata.
		return $image_meta;
	}

	/**
	 * Use the URLs of the proxy for the sizes of an image in the protected directory.
	 *
	 * @param mixed  $sources       The sources.
	 * @param mixed  $size_array    The requested dimensions (not used).
	 * @param string $image_src     The URL of the image (not used).
	 * @param mixed  $image_meta    The metadata of the image (not used).
	 * @param int    $attachment_id The attachment ID.
	 *
	 * @return mixed
	 */
	public function get_image_srcset( mixed $sources, mixed $size_array, string $image_src, mixed $image_meta, int $attachment_id ): mixed {
		// bail if this file is not in the protected directory.
		if ( ! is_array( $sources ) || ! $this->is_stored( $attachment_id ) ) {
			return $sources;
		}

		// change the URL of each source.
		foreach ( $sources as $key => $source ) {
			if ( is_array( $source ) && ! empty( $source['url'] ) ) {
				$sources[ $key ]['url'] = Proxy::get_instance()->get_file_url( $attachment_id, wp_basename( $source['url'] ), true );
			}
		}

		// return the sources.
		return $sources;
	}

	/**
	 * Do not show the name of the protected directory in the REST API.
	 *
	 * @param mixed $response The response.
	 *
	 * @return mixed
	 */
	public function hide_directory_in_rest( mixed $response ): mixed {
		// bail if there is no path.
		if ( ! $response instanceof WP_REST_Response || ! is_array( $response->data ) || ! isset( $response->data['media_details'] ) ) {
			return $response;
		}

		// change the path.
		$details = (array) $response->data['media_details'];
		if ( ! empty( $details['file'] ) && is_string( $details['file'] ) && $this->is_protected_path( $details['file'] ) ) {
			$details['file']                 = $this->get_unprotected_path( $details['file'] );
			$response->data['media_details'] = $details;
		}

		// return the response.
		return $response;
	}

	/**
	 * Add a check for the protected directory to the Site Health, if it is used.
	 *
	 * @param array<int,array<string,mixed>> $endpoints List of endpoints.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function add_site_health_endpoint( array $endpoints ): array {
		// bail if it is not used.
		if ( '' === get_option( self::DIRECTORY_OPTION, '' ) ) {
			return $endpoints;
		}

		// add the endpoint.
		$endpoints[] = array(
			'label'     => Helper::get_plugin_name() . ' ' . __( 'Protected files', 'external-files-in-media-library' ),
			'namespace' => 'efml/v1',
			'route'     => '/protected-files/',
			'callback'  => array( $this, 'check_directory' ),
			'args'      => array(),
		);

		// return the list of endpoints.
		return $endpoints;
	}

	/**
	 * Check whether the web server delivers files from the protected directory.
	 *
	 * @return array<string,mixed>
	 */
	public function check_directory(): array {
		// define the result for a protected directory.
		$result = array(
			'label'       => __( 'Directory for protected files is not publicly reachable', 'external-files-in-media-library' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'External Files in Media Library', 'external-files-in-media-library' ),
				'color' => 'gray',
			),
			'description' => '<p>' . __( 'Locally saved files, which not everyone is allowed to load, are saved in this directory. Your web server does not deliver them directly.', 'external-files-in-media-library' ) . '</p>',
			'actions'     => '',
			'test'        => 'efml_test_protected_files',
		);

		// check the directory.
		$name       = $this->get_directory_name();
		$upload_dir = wp_get_upload_dir();
		$is_public  = '' !== $name && is_dir( $upload_dir['basedir'] . '/' . $name ) ? Proxy::get_instance()->is_directory_public( $upload_dir['basedir'] . '/' . $name . '/', $upload_dir['baseurl'] . '/' . $name . '/' ) : false;

		// bail if it is protected.
		if ( false === $is_public ) {
			return $result;
		}

		// show a hint, if this could not be checked.
		$result['status'] = 'recommended';
		if ( is_null( $is_public ) ) {
			$result['label']       = __( 'Directory for protected files could not be checked', 'external-files-in-media-library' );
			$result['description'] = '<p>' . __( 'Your website could not send a request to itself. Therefore, we cannot tell whether your web server delivers files from this directory directly.', 'external-files-in-media-library' ) . '</p>';
			return $result;
		}

		// explain how to protect it.
		$path                   = (string) wp_parse_url( $upload_dir['baseurl'], PHP_URL_PATH ) . '/' . self::DIRECTORY_PREFIX;
		$result['label']        = __( 'Directory for protected files is only protected by its secret name', 'external-files-in-media-library' );
		$result['description']  = '<p>' . __( 'Your web server delivers files from this directory, if someone knows its random name. This name is not shown to visitors. Nevertheless, you should deny the access in the configuration of your web server. For nginx, add the following inside your server block and reload the configuration:', 'external-files-in-media-library' ) . '</p>';
		$result['description'] .= '<code>location ^~ ' . esc_html( $path ) . " {\n    deny all;\n}</code>";

		// return the result.
		return $result;
	}

	/**
	 * Move all files back to the uploads directory during the uninstallation, as nobody could deliver them afterwards.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		// move all files back.
		$last_id = 0;
		do {
			$attachment_ids = $this->get_attachment_ids( $last_id, true );
			foreach ( $attachment_ids as $attachment_id ) {
				$last_id = $attachment_id;
				if ( $this->is_stored( $attachment_id ) ) {
					$this->move( $this->get_attachments_of_same_file( $attachment_id ), false );
				}
			}
		} while ( ! empty( $attachment_ids ) );

		// delete the directory, if no file is left.
		$name = $this->get_directory_name();
		if ( '' !== $name && empty( $this->get_attachment_ids( 0, true ) ) ) {
			Helper::get_wp_filesystem()->delete( $this->get_base_directory() . $name, true );
		}

		// remove the data.
		delete_option( self::DIRECTORY_OPTION );
		delete_option( self::PROGRESS_OPTION );
		wp_unschedule_hook( self::CRON_HOOK );
	}
}
