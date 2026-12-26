<?php
/**
 * Tests for the replacement of the URLs of external files in contents during the output.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\ExternalFiles\Content_Css;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Index;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Urls;
use ExternalFilesInMediaLibrary\Tests\ContentFilesTrait;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the replacement of the URLs of external files.
 */
class ContentUrls extends externalFilesTests {
	use ContentFilesTrait;

	/**
	 * The URL of the image, which is delivered via the media library.
	 */
	private const URL = 'https://cdn.example.net/dir/image.jpg';

	/**
	 * The URL of its file in the media library.
	 *
	 * @var string
	 */
	private string $target = '';

	/**
	 * Its attachment.
	 *
	 * @var int
	 */
	private int $attachment_id = 0;

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->attachment_id = $this->deliver( self::URL );
		$this->target        = Content_Urls::get_instance()->get_target( $this->attachment_id );
		$this->assertStringStartsWith( home_url(), $this->target );
		wp_set_current_user( 0 );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		Content_Css::get_instance()->uninstall();
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * Test all notations of a URL.
	 *
	 * @return void
	 */
	public function test_notations(): void {
		$urls    = Content_Urls::get_instance();
		$escaped = str_replace( '/', '\/', $this->target );
		foreach (
			array(
				'<img src="' . self::URL . '">'            => '<img src="' . $this->target . '">',
				'<img src="http://cdn.example.net/dir/image.jpg">' => '<img src="' . $this->target . '">',
				'<img src=//cdn.example.net/dir/image.jpg>' => '<img src=' . $this->target . '>',
				'<img src="https://CDN.example.net/dir/image.jpg#x">' => '<img src="' . $this->target . '#x">',
				'<img srcset="' . self::URL . ' 1200w, ' . self::URL . ' 2x">' => '<img srcset="' . $this->target . ' 1200w, ' . $this->target . ' 2x">',
				'<i data-x="' . self::URL . ',' . self::URL . '">' => '<i data-x="' . $this->target . ',' . $this->target . '">',
				'<i style="background:url(' . self::URL . ');">' => '<i style="background:url(' . $this->target . ');">',
				'<i style="background:url(&quot;' . self::URL . '&quot;);">' => '<i style="background:url(&quot;' . $this->target . '&quot;);">',
				'<i style="background:url(&#039;' . self::URL . '&#039;)">' => '<i style="background:url(&#039;' . $this->target . '&#039;)">',
				'<i data-x="{&quot;u&quot;:&quot;https:\/\/cdn.example.net\/dir\/image.jpg&quot;}">' => '<i data-x="{&quot;u&quot;:&quot;' . $escaped . '&quot;}">',
				'{"u":"https:\/\/cdn.example.net\/dir\/image.jpg"}' => '{"u":"' . $escaped . '"}',
				'<img src="' . self::URL . '?id=12&amp;w=3">' => '<img src="' . $this->target . '">',
				'<img src="' . self::URL . '?id=12&#038;w=3">' => '<img src="' . $this->target . '">',
				'See ' . self::URL . '.'                   => 'See ' . $this->target . '.',
			) as $text => $expected
		) {
			$this->assertSame( $expected, $urls->replace( $text ), $text );
			$this->assertSame( $expected, $urls->replace( $expected ), 'second run: ' . $text );
		}
	}

	/**
	 * Test that similar URLs are not changed.
	 *
	 * @return void
	 */
	public function test_other_urls(): void {
		foreach (
			array(
				'<img src="https://cdn.example.net/dir/image.jpg.webp">',
				'<img src="https://cdn.example.net/dir/image-2.jpg">',
				'<img src="https://cdn.example.net/other/image.jpg">',
				'<img src="https://sub.cdn.example.net/dir/image.jpg">',
				'<img src="https://cdn.example.net.example.org/dir/image.jpg">',
				'<a href="https://cdn.example.net">x</a>',
				'',
			) as $text
		) {
			$this->assertSame( $text, Content_Urls::get_instance()->replace( $text ) );
		}
	}

	/**
	 * Test URLs with commas, brackets, umlauts and parameters.
	 *
	 * @return void
	 */
	public function test_special_urls(): void {
		wp_set_current_user( 1 );
		foreach (
			array(
				'https://img.example.net/w_300,h_200/a.jpg',
				'https://img.example.net/a(1).jpg',
				'https://img.example.net/m%C3%BCll.jpg',
				'https://img.example.net/get.jpg?a=1&b=2',
			) as $url
		) {
			$attachment_id = $this->deliver( $url );
			$target        = Content_Urls::get_instance()->get_target( $attachment_id );
			$this->assertSame( '<img src="' . $target . '">', Content_Urls::get_instance()->replace( '<img src="' . esc_attr( $url ) . '">' ), $url );
		}
		$this->assertStringNotContainsString( 'müll', Content_Urls::get_instance()->replace( '<img src="https://img.example.net/müll.jpg">' ) );
	}

	/**
	 * Test that the target could not break out of the notation, as it contains the title of the file.
	 *
	 * @return void
	 */
	public function test_unsafe_targets(): void {
		$filter = static fn() => 'https://example.org/a b"c\'d<e>(f)&#038;g=1&h.jpg';
		add_filter( 'efml_content_url', $filter );
		$safe = 'https://example.org/a%20b%22c%27d%3Ce%3E%28f%29&g=1&h.jpg';
		$this->assertSame( $safe, Content_Urls::get_instance()->get_target( $this->attachment_id ) );
		Content_Index::get_instance()->refresh_state();
		$this->assertSame( '<img src="' . str_replace( '&', '&#038;', $safe ) . '">', Content_Urls::get_instance()->replace( '<img src="' . self::URL . '?a=1&#038;b=2">' ) );
		remove_filter( 'efml_content_url', $filter );
	}

	/**
	 * Test the number of queries: none without a matching host, few for a page.
	 *
	 * @return void
	 */
	public function test_queries(): void {
		global $wpdb;
		wp_cache_flush();
		wp_load_alloptions();
		$start = $wpdb->num_queries;
		$text  = str_repeat( '<img src="https://www.example.com/a.jpg">', 100 );
		$this->assertSame( $text, Content_Urls::get_instance()->replace( $text ) );
		$this->assertSame( $start, $wpdb->num_queries );

		// force to load the targets again.
		Content_Index::get_instance()->refresh_state();
		clean_post_cache( $this->attachment_id );
		$start = $wpdb->num_queries;
		$this->assertStringContainsString( $this->target, Content_Urls::get_instance()->replace( '<img src="' . self::URL . '"><img src="https://cdn.example.net/unknown.jpg">' ) );
		$this->assertLessThanOrEqual( 6, $wpdb->num_queries - $start );
	}

	/**
	 * Test that nothing is replaced in the backend and in the editors of page builders.
	 *
	 * @return void
	 */
	public function test_editors(): void {
		$html = '<img src="' . self::URL . '">';
		$this->assertStringContainsString( $this->target, Content_Urls::get_instance()->replace_in_page( $html ) );

		// visitors could not prevent it.
		$_GET = array( 'elementor-preview' => '1' );
		$this->assertStringContainsString( $this->target, Content_Urls::get_instance()->replace_in_page( $html ) );

		// editors get the original URLs in the editor.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( $html, Content_Urls::get_instance()->replace_in_page( $html ) );
		$_GET = array( 'et_fb' => '1' );
		$this->assertSame( $html, Content_Urls::get_instance()->replace_in_page( $html ) );
		$_GET = array( 'page' => '1' );
		$this->assertStringContainsString( $this->target, Content_Urls::get_instance()->replace_in_page( $html ) );

		// nothing is changed in the backend.
		set_current_screen( 'edit-post' );
		$this->assertSame( $html, Content_Urls::get_instance()->replace_in_page( $html ) );
		set_current_screen( 'front' );
	}

	/**
	 * Test the hooks for contents without output buffer.
	 *
	 * @return void
	 */
	public function test_hooks(): void {
		$html = '<img src="' . self::URL . '">';
		Content_Urls::get_instance()->init();
		$this->assertSame( 100, has_filter( 'wp_template_enhancement_output_buffer', array( Content_Urls::get_instance(), 'replace_in_page_buffer' ) ) );
		$this->assertStringContainsString( $this->target, apply_filters( 'the_content', $html ) );
		$this->assertStringContainsString( $this->target, apply_filters( 'wp_template_enhancement_output_buffer', $html ) );
	}

	/**
	 * Test the end of the replacement and that the content has never been changed.
	 *
	 * @return void
	 */
	public function test_stop(): void {
		wp_set_current_user( 1 );
		$row = $this->get_entry( self::URL );
		$this->assertTrue( Content_Files::get_instance()->run_action( absint( $row['id'] ), Content_Files::ACTION_STOP ) );
		$this->assertFalse( Content_Urls::get_instance()->is_used() );
		$this->assertSame( self::URL, Content_Urls::get_instance()->replace( self::URL ) );
		$this->assertStringContainsString( self::URL, get_posts()[0]->post_content );
	}

	/**
	 * Test that the original URL is used again after the file has been moved to the trash, renamed or deleted.
	 *
	 * @return void
	 */
	public function test_changed_files(): void {
		Content_Index::get_instance()->init();
		$this->assertSame( $this->target, Content_Urls::get_instance()->replace( self::URL ) );

		// rename it.
		wp_update_post(
			array(
				'ID'         => $this->attachment_id,
				'post_title' => 'renamed.jpg',
			)
		);
		$this->assertStringContainsString( 'renamed.jpg', Content_Urls::get_instance()->replace( self::URL ) );

		// trash it.
		wp_update_post(
			array(
				'ID'          => $this->attachment_id,
				'post_status' => 'trash',
			)
		);
		$this->assertSame( self::URL, Content_Urls::get_instance()->replace( self::URL ) );

		// delete it: the user has to decide again.
		wp_delete_attachment( $this->attachment_id, true );
		$row = $this->get_entry( self::URL );
		$this->assertSame( array( 'A', 'open', '0' ), array( $row['file_case'], $row['status'], $row['attachment_id'] ) );
		$this->assertFalse( Content_Urls::get_instance()->is_used() );
	}

	/**
	 * Test the copies of CSS files.
	 *
	 * @return void
	 */
	public function test_css(): void {
		$uploads = wp_get_upload_dir();
		$dir     = $uploads['basedir'] . '/efml-test-css/';
		wp_mkdir_p( $dir );
		$css = '@import "other.css";.a{background:url(' . self::URL . ')}.b{background:url( "b.png" )}.c{background:url(\'../c.png\')}.d{background:url(data:image/png;base64,AA==)}.e{fill:url(#e)}.f{background:url("/f.png")}';
		file_put_contents( $dir . 'page.css', $css );
		file_put_contents( $dir . 'plain.css', '.a{color:red}' );
		$url  = $uploads['baseurl'] . '/efml-test-css/';
		$html = '<link rel="stylesheet" href="' . $url . 'page.css?ver=1&amp;x=2" media="all"><link rel=\'stylesheet\' href=\'' . $url . 'plain.css\'><link rel="stylesheet" href="' . plugins_url( 'a.css' ) . '"><link rel="stylesheet" href="https://other.example/x.css">';
		$new  = Content_Urls::get_instance()->replace_in_page( $html );

		// only the first one is replaced.
		$this->assertSame( 1, preg_match_all( '#' . preg_quote( $uploads['baseurl'], '#' ) . '/efml-css/([a-f0-9]{32}\.css)#', $new, $matches ) );
		$this->assertStringNotContainsString( 'page.css', $new );
		$this->assertStringContainsString( 'plain.css', $new );
		$copy = (string) file_get_contents( Content_Css::get_instance()->get_directory() . $matches[1][0] );
		$this->assertStringContainsString( 'url(' . $this->target . ')', $copy );
		$this->assertStringContainsString( '@import "' . $url . 'other.css"', $copy );
		$this->assertStringContainsString( 'url("' . $url . 'b.png" )', $copy );
		$this->assertStringContainsString( "url('" . $url . "../c.png')", $copy );
		$this->assertStringContainsString( 'url(data:image/png;base64,AA==)', $copy );
		$this->assertStringContainsString( 'url(#e)', $copy );
		$this->assertStringContainsString( 'url("/f.png")', $copy );

		// the original file is unchanged and the copy is used again.
		$this->assertSame( $css, file_get_contents( $dir . 'page.css' ) );
		$this->assertSame( $new, Content_Urls::get_instance()->replace_in_page( $html ) );

		// a changed file gets a new copy.
		file_put_contents( $dir . 'page.css', $css . '.g{}' );
		clearstatcache();
		$this->assertNotSame( $new, Content_Urls::get_instance()->replace_in_page( $html ) );

		// only old copies are deleted.
		$this->assertCount( 3, glob( Content_Css::get_instance()->get_directory() . '*' ) );
		touch( Content_Css::get_instance()->get_directory() . $matches[1][0], time() - 2 * MONTH_IN_SECONDS );
		clearstatcache();
		Content_Css::get_instance()->clean();
		$this->assertCount( 2, glob( Content_Css::get_instance()->get_directory() . '*' ) );
		\ExternalFilesInMediaLibrary\Plugin\Helper::delete_directory_recursively( $dir );
	}
}
