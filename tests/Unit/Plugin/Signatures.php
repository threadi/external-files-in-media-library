<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\Plugin\Signatures.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use ExternalFilesInMediaLibrary\Plugin\Admin\Plugin_Sources\GitHub;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use WP_Error;

/**
 * Object to test the check of the signatures of our extensions.
 */
class Signatures extends externalFilesTests {
	/**
	 * Slug of the used extension.
	 */
	private const SLUG = 'external-files-from-webdav';

	/**
	 * The URL of its release.
	 */
	private const URL = 'https://github.com/threadi/external-files-from-webdav/releases/download/2.2.0/external-files-from-webdav_2.2.0.zip';

	/**
	 * The private key of the test.
	 *
	 * @var string
	 */
	private string $private_key = '';

	/**
	 * The answers for requests: URL => array of status and body.
	 *
	 * @var array<string,array{0: int, 1: string}>
	 */
	private array $answers = array();

	/**
	 * The requested URLs.
	 *
	 * @var array<int,string>
	 */
	private array $requests = array();

	/**
	 * Prepare each test: an own key and a valid release.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$keys              = sodium_crypto_sign_keypair();
		$this->private_key = sodium_crypto_sign_secretkey( $keys );
		$this->set_keys( array( base64_encode( random_bytes( 32 ) ), base64_encode( sodium_crypto_sign_publickey( $keys ) ) ) );
		$this->answers = array(
			self::URL          => array( 200, 'the zip' ),
			self::URL . '.sig' => array( 200, $this->sign( 'the zip', self::SLUG, '2.2.0' ) ),
		);
		add_filter( 'pre_http_request', array( $this, 'answer' ), 1, 3 );
	}

	/**
	 * Use the actual keys again.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->set_keys( $this->get_actual_keys() );
		parent::tear_down();
	}

	/**
	 * Return the public keys of the plugin.
	 *
	 * @return array<int,string>
	 */
	private function get_actual_keys(): array {
		return ( new \ReflectionClassConstant( \ExternalFilesInMediaLibrary\Plugin\Signatures::class, 'PUBLIC_KEYS' ) )->getValue();
	}

	/**
	 * Set the public keys.
	 *
	 * @param array<int,string> $keys The keys.
	 *
	 * @return void
	 */
	private function set_keys( array $keys ): void {
		$property = new \ReflectionProperty( \ExternalFilesInMediaLibrary\Plugin\Signatures::class, 'public_keys' );
		$property->setValue( \ExternalFilesInMediaLibrary\Plugin\Signatures::get_instance(), $keys );
	}

	/**
	 * Sign a content like bin/sign-release.php of the extensions.
	 *
	 * @param string $content The content.
	 * @param string $slug    The slug.
	 * @param string $version The version.
	 *
	 * @return string
	 */
	private function sign( string $content, string $slug, string $version ): string {
		return base64_encode( sodium_crypto_sign_detached( "efml-extension-v1\n" . $slug . "\n" . $version . "\n" . hash( 'sha256', $content ), $this->private_key ) ) . "\n";
	}

	/**
	 * Answer the requests.
	 *
	 * @param mixed               $result The result.
	 * @param array<string,mixed> $args   The arguments.
	 * @param string              $url    The URL.
	 *
	 * @return mixed
	 */
	public function answer( mixed $result, array $args, string $url ): mixed {
		if ( ! str_contains( $url, 'github.com' ) ) {
			return $result;
		}
		$this->requests[] = $url;
		$answer           = $this->answers[ $url ] ?? array( 404, '' );
		if ( ! empty( $args['filename'] ) ) {
			file_put_contents( $args['filename'], $answer[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return array(
			'headers'  => array(),
			'body'     => $answer[1],
			'response' => array(
				'code'    => $answer[0],
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => $args['filename'] ?? null,
		);
	}

	/**
	 * Run the filter like the upgrader of WordPress.
	 *
	 * @param string $package The package.
	 * @param string $plugin  The updated plugin.
	 * @param mixed  $reply   The reply of other plugins.
	 *
	 * @return mixed
	 */
	private function pre_download( string $package, string $plugin = '', mixed $reply = false ): mixed {
		return apply_filters( 'upgrader_pre_download', $reply, $package, null, '' !== $plugin ? array( 'plugin' => $plugin ) : array() );
	}

	/**
	 * The keys must be set in each release: otherwise our extensions could not be installed.
	 *
	 * @return void
	 */
	public function test_public_keys_are_set(): void {
		$keys = $this->get_actual_keys();
		$this->assertNotEmpty( $keys, 'Set the public keys in Signatures::PUBLIC_KEYS, see docs/release-signing.md.' );
		foreach ( $keys as $key ) {
			$this->assertSame( SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, strlen( (string) base64_decode( $key, true ) ), $key );
		}
		$this->assertSame( array_unique( $keys ), $keys );
	}

	/**
	 * A signed release is loaded, during updates and installations.
	 *
	 * @return void
	 */
	public function test_valid_release(): void {
		foreach ( array( self::URL, str_replace( 'threadi/external', 'Threadi/External', self::URL ) ) as $url ) {
			$this->answers[ $url ]          = $this->answers[ self::URL ];
			$this->answers[ $url . '.sig' ] = $this->answers[ self::URL . '.sig' ];
			$file                           = $this->pre_download( $url, self::SLUG . '/' . self::SLUG . '.php' );
			$this->assertIsString( $file );
			$this->assertStringEqualsFile( $file, 'the zip' );
			wp_delete_file( $file );
		}
	}

	/**
	 * Return the changes, which must stop the installation.
	 *
	 * @return array<string,array{0: string, 1: string, 2: int, 3: string}>
	 */
	public static function get_invalid_releases(): array {
		return array(
			'changed file'      => array( '', 'changed', 200, 'efml_signature_invalid' ),
			'no signature'      => array( '.sig', '', 404, 'efml_signature_missing' ),
			'empty signature'   => array( '.sig', '', 200, 'efml_signature_invalid' ),
			'no base64'         => array( '.sig', '<html>', 200, 'efml_signature_invalid' ),
			'random signature'  => array( '.sig', base64_encode( str_repeat( 'a', 64 ) ), 200, 'efml_signature_invalid' ),
			'GitHub has errors' => array( '.sig', '', 503, 'efml_signature_download' ),
		);
	}

	/**
	 * A changed or unsigned release is not used and leaves no file.
	 *
	 * @dataProvider get_invalid_releases
	 *
	 * @param string $suffix The suffix of the URL to change.
	 * @param string $body   Its content.
	 * @param int    $status Its status.
	 * @param string $code   The expected error.
	 *
	 * @return void
	 */
	public function test_invalid_release( string $suffix, string $body, int $status, string $code ): void {
		$this->answers[ self::URL . $suffix ] = array( $status, $body );
		$before                               = glob( get_temp_dir() . 'external-files-from-webdav*' );
		$result                               = $this->pre_download( self::URL );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $before, glob( get_temp_dir() . 'external-files-from-webdav*' ) );
	}

	/**
	 * A valid signature of another version, another extension or with an unknown key is not accepted.
	 *
	 * @return void
	 */
	public function test_signature_of_other_release(): void {
		$other = array( $this->sign( 'the zip', self::SLUG, '2.1.0' ), $this->sign( 'the zip', 'external-files-from-aws-s3', '2.2.0' ) );

		$this->private_key = sodium_crypto_sign_secretkey( sodium_crypto_sign_keypair() );
		$other[]           = $this->sign( 'the zip', self::SLUG, '2.2.0' );
		foreach ( $other as $index => $signature ) {
			$this->answers[ self::URL . '.sig' ] = array( 200, $signature );
			$result                              = $this->pre_download( self::URL );
			$this->assertInstanceOf( WP_Error::class, $result, (string) $index );
			$this->assertSame( 'efml_signature_invalid', $result->get_error_code() );
		}

		// without keys nothing is valid.
		$this->set_keys( array() );
		$this->assertInstanceOf( WP_Error::class, $this->pre_download( self::URL ) );
	}

	/**
	 * Packages of other plugins are not touched, also extensions of other developers.
	 *
	 * @return void
	 */
	public function test_other_packages(): void {
		foreach ( array(
			'https://github.com/other/external-files-from-webdav/releases/download/1.0.0/external-files-from-webdav.zip',
			'https://github.com/threadi/other-plugin/releases/download/1.0.0/other-plugin.zip',
			'https://github.com/other/external-files-from-my-service/releases/download/1.0.0/file.zip',
			'https://downloads.wordpress.org/plugin/hello-dolly.zip',
			'https://example.com/threadi/external-files-from-webdav/releases/download/1.0.0/file.zip',
			'/tmp/uploaded.zip',
		) as $package ) {
			$this->assertFalse( $this->pre_download( $package, 'other/other.php' ), $package );
			$this->assertSame( '/tmp/file.zip', $this->pre_download( $package, '', '/tmp/file.zip' ), $package );
		}
		$this->assertSame( array(), $this->requests );

		// an error of another plugin is kept.
		$error = new WP_Error( 'test' );
		$this->assertSame( $error, $this->pre_download( self::URL, '', $error ) );
	}

	/**
	 * A file loaded by another plugin is checked, too.
	 *
	 * @return void
	 */
	public function test_file_of_other_plugin(): void {
		$file = wp_tempnam( 'efml-signature' );
		file_put_contents( $file, 'the zip' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertSame( $file, $this->pre_download( self::URL, '', $file ) );
		file_put_contents( $file, 'changed' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertInstanceOf( WP_Error::class, $this->pre_download( self::URL, '', $file ) );
		$this->assertFileDoesNotExist( $file );
	}

	/**
	 * An installed extension of us gets updates only from its own repository, a fork from its own one.
	 *
	 * @return void
	 */
	public function test_source_of_updates(): void {
		$slug      = 'external-files-from-google-drive';
		$directory = WP_PLUGIN_DIR . '/' . $slug;
		$plugin    = $slug . '/' . $slug . '.php';
		if ( file_exists( $directory ) ) {
			$this->markTestSkipped( 'The extension is installed.' );
		}
		wp_mkdir_p( $directory );

		$results = array();
		foreach ( array( 'threadi', 'fork' ) as $user ) {
			file_put_contents( WP_PLUGIN_DIR . '/' . $plugin, "<?php\n/**\n * Plugin Name: Test\n * Update URI: https://github.com/" . $user . '/' . $slug . "\n */\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$results[] = $this->pre_download( 'https://github.com/fork/' . $slug . '/releases/download/9.0.0/file.zip', $plugin );
			$results[] = $this->pre_download( self::URL, $plugin );
		}
		wp_delete_file( WP_PLUGIN_DIR . '/' . $plugin );
		rmdir( $directory ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		$this->assertInstanceOf( WP_Error::class, $results[0] );
		$this->assertSame( 'efml_signature_source', $results[0]->get_error_code() );
		$this->assertInstanceOf( WP_Error::class, $results[1] );
		$this->assertFalse( $results[2] );
		wp_delete_file( (string) $results[3] );
	}

	/**
	 * The installation via the list of services: our extensions need the signature, others do not.
	 *
	 * @return void
	 */
	public function test_installation(): void {
		$other = 'https://github.com/other/my-extension/releases/download/1.0.0/my-extension.zip';
		foreach ( array(
			'threadi/' . self::SLUG => self::URL,
			'other/my-extension'    => $other,
		) as $repository => $url ) {
			$this->answers[ 'https://api.github.com/repos/' . $repository . '/releases/latest' ] = array(
				200,
				(string) wp_json_encode(
					array(
						'assets' => array(
							array(
								'content_type'         => 'application/zip',
								'size'                 => 7,
								'browser_download_url' => $url,
							),
							array(
								'content_type'         => 'application/octet-stream',
								'size'                 => 89,
								'browser_download_url' => $url . '.sig',
							),
						),
					)
				),
			);
		}
		$this->answers[ $other ] = array( 200, 'other zip' );
		$own_config              = array(
			'github_user' => 'threadi',
			'github_slug' => self::SLUG,
		);

		$source = new GitHub();
		$file   = $source->get_file( $own_config );
		$this->assertStringEqualsFile( $file, 'the zip' );
		wp_delete_file( $file );
		$this->assertSame( '', $source->get_error() );

		$this->answers[ self::URL . '.sig' ] = array( 404, '' );
		$this->assertSame( '', $source->get_file( $own_config ) );
		$this->assertStringContainsString( 'not signed', $source->get_error() );

		$file = $source->get_file(
			array(
				'github_user' => 'other',
				'github_slug' => 'my-extension',
			)
		);
		$this->assertStringEqualsFile( $file, 'other zip' );
		wp_delete_file( $file );
		$this->assertSame( '', $source->get_error() );
		$this->assertNotContains( $other . '.sig', $this->requests );
	}
}
