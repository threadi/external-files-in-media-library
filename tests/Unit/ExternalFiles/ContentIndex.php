<?php
/**
 * Tests for the index of the files in contents.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\ExternalFiles\Content_Index;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the index of the files in contents.
 */
class ContentIndex extends externalFilesTests {
	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		Content_Index::get_instance()->maybe_install();
	}

	/**
	 * Test the notation of URLs: all notations of one URL lead to the same entry.
	 *
	 * @return void
	 */
	public function test_notations(): void {
		$index = Content_Index::get_instance();
		foreach ( array( 'https://A.example/ü.jpg?a=1&b=2', 'https:\/\/a.example\/ü.jpg?a=1\u0026b=2', '//a.example/%c3%bc.jpg?a=1&amp;b=2', 'http://a.example/%C3%BC.jpg?a=1&#038;b=2#top' ) as $url ) {
			$normalized = $index->get_normalized_url( $url );
			$this->assertSame( '//a.example/%C3%BC.jpg?a=1&b=2', (string) preg_replace( '#^https?:#', '', $normalized ), $url );
			$this->assertSame( $normalized, $index->get_normalized_url( $normalized ) );
			$hashes[] = $index->get_hash( $url );
		}
		$this->assertCount( 1, array_unique( $hashes ) );

		// the path is case-sensitive.
		$this->assertNotSame( $index->get_hash( 'https://a.example/A.jpg' ), $index->get_hash( 'https://a.example/a.jpg' ) );
		$this->assertSame( 'a.example:8080', $index->get_host( 'https://a.example:8080/x.jpg' ) );
		$this->assertSame( '', $index->get_host( '/x.jpg' ) );
	}

	/**
	 * Test that a URL is saved once and a new search does not change the decision of the user.
	 *
	 * @return void
	 */
	public function test_add(): void {
		$index = Content_Index::get_instance();
		$id    = $index->add( 'https://a.example/1.jpg', Content_Index::CASE_EXTERNAL );
		$this->assertGreaterThan( 0, $id );
		$this->assertSame( $id, $index->add( 'http://a.example/1.jpg', Content_Index::CASE_KNOWN, 5 ) );
		$row = $index->get( $id );
		$this->assertSame( array( 'B', '5', 'open' ), array( $row['file_case'], $row['attachment_id'], $row['status'] ) );

		// an active file keeps its attachment.
		$index->update( $id, array( 'status' => Content_Index::STATUS_ACTIVE ) );
		$index->add( 'https://a.example/1.jpg', Content_Index::CASE_EXTERNAL );
		$row = $index->get( $id );
		$this->assertSame( array( 'B', '5', 'active' ), array( $row['file_case'], $row['attachment_id'], $row['status'] ) );
		$this->assertNull( $index->get( $id + 100 ) );
	}

	/**
	 * Test the filters, the order and the pages of the list.
	 *
	 * @return void
	 */
	public function test_query(): void {
		$index = Content_Index::get_instance();
		$post  = self::factory()->post->create();
		$page  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$a     = $index->add( 'https://a.example/a_1.jpg', 'A' );
		$b     = $index->add( 'https://b.example/ab1.jpg', 'B', 7 );
		$c     = $index->add( 'https://c.example/c%25.jpg', 'C', 8, Content_Index::STATUS_IGNORED );
		$usage = static fn( int $id, string $builder ) => array(
			'url_id'  => $id,
			'builder' => $builder,
			'source'  => 'post_content',
		);
		$index->set_usage( 'post', $post, array( $usage( $a, 'elementor' ), $usage( $b, 'divi' ) ) );
		$index->set_usage( 'post', $page, array( $usage( $a, 'divi' ) ) );
		$index->set_usage( 'option', 0, array( $usage( $c, 'oxygen' ) ) );

		$query = static fn( array $args ) => array_map( 'absint', array_column( $index->query( $args )['items'], 'id' ) );
		$this->assertSame( array( $a, $b, $c ), $query( array() ) );
		$this->assertSame( array( $c, $b, $a ), $query( array( 'orderby' => 'url', 'order' => 'desc' ) ) );
		$this->assertSame( array( $a, $b, $c ), $query( array( 'orderby' => 'id; DROP TABLE x', 'order' => 'x' ) ) );
		$this->assertSame( array( $a, $b ), $query( array( 'cases' => 'A,B' ) ) );
		$this->assertSame( array( $c ), $query( array( 'statuses' => array( 'ignored' ) ) ) );

		// wildcards of SQL are normal characters.
		$this->assertSame( array( $a ), $query( array( 'search' => 'a_1' ) ) );
		$this->assertSame( array( $c ), $query( array( 'search' => '%' ) ) );

		// the usage.
		$this->assertSame( array( $a, $b ), $query( array( 'builders' => 'divi' ) ) );
		$this->assertSame( array( $c ), $query( array( 'builders' => 'oxygen' ) ) );
		$this->assertSame( array( $a ), $query( array( 'post_types' => 'page' ) ) );
		$this->assertSame( array( $b ), $query( array( 'post_types' => 'post', 'builders' => 'divi' ) ) );
		$this->assertSame( array( 'divi', 'elementor', 'oxygen' ), $index->get_used_builders() );
		$this->assertSame( array( 'page', 'post' ), $index->get_used_post_types() );

		// the pages.
		$result = $index->query( array( 'per_page' => 2, 'page' => 2 ) );
		$this->assertSame( array( 3, 1 ), array( $result['total'], count( $result['items'] ) ) );
		$this->assertSame( 2, $index->get_open_count() );
	}

	/**
	 * Test the cleanup: only files without usage and without decision are removed.
	 *
	 * @return void
	 */
	public function test_clean(): void {
		$index = Content_Index::get_instance();
		$used  = $index->add( 'https://a.example/used.jpg', 'A' );
		$index->add( 'https://a.example/unused.jpg', 'A' );
		$index->add( 'https://a.example/failed.jpg', 'A', 0, Content_Index::STATUS_FAILED );
		$ignored = $index->add( 'https://a.example/ignored.jpg', 'A', 0, Content_Index::STATUS_IGNORED );
		$active  = $index->add( 'https://a.example/active.jpg', 'B', 5, Content_Index::STATUS_ACTIVE );
		$index->set_usage( 'option', 0, array( array( 'url_id' => $used, 'builder' => '', 'source' => 'x' ) ) );
		$gone = $index->add( 'https://a.example/gone.jpg', 'A' );
		$index->set_usage( 'post', 999999, array( array( 'url_id' => $gone, 'builder' => '', 'source' => 'x' ) ) );
		$index->clean();
		$this->assertSame( array( $used, $ignored, $active ), array_map( 'absint', array_column( $index->query( array() )['items'], 'id' ) ) );
	}

	/**
	 * Test that the changes of a content are noted once and removed by its search.
	 *
	 * @return void
	 */
	public function test_changed_contents(): void {
		$index = Content_Index::get_instance();
		$index->mark_as_changed( 'post', 5 );
		$index->mark_as_changed( 'post', 5 );
		$index->mark_as_changed( 'post', 6 );
		$this->assertSame( array( 5, 6 ), $index->get_changed( 'post', 10 ) );
		$this->assertSame( array( 5 ), $index->get_changed( 'post', 1 ) );
		$this->assertSame( array(), $index->get_changed( 'option', 10 ) );
		$index->set_usage( 'post', 5, array() );
		$this->assertSame( array( 6 ), $index->get_changed( 'post', 10 ) );
	}

	/**
	 * Test that the deletion of a file of this website removes its entry.
	 *
	 * @return void
	 */
	public function test_deleted_local_file(): void {
		$index = Content_Index::get_instance();
		$local = $index->add( 'https://example.org/wp-content/uploads/1.jpg', 'C', 77 );
		$known = $index->add( 'https://a.example/1.jpg', 'B', 77, Content_Index::STATUS_IGNORED );
		$index->attachment_deleted( 77 );
		$this->assertNull( $index->get( $local ) );
		$row = $index->get( $known );
		$this->assertSame( array( 'A', '0', 'ignored' ), array( $row['file_case'], $row['attachment_id'], $row['status'] ) );
	}

	/**
	 * Test that found targets are saved in the object cache, also for URLs without a target.
	 *
	 * @return void
	 */
	public function test_object_cache(): void {
		global $wpdb;
		$index = Content_Index::get_instance();
		$index->add( 'https://a.example/1.jpg', 'B', 9, Content_Index::STATUS_ACTIVE );
		$index->refresh_state();
		$this->assertSame( array( 'a.example' ), $index->get_state()['hosts'] );
		$hashes = array( $index->get_hash( 'https://a.example/1.jpg' ), $index->get_hash( 'https://a.example/2.jpg' ) );
		$this->assertSame( array( $hashes[0] => 9 ), $index->get_active_attachments( $hashes ) );
		$queries = $wpdb->num_queries;
		$this->assertSame( array( $hashes[0] => 9 ), $index->get_active_attachments( $hashes ) );
		$this->assertSame( $queries, $wpdb->num_queries );

		// a change is visible at once.
		$wpdb->update( $index->get_table_name(), array( 'status' => 'open' ), array( 'attachment_id' => 9 ) );
		$index->refresh_state();
		$this->assertSame( array(), $index->get_active_attachments( $hashes ) );
		$this->assertSame( array(), $index->get_state()['hosts'] );
	}

	/**
	 * Test that adding a known URL returns its ID, also if other entries have been added since then, and that the query
	 * does not use functions, which are missing in WordPress with SQLite.
	 *
	 * @return void
	 */
	public function test_add_returns_the_id_of_known_urls(): void {
		global $wpdb;
		$index  = Content_Index::get_instance();
		$first  = $index->add( 'https://a.example/known.jpg', Content_Index::CASE_EXTERNAL );
		$second = $index->add( 'https://a.example/other.jpg', Content_Index::CASE_EXTERNAL );
		$this->assertGreaterThan( 0, $first );
		$this->assertNotSame( $first, $second );

		$queries = array();
		$filter  = static function ( string $query ) use ( &$queries ): string {
			$queries[] = $query;
			return $query;
		};
		add_filter( 'query', $filter );
		$this->assertSame( $first, $index->add( 'https://a.example/known.jpg', Content_Index::CASE_EXTERNAL ) );
		remove_filter( 'query', $filter );
		$this->assertStringNotContainsString( 'LAST_INSERT_ID', implode( ' ', $queries ) );
	}
}
