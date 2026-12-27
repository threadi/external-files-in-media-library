<?php
/**
 * Tests for the import and the products of WooCommerce.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ThirdParty;

use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Import;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use WC_Product;
use WC_Product_Download;

/**
 * Object to test the import and the products of WooCommerce with replacements of its classes.
 *
 * Each test runs in its own process, so the other tests do not find these replacements.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class WooCommerceImport extends externalFilesTests {
	/**
	 * The fields, which have been used for each URL.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $used_fields = array();

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		require_once dirname( __DIR__, 2 ) . '/Fakes/WooCommerce.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Return the object to test.
	 *
	 * @return \ExternalFilesInMediaLibrary\ThirdParty\WooCommerce
	 */
	private function get_object(): \ExternalFilesInMediaLibrary\ThirdParty\WooCommerce {
		return \ExternalFilesInMediaLibrary\ThirdParty\WooCommerce::get_instance();
	}

	/**
	 * Remember the used fields of each URL and prevent its import.
	 *
	 * @param bool                $prevent The value.
	 * @param string              $url     The URL.
	 * @param array<string,mixed> $fields  The fields.
	 *
	 * @return bool
	 */
	public function capture_fields( bool $prevent, string $url, array $fields ): bool {
		$this->used_fields[ $url ] = $fields;
		return true;
	}

	/**
	 * The hooks are only used, if WooCommerce is active and the support is enabled.
	 *
	 * @return void
	 */
	public function test_init(): void {
		$woocommerce = $this->get_object();
		$has_step    = static fn(): bool => false !== has_filter( 'woocommerce_product_csv_importer_steps', array( $woocommerce, 'add_settings_before_csv_import' ) );
		$has_import  = static fn(): bool => false !== has_filter( 'woocommerce_product_import_process_item_data', array( $woocommerce, 'import_product_image' ) );

		// without WooCommerce.
		$woocommerce->init();
		$this->assertFalse( $has_step() );

		// with disabled support: only the step in the importer, where it could be enabled.
		update_option( 'active_plugins', array( 'woocommerce/woocommerce.php' ) );
		update_option( 'eml_woocommerce', 0 );
		$woocommerce->init();
		$this->assertTrue( $has_step() );
		$this->assertFalse( $has_import() );

		// with enabled support.
		update_option( 'eml_woocommerce', 1 );
		$woocommerce->init();
		$this->assertTrue( $has_import() );
		$this->assertNotFalse( has_filter( 'woocommerce_download_product_filepath', array( $woocommerce, 'get_download_file_path' ) ) );
		$this->assertNotFalse( has_filter( 'efml_proxy_allow_delivery', array( $woocommerce, 'prevent_proxy_for_protected_downloads' ) ) );
	}

	/**
	 * Our step in the importer follows after the upload.
	 *
	 * @return void
	 */
	public function test_step_in_importer(): void {
		$steps = $this->get_object()->add_settings_before_csv_import(
			array(
				'upload'  => array( 'name' => 'Upload' ),
				'mapping' => array( 'name' => 'Mapping' ),
				'done'    => array( 'name' => 'Done' ),
			)
		);
		$this->assertSame( array( 'upload', 'efml_external_files', 'mapping', 'done' ), array_keys( $steps ) );
		$this->assertIsCallable( $steps['efml_external_files']['view'] );
		$this->assertIsCallable( $steps['efml_external_files']['handler'] );

		// its form shows the setting, but never saved credentials.
		update_option( 'eml_woocommerce_password', 'my-password' );
		foreach ( array( 1, 0 ) as $enabled ) {
			update_option( 'eml_woocommerce', $enabled );
			ob_start();
			$this->get_object()->show_hint_before_csv_import();
			$form = (string) ob_get_clean();
			$this->assertSame( 1 === $enabled, str_contains( $form, 'name="efml_import" value="1" checked' ) );
			$this->assertStringContainsString( 'name="_wpnonce"', $form );
			$this->assertStringNotContainsString( 'my-password', $form );
		}
	}

	/**
	 * The step saves the setting and the credentials.
	 *
	 * @return void
	 */
	public function test_save_step(): void {
		$save = fn( array $post ): array => $this->call_request( array( $this->get_object(), 'save_import_settings' ), array(), $post + array( '_wpnonce' => wp_create_nonce( 'woocommerce-csv-importer-efml' ) ) );

		// with a wrong nonce.
		update_option( 'eml_woocommerce', 1 );
		$this->assertNotNull( $save( array( '_wpnonce' => 'wrong', 'efml_import' => '0' ) )['die'] );
		$this->assertSame( 1, absint( get_option( 'eml_woocommerce' ) ) );

		// disable and enable it.
		$this->assertStringContainsString( 'after=efml_external_files', (string) $save( array( 'efml_import' => '0' ) )['redirect'] );
		$this->assertSame( 0, absint( get_option( 'eml_woocommerce' ) ) );
		$save( array( 'efml_import' => '1', 'efml_import_login' => 'ignored', 'efml_import_password' => 'ignored' ) );
		$this->assertSame( 1, absint( get_option( 'eml_woocommerce' ) ) );
		$this->assertNotSame( 'ignored', get_option( 'eml_woocommerce_login' ) );

		// with incomplete credentials the step is not left.
		$this->assertNull( $save( array( 'efml_import' => '1', 'efml_import_credentials' => '1', 'efml_import_login' => 'my-login', 'efml_import_password' => '' ) )['redirect'] );

		// special characters in the credentials are kept.
		$this->assertNotNull( $save( array( 'efml_import' => '1', 'efml_import_credentials' => '1', 'efml_import_login' => 'my&login', 'efml_import_password' => 'pa"ss<w>&\'1' ) )['redirect'] );
		$this->assertSame( 'my&login', get_option( 'eml_woocommerce_login' ) );
		$this->assertSame( 'pa"ss<w>&\'1', get_option( 'eml_woocommerce_password' ) );
	}

	/**
	 * Answer the requests with an image, except for the broken URL.
	 *
	 * @param mixed               $response The response.
	 * @param array<string,mixed> $args     The arguments.
	 * @param string              $url      The URL.
	 *
	 * @return array<string,mixed>
	 */
	public function answer_request( mixed $response, array $args, string $url ): array {
		if ( str_contains( $url, 'broken' ) ) {
			return self::get_http_response( $url, 404 );
		}
		$body    = (string) file_get_contents( UNIT_TESTS_DATA_PLUGIN_DIR . 'live-example.jpg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$headers = array(
			'Content-Type'   => 'image/jpeg',
			'Content-Length' => (string) strlen( $body ),
		);
		if ( ! empty( $args['stream'] ) && ! empty( $args['filename'] ) ) {
			file_put_contents( $args['filename'], $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return self::get_http_response( $url, 200, $headers, 'HEAD' === $args['method'] ? '' : $body );
	}

	/**
	 * The images of a product are imported and assigned to it.
	 *
	 * @return void
	 */
	public function test_images_of_product(): void {
		$image  = 'https://example.com/shirt.jpg';
		$second = 'https://example.com/shirt-back.jpg';
		$broken = 'https://example.com/broken.jpg';
		$this->replace_http_mock( array( $this, 'answer_request' ) );
		$data   = $this->get_object()->import_product_image( array( 'name' => 'Shirt', 'raw_image_id' => $image ) );
		$this->assertArrayNotHasKey( 'raw_image_id', $data );
		$this->assertSame( Files::get_instance()->get_file_by_url( $image )->get_id(), $data['eml_file'] );

		// URLs, which could not be imported, remain for WooCommerce.
		$data['raw_gallery_image_ids'] = array( $second, $broken );
		$data                          = $this->get_object()->import_product_gallery_images( $data );
		$this->assertSame( array( 1 => $broken ), $data['raw_gallery_image_ids'] );
		$this->assertSame( array( Files::get_instance()->get_file_by_url( $second )->get_id() ), $data['eml_files'] );

		// assign them.
		$product = new WC_Product( 10 );
		$this->get_object()->add_product_image( $product, $data );
		$this->get_object()->add_product_gallery_images( $product, $data );
		$this->assertSame( $data['eml_file'], $product->image );
		$this->assertSame( $data['eml_files'], $product->gallery );
		$this->assertSame( 1, $product->saved );

		// without external images nothing is changed.
		$other = new WC_Product( 11 );
		$this->get_object()->add_product_image( $other, array( 'name' => 'x' ) );
		$this->get_object()->add_product_gallery_images( $other, array( 'name' => 'x' ) );
		$this->assertSame( 0, $other->image + $other->saved );
		foreach ( array( array( 'name' => 'x' ), array( 'raw_gallery_image_ids' => 'text' ), array( 'raw_gallery_image_ids' => array( $broken ) ) ) as $unchanged ) {
			$this->assertSame( $unchanged, $this->get_object()->import_product_gallery_images( $unchanged ) );
		}
	}

	/**
	 * The saved credentials are used for the main image and for the gallery, but not for later imports.
	 *
	 * @return void
	 */
	public function test_credentials(): void {
		update_option( 'eml_woocommerce_login', 'my-login' );
		update_option( 'eml_woocommerce_password', 'my-password' );
		add_filter( 'efml_prevent_import', array( $this, 'capture_fields' ), 10, 3 );
		$this->get_object()->import_product_image( array( 'raw_image_id' => 'https://example.com/main.jpg' ) );
		$this->get_object()->import_product_gallery_images( array( 'raw_gallery_image_ids' => array( 'https://example.com/gallery.jpg' ) ) );
		foreach ( array( 'main', 'gallery' ) as $name ) {
			$fields = $this->used_fields[ 'https://example.com/' . $name . '.jpg' ];
			$this->assertSame( 'my-login', $fields['login']['value'] ?? '', $name );
			$this->assertSame( 'my-password', $fields['password']['value'] ?? '', $name );
		}
		Import::get_instance()->add_url( 'https://example.com/other.jpg' );
		$this->assertEmpty( $this->used_fields['https://example.com/other.jpg'] );
	}

	/**
	 * The files of downloadable products are marked, also after changes of the product.
	 *
	 * @return void
	 */
	public function test_mark_download_files(): void {
		$url = self::get_test_file( 'pdf', 'http' );
		Import::get_instance()->add_url( $url );
		$file_obj = Files::get_instance()->get_file_by_url( $url );
		$this->assertNotFalse( $file_obj );
		$marks   = static fn(): array => array_map( 'absint', get_post_meta( $file_obj->get_id(), 'efml_woocommerce_product' ) );
		$product = new WC_Product( 10, true, array( new WC_Product_Download( $url ), new WC_Product_Download( 'https://example.com/unknown.pdf' ) ) );

		// saving it several times results in one marker for each product.
		$this->get_object()->mark_download_files( $product );
		$this->get_object()->mark_download_files( $product );
		$this->assertSame( array( 10 ), $marks() );
		$this->get_object()->mark_download_files( new WC_Product( 11, true, array( new WC_Product_Download( $url ) ) ) );
		$this->assertSame( array( 10, 11 ), $marks() );

		// other values and products without ID.
		$this->get_object()->mark_download_files( 'text' );
		$this->get_object()->mark_download_files( new WC_Product( 0, true, array( new WC_Product_Download( $url ) ) ) );
		$this->assertSame( array( 10, 11 ), $marks() );

		// a private file is only protected as long as a product uses it.
		$file_obj->set_private( true );
		wp_set_current_user( 0 );
		$product->downloads = array();
		$this->get_object()->mark_download_files( $product );
		$this->assertSame( array( 11 ), $marks() );
		$this->get_object()->mark_download_files( new WC_Product( 11, false, array( new WC_Product_Download( $url ) ) ) );
		$this->assertSame( array(), $marks() );
	}
}
