<?php
/**
 * File to handle the index of the files, which are used in contents.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Helper;

/**
 * Object to handle the index of the files, which are used in contents.
 *
 * It uses two tables, created with the first search (see Content_Scan):
 * - "efml_content_urls" contains each URL once, with the decision of the user as status.
 * - "efml_content_usage" contains the contents, which use it.
 *
 * Contents are never changed: the URLs with the status "active" are replaced during the output (see Content_Urls).
 *
 * @since 7.0.0 Available since 7.0.0.
 */
class Content_Index {
	/**
	 * Name of the autoloaded option with everything, what is needed in normal requests:
	 *
	 * - "hosts": the hosts of the URLs, which are replaced during the output.
	 * - "version": changed with each change of these URLs or their targets.
	 * - "db": the version of the database structure, empty without tables.
	 * - "watch": whether changed contents are searched again.
	 */
	public const STATE_OPTION = 'efml_content_state';

	/**
	 * The cases of the files.
	 *
	 * External: from another server, not in the media library.
	 * Known: from another server and also in the media library.
	 * Local: a file of the media library on this website.
	 * Orphaned: in the uploads directory, but not in the media library.
	 * Managed: already delivered by this plugin (e.g. exported).
	 */
	public const CASE_EXTERNAL = 'A';
	public const CASE_KNOWN    = 'B';
	public const CASE_LOCAL    = 'C';
	public const CASE_ORPHANED = 'D';
	public const CASE_MANAGED  = 'E';

	/**
	 * The states of the files.
	 */
	public const STATUS_OPEN        = 'open';
	public const STATUS_UNCONFIRMED = 'unconfirmed';
	public const STATUS_ACTIVE      = 'active';
	public const STATUS_IGNORED     = 'ignored';
	public const STATUS_FAILED      = 'failed';

	/**
	 * Version of the database structure.
	 */
	private const DB_VERSION = '1';

	/**
	 * Group in the object cache.
	 */
	private const CACHE_GROUP = 'efml_content_urls';

	/**
	 * Instance of actual object.
	 *
	 * @var ?Content_Index
	 */
	private static ?Content_Index $instance = null;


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
	 * @return Content_Index
	 */
	public static function get_instance(): Content_Index {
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
		// bail if nothing has been searched yet.
		if ( ! $this->is_installed() ) {
			return;
		}

		// react on changes of files in the media library.
		add_action( 'delete_attachment', array( $this, 'attachment_deleted' ) );
		add_action( 'added_post_meta', array( $this, 'attachment_changed' ), 10, 4 );
		add_action( 'updated_post_meta', array( $this, 'attachment_changed' ), 10, 4 );
		add_action( 'deleted_post_meta', array( $this, 'attachment_changed' ), 10, 4 );
		add_action( 'attachment_updated', array( $this, 'attachment_renamed' ), 10, 3 );

		// react on changes of settings with influence on the URLs of the files.
		add_action( 'updated_option', array( $this, 'option_changed' ) );
	}

	/**
	 * Return the name of the table for the URLs.
	 *
	 * @return string
	 */
	public function get_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'efml_content_urls';
	}

	/**
	 * Return the name of the table for the usage of the URLs.
	 *
	 * @return string
	 */
	public function get_usage_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'efml_content_usage';
	}

	/**
	 * Return the state for normal requests.
	 *
	 * @return array{hosts:array<int,string>,version:int,db:string,watch:bool}
	 */
	public function get_state(): array {
		$state = Helper::get_autoloaded_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		return array(
			'hosts'   => isset( $state['hosts'] ) && is_array( $state['hosts'] ) ? array_values( array_filter( $state['hosts'], 'is_string' ) ) : array(),
			'version' => absint( $state['version'] ?? 0 ),
			'db'      => (string) ( $state['db'] ?? '' ),
			'watch'   => ! empty( $state['watch'] ),
		);
	}

	/**
	 * Save parts of the state for normal requests.
	 *
	 * @param array<string,mixed> $changes The changes.
	 *
	 * @return void
	 */
	public function set_state( array $changes ): void {
		update_option( self::STATE_OPTION, array_merge( $this->get_state(), $changes ), true );
	}

	/**
	 * Return whether the tables exist.
	 *
	 * @return bool
	 */
	public function is_installed(): bool {
		return '' !== $this->get_state()['db'];
	}

	/**
	 * Create the tables, if they are missing or outdated.
	 *
	 * @return void
	 */
	public function maybe_install(): void {
		global $wpdb;

		// bail if they are actual.
		if ( self::DB_VERSION === $this->get_state()['db'] ) {
			return;
		}

		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php'; // @phpstan-ignore requireOnce.fileNotFound

		// table for the URLs.
		dbDelta(
			'CREATE TABLE ' . $this->get_table_name() . " (
			`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			`url` text NOT NULL,
			`url_hash` char(32) DEFAULT '' NOT NULL,
			`host` varchar(191) DEFAULT '' NOT NULL,
			`attachment_id` bigint(20) unsigned DEFAULT 0 NOT NULL,
			`file_case` char(1) DEFAULT 'A' NOT NULL,
			`status` varchar(20) DEFAULT 'open' NOT NULL,
			`message` text NOT NULL,
			`checked_at` datetime DEFAULT '1970-01-01 00:00:00' NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY url_hash (url_hash),
			KEY attachment_id (attachment_id),
			KEY status (status,file_case)
		) $charset_collate;"
		);

		// table for their usage.
		dbDelta(
			'CREATE TABLE ' . $this->get_usage_table_name() . " (
			`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			`url_id` bigint(20) unsigned DEFAULT 0 NOT NULL,
			`object_type` varchar(20) DEFAULT 'post' NOT NULL,
			`object_id` bigint(20) unsigned DEFAULT 0 NOT NULL,
			`builder` varchar(40) DEFAULT '' NOT NULL,
			`source` varchar(100) DEFAULT '' NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY usage_of_url (url_id,object_type,object_id,source),
			KEY object (object_type,object_id)
		) $charset_collate;"
		);

		// save the version of the structure.
		$this->set_state( array( 'db' => self::DB_VERSION ) );
	}

	/**
	 * Remove the tables and the state.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		global $wpdb;

		foreach ( array( $this->get_table_name(), $this->get_usage_table_name() ) as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		delete_option( self::STATE_OPTION );
	}

	/**
	 * Return the URL in one notation, as contents use several ones for the same URL: with escaped slashes in JSON, with
	 * entities in HTML, with umlauts or encoded and without protocol.
	 *
	 * @param string $url The URL as used in a content.
	 *
	 * @return string
	 */
	public function get_normalized_url( string $url ): string {
		// remove the notations of JSON and HTML.
		$url = str_replace( '\\/', '/', $url );
		$url = (string) preg_replace( '#\\\\u0026(?:amp;)?|&(?:amp|\#0?38|\#x26);#i', '&', $url );

		// remove the fragment.
		$url = explode( '#', $url, 2 )[0];

		// use the same encoding.
		$url = Helper::encode_url( $url );
		$url = (string) preg_replace_callback( '#%[0-9a-f]{2}#i', static fn( array $matches ) => strtoupper( $matches[0] ), $url );

		// add the protocol.
		if ( str_starts_with( $url, '//' ) ) {
			$url = 'https:' . $url;
		}

		// use the protocol and the host in lower case.
		return (string) preg_replace_callback( '#^https?://[^/?]+#i', static fn( array $matches ) => strtolower( $matches[0] ), $url );
	}

	/**
	 * Return the key of a URL. It is independent of the protocol.
	 *
	 * @param string $url The URL in any notation.
	 *
	 * @return string
	 */
	public function get_hash( string $url ): string {
		return md5( (string) preg_replace( '#^https?:#', '', $this->get_normalized_url( $url ) ) );
	}

	/**
	 * Return the host of a normalized URL, with its port.
	 *
	 * @param string $url The URL.
	 *
	 * @return string
	 */
	public function get_host( string $url ): string {
		return 1 === preg_match( '#^https?://([^/?]+)#', $url, $matches ) ? $matches[1] : '';
	}

	/**
	 * Add a URL, if it is not known.
	 *
	 * @param string $url           The normalized URL.
	 * @param string $file_case     The case of the file.
	 * @param int    $attachment_id The attachment, 0 if there is none.
	 * @param string $status        The status for a new entry.
	 *
	 * @return int The ID of the entry.
	 */
	public function add( string $url, string $file_case, int $attachment_id = 0, string $status = self::STATUS_OPEN ): int {
		global $wpdb;

		// create it or update its file, but never the decision of the user.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'INSERT INTO %i ( `url`, `url_hash`, `host`, `attachment_id`, `file_case`, `status`, `message`, `checked_at` ) VALUES ( %s, %s, %s, %d, %s, %s, %s, %s ) ON DUPLICATE KEY UPDATE `file_case` = IF( `status` = %s, `file_case`, VALUES( `file_case` ) ), `attachment_id` = IF( `status` = %s, `attachment_id`, VALUES( `attachment_id` ) ), `checked_at` = VALUES( `checked_at` )',
				$this->get_table_name(),
				$url,
				$this->get_hash( $url ),
				substr( $this->get_host( $url ), 0, 191 ),
				$attachment_id,
				$file_case,
				$status,
				'',
				gmdate( 'Y-m-d H:i:s' ),
				self::STATUS_ACTIVE,
				self::STATUS_ACTIVE
			)
		);

		// return the ID. It is read from the table, as LAST_INSERT_ID() does not exist in WordPress with SQLite.
		return absint( $wpdb->get_var( $wpdb->prepare( 'SELECT `id` FROM %i WHERE `url_hash` = %s', $this->get_table_name(), $this->get_hash( $url ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Change an entry.
	 *
	 * @param int                      $id   The ID of the entry.
	 * @param array<string,string|int> $data The new values.
	 *
	 * @return void
	 */
	public function update( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update( $this->get_table_name(), $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Return an entry.
	 *
	 * @param int $id The ID of the entry.
	 *
	 * @return array<string,string>|null
	 */
	public function get( int $id ): ?array {
		global $wpdb;
		if ( ! $this->is_installed() ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE `id` = %d', $this->get_table_name(), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return is_array( $row ) ? array_map( 'strval', $row ) : null;
	}

	/**
	 * Return the attachments of the URLs, which are replaced during the output.
	 *
	 * @param array<int,string> $hashes The keys of the URLs.
	 *
	 * @return array<string,int> The attachment IDs with the keys of the URLs, only for known ones.
	 */
	public function get_active_attachments( array $hashes ): array {
		global $wpdb;

		// get the known ones from the object cache.
		$version = $this->get_state()['version'];
		$keys    = array();
		foreach ( array_unique( $hashes ) as $hash ) {
			$keys[ $hash ] = $version . '_' . $hash;
		}
		$result = array();
		$cached = wp_cache_get_multiple( array_values( $keys ), self::CACHE_GROUP );
		foreach ( $keys as $hash => $key ) {
			if ( isset( $cached[ $key ] ) && is_numeric( $cached[ $key ] ) ) {
				$result[ $hash ] = absint( $cached[ $key ] );
			}
		}

		// get the others with one query.
		$missing = array_map( 'strval', array_keys( array_diff_key( $keys, $result ) ) );
		if ( ! empty( $missing ) ) {
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT `url_hash`, `attachment_id` FROM %i WHERE `status` = %s AND `url_hash` IN ( ' . implode( ', ', array_fill( 0, count( $missing ), '%s' ) ) . ' )', array_merge( array( $this->get_table_name(), self::STATUS_ACTIVE ), $missing ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
			$found = array_fill_keys( $missing, 0 );
			foreach ( (array) $rows as $row ) {
				$found[ (string) $row['url_hash'] ] = absint( $row['attachment_id'] );
			}
			foreach ( $found as $hash => $attachment_id ) {
				$result[ $hash ] = $attachment_id;
				wp_cache_set( $version . '_' . $hash, $attachment_id, self::CACHE_GROUP, DAY_IN_SECONDS );
			}
		}

		// return only the URLs, which are replaced.
		return array_filter( $result );
	}

	/**
	 * Update the list of hosts for the output and forget everything cached. Must be called after each change of an
	 * active URL.
	 *
	 * @return void
	 */
	public function refresh_state(): void {
		global $wpdb;
		$hosts = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT `host` FROM %i WHERE `status` = %s AND `attachment_id` > 0 ORDER BY `host`', $this->get_table_name(), self::STATUS_ACTIVE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->set_state(
			array(
				'hosts'   => array_values( array_filter( array_map( 'strval', $hosts ) ) ),
				'version' => $this->get_state()['version'] + 1,
			)
		);
	}

	/**
	 * Save which URLs a content uses. This replaces the former list for this content.
	 *
	 * @param string                                                    $object_type The type of the content: "post" or "option".
	 * @param int                                                       $object_id   The ID of the content.
	 * @param array<int,array{url_id:int,builder:string,source:string}> $usage       The list.
	 *
	 * @return void
	 */
	public function set_usage( string $object_type, int $object_id, array $usage ): void {
		global $wpdb;

		// remove the former list (incl. the marker for a changed content).
		$this->delete_usage( $object_type, $object_id );

		// add the new one in blocks.
		foreach ( array_chunk( $usage, 100 ) as $block ) {
			$values = array( $this->get_usage_table_name() );
			foreach ( $block as $entry ) {
				array_push( $values, $entry['url_id'], $object_type, $object_id, $entry['builder'], substr( $entry['source'], 0, 100 ) );
			}
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( `url_id`, `object_type`, `object_id`, `builder`, `source` ) VALUES ' . implode( ', ', array_fill( 0, count( $block ), '( %d, %s, %d, %s, %s )' ) ), $values ) ); // phpcs:ignore WordPress.DB
		}
	}

	/**
	 * Forget the usage in the given content.
	 *
	 * @param string $object_type The type of the content.
	 * @param int    $object_id   The ID of the content.
	 *
	 * @return void
	 */
	public function delete_usage( string $object_type, int $object_id ): void {
		global $wpdb;
		$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->get_usage_table_name(),
			array(
				'object_type' => $object_type,
				'object_id'   => $object_id,
			)
		);
	}

	/**
	 * Mark a content as changed, so it is searched again. The marker is an entry without URL.
	 *
	 * @param string $object_type The type of the content.
	 * @param int    $object_id   The ID of the content.
	 *
	 * @return void
	 */
	public function mark_as_changed( string $object_type, int $object_id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( `url_id`, `object_type`, `object_id` ) VALUES ( 0, %s, %d )', $this->get_usage_table_name(), $object_type, $object_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Return the IDs of the next changed contents.
	 *
	 * @param string $object_type The type of the contents.
	 * @param int    $limit       The max. number.
	 *
	 * @return array<int,int>
	 */
	public function get_changed( string $object_type, int $limit ): array {
		global $wpdb;
		return array_map( 'absint', $wpdb->get_col( $wpdb->prepare( 'SELECT `object_id` FROM %i WHERE `url_id` = 0 AND `object_type` = %s ORDER BY `id` LIMIT %d', $this->get_usage_table_name(), $object_type, $limit ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Return the contents, which use one of the given URLs.
	 *
	 * @param array<int,int> $url_ids The IDs of the URLs.
	 *
	 * @return array<int,array<int,array{object_type:string,object_id:int,builder:string,source:string}>> The contents with the IDs of the URLs as keys.
	 */
	public function get_usage( array $url_ids ): array {
		global $wpdb;

		// bail if there is nothing to search.
		if ( empty( $url_ids ) || ! $this->is_installed() ) {
			return array();
		}

		// collect them.
		$result = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT `url_id`, `object_type`, `object_id`, `builder`, `source` FROM %i WHERE `url_id` IN ( ' . implode( ', ', array_fill( 0, count( $url_ids ), '%d' ) ) . ' ) ORDER BY `object_type`, `object_id`', array_merge( array( $this->get_usage_table_name() ), $url_ids ) ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB
			$result[ absint( $row['url_id'] ) ][] = array(
				'object_type' => (string) $row['object_type'],
				'object_id'   => absint( $row['object_id'] ),
				'builder'     => (string) $row['builder'],
				'source'      => (string) $row['source'],
			);
		}
		return $result;
	}

	/**
	 * Return the IDs of the URLs, which belong to the given attachment.
	 *
	 * @param int $attachment_id The attachment.
	 *
	 * @return array<int,int>
	 */
	public function get_ids_of_attachment( int $attachment_id ): array {
		global $wpdb;
		return $this->is_installed() ? array_map( 'absint', $wpdb->get_col( $wpdb->prepare( 'SELECT `id` FROM %i WHERE `attachment_id` = %d ORDER BY `id`', $this->get_table_name(), $attachment_id ) ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Return whether URLs of the given attachment are replaced during the output.
	 *
	 * @param int $attachment_id The attachment.
	 *
	 * @return bool
	 */
	public function is_attachment_active( int $attachment_id ): bool {
		global $wpdb;
		return ! empty( $this->get_state()['hosts'] ) && null !== $wpdb->get_var( $wpdb->prepare( 'SELECT `id` FROM %i WHERE `attachment_id` = %d AND `status` = %s LIMIT 1', $this->get_table_name(), $attachment_id, self::STATUS_ACTIVE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Search for entries.
	 *
	 * @param array<string,mixed> $args The conditions: "cases", "statuses", "builders" and "post_types" as lists, "search", "orderby", "order", "per_page" and "page".
	 *
	 * @return array{items:array<int,array<string,string>>,total:int}
	 */
	public function query( array $args ): array {
		global $wpdb;

		// bail if nothing has been searched yet.
		if ( ! $this->is_installed() ) {
			return array(
				'items' => array(),
				'total' => 0,
			);
		}

		$where  = array( '1 = 1' );
		$values = array( $this->get_table_name() );

		// add the conditions for the file.
		foreach (
			array(
				'cases'    => 'f.`file_case`',
				'statuses' => 'f.`status`',
			) as $name => $column
		) {
			$list = $this->get_list( $args[ $name ] ?? array() );
			if ( ! empty( $list ) ) {
				$where[] = $column . ' IN ( ' . implode( ', ', array_fill( 0, count( $list ), '%s' ) ) . ' )';
				$values  = array_merge( $values, $list );
			}
		}

		// add the search.
		$search = is_scalar( $args['search'] ?? '' ) ? trim( (string) ( $args['search'] ?? '' ) ) : '';
		if ( '' !== $search ) {
			$where[]  = 'f.`url` LIKE %s';
			$values[] = '%' . $wpdb->esc_like( $search ) . '%';
		}

		// add the conditions for the contents.
		$builders   = $this->get_list( $args['builders'] ?? array() );
		$post_types = $this->get_list( $args['post_types'] ?? array() );
		if ( ! empty( $builders ) || ! empty( $post_types ) ) {
			$condition = 'EXISTS ( SELECT 1 FROM %i AS u';
			$values[]  = $this->get_usage_table_name();
			if ( ! empty( $post_types ) ) {
				$condition .= " INNER JOIN %i AS p ON p.`ID` = u.`object_id` AND u.`object_type` = 'post' AND p.`post_type` IN ( " . implode( ', ', array_fill( 0, count( $post_types ), '%s' ) ) . ' )';
				$values     = array_merge( $values, array( $wpdb->posts ), $post_types );
			}
			$condition .= ' WHERE u.`url_id` = f.`id`';
			if ( ! empty( $builders ) ) {
				$condition .= ' AND u.`builder` IN ( ' . implode( ', ', array_fill( 0, count( $builders ), '%s' ) ) . ' )';
				$values     = array_merge( $values, $builders );
			}
			$where[] = $condition . ' )';
		}
		$sql = ' FROM %i AS f WHERE ' . implode( ' AND ', $where );

		// get the total number.
		$total = absint( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*)' . $sql, $values ) ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The values are prepared, the variable parts only contain placeholders and fixed names.

		// get the order.
		$columns = array(
			'url'    => 'url',
			'host'   => 'host',
			'case'   => 'file_case',
			'status' => 'status',
		);
		$orderby = is_string( $args['orderby'] ?? null ) && isset( $columns[ $args['orderby'] ] ) ? $columns[ $args['orderby'] ] : 'id';
		$order   = 'desc' === ( $args['order'] ?? 'asc' ) ? 'DESC' : 'ASC';

		// get the entries.
		$per_page = max( 1, min( 100, absint( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, absint( $args['page'] ?? 1 ) );
		$items    = $wpdb->get_results( $wpdb->prepare( 'SELECT f.*' . $sql . ' ORDER BY f.%i ' . $order . ', f.`id` ASC LIMIT %d OFFSET %d', array_merge( $values, array( $orderby, $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The values are prepared, the variable parts only contain placeholders and fixed names.

		// return the result.
		return array(
			'items' => array_map( static fn( array $row ) => array_map( 'strval', $row ), is_array( $items ) ? array_values( $items ) : array() ),
			'total' => $total,
		);
	}

	/**
	 * Return a value as list of strings.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<int,string>
	 */
	private function get_list( mixed $value ): array {
		$value = is_string( $value ) ? explode( ',', $value ) : $value;
		return is_array( $value ) ? array_values( array_filter( array_map( static fn( $entry ) => is_scalar( $entry ) ? trim( (string) $entry ) : '', $value ), static fn( string $entry ) => '' !== $entry ) ) : array();
	}

	/**
	 * Return the number of files, which are loaded directly from other servers and for which nothing has been decided.
	 *
	 * @return int
	 */
	public function get_open_count(): int {
		return $this->query(
			array(
				'cases'    => array( self::CASE_EXTERNAL, self::CASE_KNOWN ),
				'statuses' => array( self::STATUS_OPEN, self::STATUS_FAILED ),
				'per_page' => 1,
			)
		)['total'];
	}

	/**
	 * Return the names of the used editors and page builders.
	 *
	 * @return array<int,string>
	 */
	public function get_used_builders(): array {
		global $wpdb;
		return $this->is_installed() ? array_map( 'strval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT `builder` FROM %i WHERE `builder` != %s ORDER BY `builder`', $this->get_usage_table_name(), '' ) ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Return the post types of the contents, which use files.
	 *
	 * @return array<int,string>
	 */
	public function get_used_post_types(): array {
		global $wpdb;
		return $this->is_installed() ? array_map( 'strval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT p.`post_type` FROM %i AS u INNER JOIN %i AS p ON p.`ID` = u.`object_id` WHERE u.`object_type` = %s AND u.`url_id` > 0 ORDER BY p.`post_type`', $this->get_usage_table_name(), $wpdb->posts, 'post' ) ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Remove URLs, which are not used in any content anymore. The decisions of the user are kept, as a content could be
	 * restored or the URL could be used by something, what could not be searched.
	 *
	 * @return void
	 */
	public function clean(): void {
		global $wpdb;

		// remove the usage in deleted contents.
		$wpdb->query( $wpdb->prepare( 'DELETE u FROM %i AS u LEFT JOIN %i AS p ON p.`ID` = u.`object_id` WHERE u.`object_type` = %s AND p.`ID` IS NULL', $this->get_usage_table_name(), $wpdb->posts, 'post' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// remove the URLs without usage.
		$wpdb->query( $wpdb->prepare( 'DELETE f FROM %i AS f LEFT JOIN %i AS u ON u.`url_id` = f.`id` WHERE u.`id` IS NULL AND f.`status` NOT IN ( %s, %s )', $this->get_table_name(), $this->get_usage_table_name(), self::STATUS_ACTIVE, self::STATUS_IGNORED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * React on a deleted file: its URLs are loaded directly from the other server again.
	 *
	 * @param int $attachment_id The attachment.
	 *
	 * @return void
	 */
	public function attachment_deleted( int $attachment_id ): void {
		global $wpdb;

		// get the affected entries.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT `id`, `file_case`, `status` FROM %i WHERE `attachment_id` = %d', $this->get_table_name(), $attachment_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $rows as $row ) {
			$id = absint( $row['id'] );

			// remove files of this website: they do not exist anymore.
			if ( ! in_array( $row['file_case'], array( self::CASE_EXTERNAL, self::CASE_KNOWN ), true ) ) {
				$wpdb->delete( $this->get_table_name(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->delete( $this->get_usage_table_name(), array( 'url_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				continue;
			}

			// ask the user again.
			$this->update(
				$id,
				array(
					'attachment_id' => 0,
					'file_case'     => self::CASE_EXTERNAL,
					'status'        => self::STATUS_IGNORED === $row['status'] ? self::STATUS_IGNORED : self::STATUS_OPEN,
				)
			);

			// stop the replacement.
			if ( self::STATUS_ACTIVE === $row['status'] ) {
				$this->refresh_state();
				Content_Files::get_instance()->url_changed( $id );
			}
		}
	}

	/**
	 * React on an external file, which has been added to the media library or is not external anymore.
	 *
	 * @param mixed $meta_id    The ID of the meta entry (not used).
	 * @param mixed $post_id    The attachment.
	 * @param mixed $meta_key   The meta key.
	 * @param mixed $meta_value The value.
	 *
	 * @return void
	 */
	public function attachment_changed( mixed $meta_id, mixed $post_id, mixed $meta_key, mixed $meta_value = '' ): void {
		global $wpdb;

		// bail if this is not the URL of an external file.
		if ( EFML_POST_META_URL !== $meta_key || ! is_numeric( $post_id ) ) {
			return;
		}
		$attachment_id = absint( $post_id );
		$is_external   = 'deleted_post_meta' !== current_action();

		// update files of this website, which have been exported or restored.
		$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET `file_case` = %s WHERE `attachment_id` = %d AND `file_case` = %s', $this->get_table_name(), $is_external ? self::CASE_MANAGED : self::CASE_LOCAL, $attachment_id, $is_external ? self::CASE_LOCAL : self::CASE_MANAGED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// update the entry of a URL, which is part of the media library now.
		if ( $is_external && is_string( $meta_value ) && '' !== $meta_value ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET `file_case` = %s, `attachment_id` = %d WHERE `url_hash` = %s AND `file_case` = %s', $this->get_table_name(), self::CASE_KNOWN, $attachment_id, $this->get_hash( $meta_value ), self::CASE_EXTERNAL ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		// forget the cached targets, as the URL of the file could be another one.
		if ( empty( $changed ) && $this->is_attachment_active( $attachment_id ) ) {
			$this->refresh_state();
		}
	}

	/**
	 * Forget the cached targets, if a file has been renamed or moved to the trash: its URL is another one then.
	 *
	 * @param int      $attachment_id The attachment.
	 * @param \WP_Post $post_after    The attachment after the change.
	 * @param \WP_Post $post_before   The attachment before the change.
	 *
	 * @return void
	 */
	public function attachment_renamed( int $attachment_id, \WP_Post $post_after, \WP_Post $post_before ): void {
		if ( ( $post_after->post_title !== $post_before->post_title || $post_after->post_status !== $post_before->post_status ) && $this->is_attachment_active( $attachment_id ) ) {
			$this->refresh_state();
		}
	}

	/**
	 * Forget the cached targets, if a setting with influence on them has been changed.
	 *
	 * @param string $option The name of the option.
	 *
	 * @return void
	 */
	public function option_changed( string $option ): void {
		if ( ! empty( $this->get_state()['hosts'] ) && ( in_array( $option, array( 'home', 'siteurl', 'permalink_structure' ), true ) || ( str_starts_with( $option, 'eml_' ) && str_contains( $option, 'proxy' ) ) ) ) {
			$this->refresh_state();
		}
	}
}
