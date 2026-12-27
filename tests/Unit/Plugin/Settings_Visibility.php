<?php
/**
 * Tests for the parts of the settings, which are shown at first glance.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use easyDirectoryListingForWordPress\Taxonomy;
use easySettingsForWordPress\Section;
use easySettingsForWordPress\Setting;
use easySettingsForWordPress\Tab;
use ExternalFilesInMediaLibrary\ExternalFiles\File_Types;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use ExternalFilesInMediaLibrary\Services\Ftp;
use ExternalFilesInMediaLibrary\Services\Rest;
use ExternalFilesInMediaLibrary\Services\Services;
use ExternalFilesInMediaLibrary\Services\Zip;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to test the parts of the settings, which are shown at first glance.
 */
class Settings_Visibility extends externalFilesTests {
	/**
	 * The titles of the sections before the test.
	 *
	 * @var array<string,string>
	 */
	private array $titles = array();

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( $this->get_file_types_tab()->get_sections() as $section ) {
			$this->titles[ $section->get_name() ] = $section->get_title();
		}
		$this->reset_cache();
	}

	/**
	 * Cleanup after each test: the objects of the settings are used by all tests.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		foreach ( $this->get_file_types_tab()->get_sections() as $section ) {
			$section->set_title( $this->titles[ $section->get_name() ] );
			$section->set_collapsed( false );
			$section->set_collapsible( false );
		}
		foreach ( Services::get_instance()->get_services_for_overview() as $service_obj ) {
			$tab = $service_obj->get_settings_tab();
			if ( $tab instanceof Tab ) {
				$tab->set_tab_class( trim( str_replace( 'hidden', '', $tab->get_tab_class() ) ) );
			}
		}
		remove_all_filters( 'efml_service_is_used' );
		$this->reset_cache();
		parent::tear_down();
	}

	/**
	 * Reset the cached names of the used services.
	 *
	 * @return void
	 */
	private function reset_cache(): void {
		$property = new \ReflectionProperty( \ExternalFilesInMediaLibrary\Plugin\Settings_Visibility::class, 'used_service_names' );
		$property->setValue( \ExternalFilesInMediaLibrary\Plugin\Settings_Visibility::get_instance(), null );
	}

	/**
	 * Return the tab with the settings for all file types.
	 *
	 * @return Tab
	 */
	private function get_file_types_tab(): Tab {
		$tab = Settings::get_instance()->get_tab( File_Types::SETTINGS_TAB );
		$this->assertInstanceOf( Tab::class, $tab );
		return $tab;
	}

	/**
	 * Return the section with the settings for the given file type.
	 *
	 * @param string $name The name of the file type.
	 *
	 * @return Section
	 */
	private function get_section( string $name ): Section {
		$section = $this->get_file_types_tab()->get_section( 'settings_section_' . $name );
		$this->assertInstanceOf( Section::class, $section );
		return $section;
	}

	/**
	 * A service is used, if an external source, an external file, a changed setting or a hook says so.
	 *
	 * @return void
	 */
	public function test_is_service_used(): void {
		$object = \ExternalFilesInMediaLibrary\Plugin\Settings_Visibility::get_instance();
		$this->assertFalse( $object->is_service_used( Ftp::get_instance() ) );
		$this->assertFalse( $object->is_service_used( Rest::get_instance() ) );
		$this->assertFalse( $object->is_service_used( Zip::get_instance() ) );

		// via an external source.
		$term_id = self::factory()->term->create( array( 'taxonomy' => Taxonomy::get_instance()->get_name() ) );
		update_term_meta( $term_id, 'type', 'ftp' );
		$this->reset_cache();
		$this->assertTrue( $object->is_service_used( Ftp::get_instance() ) );
		$this->assertFalse( $object->is_service_used( Rest::get_instance() ) );

		// via an external file.
		update_post_meta( self::factory()->attachment->create(), 'eml_service', 'rest' );
		$this->reset_cache();
		$this->assertTrue( $object->is_service_used( Rest::get_instance() ) );

		// via a changed setting: the same value as number or string is no change.
		$default = Settings::get_instance()->get_settings_obj()->get_setting( 'eml_service_zip_import_max_size' );
		$this->assertInstanceOf( Setting::class, $default );
		update_option( 'eml_service_zip_import_max_size', (string) $default->get_default() );
		$this->assertFalse( $object->is_service_used( Zip::get_instance() ) );
		update_option( 'eml_service_zip_import_max_size', absint( $default->get_default() ) + 1 );
		$this->assertTrue( $object->is_service_used( Zip::get_instance() ) );

		// via the hook.
		add_filter( 'efml_service_is_used', '__return_false' );
		$this->assertFalse( $object->is_service_used( Zip::get_instance() ) );
	}

	/**
	 * Only the tabs of used services are visible, all services are listed in the overview.
	 *
	 * @return void
	 */
	public function test_hide_unused_services(): void {
		$term_id = self::factory()->term->create( array( 'taxonomy' => Taxonomy::get_instance()->get_name() ) );
		update_term_meta( $term_id, 'type', 'ftp' );
		\ExternalFilesInMediaLibrary\Plugin\Settings_Visibility::get_instance()->hide_unused_services();
		$this->assertStringNotContainsString( 'hidden', Ftp::get_instance()->get_settings_tab()->get_tab_class() );
		$this->assertStringContainsString( 'hidden', Rest::get_instance()->get_settings_tab()->get_tab_class() );

		// the settings and the URL of the hidden service still exist.
		$this->assertInstanceOf( Setting::class, Settings::get_instance()->get_settings_obj()->get_setting( 'eml_service_rest_import_max_size' ) );
		$this->assertStringContainsString( 'subtab=eml_rest', Rest::get_instance()->get_settings_url() );

		// the overview shows both lists with all services.
		ob_start();
		Services::get_instance()->show_services_overview();
		$output = (string) ob_get_clean();
		$this->assertStringContainsString( 'Your services', $output );
		$this->assertStringContainsString( 'Further services', $output );
		$this->assertGreaterThan( strpos( $output, 'Your services' ), strpos( $output, 'subtab=eml_ftp' ) );
		$this->assertGreaterThan( strpos( $output, 'subtab=eml_ftp' ), strpos( $output, 'Further services' ) );
		foreach ( Services::get_instance()->get_services_for_overview() as $service_obj ) {
			$this->assertStringContainsString( esc_html( $service_obj->get_settings_title() ), $output );
		}

		// without any used service there is only one list.
		add_filter( 'efml_service_is_used', '__return_false' );
		ob_start();
		Services::get_instance()->show_services_overview();
		$this->assertStringNotContainsString( 'Further services', (string) ob_get_clean() );
	}

	/**
	 * All settings of all file types are in the one tab, changed file types are open and marked.
	 *
	 * @return void
	 */
	public function test_collapse_file_types(): void {
		// each file type has its settings in this tab, so saving it does not lose any value.
		foreach ( File_Types::get_instance()->get_file_types_as_objects() as $file_type_obj ) {
			$name = strtolower( $file_type_obj->get_name() );
			foreach ( array( 'eml_' . $name . '_mode', 'eml_' . $name . '_proxy', 'eml_' . $name . '_proxy_max_age', 'eml_file_type_' . $name . '_import_min_size', 'eml_file_type_' . $name . '_import_max_size' ) as $option ) {
				$setting = Settings::get_instance()->get_settings_obj()->get_setting( $option );
				$this->assertInstanceOf( Setting::class, $setting, $option );
				$this->assertSame( $this->get_section( $name ), $setting->get_section(), $option );
			}
		}

		// change one file type.
		update_option( 'eml_pdf_mode', 'local' );
		\ExternalFilesInMediaLibrary\Plugin\Settings_Visibility::get_instance()->collapse_sections();
		$this->assertFalse( $this->get_section( 'images' )->is_collapsed() );
		$this->assertStringNotContainsString( 'customized', $this->get_section( 'images' )->get_title() );
		$this->assertFalse( $this->get_section( 'pdf' )->is_collapsed() );
		$this->assertStringContainsString( '(customized)', $this->get_section( 'pdf' )->get_title() );
		$this->assertTrue( $this->get_section( 'audio' )->is_collapsed() );
		$this->assertTrue( $this->get_section( 'video' )->is_collapsed() );
	}

	/**
	 * The state of a section chosen by the user is remembered and used instead of the default.
	 *
	 * @return void
	 */
	public function test_collapse_state_of_user(): void {
		$settings_obj = Settings::get_instance()->get_settings_obj();
		$this->assertTrue( $settings_obj->should_persist_section_collapse() );
		\ExternalFilesInMediaLibrary\Plugin\Settings_Visibility::get_instance()->collapse_sections();
		$this->assertFalse( $settings_obj->get_effective_section_collapsed( $this->get_section( 'images' ) ) );
		$this->assertTrue( $settings_obj->get_effective_section_collapsed( $this->get_section( 'audio' ) ) );

		// change both sections.
		$settings_obj->set_section_collapse_state( 'settings_section_images', true );
		$settings_obj->set_section_collapse_state( 'settings_section_audio', false );
		$this->assertTrue( $settings_obj->get_effective_section_collapsed( $this->get_section( 'images' ) ) );
		$this->assertFalse( $settings_obj->get_effective_section_collapsed( $this->get_section( 'audio' ) ) );

		// other users still see the default.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertFalse( $settings_obj->get_effective_section_collapsed( $this->get_section( 'images' ) ) );
	}

	/**
	 * The permissions for each service are collapsed, as long as they are not changed.
	 *
	 * @return void
	 */
	public function test_collapse_permissions(): void {
		$section = Settings::get_instance()->get_tab( 'eml_permissions' )->get_section( 'settings_section_use_services' );
		$this->assertInstanceOf( Section::class, $section );

		// the order of the roles has no meaning.
		update_option( 'eml_service_ftp_allowed_roles', array( 'editor', 'administrator' ) );
		\ExternalFilesInMediaLibrary\Plugin\Settings_Visibility::get_instance()->collapse_sections();
		$this->assertTrue( $section->is_collapsed() );

		update_option( 'eml_service_ftp_allowed_roles', array( 'administrator' ) );
		\ExternalFilesInMediaLibrary\Plugin\Settings_Visibility::get_instance()->collapse_sections();
		$this->assertFalse( $section->is_collapsed() );
	}

	/**
	 * The settings for changed files and subdirectories depend on the setting for the synchronization.
	 *
	 * @return void
	 */
	public function test_sync_settings_depend_on_synchronization(): void {
		foreach ( array( 'efml_sync_changed_files', 'efml_sync_subdirectories' ) as $option ) {
			$setting = Settings::get_instance()->get_settings_obj()->get_setting( $option );
			$this->assertInstanceOf( Setting::class, $setting );
			$this->assertSame( array( 'eml_sync' => 1 ), $setting->get_field()->get_depend_as_array() );
		}
	}
}
