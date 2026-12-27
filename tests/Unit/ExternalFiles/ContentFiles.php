<?php
/**
 * Tests for the search for files in contents and the actions for them.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\ExternalFiles\Content_Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Index;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Scan;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Urls;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\Plugin\Admin\Content_DataView;
use ExternalFilesInMediaLibrary\Tests\AbilitiesTrait;
use ExternalFilesInMediaLibrary\Tests\ContentFilesTrait;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\LocalExportTrait;
use WP_REST_Request;

/**
 * Object to test the search for files in contents.
 */
class ContentFiles extends externalFilesTests {
	use AbilitiesTrait;
	use ContentFilesTrait;
	use LocalExportTrait;

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		wp_clear_scheduled_hook( Content_Scan::CRON_HOOK );
		parent::tear_down();
	}

	/**
	 * Create an image in the uploads directory.
	 *
	 * @return int
	 */
	private function create_image(): int {
		$file = trailingslashit( get_temp_dir() ) . 'efml-content-' . wp_generate_password( 6, false ) . '.jpg';
		imagejpeg( imagecreatetruecolor( 800, 600 ), $file );
		$attachment_id = self::factory()->attachment->create_upload_object( $file );
		wp_delete_file( $file );
		return $attachment_id;
	}

	/**
	 * Test that nothing happens before the first search.
	 *
	 * @return void
	 */
	public function test_nothing_without_search(): void {
		$this->assertFalse( Content_Index::get_instance()->is_installed() );
		Content_Scan::get_instance()->init();
		$this->assertFalse( has_action( 'save_post', array( Content_Scan::get_instance(), 'post_changed' ) ) );
		$this->assertSame( array(), Content_Index::get_instance()->query( array() )['items'] );
		$this->assertSame( 'recommended', Content_Files::get_instance()->check_health()['status'] );
		$this->assertSame( array(), Content_Files::get_instance()->add_dashboard_problem( array() ) );
		$this->assertFalse( wp_next_scheduled( Content_Scan::CRON_HOOK ) );
	}

	/**
	 * Test which URLs are found in a text.
	 *
	 * @return void
	 */
	public function test_get_files(): void {
		$this->assertEquals(
			array(
				'https://a.example/1.jpg'       => true,
				'https://a.example/2.png'       => true,
				'https://a.example/3.pdf'       => true,
				'https://a.example/4.webp?a=1&b=2' => true,
				'https://a.example/5.jpeg'      => true,
				'https://a.example/6.mp4'       => true,
				'https://a.example/7.svg'       => true,
				'http://example.org/wp-content/uploads/8.jpg' => true,
				'https://a.example/photo-9?w=3' => false,
				'https://a.example/bg-10'       => false,
			),
			Content_Scan::get_instance()->get_files(
				'<img src="https://a.example/1.jpg"> {"u":"https:\/\/a.example\/2.png","v":"https:\\\\\/\\\\\/a.example\\\\\/6.mp4"} <a href="//a.example/3.pdf">x</a> <img src="https://a.example/4.webp?a=1&amp;b=2">
				s:25:"https://A.example/5.jpeg"; <b style="background:url(&quot;https://a.example/7.svg&quot;)"></b> <img src="/wp-content/uploads/8.jpg">
				<img alt="x" src="https://a.example/photo-9?w=3"> url(https://a.example/bg-10) url(https://a.example/font.woff2) <a href="https://a.example/page">page</a> <a href="https://a.example/index.html">x</a> // https://a.example/a.zipx'
			)
		);
	}

	/**
	 * Test the cases of the files.
	 *
	 * @return void
	 */
	public function test_cases(): void {
		// create one file for each case.
		$known    = $this->create_external_image( 'https://cdn.example.net/known.jpg' );
		$local    = $this->create_image();
		$uploads  = wp_get_upload_dir();
		$orphaned = trailingslashit( $uploads['basedir'] ) . 'efml-orphaned.jpg';
		imagejpeg( imagecreatetruecolor( 10, 10 ), $orphaned );
		$size    = wp_get_attachment_image_src( $local, 'medium' )[0];
		$post_id = self::factory()->post->create(
			array(
				'post_content' => '<img src="https://cdn.example.net/unknown.jpg"><img src="http://cdn.example.net/known.jpg"><img src="' . $size . '"><img src="' . $uploads['baseurl'] . '/efml-orphaned.jpg"><img src="' . $uploads['baseurl'] . '/missing.jpg"><img src="' . Files::get_instance()->get_file( $known )->get_url() . '">',
			)
		);
		$this->scan_contents();

		// check them.
		$cases = array();
		foreach ( Content_Index::get_instance()->query( array( 'orderby' => 'case' ) )['items'] as $row ) {
			$cases[ $row['file_case'] ] = array( $row['url'], absint( $row['attachment_id'] ), $row['status'] );
		}
		$this->assertSame(
			array(
				'A' => array( 'https://cdn.example.net/unknown.jpg', 0, 'open' ),
				'B' => array( 'http://cdn.example.net/known.jpg', $known, 'open' ),
				'C' => array( $size, $local, 'open' ),
				'D' => array( $uploads['baseurl'] . '/efml-orphaned.jpg', 0, 'open' ),
				'E' => array( Files::get_instance()->get_file( $known )->get_url(), $known, 'open' ),
			),
			$cases
		);
		$this->assertSame( 2, Content_Index::get_instance()->get_open_count() );

		// check the usage.
		$row  = $this->get_entry( 'https://cdn.example.net/unknown.jpg' );
		$data = Content_Files::get_instance()->get_files( array( 'cases' => 'A' ) );
		$this->assertSame( 1, $data['total'] );
		$this->assertSame( get_the_title( $post_id ), $data['items'][0]['used_in']['contents'][0]['title'] );
		$this->assertSame( '', $data['items'][0]['preview'] );
		$this->assertSame( array( 'import', 'ignore' ), $data['items'][0]['actions'] );

		// add the orphaned file to the media library.
		$row = $this->get_entry( $uploads['baseurl'] . '/efml-orphaned.jpg' );
		$this->assertTrue( Content_Files::get_instance()->run_action( absint( $row['id'] ), Content_Files::ACTION_IMPORT ) );
		$row = $this->get_entry( $uploads['baseurl'] . '/efml-orphaned.jpg' );
		$this->assertSame( 'C', $row['file_case'] );
		$this->assertSame( $orphaned, get_attached_file( absint( $row['attachment_id'] ) ) );
		wp_delete_attachment( absint( $row['attachment_id'] ), true );
		$this->assertFileDoesNotExist( $orphaned );
	}

	/**
	 * Test the import of a file. PDFs are not delivered via the proxy by default, which must be shown.
	 *
	 * @return void
	 */
	public function test_import(): void {
		$url = self::get_test_file( 'pdf', 'http' );
		$id  = self::factory()->post->create( array( 'post_content' => '<a href="' . $url . '">x</a>' ) );
		$this->scan_contents();
		$row = $this->get_entry( $url );

		// import it and remember the cleared contents.
		$cleared = array();
		add_action(
			'efml_content_url_changed',
			static function ( array $post_ids, bool $is_global ) use ( &$cleared ) {
				$cleared[] = array( $post_ids, $is_global );
			},
			10,
			2
		);
		$request = new WP_REST_Request( 'POST', '/efml/v1/content-files/' . $row['id'] );
		$request->set_param( 'action', 'import' );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( array( array( array( $id ), false ) ), $cleared );
		$row = $this->get_entry( $url );
		$this->assertSame( 'active', $row['status'] );
		$this->assertGreaterThan( 0, absint( $row['attachment_id'] ) );
		$this->assertStringContainsString( $url, get_post( $id )->post_content );

		// check the hint.
		$file = Content_Files::get_instance()->get_files( array() )['items'][0];
		$this->assertNotSame( '', $file['message'] );
		$this->assertSame( $url, Content_Urls::get_instance()->replace( $url ) );

		// use the action a second time.
		$this->assertSame( 400, rest_do_request( $request )->get_status() );
	}

	/**
	 * Test a failed import.
	 *
	 * @return void
	 */
	public function test_failed_import(): void {
		self::factory()->post->create( array( 'post_content' => '<img src="https://gone.example.net/a.jpg">' ) );
		$this->scan_contents();
		$answer = static fn() => new \WP_Error( 'http_request_failed', 'gone' );
		add_filter( 'pre_http_request', $answer, 5 );
		$row    = $this->get_entry( 'https://gone.example.net/a.jpg' );
		$result = Content_Files::get_instance()->run_action( absint( $row['id'] ), Content_Files::ACTION_IMPORT );
		remove_filter( 'pre_http_request', $answer, 5 );
		$this->assertWPError( $result );
		$row = $this->get_entry( 'https://gone.example.net/a.jpg' );
		$this->assertSame( 'failed', $row['status'] );
		$this->assertNotSame( '', $row['message'] );
		$this->assertFalse( Content_Urls::get_instance()->is_used() );

		// the state is kept during the next search and could be tried again.
		$this->scan_contents();
		$row = $this->get_entry( 'https://gone.example.net/a.jpg' );
		$this->assertSame( 'failed', $row['status'] );
		$this->assertContains( 'import', Content_Files::get_instance()->get_actions( $row ) );
	}

	/**
	 * Test the export of a file and its restore.
	 *
	 * @return void
	 */
	public function test_export(): void {
		$this->enable_local_export( array(), 'efml-content-files-' );
		$attachment_id = $this->create_image();
		$url           = (string) wp_get_attachment_url( $attachment_id );
		self::factory()->post->create( array( 'post_content' => '<img src="' . $url . '">' ) );
		$this->scan_contents();
		Content_Index::get_instance()->init();
		$row = $this->get_entry( $url );
		$this->assertSame( array( 'C', array( 'export', 'ignore' ) ), array( $row['file_case'], Content_Files::get_instance()->get_actions( $row ) ) );
		$this->assertTrue( Content_Files::get_instance()->run_action( absint( $row['id'] ), Content_Files::ACTION_EXPORT ) );
		$this->assertSame( 'E', $this->get_entry( $url )['file_case'] );
		$this->assertTrue( Files::get_instance()->get_file( $attachment_id )->is_valid() );

		// a new search does not change it.
		$this->scan_contents();
		$this->assertSame( 'E', $this->get_entry( $url )['file_case'] );
		$this->disable_local_export();
	}

	/**
	 * Test that changed contents are searched again.
	 *
	 * @return void
	 */
	public function test_changed_contents(): void {
		$first  = self::factory()->post->create( array( 'post_content' => '<img src="https://a.example/1.jpg">' ) );
		$second = self::factory()->post->create( array( 'post_content' => '<img src="https://a.example/2.jpg"><img src="https://a.example/3.jpg">' ) );
		$this->scan_contents();
		$this->assertSame( array( 'https://a.example/1.jpg', 'https://a.example/2.jpg', 'https://a.example/3.jpg' ), $this->get_urls() );

		// ignore one of them.
		$row = $this->get_entry( 'https://a.example/3.jpg' );
		$this->assertTrue( Content_Files::get_instance()->run_action( absint( $row['id'] ), Content_Files::ACTION_IGNORE ) );
		wp_clear_scheduled_hook( Content_Scan::CRON_HOOK );

		// change the contents.
		Content_Scan::get_instance()->init();
		wp_update_post(
			array(
				'ID'           => $first,
				'post_content' => '<img src="https://a.example/4.jpg">',
			)
		);
		wp_trash_post( $second );
		Content_Scan::get_instance()->save_changed();
		$this->assertNotFalse( wp_next_scheduled( Content_Scan::CRON_HOOK ) );
		Content_Scan::get_instance()->run();

		// the ignored one is kept.
		$this->assertSame( array( 'https://a.example/3.jpg', 'https://a.example/4.jpg' ), $this->get_urls() );
		$this->assertSame( 'ignored', $this->get_entry( 'https://a.example/3.jpg' )['status'] );
		$this->assertSame( array(), Content_Index::get_instance()->get_changed( 'post', 10 ) );
	}

	/**
	 * Test many contents in several steps.
	 *
	 * @return void
	 */
	public function test_many_contents(): void {
		for ( $i = 0; $i < 60; $i++ ) {
			self::factory()->post->create( array( 'post_content' => '<img src="https://a.example/' . $i . '.jpg"><img src="https://a.example/all.jpg">' ) );
		}
		Content_Scan::get_instance()->start();
		$steps = 0;
		while ( Content_Scan::get_instance()->is_running() && $steps < 20 ) {
			Content_Scan::get_instance()->process( 0 );
			++$steps;
		}
		$this->assertGreaterThan( 3, $steps );
		$this->assertSame( 61, Content_Index::get_instance()->query( array() )['total'] );
		$this->assertSame( 1, Content_Index::get_instance()->query( array( 'search' => 'all' ) )['total'] );
	}

	/**
	 * Test widgets and the settings of the theme.
	 *
	 * @return void
	 */
	public function test_options(): void {
		update_option( 'widget_custom_html', array( 2 => array( 'content' => '<img src="https://a.example/widget.jpg">' ) ) );
		set_theme_mod( 'background_image', 'https://a.example/theme.jpg' );
		$this->scan_contents();
		$this->assertSame( array( 'https://a.example/theme.jpg', 'https://a.example/widget.jpg' ), $this->get_urls() );
		$row = $this->get_entry( 'https://a.example/widget.jpg' );
		$this->assertSame( 'widget_custom_html', Content_Index::get_instance()->get_usage( array( absint( $row['id'] ) ) )[ absint( $row['id'] ) ][0]['source'] );
	}

	/**
	 * Test the permissions of the REST API and which contents are shown.
	 *
	 * @return void
	 */
	public function test_permissions(): void {
		self::factory()->post->create( array( 'post_content' => '<img src="https://a.example/1.jpg">' ) );
		$this->scan_contents();
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', '/efml/v1/content-files' ) )->get_status() );

		// a subscriber is not allowed to see or change anything.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/efml/v1/content-files' ) )->get_status() );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'POST', '/efml/v1/content-scan' ) )->get_status() );
		$request = new WP_REST_Request( 'POST', '/efml/v1/content-files/1' );
		$request->set_param( 'action', 'ignore' );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );

		// an author does not see contents of others.
		$user = self::factory()->user->create_and_get( array( 'role' => 'author' ) );
		$user->add_cap( EFML_CAP_NAME );
		wp_set_current_user( $user->ID );
		$used_in = rest_do_request( new WP_REST_Request( 'GET', '/efml/v1/content-files' ) )->get_data()['items'][0]['used_in'];
		$this->assertSame(
			array(
				'contents' => array(),
				'hidden'   => 1,
			),
			$used_in
		);
	}

	/**
	 * Test the abilities.
	 *
	 * @return void
	 */
	public function test_abilities(): void {
		self::factory()->post->create( array( 'post_content' => '<img src="https://a.example/1.jpg">' ) );
		$this->require_abilities();
		$this->assertFalse( $this->run_ability( 'scan-content' )['running'] );
		$list = $this->run_ability( 'list-content-files' );
		$this->assertSame( 1, $list['total'] );
		$file = $this->run_ability(
			'handle-content-file',
			array(
				'id'     => $list['items'][0]['id'],
				'action' => 'ignore',
			)
		);
		$this->assertSame( 'ignored', $file['status'] );
		$this->assertSame( 0, $this->run_ability( 'list-content-files', array( 'statuses' => array( 'open' ) ) )['total'] );
		$this->assertSame( 1, $this->run_ability( 'list-content-files', array( 'statuses' => array( 'ignored' ) ) )['total'] );
		$this->assert_error( 'ability_invalid_input', 'handle-content-file', array( 'id' => $list['items'][0]['id'] ) );
		$this->assertWPError(
			$this->run_ability(
				'handle-content-file',
				array(
					'id'     => 999,
					'action' => 'ignore',
				)
			)
		);
	}

	/**
	 * Test the hints in the backend.
	 *
	 * @return void
	 */
	public function test_hints(): void {
		$attachment_id = $this->deliver( 'https://cdn.example.net/hint.jpg' );
		$this->assertSame( 'good', Content_Files::get_instance()->check_health()['status'] );

		// the details of the file.
		ob_start();
		Content_Files::get_instance()->show_file_info( Files::get_instance()->get_file( $attachment_id ) );
		$this->assertStringContainsString( 'efml_used_in', (string) ob_get_clean() );

		// the warning before the deletion.
		$actions = Content_Files::get_instance()->add_delete_warning( array( 'delete' => '<a href="post.php?x=1&amp;y=2" class="submitdelete" onclick="return showNotice.warn();" aria-label="x">Delete</a>' ), get_post( $attachment_id ) );
		$this->assertStringContainsString( 'confirm(', $actions['delete'] );
		$this->assertStringNotContainsString( 'showNotice', $actions['delete'] );
		$this->assertStringContainsString( 'class="submitdelete"', $actions['delete'] );

		// an open file.
		self::factory()->post->create( array( 'post_content' => '<img src="https://a.example/1.jpg">' ) );
		$this->scan_contents();
		$this->assertSame( 'recommended', Content_Files::get_instance()->check_health()['status'] );
	}

	/**
	 * Test that all data are removed.
	 *
	 * @return void
	 */
	public function test_uninstall(): void {
		$this->deliver( 'https://cdn.example.net/uninstall.jpg' );
		$this->assertTrue( Content_Urls::get_instance()->is_used() );
		Content_Scan::get_instance()->uninstall();
		Content_Index::get_instance()->uninstall();
		$this->assertFalse( get_option( Content_Index::STATE_OPTION ) );
		$this->assertFalse( Content_Urls::get_instance()->is_used() );
		$this->assertFalse( get_option( Content_Scan::OPTION ) );
		$this->assertFalse( wp_next_scheduled( Content_Scan::CRON_HOOK ) );
	}

	/**
	 * Test that only the actions, which make sense for a file, are possible.
	 *
	 * @return void
	 */
	public function test_actions(): void {
		$files = Content_Files::get_instance();
		$get   = static fn( string $file_case, string $status ) => $files->get_actions(
			array(
				'file_case'     => $file_case,
				'status'        => $status,
				'attachment_id' => '0',
			)
		);
		$this->assertSame( array( 'import', 'ignore' ), $get( 'A', 'open' ) );
		$this->assertSame( array( 'import', 'ignore' ), $get( 'A', 'unconfirmed' ) );
		$this->assertSame( array( 'import', 'ignore' ), $get( 'A', 'failed' ) );
		$this->assertSame( array( 'deliver', 'ignore' ), $get( 'B', 'open' ) );
		$this->assertSame( array( 'stop' ), $get( 'B', 'active' ) );
		$this->assertSame( array( 'unignore' ), $get( 'A', 'ignored' ) );
		$this->assertSame( array( 'ignore' ), $get( 'C', 'open' ) );
		$this->assertSame( array( 'import', 'ignore' ), $get( 'D', 'open' ) );
		$this->assertSame( array(), $get( 'E', 'open' ) );
	}

	/**
	 * Test that the decision of the user is kept, if a content does not use the file for a while.
	 *
	 * @return void
	 */
	public function test_decisions_are_kept(): void {
		$url           = 'https://cdn.example.net/kept.jpg';
		$attachment_id = $this->deliver( $url );
		$post_id       = array_key_first( array_flip( get_posts( array( 'fields' => 'ids' ) ) ) );
		foreach ( array( '', '<img src="' . $url . '">' ) as $content ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => $content,
				)
			);
			$this->scan_contents();
			$row = $this->get_entry( $url );
			$this->assertSame( array( 'active', (string) $attachment_id ), array( $row['status'], $row['attachment_id'] ) );
		}

		// ignore it and use it again.
		$id = absint( $this->get_entry( $url )['id'] );
		foreach ( array( 'stop' => 'open', 'ignore' => 'ignored', 'unignore' => 'open', 'deliver' => 'active' ) as $action => $status ) {
			$this->assertTrue( Content_Files::get_instance()->run_action( $id, $action ), $action );
			$this->assertSame( $status, $this->get_entry( $url )['status'] );
		}
	}

	/**
	 * Test the search and the actions via the REST API.
	 *
	 * @return void
	 */
	public function test_rest(): void {
		self::factory()->post->create( array( 'post_content' => '<img src="https://a.example/1.jpg"><img src="https://b.example/2.jpg">' ) );

		// without the parameter nothing is started.
		$state = rest_do_request( new WP_REST_Request( 'POST', '/efml/v1/content-scan' ) )->get_data();
		$this->assertSame( array( false, '' ), array( $state['running'], $state['finished'] ) );

		// start it and continue it like the open page.
		$request = new WP_REST_Request( 'POST', '/efml/v1/content-scan' );
		$request->set_param( 'start', true );
		$state = rest_do_request( $request )->get_data();
		$loops = 0;
		while ( $state['running'] && ++$loops < 10 ) {
			$state = rest_do_request( new WP_REST_Request( 'POST', '/efml/v1/content-scan' ) )->get_data();
		}
		$this->assertFalse( $state['running'] );
		$this->assertNotSame( '', $state['finished'] );

		// the list with filters.
		$request = new WP_REST_Request( 'GET', '/efml/v1/content-files' );
		$request->set_param( 'search', 'b.example' );
		$data = rest_do_request( $request )->get_data();
		$this->assertSame( 1, $data['total'] );
		$this->assertSame( 'https://b.example/2.jpg', $data['items'][0]['url'] );

		// unknown files and actions.
		$request = new WP_REST_Request( 'POST', '/efml/v1/content-files/99999' );
		$request->set_param( 'action', 'ignore' );
		$this->assertSame( 404, rest_do_request( $request )->get_status() );
		$request = new WP_REST_Request( 'POST', '/efml/v1/content-files/' . $data['items'][0]['id'] );
		$request->set_param( 'action', 'unknown' );
		$this->assertSame( 400, rest_do_request( $request )->get_status() );
		$this->assertSame( 'open', $this->get_entry( 'https://b.example/2.jpg' )['status'] );
	}

	/**
	 * Test that only users with the permission to export files could move them to the external source.
	 *
	 * @return void
	 */
	public function test_no_export_without_permission(): void {
		$this->enable_local_export( array(), 'efml-content-files-' );
		$attachment_id = $this->create_image();
		self::factory()->post->create( array( 'post_content' => '<img src="' . wp_get_attachment_url( $attachment_id ) . '">' ) );
		$this->scan_contents();
		$row = $this->get_entry( (string) wp_get_attachment_url( $attachment_id ) );
		$this->assertContains( 'export', Content_Files::get_instance()->get_actions( $row ) );

		// a user, who could manage external files, but not export them.
		$user = self::factory()->user->create_and_get( array( 'role' => 'author' ) );
		$user->add_cap( EFML_CAP_NAME );
		wp_set_current_user( $user->ID );
		$this->assertNotContains( 'export', Content_Files::get_instance()->get_actions( $row ) );
		$this->assertWPError( Content_Files::get_instance()->run_action( absint( $row['id'] ), Content_Files::ACTION_EXPORT ) );
		$this->assertFalse( Files::get_instance()->get_file( $attachment_id )->is_valid() );
		$this->disable_local_export();
	}

	/**
	 * Test which contents are reported as changed, e.g. for page caches: files in templates could be used anywhere.
	 *
	 * @return void
	 */
	public function test_changed_contents_for_caches(): void {
		$first  = self::factory()->post->create( array( 'post_content' => '<img src="https://a.example/1.jpg">' ) );
		$second = self::factory()->post->create( array( 'post_content' => '<img src="https://a.example/1.jpg">' ) );
		self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<img src="https://a.example/2.jpg">',
			)
		);
		update_option( 'widget_custom_html', array( 2 => array( 'content' => '<img src="https://a.example/3.jpg">' ) ) );
		$this->scan_contents();
		$changed = array();
		add_action(
			'efml_content_url_changed',
			static function ( array $post_ids, bool $is_global, int $id ) use ( &$changed ) {
				$changed[ $id ] = array( $post_ids, $is_global );
			},
			10,
			3
		);
		foreach ( array( 1, 2, 3 ) as $number ) {
			Content_Files::get_instance()->url_changed( absint( $this->get_entry( 'https://a.example/' . $number . '.jpg' )['id'] ) );
		}
		$changed = array_values( $changed );
		$this->assertSame( array( array( $first, $second ), false ), $changed[0] );
		$this->assertTrue( $changed[1][1] );
		$this->assertSame( array( array(), true ), $changed[2] );
	}

	/**
	 * Test the hint in the dashboard and the check in the Site Health.
	 *
	 * @return void
	 */
	public function test_dashboard_and_site_health(): void {
		if ( ! Content_DataView::get_instance()->is_usable() ) {
			$this->markTestSkipped( 'The overview requires WordPress 7.0.' );
		}
		self::factory()->post->create( array( 'post_content' => '<img src="https://a.example/1.jpg"><img src="https://a.example/2.jpg">' ) );
		$this->scan_contents();
		$problems = Content_Files::get_instance()->add_dashboard_problem( array() );
		$this->assertCount( 1, $problems );
		$this->assertStringStartsWith( '2 files', $problems[0]['text'] );
		$this->assertSame( Content_DataView::get_instance()->get_url(), $problems[0]['url'] );
		$this->assertSame( array( Content_Files::get_instance(), 'check_health' ), Content_Files::get_instance()->add_site_health_endpoint( array() )[0]['callback'] );

		// ignored files are not counted.
		foreach ( array( 1, 2 ) as $number ) {
			Content_Files::get_instance()->run_action( absint( $this->get_entry( 'https://a.example/' . $number . '.jpg' )['id'] ), Content_Files::ACTION_IGNORE );
		}
		$this->assertSame( array(), Content_Files::get_instance()->add_dashboard_problem( array() ) );
		$this->assertSame( 'good', Content_Files::get_instance()->check_health()['status'] );

		// users without permission do not get the hint.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( array(), Content_Files::get_instance()->add_dashboard_problem( array() ) );
		$this->assertSame( '', Content_Files::get_instance()->check_health()['actions'] );
	}
}
