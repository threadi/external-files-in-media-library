<?php
/**
 * Trait with the tables of the plugin MediaCommander for the tests.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests;

/**
 * Create the tables of MediaCommander (with the columns of its version 2.8) and read their contents.
 *
 * The WordPress test suite creates them as temporary tables, so they are removed after each test.
 */
trait MediaCommanderTrait {
	/**
	 * Return the name of the given table of MediaCommander.
	 *
	 * @param string $table The table.
	 *
	 * @return string
	 */
	protected function get_mediacommander_table( string $table ): string {
		global $wpdb;
		return $wpdb->prefix . 'mediacommander_' . $table;
	}

	/**
	 * Simulate MediaCommander as active plugin with its tables and the given security profile for the media library.
	 *
	 * @param int|null $security_profile The security profile (-1 for common folders, -2 for personal folders) or null
	 *                                   for disabled folders of the media library.
	 *
	 * @return void
	 */
	protected function enable_mediacommander( ?int $security_profile = -1 ): void {
		global $wpdb;

		update_option( 'active_plugins', array( 'mediacommander/mediacommander.php' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $this->get_mediacommander_table( 'folder_types' ) . ', ' . $this->get_mediacommander_table( 'folders' ) . ', ' . $this->get_mediacommander_table( 'attachments' ) );
		$wpdb->query( 'CREATE TABLE ' . $this->get_mediacommander_table( 'folder_types' ) . " ( id bigint unsigned NOT NULL AUTO_INCREMENT, type varchar(20) NOT NULL, title varchar(255) NOT NULL DEFAULT '', security_profile bigint NOT NULL DEFAULT 0, enabled tinyint NOT NULL DEFAULT 1, created_by bigint NOT NULL DEFAULT 0, modified_by bigint NOT NULL DEFAULT 0, created datetime NOT NULL, modified datetime NOT NULL, PRIMARY KEY (id), UNIQUE KEY (type) )" );
		$wpdb->query( 'CREATE TABLE ' . $this->get_mediacommander_table( 'folders' ) . " ( id bigint unsigned NOT NULL AUTO_INCREMENT, parent bigint unsigned NOT NULL DEFAULT 0, type varchar(20) NOT NULL DEFAULT 'attachment', owner bigint NOT NULL DEFAULT 0, title varchar(255) NOT NULL DEFAULT '', color varchar(7) NOT NULL DEFAULT '', ord bigint unsigned NOT NULL DEFAULT 0, count bigint unsigned NOT NULL DEFAULT 0, created_by bigint NOT NULL DEFAULT 0, modified_by bigint NOT NULL DEFAULT 0, created datetime NOT NULL, modified datetime NOT NULL, PRIMARY KEY (id) )" );
		$wpdb->query( 'CREATE TABLE ' . $this->get_mediacommander_table( 'attachments' ) . ' ( folder_id bigint unsigned NOT NULL, attachment_id bigint unsigned NOT NULL, is_link tinyint NOT NULL DEFAULT 0, UNIQUE KEY `folder_attachment` (`folder_id`,`attachment_id`), KEY `attachment_id` (`attachment_id`) )' );
		// phpcs:enable

		// the types like MediaCommander creates them.
		$now = current_time( 'mysql', true );
		$wpdb->insert( $this->get_mediacommander_table( 'folder_types' ), array( 'type' => 'attachment', 'title' => 'Media', 'security_profile' => (int) $security_profile, 'enabled' => is_null( $security_profile ) ? 0 : 1, 'created' => $now, 'modified' => $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( $this->get_mediacommander_table( 'folder_types' ), array( 'type' => 'users', 'title' => 'Users', 'security_profile' => -1, 'enabled' => 1, 'created' => $now, 'modified' => $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
	}

	/**
	 * Add a folder like MediaCommander does it and return its ID.
	 *
	 * @param string $title  The title.
	 * @param int    $parent_id The parent.
	 * @param int    $owner  The owner (0 for common folders).
	 * @param string $type   The type.
	 *
	 * @return int
	 */
	protected function add_mediacommander_folder( string $title, int $parent_id = 0, int $owner = 0, string $type = 'attachment' ): int {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$wpdb->insert( $this->get_mediacommander_table( 'folders' ), array( 'title' => $title, 'parent' => $parent_id, 'owner' => $owner, 'type' => $type, 'created' => $now, 'modified' => $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return absint( $wpdb->insert_id );
	}

	/**
	 * Return the folders with their ID as key.
	 *
	 * @return array<int,array{title: string, parent: int, owner: int, count: int}>
	 */
	protected function get_mediacommander_folders(): array {
		global $wpdb;
		$list = array();
		foreach ( (array) $wpdb->get_results( 'SELECT id, title, parent, owner, count FROM ' . $this->get_mediacommander_table( 'folders' ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			$list[ absint( $row['id'] ) ] = array(
				'title'  => (string) $row['title'],
				'parent' => absint( $row['parent'] ),
				'owner'  => (int) $row['owner'],
				'count'  => absint( $row['count'] ),
			);
		}
		return $list;
	}

	/**
	 * Return the folders of the given file: the ID of the folder as key, whether it is a link as value.
	 *
	 * @param int $attachment_id The ID of the attachment.
	 *
	 * @return array<int,bool>
	 */
	protected function get_mediacommander_assignments( int $attachment_id ): array {
		global $wpdb;
		$list = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT folder_id, is_link FROM %i WHERE attachment_id = %d ORDER BY folder_id', $this->get_mediacommander_table( 'attachments' ), $attachment_id ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$list[ absint( $row['folder_id'] ) ] = 1 === absint( $row['is_link'] );
		}
		return $list;
	}

	/**
	 * Add the given file to the given folder like MediaCommander does it.
	 *
	 * @param int  $attachment_id The ID of the attachment.
	 * @param int  $folder_id     The ID of the folder.
	 * @param bool $is_link       Whether it is a link.
	 *
	 * @return void
	 */
	protected function add_to_mediacommander_folder( int $attachment_id, int $folder_id, bool $is_link = false ): void {
		global $wpdb;
		$wpdb->insert( $this->get_mediacommander_table( 'attachments' ), array( 'folder_id' => $folder_id, 'attachment_id' => $attachment_id, 'is_link' => $is_link ? 1 : 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
	}
}
