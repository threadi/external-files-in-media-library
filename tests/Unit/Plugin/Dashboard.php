<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\Plugin\Dashboard.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\ExternalFiles\Tables;
use ExternalFilesInMediaLibrary\Plugin\Statistics;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\LocalExportTrait;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\Plugin\Dashboard.
 */
class Dashboard extends externalFilesTests {
	use LocalExportTrait;

	/**
	 * Prepare the test environment for each test: the dashboard for an administrator.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
		$GLOBALS['wp_meta_boxes'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		Statistics::get_instance()->clear_sizes_per_service_cache();
		update_option( 'eml_export', 0 );
		update_option( 'eml_sync', 0 );
		add_filter( 'efml_is_website_copy', '__return_false' );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->disable_local_export();
		Statistics::get_instance()->clear_sizes_per_service_cache();
		remove_filter( 'efml_is_website_copy', '__return_false' );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Return the output of the widget (empty, if it is not shown).
	 *
	 * @return string
	 */
	private function get_widget(): string {
		$GLOBALS['wp_meta_boxes'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		\ExternalFilesInMediaLibrary\Plugin\Dashboard::get_instance()->add_widget();

		// bail if it has not been added.
		if ( ! str_contains( (string) wp_json_encode( $GLOBALS['wp_meta_boxes'] ), \ExternalFilesInMediaLibrary\Plugin\Dashboard::WIDGET_ID ) ) {
			return '';
		}

		ob_start();
		\ExternalFilesInMediaLibrary\Plugin\Dashboard::get_instance()->render();
		return (string) ob_get_clean();
	}

	/**
	 * Add an attachment with the given post meta.
	 *
	 * @param array<string,mixed> $meta The post meta.
	 *
	 * @return int
	 */
	private function add_attachment( array $meta ): int {
		$attachment_id = self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $attachment_id, $key, $value );
		}
		return $attachment_id;
	}

	/**
	 * Test if the widget is registered.
	 *
	 * @return void
	 */
	public function test_init(): void {
		\ExternalFilesInMediaLibrary\Plugin\Dashboard::get_instance()->init();
		$this->assertNotFalse( has_action( 'wp_dashboard_setup', array( \ExternalFilesInMediaLibrary\Plugin\Dashboard::get_instance(), 'add_widget' ) ) );
	}

	/**
	 * Test if a fresh installation shows only the quickstart, and only to users, which could use it.
	 *
	 * @return void
	 */
	public function test_fresh_installation(): void {
		$output = $this->get_widget();
		$this->assertStringContainsString( 'Open quickstart', $output );
		$this->assertStringNotContainsString( 'efml-dashboard-footer', $output );

		// an author, who is allowed to import files, could not use the quickstart.
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		get_userdata( $user_id )->add_cap( EFML_CAP_NAME );
		wp_set_current_user( $user_id );
		$this->assertSame( '', $this->get_widget() );
	}

	/**
	 * Test if the widget is not shown without the capability, even if the filter would allow it.
	 *
	 * @return void
	 */
	public function test_not_without_capability(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		add_filter( 'efml_show_dashboard_widget', '__return_true' );
		$output = $this->get_widget();
		remove_filter( 'efml_show_dashboard_widget', '__return_true' );
		$this->assertSame( '', $output );
	}

	/**
	 * Test if the widget is not shown, if external files exist, but neither export nor synchronization is used.
	 *
	 * @return void
	 */
	public function test_not_without_usage(): void {
		$this->add_attachment(
			array(
				EFML_POST_META_URL          => 'https://example.com/a.jpg',
				EFML_POST_META_AVAILABILITY => 1,
			)
		);
		$this->assertSame( '', $this->get_widget() );

		// but it could be forced.
		add_filter( 'efml_show_dashboard_widget', '__return_true' );
		$output = $this->get_widget();
		remove_filter( 'efml_show_dashboard_widget', '__return_true' );
		$this->assertStringContainsString( 'Everything is fine', $output );
	}

	/**
	 * Test the widget with enabled export: without problems and with files, which could not be exported or are not available.
	 *
	 * @return void
	 */
	public function test_problems(): void {
		$this->enable_local_export();
		$this->assertStringContainsString( 'Everything is fine', $this->get_widget() );

		// add files with problems.
		$failed_id      = $this->add_attachment( array( 'efml_export_failed' => time() ) );
		$unavailable_id = $this->add_attachment(
			array(
				EFML_POST_META_URL          => 'https://example.com/b.jpg',
				EFML_POST_META_AVAILABILITY => 0,
			)
		);
		$output         = $this->get_widget();
		$this->assertStringNotContainsString( 'Everything is fine', $output );
		$this->assertStringContainsString( '1 file could not be exported.', $output );
		$this->assertStringContainsString( '1 external file is not available', $output );

		// the links show exactly these files.
		foreach ( array(
			'export-failed' => $failed_id,
			'unavailable'   => $unavailable_id,
		) as $filter => $attachment_id ) {
			$this->assertStringContainsString( 'admin_filter_media_external_files=' . $filter, $output );
			$this->assertArrayHasKey( $filter, Tables::get_instance()->get_filter_options() );
			$query = new \WP_Query();
			$query->set( 'post_type', 'attachment' );
			$query->set( 'efml_media_filter', $filter );
			Tables::get_instance()->add_media_do_filter( $query );
			$ids = get_posts(
				array(
					'post_type'   => 'attachment',
					'post_status' => 'inherit',
					'numberposts' => -1,
					'fields'      => 'ids',
					'meta_query'  => $query->get( 'meta_query' ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				)
			);
			$this->assertSame( array( $attachment_id ), $ids );
		}

		// users, which could not edit the files of others, do not see these problems.
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		get_userdata( $user_id )->add_cap( EFML_CAP_NAME );
		wp_set_current_user( $user_id );
		$this->assertStringNotContainsString( 'could not be exported', $this->get_widget() );
	}

	/**
	 * Test if an external source for the export without active extension is shown as problem.
	 *
	 * @return void
	 */
	public function test_unusable_export_source(): void {
		$this->enable_local_export();
		update_term_meta( $this->export_term_id, 'type', 'not-installed' );
		$this->assertStringContainsString( 'New files in your media library are not exported at the moment.', $this->get_widget() );
	}

	/**
	 * Test if the synchronizations are only shown to users, which are allowed to use the external source.
	 *
	 * @return void
	 */
	public function test_synchronizations(): void {
		$this->add_local_export_source( 'efml-dashboard-' );
		update_option( 'eml_sync', 1 );
		update_term_meta( $this->export_term_id, 'sync', 1 );
		wp_update_term( $this->export_term_id, Taxonomy::get_instance()->get_name(), array( 'name' => 'My <b>source' ) );
		$this->assertContains( $this->export_term_id, array_map( 'absint', Synchronization::get_instance()->get_sync_terms() ) );
		$name = esc_html( get_term( $this->export_term_id )->name );

		// without a planned synchronization.
		wp_clear_scheduled_hook( 'eml_sync', array( 'term_id' => $this->export_term_id ) );
		$output = $this->get_widget();
		$this->assertStringContainsString( $name, $output );
		$this->assertStringContainsString( 'not planned', $output );

		// with a planned and a last one.
		wp_schedule_event( time() + 2 * HOUR_IN_SECONDS + 5, 'daily', 'eml_sync', array( 'term_id' => $this->export_term_id ) );
		$attachment_id = $this->add_attachment(
			array(
				EFML_POST_META_URL          => 'https://example.com/c.jpg',
				EFML_POST_META_AVAILABILITY => 1,
				'eml_synced_time'           => time() - 3 * HOUR_IN_SECONDS,
			)
		);
		wp_set_object_terms( $attachment_id, $this->export_term_id, Taxonomy::get_instance()->get_name() );
		$output = $this->get_widget();
		$this->assertStringContainsString( 'in 2 hours', $output );
		$this->assertStringContainsString( '3 hours ago', $output );

		// on a copy of the website they are paused.
		remove_filter( 'efml_is_website_copy', '__return_false' );
		add_filter( 'efml_is_website_copy', '__return_true' );
		$output = $this->get_widget();
		remove_filter( 'efml_is_website_copy', '__return_true' );
		add_filter( 'efml_is_website_copy', '__return_false' );
		$this->assertStringContainsString( 'paused', $output );
		$this->assertStringContainsString( 'This website is a copy', $output );
		$this->assertStringNotContainsString( 'Everything is fine', $output );

		// another user with the capabilities, but without access to this external source.
		update_option( 'eml_show_all_external_sources', 0 );
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		foreach ( array( EFML_CAP_NAME, 'efml_cap_tools_sync', 'efml_cap_local' ) as $capability ) {
			get_userdata( $user_id )->add_cap( $capability );
		}
		wp_set_current_user( $user_id );
		$this->assertSame( '', $this->get_widget() );

		// the same user as owner of the external source.
		add_term_meta( $this->export_term_id, 'user_id', $user_id );
		$this->assertStringContainsString( $name, $this->get_widget() );
	}

	/**
	 * Test the filter for the problems, incl. escaping and incomplete entries.
	 *
	 * @return void
	 */
	public function test_filter_for_problems(): void {
		$filter = static function (): array {
			return array(
				array( 'text' => 'My problem<script>alert(1)</script>' ),
				array( 'url' => 'https://example.com/' ),
				'invalid',
			);
		};
		add_filter( 'efml_dashboard_problems', $filter );
		$output = $this->get_widget();
		remove_filter( 'efml_dashboard_problems', $filter );
		$this->assertStringContainsString( 'My problem', $output );
		$this->assertStringNotContainsString( '<script>', $output );
		$this->assertSame( 1, substr_count( $output, 'efml-dashboard-problem' ) );
	}

	/**
	 * Test if the sizes are not calculated for many files, but the number is correct.
	 *
	 * @return void
	 */
	public function test_totals(): void {
		$this->add_attachment( array( EFML_POST_META_URL => 'https://example.com/d.jpg' ) );
		$this->add_attachment( array( EFML_POST_META_URL => 'https://example.com/e.jpg' ) );
		$this->assertSame(
			array(
				'count'         => 2,
				'external_size' => null,
			),
			Statistics::get_instance()->get_totals( 1 )
		);
		$this->assertFalse( get_transient( 'efml_statistics_totals' ) );
		$this->assertIsInt( Statistics::get_instance()->get_totals( 2 )['external_size'] );
	}

	/**
	 * Test if no external source is requested to show the widget.
	 *
	 * @return void
	 */
	public function test_no_requests(): void {
		$this->enable_local_export();
		$requests = 0;
		$filter   = static function ( $response ) use ( &$requests ) {
			++$requests;
			return $response;
		};
		add_filter( 'pre_http_request', $filter );
		$this->get_widget();
		remove_filter( 'pre_http_request', $filter );
		$this->assertSame( 0, $requests );
	}
}
