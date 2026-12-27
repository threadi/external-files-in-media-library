<?php
/**
 * Tests for the dialogs to import files and to configure the export and the synchronization of external sources.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\ExportDialog;
use ExternalFilesInMediaLibrary\ExternalFiles\ImportDialog;
use ExternalFilesInMediaLibrary\ExternalFiles\SynchronizationDialog;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\LocalExportTrait;
use WP_Error;

/**
 * Object to test the dialogs.
 */
class Dialogs extends externalFilesTests {
	use LocalExportTrait;

	/**
	 * The HTTP state of the public URL of the export (0 for an error).
	 *
	 * @var int
	 */
	private int $url_state = 200;

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		\ExternalFilesInMediaLibrary\Services\Services::get_instance()->init();
		if ( false === has_filter( 'efml_add_dialog', array( ImportDialog::get_instance(), 'add_textarea' ) ) ) {
			ImportDialog::get_instance()->init();
		}
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_http_mock( array( $this, 'answer_request' ) );
		$this->disable_local_export();
		unset( $_SERVER['HTTPS'] );
		parent::tear_down();
	}

	/**
	 * Answer the requests to the public URL of the export.
	 *
	 * @param mixed               $response The response.
	 * @param array<string,mixed> $args     The arguments.
	 * @param string              $url      The URL.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public function answer_request( mixed $response, array $args, string $url ): array|WP_Error {
		return 0 === $this->url_state ? new WP_Error( 'http', 'Not reachable' ) : self::get_http_response( $url, $this->url_state );
	}

	/**
	 * Request a dialog and return it.
	 *
	 * @param callable            $handler The handler.
	 * @param string              $nonce   The action of the nonce.
	 * @param array<string,mixed> $request The request.
	 *
	 * @return array<string,mixed>
	 */
	private function get_dialog( callable $handler, string $nonce, array $request = array() ): array {
		$request['nonce'] = wp_create_nonce( $nonce );
		return (array) ( $this->call_ajax( $handler, $request )['json']['detail'] ?? array() );
	}

	/**
	 * Return the import dialog.
	 *
	 * @param array<string,mixed> $settings The settings.
	 *
	 * @return array<string,mixed>
	 */
	private function get_import_dialog( array $settings = array() ): array {
		return $this->get_dialog( array( ImportDialog::get_instance(), 'get_import_dialog' ), 'efml-import-dialog-nonce', array( 'settings' => $settings ) );
	}

	/**
	 * The import dialog to enter URLs.
	 *
	 * @return void
	 */
	public function test_import_dialog(): void {
		$dialog = $this->get_import_dialog();
		$texts  = implode( '', $dialog['texts'] );
		$this->assertStringContainsString( '<textarea id="urls"', $texts );
		$this->assertStringContainsString( 'name="privacy_hint"', $texts );
		$this->assertStringNotContainsString( 'name="hide_dialog"', $texts );
		$this->assertSame( 'efml_process_import_dialog();', $dialog['buttons'][0]['action'] );
		$this->assertContains( 'settings', array_column( $dialog['buttons'], 'className' ) );

		// credentials could only be entered with SSL.
		$this->assertStringNotContainsString( 'type="password"', $texts );
		$_SERVER['HTTPS'] = 'on';
		$this->assertStringContainsString( 'type="password"', implode( '', $this->get_import_dialog()['texts'] ) );
		$this->assertStringNotContainsString( 'type="password"', implode( '', $this->get_import_dialog( array( 'no_credentials' => '1' ) )['texts'] ) );

		// the hint for copyrights could be hidden by each user.
		update_user_meta( get_current_user_id(), 'efml_no_privacy_hint', 1 );
		$this->assertStringNotContainsString( 'name="privacy_hint"', implode( '', $this->get_import_dialog()['texts'] ) );
	}

	/**
	 * The import dialog of an external source with given values.
	 *
	 * @return void
	 */
	public function test_import_dialog_of_service(): void {
		$settings = array(
			'service' => 'ftp',
			'urls'    => 'ftp://example.com/a"b.jpg',
			'term'    => '5',
			'fields'  => array( 'login' => array( 'value' => 'my"login' ) ),
		);
		$dialog = $this->get_import_dialog( $settings );
		$texts  = implode( '', $dialog['texts'] );
		$this->assertStringNotContainsString( '<textarea', $texts );
		$this->assertStringContainsString( 'name="term" value="5"', $texts );
		$this->assertStringContainsString( 'name="use_credentials" value="1"', $texts );
		$this->assertStringContainsString( 'a&quot;b.jpg', $texts );
		$this->assertStringNotContainsString( 'a"b.jpg', $texts );
		$this->assertStringContainsString( 'name="hide_dialog"', $texts );
		$this->assertSame( 'Add this external file by its URL', $dialog['title'] );
		$this->assertSame( 'Add external files by their URLs', $this->get_import_dialog( array( 'service' => 'ftp', 'urls' => 'ftp://example.com/photos/' ) )['title'] );

		// users, who hide the dialog, get only the hidden fields to start the import.
		$this->call_ajax( array( ImportDialog::get_instance(), 'save_hide_dialog_option' ), array( 'hide_dialog' => '0' ) );
		$this->assertSame( '', get_user_meta( get_current_user_id(), 'efml_hide_dialog', true ) );
		$this->call_ajax( array( ImportDialog::get_instance(), 'save_hide_dialog_option' ), array( 'hide_dialog' => '1' ) );
		$dialog = $this->get_import_dialog( $settings );
		$this->assertStringContainsString( 'efml-import-dialog-process-now', $dialog['className'] );
		$this->assertSame( array(), $dialog['buttons'] );
		foreach ( $dialog['texts'] as $text ) {
			$this->assertStringStartsWith( '<input type="hidden"', $text );
		}
		$this->assertStringContainsString( 'name="urls"', implode( '', $dialog['texts'] ) );
	}

	/**
	 * Without permission there is no dialog and others do not get the link to the settings.
	 *
	 * @return void
	 */
	public function test_import_dialog_permissions(): void {
		$author = self::factory()->user->create_and_get( array( 'role' => 'author' ) );
		$author->add_cap( EFML_CAP_NAME, false );
		wp_set_current_user( $author->ID );
		$this->assertSame( array(), $this->get_import_dialog() );
		$author->add_cap( EFML_CAP_NAME );
		wp_set_current_user( 0 );
		wp_set_current_user( $author->ID );
		$dialog = $this->get_import_dialog();
		$this->assertNotEmpty( $dialog );
		$this->assertNotContains( 'settings', array_column( $dialog['buttons'], 'className' ) );
		$this->assertSame( array( 'detail' => array() ), ImportDialog::get_instance()->add_log_button( array( 'detail' => array() ) ) );
	}

	/**
	 * The form without JavaScript contains the fields and only allowed HTML code.
	 *
	 * @return void
	 */
	public function test_form(): void {
		$add_script = static function ( array $dialog ): array {
			$dialog['texts'][] = '<script>alert(1)</script><input type="text" name="custom" onclick="alert(1)"><input type="checkbox" name="preselected" checked="checked">';
			return $dialog;
		};
		add_filter( 'efml_add_dialog', $add_script );
		ob_start();
		ImportDialog::get_instance()->get_form();
		$form = (string) ob_get_clean();
		remove_filter( 'efml_add_dialog', $add_script );
		$this->assertStringContainsString( 'name="action" value="eml_add_external_urls"', $form );
		$this->assertStringContainsString( 'name="urls" placeholder=', $form );
		$this->assertStringContainsString( 'name="custom"', $form );
		$this->assertStringNotContainsString( '<script', $form );
		$this->assertStringNotContainsString( 'onclick', $form );
		$this->assertMatchesRegularExpression( '#<input(?=[^>]*name="preselected")[^>]*checked#', $form );
	}

	/**
	 * The options in the profile of users.
	 *
	 * @return void
	 */
	public function test_user_settings(): void {
		$user = wp_get_current_user();
		$form = static function () use ( $user ): string {
			ob_start();
			ImportDialog::get_instance()->add_user_settings( $user );
			return (string) ob_get_clean();
		};
		$save = fn( array $post ) => $this->call_request( static fn() => ImportDialog::get_instance()->save_user_settings( $user->ID ), array(), $post );

		// not allowed.
		update_option( 'eml_user_settings', 0 );
		$this->assertSame( '', $form() );
		$save( array( 'efml_hide_dialog' => '1' ) );
		$this->assertSame( '', get_user_meta( $user->ID, 'efml_hide_dialog', true ) );
		update_option( 'eml_user_settings', 1 );
		update_option( 'eml_user_settings_allowed_roles', array( 'editor' ) );
		$this->assertSame( '', $form() );

		// allowed.
		update_option( 'eml_user_settings_allowed_roles', array( 'administrator' ) );
		$this->assertStringContainsString( 'name="efml_hide_dialog" value="1">', $form() );
		$save( array( 'efml_hide_dialog' => '1' ) );
		$this->assertSame( 1, absint( get_user_meta( $user->ID, 'efml_hide_dialog', true ) ) );
		$this->assertStringContainsString( 'name="efml_hide_dialog" value="1" checked="checked">', $form() );
		$save( array() );
		$this->assertSame( 0, absint( get_user_meta( $user->ID, 'efml_hide_dialog', true ) ) );
	}

	/**
	 * The dialogs for the export and the synchronization deny missing, unknown and foreign external sources.
	 *
	 * @return void
	 */
	public function test_denied_sources(): void {
		$dialogs = array(
			array( array( ExportDialog::get_instance(), 'get_dialog' ), 'efml-export-config-nonce' ),
			array( array( ExportDialog::get_instance(), 'save_via_ajax' ), 'efml-export-save-config-nonce' ),
			array( array( SynchronizationDialog::get_instance(), 'get_dialog' ), 'efml-sync-config-nonce' ),
		);
		$term_id = $this->add_local_export_source();
		update_term_meta( $term_id, 'user_id', get_current_user_id() );
		$editor = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		foreach ( array( 'efml_cap_tools_export', 'efml_cap_tools_sync', 'manage_categories', \easyDirectoryListingForWordPress\Init::get_instance()->get_capabilities()['manage_terms'] ) as $cap ) {
			$editor->add_cap( $cap );
		}
		update_option( 'eml_show_all_external_sources', 0 );
		foreach ( $dialogs as list( $handler, $nonce ) ) {
			foreach ( array( 0, 999999 ) as $id ) {
				$this->assertStringContainsString( 'No target specified', implode( '', $this->get_dialog( $handler, $nonce, array( 'term_id' => (string) $id ) )['texts'] ) );
			}
			$admin_id = get_current_user_id();
			wp_set_current_user( $editor->ID );
			$this->assertStringContainsString( 'No target specified', implode( '', $this->get_dialog( $handler, $nonce, array( 'term_id' => (string) $term_id, 'enable' => '1' ) )['texts'] ) );

			// without any permission.
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			$this->assertStringNotContainsString( '<input', implode( '', $this->get_dialog( $handler, $nonce, array( 'term_id' => (string) $term_id ) )['texts'] ?? array() ) );
			wp_set_current_user( $admin_id );
		}
		$this->assertSame( '', get_term_meta( $term_id, 'efml_export', true ) );
	}

	/**
	 * Services without export are named.
	 *
	 * @return void
	 */
	public function test_service_without_export(): void {
		$term_id = Taxonomy::get_instance()->add( 'youtube', 'https://www.youtube.com/@example', array() );
		foreach ( array( 'get_dialog' => 'efml-export-config-nonce', 'save_via_ajax' => 'efml-export-save-config-nonce' ) as $method => $nonce ) {
			$this->assertStringContainsString( 'is not supported', implode( '', $this->get_dialog( array( ExportDialog::get_instance(), $method ), $nonce, array( 'term_id' => (string) $term_id ) )['texts'] ) );
		}

		// an unknown service.
		update_term_meta( $term_id, 'type', 'unknown' );
		foreach ( array( array( ExportDialog::get_instance(), 'get_dialog', 'efml-export-config-nonce' ), array( ExportDialog::get_instance(), 'save_via_ajax', 'efml-export-save-config-nonce' ), array( SynchronizationDialog::get_instance(), 'get_dialog', 'efml-sync-config-nonce' ) ) as list( $object, $method, $nonce ) ) {
			$this->assertStringContainsString( 'is not supported', implode( '', $this->get_dialog( array( $object, $method ), $nonce, array( 'term_id' => (string) $term_id ) )['texts'] ) );
		}
	}

	/**
	 * The export is configured via its dialog, which shows the saved values.
	 *
	 * @return void
	 */
	public function test_export_dialog(): void {
		$this->replace_http_mock( array( $this, 'answer_request' ) );
		$term_id = $this->add_local_export_source();
		$other   = Taxonomy::get_instance()->add( 'local', 'file:///other/', array() );
		\ExternalFilesInMediaLibrary\ExternalFiles\Export::get_instance()->set_state_for_term( $other, 1 );
		update_option( 'eml_export_main_source', $other );
		$form = fn(): string => implode( '', $this->get_dialog( array( ExportDialog::get_instance(), 'get_dialog' ), 'efml-export-config-nonce', array( 'term_id' => (string) $term_id ) )['texts'] );
		$save = fn( array $values ): string => (string) $this->get_dialog( array( ExportDialog::get_instance(), 'save_via_ajax' ), 'efml-export-save-config-nonce', $values + array( 'term_id' => (string) $term_id ) )['title'];
		$this->assertStringNotContainsString( 'checked', $form() );

		// a URL, which could not be used, does not enable the export.
		foreach ( array( '' => 200, 'text' => 200, 'https://example.com/error/' => 0, 'https://example.com/broken/' => 500 ) as $url => $state ) {
			$this->url_state = $state;
			$this->assertSame( 'Configuration could not be saved', $save( array( 'enable' => '1', 'url' => (string) $url ) ), (string) $url );
		}
		$this->assertStringNotContainsString( 'checked', $form() );
		$this->assertSame( '', get_term_meta( $term_id, 'efml_export_url', true ) );

		// enable it (many servers answer with 403 for directories).
		$this->url_state = 403;
		$this->assertSame( 'Configuration saved', $save( array( 'enable' => '1', 'url' => 'https://example.com/files/' ) ) );
		$this->assertStringContainsString( 'id="enable" value="1" checked="checked"', $form() );
		$this->assertStringContainsString( 'value="https://example.com/files/"', $form() );
		$this->assertSame( $other, absint( get_option( 'eml_export_main_source' ) ) );

		// use it as main external source.
		$save( array( 'enable' => '1', 'main_export' => '1', 'url' => 'https://example.com/files/' ) );
		$this->assertSame( $term_id, absint( get_option( 'eml_export_main_source' ) ) );
		$this->assertStringContainsString( 'id="main_export" value="1" checked="checked"', $form() );

		// disable it.
		$save( array( 'enable' => '0', 'url' => 'https://example.com/files/' ) );
		$this->assertStringNotContainsString( 'id="enable" value="1" checked', $form() );
	}

	/**
	 * Only services, which support it, offer to prevent the direct access.
	 *
	 * @return void
	 */
	public function test_export_dialog_with_private_files(): void {
		$term_id = Taxonomy::get_instance()->add( \ExternalFilesInMediaLibrary\Services\DropBox::get_instance()->get_name(), 'DropBox/Photos/', array() );
		$form    = fn(): string => implode( '', $this->get_dialog( array( ExportDialog::get_instance(), 'get_dialog' ), 'efml-export-config-nonce', array( 'term_id' => (string) $term_id ) )['texts'] );
		$save    = fn( string $value ): array => $this->get_dialog( array( ExportDialog::get_instance(), 'save_via_ajax' ), 'efml-export-save-config-nonce', array( 'term_id' => (string) $term_id, 'enable' => '1', 'private' => $value ) );
		$this->assertStringContainsString( 'name="private" id="private" value="1">', $form() );
		$this->assertStringNotContainsString( 'name="url"', $form() );
		$save( '1' );
		$this->assertStringContainsString( 'name="private" id="private" value="1" checked="checked">', $form() );
		$save( '0' );
		$this->assertSame( '', get_term_meta( $term_id, 'efml_export_private', true ) );
	}

	/**
	 * The dialog for the synchronization shows the saved values of the external source.
	 *
	 * @return void
	 */
	public function test_synchronization_dialog(): void {
		$term_id = Taxonomy::get_instance()->add( \ExternalFilesInMediaLibrary\Services\DropBox::get_instance()->get_name(), 'DropBox/Photos/', array() );
		$form    = function () use ( &$term_id ): string {
			return implode( '', $this->get_dialog( array( SynchronizationDialog::get_instance(), 'get_dialog' ), 'efml-sync-config-nonce', array( 'term_id' => (string) $term_id ) )['texts'] );
		};
		$html    = $form();
		$this->assertStringContainsString( 'name="sync" id="sync" value="1">', $html );
		$this->assertStringContainsString( 'id="term_id" value="' . $term_id . '"', $html );
		$this->assertStringContainsString( 'id="privacy"', $html );
		$this->assertStringNotContainsString( 'eml_disable_check', $html );
		$this->assertMatchesRegularExpression( '#<option value="' . preg_quote( (string) get_option( 'eml_sync_interval' ), '#' ) . '" selected>#', $html );

		// with own values.
		preg_match_all( '#<option value="([^"]+)">#', $html, $matches );
		$interval = $matches[1][0];
		update_term_meta( $term_id, 'sync', 1 );
		update_term_meta( $term_id, 'interval', $interval );
		update_user_meta( get_current_user_id(), 'efml_no_privacy_hint', 1 );
		$html = $form();
		$this->assertStringContainsString( 'id="sync" value="1" checked="checked"', $html );
		$this->assertStringContainsString( '<option value="' . $interval . '" selected>', $html );
		$this->assertSame( 1, substr_count( $html, ' selected>' ) );
		$this->assertStringNotContainsString( 'id="privacy"', $html );

		// local directories do not support it.
		$term_id = $this->add_local_export_source();
		$this->assertStringNotContainsString( 'id="sync"', $form() );
	}
}
