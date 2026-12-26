<?php
/**
 * File to check the signatures of the extensions for this plugin.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use SodiumException;
use WP_Error;

/**
 * Object to check the signatures of the extensions for this plugin.
 *
 * Our own extensions are released on GitHub. Each release contains the signature of its ZIP file (Ed25519), created with
 * a private key, which only we have. The extensions are only installed and updated, if the signature is valid. The public
 * keys are part of this plugin, so they are delivered via wordpress.org and not via GitHub.
 *
 * Extensions of other developers are not checked: they do not need a signature.
 *
 * See docs/release-signing.md.
 */
class Signatures {
	/**
	 * The public keys (Ed25519, base64): the used one and the one in reserve. See docs/release-signing.md for their change.
	 *
	 * @var array<int,string>
	 */
	private const PUBLIC_KEYS = array(
		'Fv4QW4FlU+WY2P3QHcfySt+ooP02EpBpFvq1cFbYPJo=',
		'mUc1jEqMBJ9+6TZYfBWJtujUfdkdkRQWdQj/7/xsvd4=',
	);

	/**
	 * The owner of our repositories on GitHub.
	 *
	 * @var string
	 */
	private const GITHUB_USER = 'threadi';

	/**
	 * Our extensions: only these need a signature. This list could not be changed by a filter to prevent its bypass.
	 *
	 * @var array<int,string>
	 */
	private const EXTENSIONS = array(
		'external-files-from-aws-s3',
		'external-files-from-google-cloud-storage',
		'external-files-from-google-drive',
		'external-files-from-webdav',
	);

	/**
	 * The first line of the signed text. Change it, if the format of the text is changed.
	 *
	 * @var string
	 */
	private const FORMAT = 'efml-extension-v1';

	/**
	 * The used public keys (only changed by the tests of this plugin).
	 *
	 * @var array<int,string>
	 */
	private array $public_keys = self::PUBLIC_KEYS;

	/**
	 * Instance of actual object.
	 *
	 * @var ?Signatures
	 */
	private static ?Signatures $instance = null;

	/**
	 * Constructor, not used as this a Singleton object.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning of this object.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Return instance of this object as singleton.
	 *
	 * @return Signatures
	 */
	public static function get_instance(): Signatures {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		// check each package WordPress loads: updates in the backend, automatic updates and WP CLI. Run as last one, so
		// also a file provided by another plugin is checked.
		add_filter( 'upgrader_pre_download', array( $this, 'check_package' ), PHP_INT_MAX, 4 );
	}

	/**
	 * Return whether the repository on GitHub is one of our extensions.
	 *
	 * @param string $github_user The owner of the repository.
	 * @param string $github_slug The name of the repository.
	 *
	 * @return bool
	 */
	public function is_own_extension( string $github_user, string $github_slug ): bool {
		// GitHub does not distinguish between upper and lower case.
		return self::GITHUB_USER === strtolower( $github_user ) && in_array( strtolower( $github_slug ), self::EXTENSIONS, true );
	}

	/**
	 * Return the extension and the version of the URL of a release file on GitHub.
	 *
	 * @param string $url The URL.
	 *
	 * @return array{slug: string, version: string}|array{} Empty, if this is not a release file of our extensions.
	 */
	private function get_release_of_url( string $url ): array {
		// bail if this is not GitHub.
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( ! in_array( $host, array( 'github.com', 'www.github.com' ), true ) ) {
			return array();
		}

		// get the parts of the path: user, repository, "releases", "download", version and file.
		$path = (string) preg_replace( '#/+#', '/', rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		if ( 1 !== preg_match( '#^/([^/]+)/([^/]+)/releases/download/(.+)/[^/]+$#i', $path, $matches ) || ! $this->is_own_extension( $matches[1], $matches[2] ) ) {
			return array();
		}
		return array(
			'slug'    => strtolower( $matches[2] ),
			'version' => $matches[3],
		);
	}

	/**
	 * Return whether an installed plugin is one of our extensions, which gets its updates from our repository.
	 *
	 * @param string $plugin The plugin file, relative to the plugin directory.
	 *
	 * @return bool
	 */
	private function is_own_installed_plugin( string $plugin ): bool {
		// bail if this is not one of our extensions or not installed.
		$slug = dirname( $plugin );
		$path = WP_PLUGIN_DIR . '/' . $plugin;
		if ( ! in_array( $slug, self::EXTENSIONS, true ) || ! is_file( $path ) ) {
			return false;
		}

		// a changed copy of another developer (fork) uses its own source for updates.
		$headers = get_file_data( $path, array( 'update_uri' => 'Update URI' ) );
		$parts   = explode( '/', trim( (string) wp_parse_url( $headers['update_uri'], PHP_URL_PATH ), '/' ) );
		return '' === $headers['update_uri'] || $this->is_own_extension( $parts[0], $parts[1] ?? '' );
	}

	/**
	 * Check a package before WordPress installs it.
	 *
	 * For our extensions, the file is loaded here, so WordPress installs exactly the checked file.
	 *
	 * @param mixed $reply      False, the path of an already loaded file or an error.
	 * @param mixed $package    The URL or path of the package.
	 * @param mixed $upgrader   The upgrader.
	 * @param mixed $hook_extra Further information, e.g. the "plugin" to update.
	 *
	 * @return mixed
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function check_package( mixed $reply, mixed $package, mixed $upgrader = null, mixed $hook_extra = array() ): mixed { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundInExtendedClassBeforeLastUsed, Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		// bail if another plugin has already stopped it.
		if ( is_wp_error( $reply ) || ! is_string( $package ) || '' === $package ) {
			return $reply;
		}

		// bail if this is neither a release nor an update of our extensions.
		$release = $this->get_release_of_url( $package );
		$plugin  = is_array( $hook_extra ) && is_string( $hook_extra['plugin'] ?? null ) ? $hook_extra['plugin'] : '';
		$is_own  = '' !== $plugin && $this->is_own_installed_plugin( $plugin );
		if ( empty( $release ) && ! $is_own ) {
			return $reply;
		}

		// an update must be a release of the same extension.
		if ( empty( $release ) || ( $is_own && dirname( $plugin ) !== $release['slug'] ) ) {
			return $this->get_error( 'efml_signature_source', __( 'The update does not come from the GitHub repository of this extension.', 'external-files-in-media-library' ), $package );
		}

		// load and check it.
		return $this->download( $package, is_string( $reply ) ? $reply : '' );
	}

	/**
	 * Load the release file of one of our extensions and check its signature.
	 *
	 * @param string $url  The URL of the ZIP file of a release on GitHub.
	 * @param string $file The path of the file, if it has already been loaded.
	 *
	 * @return string|WP_Error The path of the checked file.
	 */
	public function download( string $url, string $file = '' ): string|WP_Error {
		// bail if this is not a release of our extensions.
		$release = $this->get_release_of_url( $url );
		if ( empty( $release ) ) {
			return $this->get_error( 'efml_signature_source', __( 'The file is not a release of this extension on GitHub.', 'external-files-in-media-library' ), $url );
		}

		// load the signature first, as it is much smaller.
		$response = wp_safe_remote_get(
			$url . '.sig',
			array(
				'timeout'             => 30,
				'limit_response_size' => KB_IN_BYTES,
			)
		);
		$status   = absint( wp_remote_retrieve_response_code( $response ) );
		if ( 404 === $status ) {
			return $this->get_error( 'efml_signature_missing', __( 'This release is not signed. For your safety, it is not installed.', 'external-files-in-media-library' ), $url );
		}
		if ( 200 !== $status ) {
			return $this->get_error( 'efml_signature_download', __( 'The signature of this release could not be loaded from GitHub. Please try again later.', 'external-files-in-media-library' ), $url );
		}

		// load the file.
		if ( '' === $file ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			$file = download_url( $url );
			if ( is_wp_error( $file ) ) {
				return $file;
			}
		}

		// check it.
		if ( ! $this->is_valid( $file, wp_remote_retrieve_body( $response ), $release['slug'], $release['version'] ) ) {
			wp_delete_file( $file );
			return $this->get_error( 'efml_signature_invalid', __( 'The signature of this release is not valid: the file could have been changed. For your safety, it is not installed.', 'external-files-in-media-library' ), $url );
		}
		return $file;
	}

	/**
	 * Return whether the signature belongs to this file, extension and version.
	 *
	 * The name and the version are signed, too: otherwise an old release with a valid signature could be offered as a new
	 * version or as another extension.
	 *
	 * @param string $file      The path of the ZIP file.
	 * @param string $signature The signature (base64).
	 * @param string $slug      The slug of the extension.
	 * @param string $version   The version.
	 *
	 * @return bool
	 */
	private function is_valid( string $file, string $signature, string $slug, string $version ): bool {
		// get the signature. WordPress contains a replacement for servers without the PHP extension "sodium".
		$signature = base64_decode( trim( $signature ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$hash      = is_file( $file ) ? hash_file( 'sha256', $file ) : false;
		if ( ! is_string( $signature ) || ! is_string( $hash ) || SODIUM_CRYPTO_SIGN_BYTES !== strlen( $signature ) ) {
			return false;
		}

		// check it with each key.
		$text = self::FORMAT . "\n" . $slug . "\n" . $version . "\n" . $hash;
		foreach ( $this->public_keys as $public_key ) {
			$public_key = base64_decode( $public_key, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( ! is_string( $public_key ) || SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== strlen( $public_key ) ) {
				continue;
			}
			try {
				if ( sodium_crypto_sign_verify_detached( $signature, $text, $public_key ) ) {
					return true;
				}
			} catch ( SodiumException $e ) {
				continue;
			}
		}
		return false;
	}

	/**
	 * Log an error and return it.
	 *
	 * @param string $code    The code.
	 * @param string $message The message.
	 * @param string $url     The URL of the package.
	 *
	 * @return WP_Error
	 */
	private function get_error( string $code, string $message, string $url ): WP_Error {
		Log::get_instance()->create( __( 'An extension has not been installed or updated:', 'external-files-in-media-library' ) . ' ' . $message, esc_url( $url ), 'error' );
		return new WP_Error( $code, $message );
	}
}
