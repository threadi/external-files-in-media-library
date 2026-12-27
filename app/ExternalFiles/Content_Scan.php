<?php
/**
 * File to search for files, which are used in contents.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\ThirdParty\PageBuilder\Page_Builder_Base;
use ExternalFilesInMediaLibrary\ThirdParty\ThirdPartySupport;
use WP_Post;

/**
 * Object to search for files, which are used in contents.
 *
 * It reads the saved data of the contents: their text, the data of page builders (see Page_Builder_Base) and options, e.g.
 * of widgets and themes. It never requests any URL and never changes any content.
 *
 * The first search has to be started by the user. It runs in the background, page by page. Afterwards only changed
 * contents are searched again.
 *
 * @since 7.0.0 Available since 7.0.0.
 */
class Content_Scan {
	/**
	 * Name of the cron hook.
	 */
	public const CRON_HOOK = 'efml_content_scan';

	/**
	 * Name of the option with the progress.
	 */
	public const OPTION = 'efml_content_scan';

	/**
	 * Name of the option for the lock. It is not an option for get_option(), as it must be read without any cache.
	 */
	private const LOCK_OPTION = 'efml_content_scan_lock';

	/**
	 * Time in seconds after which a lock is expired, as the search has been aborted.
	 */
	private const LOCK_TIME = 2 * MINUTE_IN_SECONDS;

	/**
	 * Number of posts, which are loaded at once.
	 */
	private const BATCH_SIZE = 25;

	/**
	 * Instance of actual object.
	 *
	 * @var ?Content_Scan
	 */
	private static ?Content_Scan $instance = null;


	/**
	 * The changed contents of this request.
	 *
	 * @var array<string,array{0:string,1:int}>
	 */
	private array $changed = array();

	/**
	 * The results for the URLs, which have been checked in this request, with their ID in the index.
	 *
	 * @var array<string,int>
	 */
	private array $checked = array();

	/**
	 * The keys of the post meta of all page builders.
	 *
	 * @var array<string,bool>|null
	 */
	private ?array $meta_keys = null;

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
	 * @return Content_Scan
	 */
	public static function get_instance(): Content_Scan {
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
		// run the search in the background.
		add_action( self::CRON_HOOK, array( $this, 'run' ) );

		// bail if nothing has been searched yet: the state is autoloaded, so this needs no query.
		if ( ! Content_Index::get_instance()->get_state()['watch'] ) {
			return;
		}

		// search in changed contents again.
		add_action( 'save_post', array( $this, 'post_changed' ) );
		add_action( 'deleted_post', array( $this, 'post_deleted' ) );
		add_action( 'added_post_meta', array( $this, 'meta_changed' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'meta_changed' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'meta_changed' ), 10, 3 );
		add_action( 'added_option', array( $this, 'option_changed' ) );
		add_action( 'updated_option', array( $this, 'option_changed' ) );
		add_action( 'shutdown', array( $this, 'save_changed' ) );
	}

	/**
	 * Return the progress.
	 *
	 * @return array{status:string,phase:string,cursor:int,total:int,done:int,started:int,finished:int}
	 */
	public function get_progress(): array {
		$progress = get_option( self::OPTION, array() );
		$progress = is_array( $progress ) ? $progress : array();
		return array(
			'status'   => (string) ( $progress['status'] ?? '' ),
			'phase'    => (string) ( $progress['phase'] ?? '' ),
			'cursor'   => absint( $progress['cursor'] ?? 0 ),
			'total'    => absint( $progress['total'] ?? 0 ),
			'done'     => absint( $progress['done'] ?? 0 ),
			'started'  => absint( $progress['started'] ?? 0 ),
			'finished' => absint( $progress['finished'] ?? 0 ),
		);
	}

	/**
	 * Return whether the search is running.
	 *
	 * @return bool
	 */
	public function is_running(): bool {
		return 'running' === $this->get_progress()['status'];
	}

	/**
	 * Return whether a search has been finished.
	 *
	 * @return bool
	 */
	public function has_result(): bool {
		return $this->get_progress()['finished'] > 0;
	}

	/**
	 * Start the search in all contents. A running search is continued.
	 *
	 * @return void
	 */
	public function start(): void {
		global $wpdb;

		// create the tables.
		Content_Index::get_instance()->maybe_install();

		// watch the contents from now on, so changes during the search are not lost.
		Content_Index::get_instance()->set_state( array( 'watch' => true ) );

		// bail if it is running.
		if ( $this->is_running() ) {
			$this->schedule();
			return;
		}

		// get the number of posts.
		$types    = $this->get_post_types();
		$statuses = $this->get_post_statuses();
		$total    = absint( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE `post_type` IN ( ' . $this->get_placeholders( $types ) . ' ) AND `post_status` IN ( ' . $this->get_placeholders( $statuses ) . ' )', array_merge( array( $wpdb->posts ), $types, $statuses ) ) ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The values are prepared, the variable parts only contain placeholders and fixed names.

		// save the start.
		$this->set_progress(
			array(
				'status'  => 'running',
				'phase'   => 'options',
				'cursor'  => 0,
				'total'   => $total,
				'done'    => 0,
				'started' => time(),
			)
		);

		// run it in the background.
		$this->schedule();
	}

	/**
	 * Work on the search, called by the schedule.
	 *
	 * @return void
	 */
	public function run(): void {
		$this->process( Import_Runs::get_instance()->get_deadline() );

		// continue later, if something is left.
		if ( $this->is_running() || ( Content_Index::get_instance()->is_installed() && ! empty( Content_Index::get_instance()->get_changed( 'post', 1 ) ) ) ) {
			$this->schedule( 0 );
		}
	}

	/**
	 * Work on the search until the given time.
	 *
	 * @param float $deadline The time.
	 *
	 * @return void
	 */
	public function process( float $deadline ): void {
		// bail if nothing has been started or if another request works on it.
		if ( ! Content_Index::get_instance()->is_installed() || ! $this->lock() ) {
			return;
		}

		// forget the results of former calls.
		$this->checked = array();

		try {
			do {
				$is_working = $this->is_running() ? $this->process_batch() : $this->process_changed();
				$this->extend_lock();
			} while ( $is_working && microtime( true ) < $deadline );
		} finally {
			$this->unlock();
		}
	}

	/**
	 * Search in the next contents of a running search.
	 *
	 * @return bool True if something is left.
	 */
	private function process_batch(): bool {
		global $wpdb;

		// search in the options first.
		$progress = $this->get_progress();
		if ( 'options' === $progress['phase'] ) {
			$this->scan_options();
			$this->set_progress( array( 'phase' => 'posts' ) );
			return true;
		}

		// get the next posts.
		$types    = $this->get_post_types();
		$statuses = $this->get_post_statuses();
		$post_ids = array_map( 'absint', $wpdb->get_col( $wpdb->prepare( 'SELECT `ID` FROM %i WHERE `ID` > %d AND `post_type` IN ( ' . $this->get_placeholders( $types ) . ' ) AND `post_status` IN ( ' . $this->get_placeholders( $statuses ) . ' ) ORDER BY `ID` LIMIT %d', array_merge( array( $wpdb->posts, $progress['cursor'] ), $types, $statuses, array( self::BATCH_SIZE ) ) ) ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The values are prepared, the variable parts only contain placeholders and fixed names.
		$this->scan_posts( $post_ids );

		// continue with the next ones.
		if ( count( $post_ids ) === self::BATCH_SIZE ) {
			$this->set_progress(
				array(
					'cursor' => (int) end( $post_ids ),
					'done'   => min( $progress['total'], $progress['done'] + count( $post_ids ) ),
				)
			);
			return true;
		}

		// remove everything, what is not used anymore.
		Content_Index::get_instance()->clean();

		// finish it.
		$this->set_progress(
			array(
				'status'   => 'done',
				'phase'    => '',
				'done'     => $progress['total'],
				'finished' => time(),
			)
		);

		/**
		 * Run additional tasks after the search for files in all contents has been finished.
		 *
		 * @since 7.0.0 Available since 7.0.0.
		 */
		do_action( 'efml_content_scan_finished' );

		// check for contents, which have been changed in the meantime.
		return true;
	}

	/**
	 * Search in changed contents.
	 *
	 * @return bool True if something could be left.
	 */
	private function process_changed(): bool {
		$index = Content_Index::get_instance();

		// search in the options, if one of them has been changed.
		$options_changed = ! empty( $index->get_changed( 'option', 1 ) );
		if ( $options_changed ) {
			$this->scan_options();
		}

		// search in the posts.
		$post_ids = $index->get_changed( 'post', self::BATCH_SIZE );
		$this->scan_posts( $post_ids );

		// remove everything, what is not used anymore.
		if ( $options_changed || ! empty( $post_ids ) ) {
			$index->clean();
		}
		return count( $post_ids ) === self::BATCH_SIZE;
	}

	/**
	 * Search in the given posts.
	 *
	 * @param array<int,int> $post_ids The IDs.
	 *
	 * @return void
	 */
	public function scan_posts( array $post_ids ): void {
		// bail if none is given.
		if ( empty( $post_ids ) ) {
			return;
		}

		// load them at once.
		_prime_post_caches( $post_ids, false, true );

		foreach ( $post_ids as $post_id ) {
			$post  = get_post( $post_id );
			$usage = array();

			// search in it, if it is not deleted or in the trash.
			if ( $post instanceof WP_Post && in_array( $post->post_type, $this->get_post_types(), true ) && in_array( $post->post_status, $this->get_post_statuses(), true ) ) {
				$usage = $this->get_usage_in_post( $post );
			}

			// save the result.
			Content_Index::get_instance()->set_usage( 'post', $post_id, $usage );
		}

		// free the memory, as the data of page builders could be large. A persistent object cache is not changed.
		if ( ! wp_using_ext_object_cache() ) {
			wp_cache_delete_multiple( $post_ids, 'posts' );
			wp_cache_delete_multiple( $post_ids, 'post_meta' );
		}
	}

	/**
	 * Return the files, which are used in the given post.
	 *
	 * @param WP_Post $post The post.
	 *
	 * @return array<int,array{url_id:int,builder:string,source:string}>
	 */
	private function get_usage_in_post( WP_Post $post ): array {
		// get the page builders, which are used for this post. Data of others are from a former page builder.
		$builders = array_filter( ThirdPartySupport::get_instance()->get_page_builders(), static fn( Page_Builder_Base $builder ) => $builder->is_used_by( $post ) );

		// use the block editor only as name, if no other one is used.
		$others       = array_diff_key( $builders, array( 'block-editor' => true ) );
		$main_builder = (string) ( array_key_first( $others ) ?? array_key_first( $builders ) ?? '' );

		// search in the fields of the post.
		$usage = array();
		foreach ( array( 'post_content', 'post_content_filtered', 'post_excerpt' ) as $field ) {
			$text = (string) $post->$field;
			if ( '' === $text ) {
				continue;
			}
			foreach ( $builders as $builder ) {
				$text = $builder->decode( $text, $field );
			}
			$this->add_usage( $usage, $text, $main_builder, $field );
		}

		// search in the data of the page builders, in the format of the database.
		$meta = get_post_meta( $post->ID );
		foreach ( $builders as $name => $builder ) {
			foreach ( $builder->get_meta_keys() as $key ) {
				foreach ( is_array( $meta ) && isset( $meta[ $key ] ) ? (array) $meta[ $key ] : array() as $value ) {
					if ( '' !== $value ) {
						$this->add_usage( $usage, $builder->decode( $value, $key ), $name, $key );
					}
				}
			}
		}

		// return the result.
		return array_values( $usage );
	}

	/**
	 * Search in the options with contents.
	 *
	 * @return void
	 */
	private function scan_options(): void {
		global $wpdb;

		// get the options of page builders.
		$names = array( 'theme_mods_' . get_stylesheet() => '' );
		foreach ( ThirdPartySupport::get_instance()->get_page_builders() as $builder_name => $builder ) {
			$names = array_merge( $names, array_fill_keys( $builder->get_option_names(), $builder_name ) );
		}

		// load them and the widgets.
		$usage = array();
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT `option_name`, `option_value` FROM %i WHERE `option_name` LIKE %s OR `option_name` IN ( ' . $this->get_placeholders( array_keys( $names ) ) . ' )', array_merge( array( $wpdb->options, $wpdb->esc_like( 'widget_' ) . '%' ), array_keys( $names ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The values are prepared, the variable parts only contain placeholders and fixed names.
		foreach ( (array) $rows as $row ) {
			$name    = (string) $row['option_name'];
			$builder = $names[ $name ] ?? '';
			$this->add_usage( $usage, (string) $row['option_value'], $builder, $name );
		}

		// save the result.
		Content_Index::get_instance()->set_usage( 'option', 0, array_values( $usage ) );
	}

	/**
	 * Add the files of a text to the given list.
	 *
	 * @param array<string,array{url_id:int,builder:string,source:string}> $usage   The list.
	 * @param string                                                       $text    The text.
	 * @param string                                                       $builder The name of the page builder.
	 * @param string                                                       $source  The name of the field.
	 *
	 * @return void
	 */
	private function add_usage( array &$usage, string $text, string $builder, string $source ): void {
		foreach ( $this->get_files( $text ) as $url => $is_confirmed ) {
			$url_id = $this->get_url_id( (string) $url, $is_confirmed );
			if ( $url_id > 0 ) {
				$usage[ $url_id . '|' . $source ] = array(
					'url_id'  => $url_id,
					'builder' => $builder,
					'source'  => $source,
				);
			}
		}
	}

	/**
	 * Return the URLs of files in the given text.
	 *
	 * @param string $text The text: HTML, shortcodes, CSS, JSON or a serialized value.
	 *
	 * @return array<string,bool> The normalized URLs. The value is false, if it is unknown whether it is a file, as the URL has no file extension.
	 */
	public function get_files( string $text ): array {
		// remove the notations of JSON and HTML.
		$text = (string) preg_replace( array( '#\\\\+/#', '#\\\\+u0026#', '#&(?:quot|\#0?34);#i', '#&(?:apos|\#0?39);#i', '#&(?:amp|\#0?38);#i' ), array( '/', '&', '"', "'", '&' ), $text );

		// bail if there is nothing like a URL or an upload.
		$uploads      = wp_get_upload_dir();
		$uploads_path = untrailingslashit( (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH ) );
		if ( ! str_contains( $text, '//' ) && ( '' === $uploads_path || ! str_contains( $text, $uploads_path ) ) ) {
			return array();
		}
		$files = array();
		$urls  = Content_Urls::get_instance();
		$index = Content_Index::get_instance();

		// get all URLs with file extension.
		$pattern = '(?:https?:|(?<![\w:/]))//(?:[a-z0-9_-]+\.)*[a-z0-9_-]+(?::\d+)?(?=[/?])' . Content_Urls::PATTERN_PATH . '++';
		if ( preg_match_all( '#' . $pattern . '#i', $text, $matches ) ) {
			foreach ( array_unique( $matches[0] ) as $url ) {
				$url = $index->get_normalized_url( $urls->trim_url( $url ) );
				if ( $this->has_file_extension( $url ) ) {
					$files[ $url ] = true;
				}
			}
		}

		// get the uploads without host.
		if ( '' !== $uploads_path && preg_match_all( '#(?<=[\s"\'(=,;])' . preg_quote( $uploads_path, '#' ) . '/' . Content_Urls::PATTERN_PATH . '++#i', $text, $matches ) ) {
			$host = (string) preg_replace( '#^(https?://[^/]+).*$#i', '$1', $uploads['baseurl'] );
			foreach ( array_unique( $matches[0] ) as $path ) {
				$url = $index->get_normalized_url( $host . $urls->trim_url( $path ) );
				if ( $this->has_file_extension( $url ) ) {
					$files[ $url ] = true;
				}
			}
		}

		// get the URLs without file extension, but only if they are used as media.
		if ( preg_match_all( '#(?:<(?:img|source|video|audio)\b[^>]*?\s(?:src|poster)=["\']?|\burl\(\s*+["\']?)(' . $pattern . ')#i', $text, $matches ) ) {
			foreach ( array_unique( $matches[1] ) as $url ) {
				$url = $index->get_normalized_url( $urls->trim_url( $url ) );
				if ( ! isset( $files[ $url ] ) && ! $this->is_other_resource( $url ) ) {
					$files[ $url ] = false;
				}
			}
		}

		/**
		 * Filter the URLs of files, which have been found in a text.
		 *
		 * @since 7.0.0 Available since 7.0.0.
		 *
		 * @param array<string,bool> $files The URLs. The value is false, if it is unknown whether it is a file.
		 * @param string             $text  The text.
		 */
		$files = apply_filters( 'efml_content_files', $files, $text );

		// return only usable ones.
		return array_filter( is_array( $files ) ? $files : array(), static fn( string|int $url ) => strlen( (string) $url ) <= 2000, ARRAY_FILTER_USE_KEY ); // @phpstan-ignore function.alreadyNarrowedType
	}

	/**
	 * Return whether a URL has the extension of a file type, which this plugin supports.
	 *
	 * @param string $url The URL.
	 *
	 * @return bool
	 */
	private function has_file_extension( string $url ): bool {
		$extension = $this->get_extension( $url );
		return '' !== $extension && isset( Helper::get_possible_mime_types()[ $this->get_mime_type( $extension ) ] );
	}

	/**
	 * Return whether a URL is for something, which could not be part of the media library: fonts, styles and scripts.
	 *
	 * @param string $url The URL.
	 *
	 * @return bool
	 */
	private function is_other_resource( string $url ): bool {
		$extension = $this->get_extension( $url );
		return in_array( $extension, array( 'css', 'eot', 'js', 'json', 'otf', 'ttf', 'woff', 'woff2' ), true ) || ( '' !== $extension && '' !== $this->get_mime_type( $extension ) );
	}

	/**
	 * Return the file extension of a URL in lower case.
	 *
	 * @param string $url The URL.
	 *
	 * @return string
	 */
	private function get_extension( string $url ): string {
		return strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
	}

	/**
	 * Return the mime type for a file extension.
	 *
	 * @param string $extension The extension.
	 *
	 * @return string
	 */
	private function get_mime_type( string $extension ): string {
		$mime_type = Helper::get_mime_type_of_extension( $extension, wp_get_mime_types() );
		if ( '' !== $mime_type ) {
			return $mime_type;
		}

		// use the types of this plugin, as WordPress does not know all of them (e.g. SVG).
		foreach ( Helper::get_possible_mime_types() as $name => $settings ) {
			if ( ( $settings['ext'] ?? '' ) === $extension ) {
				return (string) $name;
			}
		}
		return '';
	}

	/**
	 * Return the ID of a URL in the index. It is added, if it is not known.
	 *
	 * @param string $url          The normalized URL.
	 * @param bool   $is_confirmed False if it is unknown whether it is a file.
	 *
	 * @return int 0 if the URL is not relevant.
	 */
	private function get_url_id( string $url, bool $is_confirmed ): int {
		if ( ! isset( $this->checked[ $url ] ) ) {
			// do not collect them endlessly.
			if ( count( $this->checked ) > 5000 ) {
				$this->checked = array();
			}
			$file                  = $this->get_file( $url );
			$this->checked[ $url ] = is_null( $file ) ? 0 : Content_Index::get_instance()->add( $url, $file['file_case'], $file['attachment_id'], $is_confirmed || Content_Index::CASE_EXTERNAL !== $file['file_case'] ? Content_Index::STATUS_OPEN : Content_Index::STATUS_UNCONFIRMED );
		}
		return $this->checked[ $url ];
	}

	/**
	 * Return what is known about the file with the given URL.
	 *
	 * @param string $url The normalized URL.
	 *
	 * @return array{file_case:string,attachment_id:int}|null Null if the URL is not relevant.
	 */
	public function get_file( string $url ): ?array {
		// check for a file in the uploads directory.
		$path = Local_Urls::get_instance()->get_relative_path( $url );
		if ( '' !== $path ) {
			return $this->get_local_file( $path );
		}

		// check for the URL of an external file on this website.
		$index = Content_Index::get_instance();
		if ( $index->get_host( $index->get_normalized_url( home_url( '/' ) ) ) === $index->get_host( $url ) ) {
			$attachment_id = $this->get_attachment_of_proxy_url( $url );
			return $attachment_id > 0 ? array(
				'file_case'     => Content_Index::CASE_MANAGED,
				'attachment_id' => $attachment_id,
			) : null;
		}

		// check whether the URL is in the media library, with both protocols.
		foreach ( array( $url, set_url_scheme( $url, str_starts_with( $url, 'https:' ) ? 'http' : 'https' ) ) as $url_to_check ) {
			$external_file_obj = Files::get_instance()->get_file_by_url( $url_to_check );
			if ( $external_file_obj instanceof File && $external_file_obj->is_valid() ) {
				return array(
					'file_case'     => Content_Index::CASE_KNOWN,
					'attachment_id' => $external_file_obj->get_id(),
				);
			}
		}

		// it is an unknown file.
		return array(
			'file_case'     => Content_Index::CASE_EXTERNAL,
			'attachment_id' => 0,
		);
	}

	/**
	 * Return what is known about a file in the uploads directory.
	 *
	 * @param string $path The path, relative to the uploads directory.
	 *
	 * @return array{file_case:string,attachment_id:int}|null Null if the file does not exist.
	 */
	private function get_local_file( string $path ): ?array {
		// check for an exported file.
		$attachment_id = Local_Urls::get_instance()->get_attachment_of_local_file( $path );
		if ( $attachment_id > 0 ) {
			return array(
				'file_case'     => Content_Index::CASE_MANAGED,
				'attachment_id' => $attachment_id,
			);
		}

		// check for a file of the media library: the file itself, its original or one of its sizes.
		$attachment_id = $this->get_attachment_of_upload( $path );
		if ( $attachment_id > 0 ) {
			return array(
				'file_case'     => Files::get_instance()->get_file( $attachment_id )->is_valid() ? Content_Index::CASE_MANAGED : Content_Index::CASE_LOCAL,
				'attachment_id' => $attachment_id,
			);
		}

		// check whether it exists.
		return 0 === validate_file( $path ) && is_file( trailingslashit( wp_get_upload_dir()['basedir'] ) . $path ) ? array(
			'file_case'     => Content_Index::CASE_ORPHANED,
			'attachment_id' => 0,
		) : null;
	}

	/**
	 * Return the attachment of a file in the uploads directory.
	 *
	 * @param string $path The path, relative to the uploads directory.
	 *
	 * @return int 0 if there is none.
	 */
	public function get_attachment_of_upload( string $path ): int {
		global $wpdb;

		// get the possible names of the main file: large images are scaled during the upload.
		$paths = array( $path, (string) preg_replace( '#(\.[a-z0-9]+)$#i', '-scaled$1', $path ) );
		$size  = Local_Urls::get_instance()->get_original_of_size( $path );
		if ( '' !== $size ) {
			array_push( $paths, $size, (string) preg_replace( '#(\.[a-z0-9]+)$#i', '-scaled$1', $size ) );
		}

		// search for it.
		return absint( $wpdb->get_var( $wpdb->prepare( 'SELECT m.`post_id` FROM %i AS m INNER JOIN %i AS p ON p.`ID` = m.`post_id` AND p.`post_type` = %s WHERE m.`meta_key` = %s AND m.`meta_value` IN ( ' . $this->get_placeholders( $paths ) . ' ) ORDER BY FIELD( m.`meta_value`, ' . $this->get_placeholders( $paths ) . ' ), m.`post_id` LIMIT 1', array_merge( array( $wpdb->postmeta, $wpdb->posts, 'attachment', '_wp_attached_file' ), $paths, $paths ) ) ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The values are prepared, the variable parts only contain placeholders and fixed names.
	}

	/**
	 * Return the attachment for a URL of our proxy.
	 *
	 * @param string $url The URL.
	 *
	 * @return int 0 if there is none.
	 */
	private function get_attachment_of_proxy_url( string $url ): int {
		// get the name of the file from the URL, with pretty and simple permalinks.
		$path = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$base = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) . Proxy::get_instance()->get_slug() . '/';
		$name = str_starts_with( $path, $base ) ? substr( $path, strlen( $base ) ) : '';
		if ( '' === $name ) {
			wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $parameters );
			$name = Helper::get_as_string( $parameters[ Proxy::get_instance()->get_slug() ] ?? '' );
		}
		if ( '' === $name ) {
			return 0;
		}

		// get the file.
		$request           = Proxy::get_instance()->parse_request( $name );
		$external_file_obj = Files::get_instance()->get_file_by_title( (string) $request['name'], absint( $request['id'] ) );
		return $external_file_obj instanceof File ? $external_file_obj->get_id() : 0;
	}

	/**
	 * Return the types of the posts, which are searched. Types of page builders, which are not active, are included.
	 *
	 * @return array<int,string>
	 */
	public function get_post_types(): array {
		// get the public ones and those of WordPress with contents.
		$post_types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		$post_types = array_merge( $post_types, array( 'custom_css' ) );

		// add the ones of page builders.
		foreach ( ThirdPartySupport::get_instance()->get_page_builders() as $builder ) {
			$post_types = array_merge( $post_types, $builder->get_post_types() );
		}
		$post_types = array_values( array_unique( $post_types ) );

		/**
		 * Filter the types of the posts, which are searched for files.
		 *
		 * @since 7.0.0 Available since 7.0.0.
		 *
		 * @param array<int,string> $post_types The post types.
		 */
		return array_values( array_filter( (array) apply_filters( 'efml_content_scan_post_types', $post_types ), 'is_string' ) );
	}

	/**
	 * Return the statuses of the posts, which are searched.
	 *
	 * @return array<int,string>
	 */
	private function get_post_statuses(): array {
		return array( 'publish', 'future', 'draft', 'pending', 'private' );
	}

	/**
	 * Return the placeholders for a list of strings in a query.
	 *
	 * @param array<int,string> $entries The list.
	 *
	 * @return string
	 */
	private function get_placeholders( array $entries ): string {
		return implode( ', ', array_fill( 0, max( 1, count( $entries ) ), '%s' ) );
	}

	/**
	 * Remember a changed post.
	 *
	 * @param int $post_id The post.
	 *
	 * @return void
	 */
	public function post_changed( int $post_id ): void {
		if ( ! wp_is_post_revision( $post_id ) && ! wp_is_post_autosave( $post_id ) && in_array( (string) get_post_type( $post_id ), $this->get_post_types(), true ) ) {
			$this->changed[ 'post' . $post_id ] = array( 'post', $post_id );
		}
	}

	/**
	 * Forget the files of a deleted post.
	 *
	 * @param int $post_id The post.
	 *
	 * @return void
	 */
	public function post_deleted( int $post_id ): void {
		unset( $this->changed[ 'post' . $post_id ] );
		Content_Index::get_instance()->delete_usage( 'post', $post_id );
	}

	/**
	 * Remember a post, if the data of a page builder have been changed.
	 *
	 * @param mixed $meta_id  The ID of the meta entry (not used).
	 * @param mixed $post_id  The post.
	 * @param mixed $meta_key The meta key.
	 *
	 * @return void
	 */
	public function meta_changed( mixed $meta_id, mixed $post_id, mixed $meta_key ): void {
		// collect the keys once.
		if ( is_null( $this->meta_keys ) ) {
			$this->meta_keys = array();
			foreach ( ThirdPartySupport::get_instance()->get_page_builders() as $builder ) {
				$this->meta_keys += array_fill_keys( $builder->get_meta_keys(), true );
			}
		}

		// check the key.
		if ( is_string( $meta_key ) && isset( $this->meta_keys[ $meta_key ] ) && is_numeric( $post_id ) ) {
			$this->post_changed( absint( $post_id ) );
		}
	}

	/**
	 * Remember that an option with contents has been changed.
	 *
	 * @param string $option The name of the option.
	 *
	 * @return void
	 */
	public function option_changed( string $option ): void {
		// check for widgets and the settings of the theme.
		$is_relevant = str_starts_with( $option, 'widget_' ) || 'theme_mods_' . get_stylesheet() === $option;

		// check for page builders, but not for internal data of WordPress, which are often changed.
		if ( ! $is_relevant && ! str_starts_with( $option, '_' ) && 'cron' !== $option ) {
			foreach ( ThirdPartySupport::get_instance()->get_page_builders() as $builder ) {
				$is_relevant = $is_relevant || in_array( $option, $builder->get_option_names(), true );
			}
		}
		if ( $is_relevant ) {
			$this->changed['option'] = array( 'option', 0 );
		}
	}

	/**
	 * Save the changed contents of this request and search in them in the background.
	 *
	 * @return void
	 */
	public function save_changed(): void {
		// bail if nothing has been changed.
		if ( empty( $this->changed ) || ! Content_Index::get_instance()->is_installed() ) {
			return;
		}

		// save them.
		foreach ( $this->changed as $entry ) {
			Content_Index::get_instance()->mark_as_changed( $entry[0], $entry[1] );
		}
		$this->changed = array();

		// search in them in a minute, as further changes could follow.
		$this->schedule();
	}

	/**
	 * Schedule the next run in the background.
	 *
	 * @param int $delay The delay in seconds.
	 *
	 * @return void
	 */
	private function schedule( int $delay = MINUTE_IN_SECONDS ): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + $delay, self::CRON_HOOK );
		}
	}

	/**
	 * Save parts of the progress.
	 *
	 * @param array<string,int|string> $changes The changes.
	 *
	 * @return void
	 */
	private function set_progress( array $changes ): void {
		update_option( self::OPTION, array_merge( $this->get_progress(), $changes ), false );
	}

	/**
	 * Get the lock, so only one request works on the search. It is saved directly in the database, as options are cached.
	 *
	 * @return bool
	 */
	private function lock(): bool {
		global $wpdb;

		// add the lock: this fails, if it exists already.
		$suppress = $wpdb->suppress_errors();
		$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->options,
			array(
				'option_name'  => self::LOCK_OPTION,
				'option_value' => (string) time(),
				'autoload'     => 'off',
			)
		);
		$wpdb->suppress_errors( $suppress );
		if ( 1 === $inserted ) {
			return true;
		}

		// take over an expired lock, if no other request has done it in the meantime.
		return 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET `option_value` = %s WHERE `option_name` = %s AND CAST( `option_value` AS UNSIGNED ) < %d', $wpdb->options, (string) time(), self::LOCK_OPTION, time() - self::LOCK_TIME ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Extend the lock.
	 *
	 * @return void
	 */
	private function extend_lock(): void {
		global $wpdb;
		$wpdb->update( $wpdb->options, array( 'option_value' => (string) time() ), array( 'option_name' => self::LOCK_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Remove the lock.
	 *
	 * @return void
	 */
	private function unlock(): void {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::LOCK_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Remove the schedule and the progress.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		delete_option( self::OPTION );
		$this->unlock();
	}
}
