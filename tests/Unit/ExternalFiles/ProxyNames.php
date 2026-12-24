<?php
/**
 * Tests for the URLs of the proxy for external files with the same name.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Former_Proxy_Urls;
use ExternalFilesInMediaLibrary\ExternalFiles\Proxy;
use ExternalFilesInMediaLibrary\Plugin\Background_Events;
use ExternalFilesInMediaLibrary\Plugin\Update;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the URLs of the proxy for external files with the same name.
 */
class ProxyNames extends externalFilesTests {

	/**
	 * The name of the files.
	 */
	private const NAME = 'efml-same-name.jpg';

	/**
	 * Use pretty permalinks.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		update_option( 'permalink_structure', '/%postname%/' );
	}

	/**
	 * Reset the environment after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		set_query_var( Proxy::get_instance()->get_slug(), '' );
		remove_all_filters( 'efml_proxy_allow_delivery' );
		delete_option( Update::OPTION_PROXY_NAMES );
		wp_clear_scheduled_hook( Update::CRON_PROXY_NAMES );
		update_option( 'permalink_structure', '' );
		parent::tear_down();
	}

	/**
	 * Add an external file.
	 *
	 * @param string $directory The directory of the external URL.
	 * @param string $title     The title.
	 *
	 * @return File
	 */
	private function add_file( string $directory, string $title = self::NAME ): File {
		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => $title,
				'post_mime_type' => 'image/jpeg',
			)
		);
		$this->assertIsInt( $attachment_id );
		$external_file_obj = Files::get_instance()->get_file( $attachment_id );
		$external_file_obj->set_url( 'https://example.com/' . $directory . '/' . self::NAME );
		return $external_file_obj;
	}

	/**
	 * Return the ID of the file, which the proxy would deliver for the given URL, 0 if it delivers none.
	 *
	 * @param string $url The URL.
	 *
	 * @return int
	 */
	private function get_delivered_id( string $url ): int {
		// get the value like WordPress does it.
		if ( str_contains( $url, '?emlproxy=' ) ) {
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
			$request = (string) $query['emlproxy'];
		} else {
			$rule = '#^' . Proxy::get_instance()->get_slug() . '/((?:[0-9]+/)?[a-zA-Z0-9-_.]+)?$#';
			$this->assertSame( 1, preg_match( $rule, ltrim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' ), $matches ) );
			$request = $matches[1];
		}

		// run the proxy, but prevent the delivery.
		$delivered = 0;
		$callback  = static function ( bool $allowed, File $external_file_obj ) use ( &$delivered ): bool {
			$delivered = $external_file_obj->get_id();
			return false;
		};
		add_filter( 'efml_proxy_allow_delivery', $callback, 10, 2 );
		set_query_var( Proxy::get_instance()->get_slug(), $request );
		Proxy::get_instance()->run( 'my-template.php' );
		remove_filter( 'efml_proxy_allow_delivery', $callback );
		$GLOBALS['wp_query']->is_404 = false;
		return $delivered;
	}

	/**
	 * Test that files with the same name have different URLs with the same file name, which deliver the correct file.
	 *
	 * @return void
	 */
	public function test_same_name(): void {
		$first  = $this->add_file( 'a' );
		$second = $this->add_file( 'b' );
		$third  = $this->add_file( 'c' );
		$home   = trailingslashit( get_home_url() );

		// the first file keeps its URL, the name of the others is unchanged.
		$this->assertSame( $home . 'emlproxy/' . self::NAME, $first->get_url() );
		$this->assertSame( $home . 'emlproxy/' . $second->get_id() . '/' . self::NAME, $second->get_url() );
		$this->assertSame( self::NAME, $second->get_title() );

		// each URL delivers its file, also with simple permalinks and for sizes.
		foreach ( array( '/%postname%/', '' ) as $structure ) {
			update_option( 'permalink_structure', $structure );
			foreach ( array( $first, $second, $third ) as $file ) {
				$this->assertSame( $file->get_id(), $this->get_delivered_id( $file->get_url() ) );
				$this->assertSame( $file->get_id(), $this->get_delivered_id( Proxy::get_instance()->get_file_url( $file->get_id(), 'efml-same-name-300x200.jpg' ) ) );
				$versioned = add_query_arg( Proxy::VERSION_PARAM, 123, $file->get_url() );
				$this->assertSame( $file->get_id(), $this->get_delivered_id( $versioned ) );
			}
		}

		// the name must match the ID.
		$this->assertSame( 0, $this->get_delivered_id( $home . 'emlproxy/' . $second->get_id() . '/other.jpg' ) );
		$this->assertSame( 0, $this->get_delivered_id( $home . 'emlproxy/99999999/' . self::NAME ) );
	}

	/**
	 * Test that the URL stays the same, if the first file is trashed or deleted.
	 *
	 * @return void
	 */
	public function test_deleted_file(): void {
		$first  = $this->add_file( 'a' );
		$second = $this->add_file( 'b' );
		$url    = $second->get_url();
		$plain  = $first->get_url();

		// a file in trash does not block the other one.
		wp_update_post(
			array(
				'ID'          => $first->get_id(),
				'post_status' => 'trash',
			)
		);
		$this->assertSame( $second->get_id(), $this->get_delivered_id( $url ) );
		$this->assertSame( $second->get_id(), $this->get_delivered_id( $plain ) );

		// after its deletion the URL stays the same.
		wp_delete_attachment( $first->get_id(), true );
		$this->assertSame( $url, Files::get_instance()->get_file( $second->get_id() )->get_url() );
		$this->assertSame( $second->get_id(), $this->get_delivered_id( $url ) );
	}

	/**
	 * Test that unique names, names with other letter case and files with the same external URL need no directory.
	 *
	 * @return void
	 */
	public function test_no_directory_without_conflict(): void {
		$first = $this->add_file( 'a' );
		$upper = $this->add_file( 'b', 'EFML-same-name.jpg' );
		$copy  = $this->add_file( 'a' );
		foreach ( array( $first, $upper, $copy ) as $file ) {
			$this->assertFalse( Proxy::get_instance()->has_directory( $file->get_id() ) );
		}
		$this->assertSame( $first->get_id(), $this->get_delivered_id( $first->get_url() ) );
		$this->assertSame( $upper->get_id(), $this->get_delivered_id( $upper->get_url() ) );
	}

	/**
	 * Test the change of a title to a used name and the former name of a file.
	 *
	 * @return void
	 */
	public function test_changed_title(): void {
		$first  = $this->add_file( 'a' );
		$second = $this->add_file( 'b', 'efml-other-name.jpg' );
		$this->assertFalse( Proxy::get_instance()->has_directory( $second->get_id() ) );

		// use the same name.
		$second->set_title( self::NAME );
		$this->assertTrue( Proxy::get_instance()->has_directory( $second->get_id() ) );
		$this->assertSame( $first->get_id(), $this->get_delivered_id( $first->get_url() ) );
		$this->assertSame( $second->get_id(), $this->get_delivered_id( $second->get_url() ) );

		// both files get new names, their former URLs still work.
		$urls = array(
			$first->get_id()  => $first->get_url(),
			$second->get_id() => $second->get_url(),
		);
		foreach ( array( $first, $second ) as $index => $file ) {
			add_post_meta( $file->get_id(), Files::FORMER_TITLES_META, self::NAME );
			$file->set_title( 'efml-new-name-' . $index . '.jpg' );
		}
		foreach ( $urls as $attachment_id => $url ) {
			$this->assertSame( $attachment_id, $this->get_delivered_id( $url ) );
		}
	}

	/**
	 * Test the redirects of files, which are no external files anymore.
	 *
	 * @return void
	 */
	public function test_former_urls(): void {
		$first  = $this->add_file( 'a' );
		$second = $this->add_file( 'b' );
		foreach ( array( $first, $second ) as $file ) {
			update_post_meta( $file->get_id(), '_wp_attached_file', '2026/12/' . $file->get_id() . '.jpg' );
			delete_post_meta( $file->get_id(), Proxy::DIRECTORY_META );
			delete_post_meta( $file->get_id(), EFML_POST_META_URL );
		}

		$former = Former_Proxy_Urls::get_instance();
		$this->assertStringEndsWith( '/' . $first->get_id() . '.jpg', $former->get_redirect_url( self::NAME ) );
		$this->assertStringEndsWith( '/' . $second->get_id() . '.jpg', $former->get_redirect_url( self::NAME, $second->get_id() ) );
		$this->assertSame( '', $former->get_redirect_url( 'unknown.jpg', $second->get_id() ) );
	}

	/**
	 * Test that images in contents with the former URL use the URL with directory.
	 *
	 * @return void
	 */
	public function test_images_in_contents(): void {
		$first  = $this->add_file( 'a' );
		$second = $this->add_file( 'b' );
		$plain  = trailingslashit( get_home_url() ) . 'emlproxy/';
		$image  = '<img class="wp-image-%1$d" src="' . $plain . '%2$sefml-same-name-300x200.jpg?ver=1" alt="" data-full="' . $plain . '%2$s' . self::NAME . '" data-other="' . $plain . 'other.jpg" />';

		// the first file stays unchanged.
		$this->assertSame( sprintf( $image, $first->get_id(), '' ), Proxy::get_instance()->add_directory_to_content_image( sprintf( $image, $first->get_id(), '' ), 'the_content', $first->get_id() ) );

		// the second file gets its directory, but only once.
		$expected = sprintf( $image, $second->get_id(), $second->get_id() . '/' );
		$this->assertSame( $expected, Proxy::get_instance()->add_directory_to_content_image( sprintf( $image, $second->get_id(), '' ), 'the_content', $second->get_id() ) );
		$this->assertSame( $expected, Proxy::get_instance()->add_directory_to_content_image( $expected, 'the_content', $second->get_id() ) );

		// also via the functions of WordPress.
		$this->assertStringContainsString( 'src="' . $plain . $second->get_id() . '/efml-same-name-300x200.jpg', wp_filter_content_tags( sprintf( $image, $second->get_id(), '' ), 'the_content' ) );
	}

	/**
	 * Test the update of existing files with the same name.
	 *
	 * @return void
	 */
	public function test_update(): void {
		// create files like older versions.
		$files = array( $this->add_file( 'a' ), $this->add_file( 'b' ), $this->add_file( 'c' ), $this->add_file( 'a' ), $this->add_file( 'd', 'efml-unique.jpg' ) );
		foreach ( $files as $file ) {
			delete_post_meta( $file->get_id(), Proxy::DIRECTORY_META );
			update_post_meta( $file->get_id(), '_wp_attachment_metadata', array( 'file' => $file->get_url() ) );
		}

		// without time it is continued via WP-Cron, also after a deactivation.
		$update = Update::get_instance();
		$this->assertFalse( $update->check_proxy_names( 0 ) );
		$this->assertNotFalse( wp_next_scheduled( Update::CRON_PROXY_NAMES ) );
		$this->assertContains( Update::CRON_PROXY_NAMES, Background_Events::get_instance()->get_hooks() );
		wp_clear_scheduled_hook( Update::CRON_PROXY_NAMES );
		$update->resume_metadata_file_migration();
		$this->assertNotFalse( wp_next_scheduled( Update::CRON_PROXY_NAMES ) );
		$update->continue_proxy_names_check();
		$this->assertFalse( wp_next_scheduled( Update::CRON_PROXY_NAMES ) );
		$this->assertFalse( get_option( Update::OPTION_PROXY_NAMES ) );

		// only the files with the name of another file have a directory, also in their metadata.
		foreach ( array( false, true, true, false, false ) as $index => $expected ) {
			$attachment_id = $files[ $index ]->get_id();
			$this->assertSame( $expected, Proxy::get_instance()->has_directory( $attachment_id ) );
			$metadata = get_post_meta( $attachment_id, '_wp_attachment_metadata', true );
			$this->assertSame( $files[ $index ]->get_url(), $metadata['file'] );
		}

		// the rewrite rules are created again.
		update_option( 'rewrite_rules', array( 'old' => 'rule' ) );
		$method = new \ReflectionMethod( Update::class, 'version630' );
		$method->invoke( $update );
		$this->assertFalse( get_option( 'rewrite_rules' ) );
	}

	/**
	 * Test the rewrite rule with a real request.
	 *
	 * @return void
	 */
	public function test_rewrite_rule(): void {
		$this->set_permalink_structure( '/%postname%/' );
		Proxy::get_instance()->wp_init();
		flush_rewrite_rules( false );
		foreach ( array( self::NAME, '4711/' . self::NAME ) as $request ) {
			$this->go_to( home_url( '/emlproxy/' . $request ) );
			$this->assertSame( $request, get_query_var( 'emlproxy' ) );
		}
		$this->go_to( home_url( '/emlproxy/directory/' . self::NAME ) );
		$this->assertSame( '', get_query_var( 'emlproxy' ) );
		$this->set_permalink_structure( '' );
	}
}
