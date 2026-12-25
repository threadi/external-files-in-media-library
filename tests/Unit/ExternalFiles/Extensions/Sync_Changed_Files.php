<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Sync_Changed_Files.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles\Extensions;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Sync_Changed_Files as Extension;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Sync_Preview;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\Plugin\Dashboard;
use ExternalFilesInMediaLibrary\Services\Local;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\SynchronizationTrait;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Sync_Changed_Files.
 */
class Sync_Changed_Files extends externalFilesTests {
	use SynchronizationTrait;

	/**
	 * The path of the external source.
	 *
	 * @var string
	 */
	private string $path = '';

	/**
	 * The ID of the external source.
	 *
	 * @var int
	 */
	private int $term_id = 0;

	/**
	 * Prepare an already synchronized external source.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->enable_synchronization();
		update_option( 'eml_sync_extensions', array( 'sync_changed_files' ) );
		Extension::get_instance()->init();
		add_filter(
			'efml_directory_listing_objects',
			static function (): array {
				return array( Local::get_instance() );
			},
			200
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->path = trailingslashit( (string) realpath( get_temp_dir() ) ) . 'efml-changed-' . uniqid() . '/';
		mkdir( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		$this->add_image( 'keep.jpg', 400, 300, DAY_IN_SECONDS );
		$this->add_image( 'change.jpg', 400, 300, DAY_IN_SECONDS );
		$this->add_image( 'remove.jpg', 400, 300, DAY_IN_SECONDS );
		$this->term_id = Taxonomy::get_instance()->add( 'local', 'file://' . $this->path, array( 'path' => array( 'value' => $this->path ) ) );
		$this->sync();
	}

	/**
	 * Remove the files.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		array_map( 'unlink', (array) glob( $this->path . '*' ) );
		rmdir( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		parent::tear_down();
	}

	/**
	 * Add an image to the external source.
	 *
	 * @param string $name   The name.
	 * @param int    $width  The width.
	 * @param int    $height The height.
	 * @param int    $age    The age of the file in seconds.
	 *
	 * @return void
	 */
	private function add_image( string $name, int $width, int $height, int $age ): void {
		$image = imagecreatetruecolor( $width, $height );
		imagejpeg( $image, $this->path . $name );
		touch( $this->path . $name, time() - $age ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch
		clearstatcache();
	}

	/**
	 * Change the external source: 1 new, 1 changed, 1 removed and 1 unchanged file.
	 *
	 * @return void
	 */
	private function change_source(): void {
		$this->add_image( 'new.jpg', 400, 300, HOUR_IN_SECONDS );
		$this->add_image( 'change.jpg', 800, 300, HOUR_IN_SECONDS );
		unlink( $this->path . 'remove.jpg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
	}

	/**
	 * Run an automatic synchronization.
	 *
	 * @return void
	 */
	private function sync(): void {
		$this->run_sync( 'cron', 'file://' . $this->path, $this->term_id );
	}

	/**
	 * Return the ID of the file with the given name.
	 *
	 * @param string $name The name.
	 *
	 * @return int
	 */
	private function get_id( string $name ): int {
		$file = Files::get_instance()->get_file_by_url( 'file://' . $this->path . $name );
		return $file ? $file->get_id() : 0;
	}

	/**
	 * Return the width of the local file and in the metadata.
	 *
	 * @param string $name The name.
	 *
	 * @return array<int,int>
	 */
	private function get_widths( string $name ): array {
		clearstatcache();
		$attachment_id = $this->get_id( $name );
		return array( (int) getimagesize( (string) get_attached_file( $attachment_id, true ) )[0], (int) wp_get_attachment_metadata( $attachment_id, true )['width'] );
	}

	/**
	 * Return the number of log entries about kept files.
	 *
	 * @return int
	 */
	private function count_log_entries(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE `log` LIKE %s', $wpdb->prefix . 'eml_logs', '%has been changed on its external source.%' ) );
	}

	/**
	 * Call an AJAX handler for the external source.
	 *
	 * @param callable            $handler The handler.
	 * @param array<string,mixed> $data    Additional data.
	 *
	 * @return array<string,mixed>
	 */
	private function request( callable $handler, array $data = array() ): array {
		$result = @$this->call_ajax( // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$handler,
			array_merge(
				array(
					'nonce'  => wp_create_nonce( 'efml-sync-nonce' ),
					'method' => 'local',
					'term'   => $this->term_id,
				),
				$data
			)
		);
		$this->assertIsArray( $result['json'], 'Unexpected answer: ' . $result['output'] );
		return $result['json'];
	}

	/**
	 * Return the dialog with the preview.
	 *
	 * @return array<string,mixed>
	 */
	private function get_preview(): array {
		return $this->request( array( Sync_Preview::get_instance(), 'send_preview' ) )['data']['dialog']['detail'];
	}

	/**
	 * Data provider: the settings with the expected result.
	 *
	 * @return array<string,array<int,mixed>>
	 */
	public function provide_settings(): array {
		return array(
			'overwrite' => array( Extension::OVERWRITE, 800, 0 ),
			'keep'      => array( Extension::KEEP, 400, 0 ),
			'log'       => array( Extension::LOG, 400, 1 ),
			'confirm'   => array( Extension::CONFIRM, 400, 1 ),
		);
	}

	/**
	 * Only changed files are affected by the setting, each change is logged once.
	 *
	 * @dataProvider provide_settings
	 *
	 * @param string $setting The setting.
	 * @param int    $width   The expected width of the changed file.
	 * @param int    $logs    The expected number of log entries.
	 *
	 * @return void
	 */
	public function test_automatic_synchronization( string $setting, int $width, int $logs ): void {
		update_option( Extension::SETTING, $setting );
		$attachment_id = $this->get_id( 'change.jpg' );
		$this->change_source();
		$this->sync();
		$this->sync();

		$this->assertSame( $attachment_id, $this->get_id( 'change.jpg' ) );
		$this->assertSame( array( $width, $width ), $this->get_widths( 'change.jpg' ) );
		$this->assertSame( array( 400, 400 ), $this->get_widths( 'keep.jpg' ) );
		$this->assertGreaterThan( 0, $this->get_id( 'new.jpg' ) );
		$this->assertSame( 0, $this->get_id( 'remove.jpg' ) );
		$this->assertSame( $logs, $this->count_log_entries() );

		// a further change is logged again.
		$this->add_image( 'change.jpg', 900, 300, MINUTE_IN_SECONDS );
		$this->sync();
		$this->assertSame( 2 * $logs, $this->count_log_entries() );

		// the change is made, as soon as changed files are overwritten again.
		update_option( Extension::SETTING, Extension::OVERWRITE );
		$this->sync();
		$this->assertSame( array( 900, 900 ), $this->get_widths( 'change.jpg' ) );
		$this->assertSame( '', get_post_meta( $attachment_id, Extension::CHANGE_META, true ) );
	}

	/**
	 * The setting is also used, if all files are synchronized in one request.
	 *
	 * @return void
	 */
	public function test_without_background(): void {
		update_option( 'eml_sync_without_background', 1 );
		update_option( Extension::SETTING, Extension::KEEP );
		$this->change_source();
		add_filter( 'efml_import_run_time_limit', '__return_zero' );
		$this->sync();
		$this->assertSame( array( 400, 400 ), $this->get_widths( 'change.jpg' ) );
		$this->assertGreaterThan( 0, $this->get_id( 'new.jpg' ) );
		$this->assertSame( 0, $this->get_id( 'remove.jpg' ) );
	}

	/**
	 * The setting of the external source wins, both are ignored without the extension.
	 *
	 * @return void
	 */
	public function test_order_of_settings(): void {
		$extension = Extension::get_instance();
		$this->assertSame( Extension::OVERWRITE, $extension->get_behavior( $this->term_id ) );
		update_option( Extension::SETTING, Extension::KEEP );
		$this->assertSame( Extension::KEEP, $extension->get_behavior( $this->term_id ) );

		// the field in the configuration of the external source.
		$form = apply_filters( 'efml_sync_configure_form', '', $this->term_id );
		$this->assertStringContainsString( 'id="sync_changed_files"', $form );
		$this->assertStringContainsString( 'Default (Keep existing file)', $form );

		// save it.
		do_action( 'efml_sync_save_config', array( 'sync_changed_files' => Extension::LOG ), $this->term_id );
		$this->assertSame( Extension::LOG, $extension->get_behavior( $this->term_id ) );
		$this->assertStringContainsString( "<option value=\"log\" selected='selected'>", apply_filters( 'efml_sync_configure_form', '', $this->term_id ) );

		// other forms do not change it, the default removes it.
		do_action( 'efml_sync_save_config', array( 'interval' => 'daily' ), $this->term_id );
		$this->assertSame( Extension::LOG, $extension->get_term_setting( $this->term_id ) );
		do_action( 'efml_sync_save_config', array( 'sync_changed_files' => '' ), $this->term_id );
		$this->assertSame( Extension::KEEP, $extension->get_behavior( $this->term_id ) );

		// without the extension.
		update_option( 'eml_sync_extensions', array() );
		$this->assertSame( Extension::OVERWRITE, $extension->get_behavior( $this->term_id ) );
	}

	/**
	 * The preview uses the setting as preset, but the choice of the user wins.
	 *
	 * @return void
	 */
	public function test_preview_with_kept_files(): void {
		update_option( Extension::SETTING, Extension::KEEP );
		$this->change_source();
		$this->sync();
		$dialog = $this->get_preview();
		$this->assertStringContainsString( 'value="update">', implode( '', $dialog['texts'] ) );
		$this->assertStringContainsString( 'only updated, if you choose this here', implode( '', $dialog['texts'] ) );

		$this->request( array( Synchronization::get_instance(), 'sync_via_ajax' ), array( 'changes' => array( 'update' ) ) );
		$this->assertSame( array( 800, 800 ), $this->get_widths( 'change.jpg' ) );
	}

	/**
	 * Changes are shown in the dashboard, until they are confirmed in the preview, which is also used if it is disabled.
	 *
	 * @return void
	 */
	public function test_confirmation(): void {
		update_term_meta( $this->term_id, Extension::SETTING, Extension::CONFIRM );
		update_term_meta( $this->term_id, 'sync', 1 );
		update_option( Sync_Preview::OPTION, 0 );
		update_user_meta( get_current_user_id(), Sync_Preview::USER_META, 1 );
		$this->change_source();
		$this->sync();
		$this->assertSame( 1, Extension::get_instance()->count_unconfirmed( $this->term_id ) );

		// the widget tells about it.
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		set_current_screen( 'dashboard' );
		Dashboard::get_instance()->add_widget();
		ob_start();
		Dashboard::get_instance()->render();
		$this->assertStringContainsString( 'must be confirmed', (string) ob_get_clean() );
		set_current_screen( 'front' );

		// the preview is used.
		$this->assertSame( 'efml_sync_load_preview', Synchronization::get_instance()->get_sync_now_dialog( Local::get_instance(), $this->term_id )['callback'] ?? '' );
		$dialog = $this->get_preview();
		$this->assertStringContainsString( "value=\"update\" checked='checked'>", implode( '', $dialog['texts'] ) );
		$this->assertNotContains( 'Disable preview', array_column( $dialog['buttons'], 'text' ) );

		// confirm it.
		$this->request( array( Synchronization::get_instance(), 'sync_via_ajax' ), array( 'changes' => array( 'update' ) ) );
		$this->assertSame( array( 800, 800 ), $this->get_widths( 'change.jpg' ) );
		$this->assertSame( 0, Extension::get_instance()->count_unconfirmed( $this->term_id ) );

		// users, who are not allowed to see the preview, could not confirm changes.
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		get_userdata( $user_id )->add_cap( 'efml_cap_tools_sync' );
		wp_set_current_user( $user_id );
		$this->assertStringContainsString( 'must be confirmed by a user', implode( '', Synchronization::get_instance()->get_sync_now_dialog( Local::get_instance(), $this->term_id )['texts'] ) );
	}

	/**
	 * A changed file keeps its name, former sizes are deleted together with the file.
	 *
	 * @return void
	 */
	public function test_replaced_local_file(): void {
		$attachment_id = $this->get_id( 'change.jpg' );
		$file          = (string) get_attached_file( $attachment_id, true );
		$former_size   = dirname( $file ) . '/' . wp_get_attachment_metadata( $attachment_id, true )['sizes']['medium']['file'];
		$this->assertFileExists( $former_size );
		$this->change_source();
		$this->sync();

		$this->assertSame( $file, get_attached_file( $attachment_id, true ) );
		$this->assertFileEquals( $this->path . 'change.jpg', $file );
		$new_size = dirname( $file ) . '/' . wp_get_attachment_metadata( $attachment_id, true )['sizes']['medium']['file'];
		$this->assertNotSame( $former_size, $new_size );
		$this->assertFileExists( $new_size );
		$this->assertFileExists( $former_size );

		// the file is deleted on the external source.
		unlink( $this->path . 'change.jpg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		$this->sync();
		$this->assertFileDoesNotExist( $file );
		$this->assertFileDoesNotExist( $new_size );
		$this->assertFileDoesNotExist( $former_size );
	}

	/**
	 * A large image, which WordPress scales, is replaced by a small one and vice versa.
	 *
	 * @return void
	 */
	public function test_replaced_scaled_image(): void {
		$this->add_image( 'change.jpg', 3000, 300, HOUR_IN_SECONDS );
		$this->sync();
		$attachment_id = $this->get_id( 'change.jpg' );
		$this->assertStringEndsWith( '-scaled.jpg', (string) get_attached_file( $attachment_id, true ) );

		$this->add_image( 'change.jpg', 500, 300, MINUTE_IN_SECONDS );
		$this->sync();
		$this->assertStringEndsNotWith( '-scaled.jpg', (string) get_attached_file( $attachment_id, true ) );
		$this->assertSame( array( 500, 500 ), $this->get_widths( 'change.jpg' ) );
	}

	/**
	 * A file, which has only been changed on this website, is not overwritten.
	 *
	 * @return void
	 */
	public function test_locally_changed_file_is_kept(): void {
		$file = (string) get_attached_file( $this->get_id( 'keep.jpg' ), true );
		file_put_contents( $file, 'optimized' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->sync();
		$this->assertStringEqualsFile( $file, 'optimized' );

		// also not without hash, like after an update from a former version.
		delete_post_meta( $this->get_id( 'keep.jpg' ), Synchronization::HASH_META );
		$this->sync();
		$this->assertStringEqualsFile( $file, 'optimized' );
	}

	/**
	 * A changed file with a wrong content does not replace the existing one.
	 *
	 * @return void
	 */
	public function test_invalid_file_is_not_used(): void {
		file_put_contents( $this->path . 'change.jpg', '<?php echo 1;' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->sync();
		$this->assertSame( array( 400, 400 ), $this->get_widths( 'change.jpg' ) );
	}
}
