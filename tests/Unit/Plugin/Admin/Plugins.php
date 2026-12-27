<?php
/**
 * Tests for the installation of extensions via the list of services.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin\Admin;

use ExternalFilesInMediaLibrary\Plugin\Admin\Plugin_Sources_Base;
use ExternalFilesInMediaLibrary\Services\Service_Plugin_Base;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ZipArchive;

/**
 * Object of a not installed extension for the tests.
 */
class Plugins_Test_Extension extends Service_Plugin_Base {
	/**
	 * The object name.
	 *
	 * @var string
	 */
	protected string $name = 'efml-list-service';

	/**
	 * The public label.
	 *
	 * @var string
	 */
	protected string $label = 'List Service';

	/**
	 * The source of the extension.
	 *
	 * @var array<string,string>
	 */
	protected array $source_config = array(
		'type'             => 'efml-list-source',
		'plugin_slug'      => 'efml-list-extension',
		'plugin_main_file' => 'efml-list-extension/efml-list-extension.php',
	);

	/**
	 * Constructor.
	 */
	public function __construct() {}

	/**
	 * Set the type of the source.
	 *
	 * @param string $type The type.
	 *
	 * @return void
	 */
	public function set_source_type( string $type ): void {
		$this->source_config['type'] = $type;
	}
}

/**
 * Source of the extension for the tests.
 */
class Plugins_Test_Source extends Plugin_Sources_Base {
	/**
	 * The path of the ZIP file, which is returned as download.
	 *
	 * @var string
	 */
	public static string $zip = '';

	/**
	 * The number of downloads.
	 *
	 * @var int
	 */
	public static int $downloads = 0;

	/**
	 * Return the name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'efml-list-source';
	}

	/**
	 * Return the ZIP file.
	 *
	 * @param array<string,string> $config The configuration.
	 *
	 * @return string
	 */
	public function get_file( array $config ): string {
		++self::$downloads;
		return self::$zip;
	}

	/**
	 * Return the reason for a failed download.
	 *
	 * @return string
	 */
	public function get_error(): string {
		return '' === self::$zip ? 'The signature is <b>wrong</b>.' : '';
	}
}

/**
 * Object to test the class ExternalFilesInMediaLibrary\Plugin\Admin\Plugins.
 */
class Plugins extends externalFilesTests {
	/**
	 * The main file of the test extension.
	 *
	 * @var string
	 */
	private const MAIN_FILE = 'efml-list-extension/efml-list-extension.php';

	/**
	 * The test extension.
	 *
	 * @var Plugins_Test_Extension
	 */
	private Plugins_Test_Extension $extension;

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		if ( is_multisite() ) {
			$this->markTestSkipped( 'In a multisite plugins are installed in the network.' );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_SERVER['HTTP_REFERER'] = admin_url( 'edit.php?post_type=page' );

		// add the test extension and its source.
		$this->extension = new Plugins_Test_Extension();
		add_filter( 'efml_service_plugins', array( $this, 'add_extension' ) );
		add_filter( 'efml_plugin_sources', array( $this, 'add_source' ) );

		// create the package of the extension.
		Plugins_Test_Source::$downloads = 0;
		Plugins_Test_Source::$zip       = trailingslashit( get_temp_dir() ) . 'efml-list-extension-' . wp_generate_password( 6, false ) . '.zip';
		$zip                            = new ZipArchive();
		$zip->open( Plugins_Test_Source::$zip, ZipArchive::CREATE );
		$zip->addFromString( self::MAIN_FILE, "<?php\n/**\n * Plugin Name: EFML List Extension\n * Version: 1.0.0\n */\n" );
		$zip->close();

		// prevent the checks for updates after the installation.
		remove_action( 'upgrader_process_complete', 'wp_version_check' );
		remove_action( 'upgrader_process_complete', 'wp_update_plugins' );
		remove_action( 'upgrader_process_complete', 'wp_update_themes' );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_filter( 'efml_service_plugins', array( $this, 'add_extension' ) );
		remove_filter( 'efml_plugin_sources', array( $this, 'add_source' ) );
		unset( $_SERVER['HTTP_REFERER'] );
		deactivate_plugins( self::MAIN_FILE, true );
		$dir = WP_PLUGIN_DIR . '/efml-list-extension';
		if ( is_dir( $dir ) ) {
			wp_delete_file( WP_PLUGIN_DIR . '/' . self::MAIN_FILE );
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( '' !== Plugins_Test_Source::$zip && file_exists( Plugins_Test_Source::$zip ) ) {
			wp_delete_file( Plugins_Test_Source::$zip );
		}
		parent::tear_down();
	}

	/**
	 * Add the test extension.
	 *
	 * @param array<string,Service_Plugin_Base> $plugins The extensions.
	 *
	 * @return array<string,Service_Plugin_Base>
	 */
	public function add_extension( array $plugins ): array {
		$plugins['efml-list-extension'] = $this->extension;
		return $plugins;
	}

	/**
	 * Add the test source.
	 *
	 * @param array<int,string> $sources The sources.
	 *
	 * @return array<int,string>
	 */
	public function add_source( array $sources ): array {
		$sources[] = Plugins_Test_Source::class;
		return $sources;
	}

	/**
	 * Return the object to test.
	 *
	 * @return \ExternalFilesInMediaLibrary\Plugin\Admin\Plugins
	 */
	private function get_object(): \ExternalFilesInMediaLibrary\Plugin\Admin\Plugins {
		return \ExternalFilesInMediaLibrary\Plugin\Admin\Plugins::get_instance();
	}

	/**
	 * Call a link to install or activate the extension.
	 *
	 * @param string $method The method.
	 * @param string $nonce  The action of the nonce.
	 * @param string $name   The name of the service.
	 *
	 * @return array{redirect: string|null, die: string|null, output: string}
	 */
	private function call_link( string $method, string $nonce, string $name = 'efml-list-service' ): array {
		return $this->call_request(
			array( $this->get_object(), $method ),
			array(
				'nonce' => wp_create_nonce( $nonce ),
				'name'  => $name,
			)
		);
	}

	/**
	 * Return the message of the given hint in the backend.
	 *
	 * @param string $name The name.
	 *
	 * @return string
	 */
	private function get_hint( string $name ): string {
		$transient_obj = \ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients::get_instance()->get_transient_by_name( $name );
		return $transient_obj->is_set() ? $transient_obj->get_message() : '';
	}

	/**
	 * The extension is installed and activated via its link.
	 *
	 * @return void
	 */
	public function test_install_via_link(): void {
		$result = $this->call_link( 'install_and_activate_plugin_by_request', 'efml-install-plugin' );
		$this->assertTrue( is_plugin_active( self::MAIN_FILE ) );
		$this->assertSame( $this->extension->get_forward_url(), $result['redirect'] );
		$this->assertSame( '', $this->get_hint( 'efml_error_installing_plugin' ) );
	}

	/**
	 * Nothing is loaded without permission, with a wrong nonce or for a service, which is no extension.
	 *
	 * @return void
	 */
	public function test_install_is_denied(): void {
		$referer = wp_get_referer();

		// unknown services, services of this plugin and unknown sources.
		$this->assertSame( $referer, $this->call_link( 'install_and_activate_plugin_by_request', 'efml-install-plugin', 'unknown' )['redirect'] );
		$this->assertSame( $referer, $this->call_link( 'install_and_activate_plugin_by_request', 'efml-install-plugin', 'ftp' )['redirect'] );
		$this->extension->set_source_type( 'unknown' );
		$this->assertSame( $referer, $this->call_link( 'install_and_activate_plugin_by_request', 'efml-install-plugin' )['redirect'] );
		$this->extension->set_source_type( 'efml-list-source' );

		// a wrong nonce.
		$this->assertNotNull( $this->call_link( 'install_and_activate_plugin_by_request', 'wrong' )['die'] );
		$this->assertNotNull( $this->call_link( 'activate_plugin_by_request', 'wrong' )['die'] );

		// without permission.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( $referer, $this->call_link( 'install_and_activate_plugin_by_request', 'efml-install-plugin' )['redirect'] );
		$this->assertSame( $referer, $this->call_link( 'activate_plugin_by_request', 'efml-activate-plugin' )['redirect'] );

		$this->assertSame( 0, Plugins_Test_Source::$downloads );
		$this->assertDirectoryDoesNotExist( WP_PLUGIN_DIR . '/efml-list-extension' );
	}

	/**
	 * The reason of a failed download is shown (escaped).
	 *
	 * @return void
	 */
	public function test_failed_download(): void {
		wp_delete_file( Plugins_Test_Source::$zip );
		Plugins_Test_Source::$zip = '';
		$this->assertSame( wp_get_referer(), $this->call_link( 'install_and_activate_plugin_by_request', 'efml-install-plugin' )['redirect'] );
		$this->assertStringContainsString( 'The signature is &lt;b&gt;wrong&lt;/b&gt;.', $this->get_hint( 'efml_error_installing_plugin' ) );
		$this->assertFalse( is_plugin_active( self::MAIN_FILE ) );
	}

	/**
	 * A broken package results in an error and is not activated.
	 *
	 * @return void
	 */
	public function test_broken_package(): void {
		file_put_contents( Plugins_Test_Source::$zip, 'no ZIP' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertSame( wp_get_referer(), $this->call_link( 'install_and_activate_plugin_by_request', 'efml-install-plugin' )['redirect'] );
		$this->assertStringContainsString( 'could not be installed', $this->get_hint( 'efml_error_installing_plugin' ) );
		$this->assertFalse( is_plugin_active( self::MAIN_FILE ) );
	}

	/**
	 * An installed extension is activated via its link. A missing one results in an error.
	 *
	 * @return void
	 */
	public function test_activate_via_link(): void {
		// not installed.
		$this->assertSame( wp_get_referer(), $this->call_link( 'activate_plugin_by_request', 'efml-activate-plugin' )['redirect'] );
		$this->assertStringContainsString( 'could not be activated', $this->get_hint( 'efml_error_activation_plugin' ) );
		$this->assertSame( wp_get_referer(), $this->call_link( 'activate_plugin_by_request', 'efml-activate-plugin', 'unknown' )['redirect'] );

		// installed, but not active.
		$this->call_link( 'install_and_activate_plugin_by_request', 'efml-install-plugin' );
		deactivate_plugins( self::MAIN_FILE, true );
		$result = $this->call_link( 'activate_plugin_by_request', 'efml-activate-plugin' );
		$this->assertTrue( is_plugin_active( self::MAIN_FILE ) );
		$this->assertNotSame( wp_get_referer(), $result['redirect'] );
	}

	/**
	 * The installation via AJAX with its progress and its result.
	 *
	 * @return void
	 */
	public function test_install_via_ajax(): void {
		$info = fn( string $name = 'efml-list-service' ): array => (array) $this->call_ajax(
			array( $this->get_object(), 'get_info_about_install_and_activate_service_plugin_via_ajax' ),
			array(
				'nonce' => wp_create_nonce( 'efml-get-install-and-activate-plugin-info-nonce' ),
				'name'  => $name,
			)
		)['json'];
		$install = fn( string $name ): array => (array) $this->call_ajax(
			array( $this->get_object(), 'install_and_activate_plugin_by_ajax' ),
			array(
				'nonce' => wp_create_nonce( 'efml-install-and-activate-plugin' ),
				'name'  => $name,
			)
		)['json'];

		// during the installation there is no dialog.
		update_option( 'eml_service_plugins_ia', time() );
		$state = $info();
		$this->assertGreaterThan( 0, $state[2] );
		$this->assertSame( array(), $state[4] );

		// an unknown service.
		$this->assertFalse( $install( 'unknown' )['success'] );
		$state = $info();
		$this->assertSame( 0, $state[2] );
		$this->assertStringContainsString( 'not valid', $state[4]['detail']['texts'][0] );

		// a failed download.
		$zip                      = Plugins_Test_Source::$zip;
		Plugins_Test_Source::$zip = '';
		$install( 'efml-list-service' );
		$state = $info();
		$this->assertSame( 0, $state[2] );
		$this->assertStringNotContainsString( 'has been installed', implode( '', $state[4]['detail']['texts'] ) );
		$this->assertSame( 'closeDialog();', $state[4]['detail']['buttons'][0]['action'] );

		// a successful installation.
		Plugins_Test_Source::$zip = $zip;
		$this->assertTrue( $install( 'efml-list-service' )['success'] );
		$this->assertTrue( is_plugin_active( self::MAIN_FILE ) );
		$state = $info();
		$this->assertSame( 0, $state[2] );
		$this->assertSame( $state[1], $state[0] );
		$this->assertStringContainsString( 'EFML List Extension', $state[4]['detail']['texts'][0] );

		// the button opens the service, which the active extension provides (here simulated by another service).
		$this->assertStringStartsWith( 'location.href=', $info( 'ftp' )[4]['detail']['buttons'][0]['action'] );

		// without permission.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( $install( 'efml-list-service' )['success'] );
		$this->assertSame( array(), $info() );
	}
}
